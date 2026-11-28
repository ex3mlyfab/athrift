<?php

declare(strict_types=1);

namespace App\Http\Controllers\Uploads;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BulkUploadRequest;
use App\Jobs\ProcessTsccUpload;
use App\Models\TsccUpload;
use App\Models\TsccUploadRow;
use App\Services\UploadRowGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\SimpleExcel\SimpleExcelReader;
use Spatie\SimpleExcel\SimpleExcelWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class TsccUploadController extends Controller
{
    private const MAX_ROWS = 5000;

    private const INSERT_CHUNK = 500;

    public function index(Request $request): Response
    {
        $uploads = TsccUpload::with('uploader', 'approver')
            ->when($request->month, fn ($q, $m) => $q->where('month', $m))
            ->when($request->year, fn ($q, $y) => $q->where('year', $y))
            ->latest()
            ->paginate(15);

        return Inertia::render('admin/uploads/tscc/Index', [
            'uploads' => $uploads,
        ]);
    }

    public function show(TsccUpload $tsccUpload): Response
    {
        $tsccUpload->load('uploader', 'approver');
        $rows = $tsccUpload->rows()->paginate(50);

        return Inertia::render('admin/uploads/tscc/Show', [
            'upload' => $tsccUpload,
            'rows' => $rows,
        ]);
    }

    public function store(BulkUploadRequest $request): RedirectResponse
    {
        $this->ensureCanManage();

        $rows = $this->readRows($request->file('file'));

        UploadRowGuard::assertUniqueIppis($rows);

        $path = $request->file('file')->store('tscc_uploads', 'local');

        $upload = TsccUpload::create([
            'month' => $request->input('month'),
            'year' => $request->integer('year'),
            'file_path' => $path,
            'uploader_id' => auth('admin')->id(),
            'status' => 'pending',
        ]);

        foreach (array_chunk($rows, self::INSERT_CHUNK) as $chunk) {
            TsccUploadRow::insert(array_map(fn (array $row): array => [
                'id' => (string) str()->ulid(),
                'tscc_upload_id' => $upload->id,
                'ippis_no' => $row['ippis_no'] ?? null,
                'name' => $row['name'] ?? null,
                'amount' => isset($row['amount']) ? (float) $row['amount'] : 0,
                'status' => 'pending',
                'created_at' => now(),
                'updated_at' => now(),
            ], $chunk));
        }

        return redirect()->route('admin.uploads.tscc.show', $upload->id)
            ->with('success', 'File uploaded and data extracted. Please review and approve.');
    }

    public function approve(TsccUpload $tsccUpload): RedirectResponse
    {
        $this->ensureCanManage();

        if ($tsccUpload->status !== 'pending') {
            return back()->with('error', 'Upload is not in pending status.');
        }

        $tsccUpload->update([
            'status' => 'approved',
            'approver_id' => auth('admin')->id(),
        ]);

        ProcessTsccUpload::dispatch($tsccUpload);

        return back()->with('success', 'Upload approved and processing started.');
    }

    public function downloadTemplate(): StreamedResponse
    {
        return response()->streamDownload(function () {
            $writer = SimpleExcelWriter::create('php://output', 'csv');
            $writer->addRow([
                'ippis_no' => '123456',
                'name' => 'John Doe',
                'amount' => '5000.00',
            ]);
        }, 'tscc_template.csv');
    }

    /**
     * Read at most MAX_ROWS + 1 rows so oversized sheets are rejected early.
     *
     * @return list<array<string, mixed>>
     */
    private function readRows(UploadedFile $file): array
    {
        // The temp upload path has no extension, so tell SimpleExcel the type.
        $type = $file->guessExtension() === 'xlsx' ? 'xlsx' : 'csv';

        try {
            $rows = SimpleExcelReader::create($file->getRealPath(), $type)
                ->take(self::MAX_ROWS + 1)
                ->getRows()
                ->all();
        } catch (Throwable) {
            throw ValidationException::withMessages([
                'file' => 'The file could not be read as a spreadsheet.',
            ]);
        }

        if (count($rows) > self::MAX_ROWS) {
            throw ValidationException::withMessages([
                'file' => 'The spreadsheet has more than '.self::MAX_ROWS.' rows. Split it into smaller files.',
            ]);
        }

        return array_values($rows);
    }

    private function ensureCanManage(): void
    {
        abort_unless(auth('admin')->user()?->hasPermission('uploads.tscc.manage'), 403);
    }
}
