import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, Download, TriangleAlert } from 'lucide-react';
import React from 'react';
import {
    exportMethod as exportReport,
    index,
} from '@/actions/App/Http/Controllers/Admin/Accounting/ProcurementReportController';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AdminLayout from '@/layouts/AdminLayout';

type Row = Record<string, string | number | boolean | null>;

interface Filters {
    report: string;
    from?: string | null;
    to?: string | null;
    as_of?: string | null;
    supplier_id?: string | null;
}

interface Balance {
    subledger: string;
    ledger: string;
    difference: string;
    difference_kobo: number;
    balanced: boolean;
}

interface ReconciliationAccount extends Balance {
    purpose: string;
    account_code: string;
    account_name: string;
}

interface SupplierReconciliation {
    supplier_id: string;
    supplier_code: string | null;
    supplier_name: string;
    suppliers: Balance;
    supplier_advances: Balance;
    supplier_wht: Balance;
    balanced: boolean;
}

interface StatementEntry {
    date: string;
    reference: string;
    description: string | null;
    source_type: string | null;
    debit: string;
    credit: string;
    balance: string;
}

interface ReportData {
    as_of?: string;
    period?: { start: string; end: string };
    rows?: Row[];
    entries?: StatementEntry[];
    accounts?: Record<string, ReconciliationAccount>;
    unassigned?: Record<string, string>;
    suppliers?: SupplierReconciliation[];
    balanced?: boolean;
    totals?: Record<string, string>;
    total?: string;
    count?: number;
    signed_total?: string;
    absolute_total?: string;
    opening?: string;
    closing?: string;
    register_closing?: string;
    difference?: string;
}

interface Props {
    reportType: string;
    report: ReportData;
    filters: Filters;
    canExport: boolean;
}

interface Column {
    key: string;
    label: string;
    align?: 'right';
    format?: 'currency' | 'boolean';
}

const currency = (value: string | number) =>
    new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: 'NGN',
    }).format(Number(value));

const titles: Record<string, string> = {
    reconciliation: 'Supplier reconciliation',
    'ap-aging': 'Accounts payable aging',
    commitments: 'Open purchase commitments',
    'match-exceptions': 'Invoice match exceptions',
    spend: 'Supplier spend',
    variance: 'Invoice variance',
    statement: 'Supplier statement',
};

const columns: Record<string, Column[]> = {
    'ap-aging': [
        { key: 'supplier_name', label: 'Supplier' },
        { key: 'document_number', label: 'Document' },
        { key: 'document_date', label: 'Document date' },
        { key: 'due_date', label: 'Due date' },
        { key: 'bucket', label: 'Bucket' },
        { key: 'days_overdue', label: 'Days overdue', align: 'right' },
        {
            key: 'outstanding',
            label: 'Outstanding',
            align: 'right',
            format: 'currency',
        },
    ],
    commitments: [
        { key: 'po_number', label: 'PO number' },
        { key: 'supplier_name', label: 'Supplier' },
        { key: 'status', label: 'Status' },
        { key: 'order_date', label: 'Order date' },
        { key: 'expected_date', label: 'Expected date' },
        {
            key: 'ordered_total',
            label: 'Ordered total',
            align: 'right',
            format: 'currency',
        },
        {
            key: 'commitment',
            label: 'Open commitment',
            align: 'right',
            format: 'currency',
        },
    ],
    'match-exceptions': [
        { key: 'reference', label: 'Reference' },
        { key: 'supplier_name', label: 'Supplier' },
        { key: 'issue_date', label: 'Issue date' },
        { key: 'status', label: 'Status' },
        { key: 'variance_status', label: 'Variance status' },
        { key: 'amount', label: 'Amount', align: 'right', format: 'currency' },
        {
            key: 'matched',
            label: 'Matched',
            align: 'right',
            format: 'currency',
        },
        {
            key: 'variance',
            label: 'Variance',
            align: 'right',
            format: 'currency',
        },
        { key: 'exception', label: 'Exception' },
    ],
    spend: [
        { key: 'supplier_code', label: 'Code' },
        { key: 'supplier_name', label: 'Supplier' },
        { key: 'invoice_count', label: 'Invoices', align: 'right' },
        { key: 'spend', label: 'Spend', align: 'right', format: 'currency' },
    ],
    variance: [
        { key: 'reference', label: 'Reference' },
        { key: 'supplier_name', label: 'Supplier' },
        { key: 'issue_date', label: 'Issue date' },
        { key: 'variance_status', label: 'Variance status' },
        {
            key: 'variance',
            label: 'Variance',
            align: 'right',
            format: 'currency',
        },
    ],
};

