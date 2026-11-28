<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AccountingReportService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportingController extends Controller
{
    public function __construct(private readonly AccountingReportService $reports) {}

    public function index(): Response
    {
        return Inertia::render('admin/reporting/index');
    }

    public function trialBalance(Request $request): Response
    {
        $report = $this->reports->trialBalance(
            $request->query('start_date'),
            $request->query('end_date'),
        );

        return Inertia::render('admin/reporting/trial-balance', $report);
    }

    public function incomeStatement(Request $request): Response
    {
        $report = $this->reports->incomeStatement(
            $request->query('start_date'),
            $request->query('end_date'),
        );

        return Inertia::render('admin/reporting/income-statement', $report);
    }

    public function balanceSheet(Request $request): Response
    {
        $report = $this->reports->balanceSheet($request->query('end_date'));

        return Inertia::render('admin/reporting/balance-sheet', $report);
    }

    public function exportTrialBalance(Request $request): StreamedResponse
    {
        $report = $this->reports->trialBalance(
            $request->query('start_date'),
            $request->query('end_date'),
        );

        $rows = array_map(fn (array $row): array => [
            $row['code'],
            $row['name'],
            $row['type'],
            $row['opening'],
            $row['debit'],
            $row['credit'],
            $row['closing'],
        ], $report['accounts']);

        $rows[] = ['', 'Totals', '', $report['totals']['opening'], $report['totals']['debit'], $report['totals']['credit'], $report['totals']['closing']];

        return $this->csv(
            'trial-balance-'.$report['period']['start'].'-to-'.$report['period']['end'].'.csv',
            ['Code', 'Account', 'Type', 'Opening', 'Debit', 'Credit', 'Closing'],
            $rows,
        );
    }

    public function exportIncomeStatement(Request $request): StreamedResponse
    {
        $report = $this->reports->incomeStatement(
            $request->query('start_date'),
            $request->query('end_date'),
        );

        $rows = [];

        foreach ($report['revenues'] as $item) {
            $rows[] = ['Revenue', $item['name'], $item['amount']];
        }

        $rows[] = ['Revenue', 'Total Revenue', $report['total_revenue']];

        foreach ($report['expenses'] as $item) {
            $rows[] = ['Expense', $item['name'], $item['amount']];
        }

        $rows[] = ['Expense', 'Total Expenses', $report['total_expense']];
        $rows[] = ['Summary', 'Net Income', $report['net_income']];

        return $this->csv(
            'income-statement-'.$report['period']['start'].'-to-'.$report['period']['end'].'.csv',
            ['Section', 'Account', 'Amount'],
            $rows,
        );
    }

    public function exportBalanceSheet(Request $request): StreamedResponse
    {
        $report = $this->reports->balanceSheet($request->query('end_date'));

        $rows = [];

        foreach ($report['assets'] as $item) {
            $rows[] = ['Asset', $item['name'], $item['amount']];
        }

        $rows[] = ['Asset', 'Total Assets', $report['total_assets']];

        foreach ($report['liabilities'] as $item) {
            $rows[] = ['Liability', $item['name'], $item['amount']];
        }

        $rows[] = ['Liability', 'Total Liabilities', $report['total_liabilities']];

        foreach ($report['equity'] as $item) {
            $rows[] = ['Equity', $item['name'], $item['amount']];
        }

        $rows[] = ['Equity', 'Total Equity', $report['total_equity']];
        $rows[] = ['Summary', 'Total Liabilities and Equity', $report['total_liabilities_and_equity']];

        return $this->csv(
            'balance-sheet-'.$report['as_of'].'.csv',
            ['Section', 'Account', 'Amount'],
            $rows,
        );
    }

    /**
     * @param  list<string>  $headers
     * @param  list<list<string>>  $rows
     */
    private function csv(string $filename, array $headers, array $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows): void {
            $handle = fopen('php://output', 'w');

            if ($handle === false) {
                return;
            }

            fputcsv($handle, $headers);

            foreach ($rows as $row) {
                fputcsv($handle, $row);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}
