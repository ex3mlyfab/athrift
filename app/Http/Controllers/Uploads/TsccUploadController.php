<?php

namespace App\Http\Controllers\Uploads;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\TsccUpload;
use App\Models\TsccUploadRow;
use App\Jobs\ProcessTsccUpload;
use Spatie\SimpleExcel\SimpleExcelReader;
use Spatie\SimpleExcel\SimpleExcelWriter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Auth;

class TsccUploadController extends Controller
{
    public function index(Request $request)
    {
        $uploads = TsccUpload::with('uploader', 'approver')
            ->when($request->month, fn($q, $m) => $q->where('month', $m))
            ->when($request->year, fn($q, $y) => $q->where('year', $y))
            ->latest()
            ->paginate(15);

        return Inertia::render('admin/uploads/tscc/Index', [
            'uploads' => $uploads
        ]);
    }

    public function show(TsccUpload $tsccUpload)
    {
        $tsccUpload->load('uploader', 'approver');
        $rows = $tsccUpload->rows()->paginate(50);

        return Inertia::render('admin/uploads/tscc/Show', [
            'upload' => $tsccUpload,
            'rows' => $rows,
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'month' => 'required|string',
            'year' => 'required|integer',
            'file' => 'required|file|mimes:csv,txt,xlsx'
        ]);

        $path = $request->file('file')->store('tscc_uploads', 'local');

        $upload = TsccUpload::create([
            'month' => $request->month,
            'year' => $request->year,
            'file_path' => $path,
            'uploader_id' => Auth::id(),
            'status' => 'pending',
        ]);

        $reader = SimpleExcelReader::create(Storage::disk('local')->path($path));
        
        $rowsToInsert = [];
        $reader->getRows()->each(function(array $rowProperties) use ($upload, &$rowsToInsert) {
            $rowsToInsert[] = [
                'id' => (string) str()->ulid(),
                'tscc_upload_id' => $upload->id,
                'ippis_no' => $rowProperties['ippis_no'] ?? null,
                'name' => $rowProperties['name'] ?? null,
                'amount' => isset($rowProperties['amount']) ? floatval($rowProperties['amount']) : 0,
                'status' => 'pending',
                'created_at' => now(),
                'updated_at' => now(),
            ];
            
            if (count($rowsToInsert) >= 500) {
                TsccUploadRow::insert($rowsToInsert);
                $rowsToInsert = [];
            }
        });

        if (count($rowsToInsert) > 0) {
            TsccUploadRow::insert($rowsToInsert);
        }

        return redirect()->route('admin.uploads.tscc.show', $upload->id)->with('success', 'File uploaded and data extracted. Please review and approve.');
    }

    public function approve(TsccUpload $tsccUpload)
    {
        if ($tsccUpload->status !== 'pending') {
            return back()->with('error', 'Upload is not in pending status.');
        }

        $tsccUpload->update([
            'status' => 'approved',
            'approver_id' => Auth::id(),
        ]);

        ProcessTsccUpload::dispatch($tsccUpload);

        return back()->with('success', 'Upload approved and processing started.');
    }

    public function downloadTemplate()
    {
        return response()->streamDownload(function () {
            $writer = SimpleExcelWriter::create('php://output', 'csv');
            $writer->addRow([
                'ippis_no' => '123456',
                'name' => 'John Doe',
                'amount' => '5000.00'
            ]);
        }, 'tscc_template.csv');
    }
}
