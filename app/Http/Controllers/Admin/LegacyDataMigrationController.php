<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\LegacyDataImportRequest;
use App\Models\LoanProduct;
use App\Models\User;
use App\Services\LegacyDataImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LegacyDataMigrationController extends Controller
{
    private const PERMISSIONS = [
        'members' => 'members.create',
        'savings' => 'savings.contributions.record',
        'loans' => 'loans.repayments.record',
    ];

    public function index(): Response
    {
        return $this->render('overview');
    }

    public function members(): Response
    {
        return $this->render('members');
    }

    public function savings(): Response
    {
        return $this->render('savings');
    }

    public function loans(): Response
    {
        return $this->render('loans');
    }

    public function importMembers(LegacyDataImportRequest $request, LegacyDataImportService $imports): RedirectResponse
    {
        $result = $imports->importMemberDetails($request->uploadedFile());

        return back()->with(
            'success',
            "Member import complete: {$result['created']} created and {$result['updated']} updated.",
        );
    }

    public function importSavings(LegacyDataImportRequest $request, LegacyDataImportService $imports): RedirectResponse
    {
        /** @var User $actor */
        $actor = auth('admin')->user();
        $result = $imports->importSavingsStartingBalances($request->uploadedFile(), $actor);

        return back()->with(
            'success',
            "Starting balances complete: {$result['credited']} credited and {$result['skipped']} already imported.",
        );
    }

    public function importLoans(LegacyDataImportRequest $request, LegacyDataImportService $imports): RedirectResponse
    {
        /** @var User $actor */
        $actor = auth('admin')->user();
        $result = $imports->importLegacyLoans($request->uploadedFile(), $actor);

        return back()->with(
            'success',
            "Loan migration complete: {$result['created']} created and {$result['skipped']} already imported.",
        );
    }

    public function memberTemplate(): StreamedResponse
    {
        return $this->downloadTemplate(
            'member_details_template.csv',
            LegacyDataImportService::MEMBER_TEMPLATE_HEADERS,
        );
    }

    public function savingsTemplate(): StreamedResponse
    {
        return $this->downloadTemplate(
            'savings_starting_balances_template.csv',
            LegacyDataImportService::SAVINGS_TEMPLATE_HEADERS,
        );
    }

    public function loanTemplate(): StreamedResponse
    {
        return $this->downloadTemplate(
            'legacy_loan_repayments_template.csv',
            LegacyDataImportService::LOAN_TEMPLATE_HEADERS,
        );
    }

    private function render(string $activeImport): Response
    {
        $admin = auth('admin')->user();
        abort_unless($admin !== null, 403);

        $can = [];
        foreach (self::PERMISSIONS as $key => $permission) {
            $can[$key] = Gate::forUser($admin)->allows($permission);
        }

        if ($activeImport === 'overview') {
            abort_unless(in_array(true, $can, true), 403);
        }

        return Inertia::render('admin/migrations/index', [
            'activeImport' => $activeImport,
            'can' => $can,
            'loanProducts' => in_array($activeImport, ['overview', 'loans'], true)
                ? LoanProduct::query()
                    ->where('type', 'cash')
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->get(['id', 'name', 'interest_rate'])
                : [],
        ]);
    }

    /**
     * @param  list<string>  $headers
     */
    private function downloadTemplate(string $filename, array $headers): StreamedResponse
    {
        return response()->streamDownload(static function () use ($headers): void {
            $stream = fopen('php://output', 'w');
            if ($stream === false) {
                throw new \RuntimeException('The CSV template stream could not be opened.');
            }

            fputcsv($stream, $headers, ',', '"', '');
            fclose($stream);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