function displayValue(value: Row[string], format?: Column['format']) {
    if (value === null || value === undefined || value === '') {
        return '—';
    }

    if (format === 'currency' && typeof value !== 'boolean') {
        return currency(value);
    }

    if (format === 'boolean') {
        return value ? 'Yes' : 'No';
    }

    if (typeof value === 'boolean') {
        return value ? 'Yes' : 'No';
    }

    return String(value);
}

function ReportTable({ rows, columns }: { rows: Row[]; columns: Column[] }) {
    if (rows.length === 0) {
        return (
            <p className="py-10 text-center text-sm text-slate-600 dark:text-slate-300">
                No records match these filters.
            </p>
        );
    }

    return (
        <div className="overflow-x-auto">
            <table className="w-full min-w-[720px] text-left text-sm">
                <thead className="border-b-2 border-slate-200 text-xs font-semibold tracking-wide text-slate-500 uppercase dark:border-slate-700 dark:text-slate-400">
                    <tr>
                        {columns.map((column) => (
                            <th
                                key={column.key}
                                className={`py-3 pr-4 ${column.align === 'right' ? 'text-right' : ''}`}
                            >
                                {column.label}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {rows.map((row, index) => (
                        <tr
                            key={`${String(row.id ?? row.reference ?? row.document_number ?? index)}-${index}`}
                            className="border-b border-slate-100 last:border-0 hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-800/50"
                        >
                            {columns.map((column) => (
                                <td
                                    key={column.key}
                                    className={`h-11 py-3 pr-4 ${column.align === 'right' ? 'text-right font-mono tabular-nums' : ''}`}
                                >
                                    {displayValue(
                                        row[column.key],
                                        column.format,
                                    )}
                                </td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

function Summary({
    label,
    value,
    tone = 'default',
}: {
    label: string;
    value: string | number;
    tone?: 'default' | 'danger' | 'success';
}) {
    const color =
        tone === 'danger'
            ? 'text-red-700 dark:text-red-400'
            : tone === 'success'
              ? 'text-emerald-700 dark:text-emerald-400'
              : 'text-slate-900 dark:text-slate-100';

    return (
        <div className="rounded-lg border border-slate-200 p-4 dark:border-slate-700">
            <p className="text-xs font-semibold tracking-wide text-slate-500 uppercase dark:text-slate-400">
                {label}
            </p>
            <p className={`mt-2 text-xl font-bold tabular-nums ${color}`}>
                {value}
            </p>
        </div>
    );
}

function ReconciliationReport({ report }: { report: ReportData }) {
    const accounts = Object.entries(report.accounts ?? {});
    const suppliers = report.suppliers ?? [];
    const modules: Array<{
        key: 'suppliers' | 'supplier_advances' | 'supplier_wht';
        label: string;
    }> = [
        { key: 'suppliers', label: 'Accounts payable' },
        { key: 'supplier_advances', label: 'Advances & credits' },
        { key: 'supplier_wht', label: 'Withholding tax' },
    ];
    const supplierRows: Row[] = suppliers.flatMap((supplier) =>
        modules.map(({ key, label }) => {
            const balance = supplier[key];

            return {
                module: label,
                supplier: `${supplier.supplier_code ?? supplier.supplier_id} — ${supplier.supplier_name}`,
                subledger: balance.subledger,
                ledger: balance.ledger,
                difference: balance.difference,
                balanced: balance.balanced,
            };
        }),
    );

    return (
        <div className="space-y-6">
            <div
                className={`flex items-start gap-3 rounded-lg border p-4 text-sm ${report.balanced ? 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300' : 'border-red-200 bg-red-50 text-red-800 dark:border-red-800 dark:bg-red-950/50 dark:text-red-300'}`}
                role="status"
            >
                {report.balanced ? (
                    <CheckCircle2 className="h-5 w-5 shrink-0" />
                ) : (
                    <TriangleAlert className="h-5 w-5 shrink-0" />
                )}
                <div>
                    <strong>
                        {report.balanced
                            ? 'All supplier accounts reconcile.'
                            : 'Supplier reconciliation differences found.'}
                    </strong>
                    <p className="mt-1">
                        Global and per-supplier balances are checked
                        independently.
                    </p>
                </div>
            </div>

            <Card>
                <CardHeader>
                    <CardTitle>Control accounts</CardTitle>
                </CardHeader>
                <CardContent>
                    <ReportTable
                        rows={accounts.map(([module, account]) => ({
                            module,
                            ...account,
                        }))}
                        columns={[
                            { key: 'account_code', label: 'Account' },
                            { key: 'account_name', label: 'Name' },
                            {
                                key: 'subledger',
                                label: 'Subledger',
                                align: 'right',
                                format: 'currency',
                            },
                            {
                                key: 'ledger',
                                label: 'Ledger',
                                align: 'right',
                                format: 'currency',
                            },
                            {
                                key: 'difference',
                                label: 'Difference',
                                align: 'right',
                                format: 'currency',
                            },
                            {
                                key: 'balanced',
                                label: 'Balanced',
                                format: 'boolean',
                            },
                        ]}
                    />
                    {accounts.length > 0 && (
                        <p className="mt-4 text-xs leading-relaxed text-slate-500 dark:text-slate-400">
                            Unassigned ledger balances:{' '}
                            {accounts
                                .map(
                                    ([module]) =>
                                        `${module.replaceAll('_', ' ')} ${currency(report.unassigned?.[module] ?? '0')}`,
                                )
                                .join(' · ')}
                        </p>
                    )}
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>Supplier drilldown</CardTitle>
                </CardHeader>
                <CardContent>
                    <ReportTable
                        rows={supplierRows}
                        columns={[
                            { key: 'module', label: 'Module' },
                            { key: 'supplier', label: 'Supplier' },
                            {
                                key: 'subledger',
                                label: 'Subledger',
                                align: 'right',
                                format: 'currency',
                            },
                            {
                                key: 'ledger',
                                label: 'Ledger',
                                align: 'right',
                                format: 'currency',
                            },
                            {
                                key: 'difference',
                                label: 'Difference',
                                align: 'right',
                                format: 'currency',
                            },
                            {
                                key: 'balanced',
                                label: 'Balanced',
                                format: 'boolean',
                            },
                        ]}
                    />
                </CardContent>
            </Card>
        </div>
    );
}

function StatementReport({ report }: { report: ReportData }) {
    return (
        <div className="space-y-6">
            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <Summary
                    label="Opening payable"
                    value={currency(report.opening ?? '0')}
                />
                <Summary
                    label="Closing payable"
                    value={currency(report.closing ?? '0')}
                />
                <Summary
                    label="Register closing"
                    value={currency(report.register_closing ?? '0')}
                />
                <Summary
                    label="Difference"
                    value={currency(report.difference ?? '0')}
                    tone={
                        Number(report.difference ?? 0) === 0
                            ? 'success'
                            : 'danger'
                    }
                />
            </div>
            <Card>
                <CardHeader>
                    <CardTitle>Posted AP movements</CardTitle>
                </CardHeader>
                <CardContent>
                    <ReportTable
                        rows={(report.entries ?? []) as unknown as Row[]}
                        columns={[
                            { key: 'date', label: 'Date' },
                            { key: 'reference', label: 'Reference' },
                            { key: 'description', label: 'Description' },
                            {
                                key: 'debit',
                                label: 'Debit',
                                align: 'right',
                                format: 'currency',
                            },
                            {
                                key: 'credit',
                                label: 'Credit',
                                align: 'right',
                                format: 'currency',
                            },
                            {
                                key: 'balance',
                                label: 'Balance',
                                align: 'right',
                                format: 'currency',
                            },
                        ]}
                    />
                </CardContent>
            </Card>
        </div>
    );
}

export default function ProcurementReportShow({
    reportType,
    report,
    filters,
    canExport,
}: Props) {
    const rows = report.rows ?? [];
    const title = titles[reportType] ?? 'Procurement report';
    const period = report.as_of
        ? `As of ${report.as_of}`
        : report.period
          ? `${report.period.start} to ${report.period.end}`
          : '';

    return (
        <>
            <Head title={title} />
            <div className="dashboard-body space-y-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <Link
                            href={index.url()}
                            className="mb-3 inline-flex items-center gap-1 text-sm font-semibold text-indigo-700 hover:underline dark:text-indigo-400"
                        >
                            <ArrowLeft className="h-4 w-4" /> Procurement
                            reports
                        </Link>
                        <h1 className="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl dark:text-slate-100">
                            {title}
                        </h1>
                        <p className="mt-2 text-sm font-medium text-slate-600 dark:text-slate-300">
                            {period} · Posted accounting evidence only
                        </p>
                    </div>
                    {canExport && (
                        <Button
                            asChild
                            variant="outline"
                            className="h-10 font-semibold"
                        >
                            <a
                                href={exportReport.url({
                                    query: { ...filters },
                                })}
                            >
                                <Download className="mr-2 h-4 w-4" /> Export CSV
                            </a>
                        </Button>
                    )}
                </div>

                {reportType === 'reconciliation' ? (
                    <ReconciliationReport report={report} />
                ) : reportType === 'statement' ? (
                    <StatementReport report={report} />
                ) : (
                    <div className="space-y-6">
                        {reportType === 'ap-aging' && report.totals && (
                            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-6">
                                {Object.entries(report.totals).map(
                                    ([bucket, total]) => (
                                        <Summary
                                            key={bucket}
                                            label={bucket.replaceAll('_', ' ')}
                                            value={currency(total)}
                                        />
                                    ),
                                )}
                                <Summary
                                    label="Total outstanding"
                                    value={currency(report.total ?? '0')}
                                />
                            </div>
                        )}
                        {reportType === 'commitments' && (
                            <Summary
                                label="Total open commitment"
                                value={currency(report.total ?? '0')}
                            />
                        )}
                        {reportType === 'spend' && (
                            <Summary
                                label="Total spend"
                                value={currency(report.total ?? '0')}
                            />
                        )}
                        {reportType === 'match-exceptions' && (
                            <Summary
                                label="Exceptions"
                                value={report.count ?? rows.length}
                                tone={
                                    (report.count ?? rows.length) > 0
                                        ? 'danger'
                                        : 'success'
                                }
                            />
                        )}
                        {reportType === 'variance' && (
                            <div className="grid gap-4 sm:grid-cols-2">
                                <Summary
                                    label="Signed variance"
                                    value={currency(report.signed_total ?? '0')}
                                />
                                <Summary
                                    label="Absolute variance"
                                    value={currency(
                                        report.absolute_total ?? '0',
                                    )}
                                />
                            </div>
                        )}
                        <Card>
                            <CardHeader>
                                <CardTitle>
                                    {rows.length} report{' '}
                                    {rows.length === 1 ? 'row' : 'rows'}
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <ReportTable
                                    rows={rows}
                                    columns={columns[reportType] ?? []}
                                />
                            </CardContent>
                        </Card>
                    </div>
                )}
            </div>
        </>
    );
}

ProcurementReportShow.layout = (page: React.ReactNode) => (
    <AdminLayout title="Procurement Report">{page}</AdminLayout>
);
