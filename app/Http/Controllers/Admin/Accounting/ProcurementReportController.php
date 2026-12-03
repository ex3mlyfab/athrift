<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Accounting\ProcurementReportRequest;
use App\Models\Supplier;
use App\Services\ProcurementReportService;
use App\Services\SupplierReconciliationService;
use Carbon\CarbonImmutable;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProcurementReportController extends Controller
{
    public function __construct(
        private readonly ProcurementReportService $reports,
        private readonly SupplierReconciliationService $reconciliation,
    ) {}

    public function index(): Response
    {
        return Inertia::render('admin/accounting/procurement-reports/index', [
            'suppliers' => Supplier::query()->select(['id', 'code', 'name'])->orderBy('name')->get(),
            'defaults' => [
                'as_of' => today()->toDateString(),
                'from' => today()->startOfMonth()->toDateString(),
                'to' => today()->toDateString(),
            ],
        ]);
    }

    public function show(ProcurementReportRequest $request): Response
    {
        /** @var array{report: 'reconciliation'|'ap-aging'|'commitments'|'match-exceptions'|'spend'|'variance'|'statement', from?: string|null, to?: string|null, as_of?: string|null, supplier_id?: string|null} $data */
        $data = $request->validated();
        $report = $this->payload($data);

        return Inertia::render('admin/accounting/procurement-reports/show', [
            'reportType' => $data['report'],
            'report' => $report,
            'filters' => $data,
            'canExport' => $request->user('admin')?->can('reports.procurement.export') ?? false,
        ]);
    }

    public function export(ProcurementReportRequest $request): StreamedResponse
    {
        /** @var array{report: 'reconciliation'|'ap-aging'|'commitments'|'match-exceptions'|'spend'|'variance'|'statement', from?: string|null, to?: string|null, as_of?: string|null, supplier_id?: string|null} $data */
        $data = $request->validated();
        $report = $this->payload($data);
        [$headers, $rows] = $this->exportRows($data['report'], $report);

        $date = $report['as_of'] ?? $report['period']['end'] ?? today()->toDateString();

        return $this->csv($data['report'].'-'.$date.'.csv', $headers, $rows);
    }

    /**
     * @param  array{report: 'reconciliation'|'ap-aging'|'commitments'|'match-exceptions'|'spend'|'variance'|'statement', from?: string|null, to?: string|null, as_of?: string|null, supplier_id?: string|null}  $data
     * @return array<string, mixed>
     */
    private function payload(array $data): array
    {
        $asOf = CarbonImmutable::parse($data['as_of'] ?? today());
        $supplierId = $data['supplier_id'] ?? null;

        return match ($data['report']) {
            'reconciliation' => $this->reconciliation->report($asOf, $supplierId),
            'ap-aging' => $this->reports->apAging($asOf, $supplierId),
            'commitments' => $this->reports->commitments($asOf, $supplierId),
            'match-exceptions' => $this->reports->matchExceptions($data['from'] ?? null, $data['to'] ?? null, $supplierId),
            'spend' => $this->reports->spend($data['from'] ?? null, $data['to'] ?? null, $supplierId),
            'variance' => $this->reports->variance($data['from'] ?? null, $data['to'] ?? null, $supplierId),
            'statement' => $this->reports->statement(
                Supplier::query()->findOrFail((string) $supplierId),
                $data['from'] ?? today()->startOfYear()->toDateString(),
                $data['to'] ?? today()->toDateString(),
            ),
        };
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array{0: list<string>, 1: list<list<mixed>>}
     */
    private function exportRows(string $type, array $report): array
    {
        /** @var array{0: list<string>, 1: list<list<mixed>>} $export */
        $export = match ($type) {
            'reconciliation' => $this->reconciliationRows($report),
            'ap-aging' => [
                ['Supplier ID', 'Document', 'Document Date', 'Due Date', 'Bucket', 'Days Overdue', 'Outstanding'],
                array_map(fn (array $row): array => [$row['supplier_id'], $row['document_number'], $row['document_date'], $row['due_date'], $row['bucket'], (string) $row['days_overdue'], $row['outstanding']], $report['rows']),
            ],
            'commitments' => [
                ['PO Number', 'Supplier', 'Status', 'Order Date', 'Expected Date', 'Ordered Total', 'Open Commitment'],
                array_map(fn (array $row): array => [$row['po_number'], $row['supplier_name'], $row['status'], $row['order_date'], (string) $row['expected_date'], $row['ordered_total'], $row['commitment']], $report['rows']),
            ],
            'match-exceptions' => [
                ['Reference', 'Supplier', 'Issue Date', 'Status', 'Variance Status', 'Amount', 'Matched', 'Variance', 'Exception'],
                array_map(fn (array $row): array => [$row['reference'], $row['supplier_name'], $row['issue_date'], $row['status'], (string) $row['variance_status'], $row['amount'], $row['matched'], $row['variance'], $row['exception']], $report['rows']),
            ],
            'spend' => [
                ['Supplier Code', 'Supplier', 'Invoices', 'Spend'],
                array_map(fn (array $row): array => [$row['supplier_code'], $row['supplier_name'], (string) $row['invoice_count'], $row['spend']], $report['rows']),
            ],
            'variance' => [
                ['Reference', 'Supplier', 'Issue Date', 'Variance Status', 'Variance'],
                array_map(fn (array $row): array => [$row['reference'], $row['supplier_name'], $row['issue_date'], (string) $row['variance_status'], $row['variance']], $report['rows']),
            ],
            'statement' => [
                ['Date', 'Reference', 'Description', 'Debit', 'Credit', 'Balance'],
                array_map(fn (array $row): array => [$row['date'], $row['reference'], $row['description'], $row['debit'], $row['credit'], $row['balance']], $report['entries']),
            ],
            default => throw new InvalidArgumentException('Unsupported procurement report type.'),
        };

        return $export;
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array{0: list<string>, 1: list<list<mixed>>}
     */
    private function reconciliationRows(array $report): array
    {
        $rows = [];

        foreach ($report['accounts'] as $module => $account) {
            $rows[] = [$module, 'control', $account['account_code'], $account['subledger'], $account['ledger'], $account['difference']];
        }

        foreach ($report['suppliers'] as $supplier) {
            foreach (['suppliers', 'supplier_advances', 'supplier_wht'] as $module) {
                $balance = $supplier[$module];
                $rows[] = [$module, $supplier['supplier_code'] ?? $supplier['supplier_id'], $supplier['supplier_name'], $balance['subledger'], $balance['ledger'], $balance['difference']];
            }
        }

        return [['Module', 'Subject', 'Code / Name', 'Subledger', 'Ledger', 'Difference'], $rows];
    }

    /**
     * @param  list<string>  $headers
     * @param  list<list<mixed>>  $rows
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
                fputcsv($handle, array_map(function (mixed $value): string {
                    $string = (string) $value;

                    return preg_match('/^[=+\-@]/', $string) === 1 ? "'".$string : $string;
                }, $row));
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}
