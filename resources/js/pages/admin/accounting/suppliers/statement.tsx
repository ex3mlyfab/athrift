import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Download, Printer } from 'lucide-react';
import React from 'react';
import { exportMethod as exportReport } from '@/actions/App/Http/Controllers/Admin/Accounting/ProcurementReportController';
import {
    show,
    statement,
} from '@/actions/App/Http/Controllers/Admin/Accounting/SupplierController';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AdminLayout from '@/layouts/AdminLayout';

interface StatementEntry {
    date: string;
    source_type: string | null;
    reference: string;
    description: string | null;
    debit: string;
    credit: string;
    balance: string;
}

interface Props {
    supplier: {
        id: string;
        name: string;
        code: string;
        legal_name: string | null;
    };
    from: string;
    to: string;
    statement: {
        opening: string;
        closing: string;
        register_closing: string;
        difference: string;
        entries: StatementEntry[];
    };
    canExport: boolean;
}

const currency = (value: string) =>
    new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: 'NGN',
    }).format(Number(value));

export default function SupplierStatement({
    supplier,
    from,
    to,
    statement: data,
    canExport,
}: Props) {
    return (
        <>
            <Head title={`Statement — ${supplier.name}`} />
            <div className="dashboard-body space-y-6">
                <div className="flex flex-wrap items-start justify-between gap-4 print:hidden">
                    <div>
                        <Link
                            href={show.url(supplier.id)}
                            className="mb-3 inline-flex items-center gap-1 text-sm font-semibold text-indigo-700 hover:underline dark:text-indigo-400"
                        >
                            <ArrowLeft className="h-4 w-4" /> Back to supplier
                        </Link>
                        <h1 className="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl dark:text-slate-100">
                            Supplier statement
                        </h1>
                        <p className="mt-1 text-sm text-slate-600 dark:text-slate-300">
                            {supplier.name} · {supplier.code}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {canExport && (
                            <Button asChild variant="outline">
                                <a
                                    href={exportReport.url({
                                        query: {
                                            report: 'statement',
                                            supplier_id: supplier.id,
                                            from,
                                            to,
                                        },
                                    })}
                                >
                                    <Download className="mr-2 h-4 w-4" /> Export
                                    CSV
                                </a>
                            </Button>
                        )}
                        <Button
                            variant="outline"
                            onClick={() => window.print()}
                        >
                            <Printer className="mr-2 h-4 w-4" /> Print statement
                        </Button>
                    </div>
                </div>

                <div className="rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-700 dark:bg-slate-900">
                    <div className="flex flex-wrap items-end justify-between gap-5 border-b-2 border-slate-200 pb-6 dark:border-slate-700">
                        <div>
                            <p className="text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                Supplier
                            </p>
                            <h2 className="mt-1 text-xl font-bold">
                                {supplier.name}
                            </h2>
                            <p className="font-mono text-sm text-slate-600 dark:text-slate-300">
                                {supplier.code} ·{' '}
                                {supplier.legal_name || 'Trading supplier'}
                            </p>
                        </div>
                        <form
                            action={statement.url(supplier.id)}
                            method="get"
                            className="flex flex-wrap items-end gap-3 print:hidden"
                        >
                            <div className="space-y-1">
                                <Label htmlFor="from">From</Label>
                                <Input
                                    id="from"
                                    name="from"
                                    type="date"
                                    defaultValue={from}
                                />
                            </div>
                            <div className="space-y-1">
                                <Label htmlFor="to">To</Label>
                                <Input
                                    id="to"
                                    name="to"
                                    type="date"
                                    defaultValue={to}
                                />
                            </div>
                            <Button type="submit" variant="outline">
                                Apply period
                            </Button>
                        </form>
                    </div>

                    <div className="grid gap-4 border-b border-slate-200 py-6 sm:grid-cols-3 dark:border-slate-700">
                        <div>
                            <p className="text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                Opening payable
                            </p>
                            <p className="mt-1 text-xl font-bold tabular-nums">
                                {currency(data.opening)}
                            </p>
                        </div>
                        <div>
                            <p className="text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                Closing payable
                            </p>
                            <p className="mt-1 text-xl font-bold text-indigo-700 tabular-nums dark:text-indigo-400">
                                {currency(data.closing)}
                            </p>
                        </div>
                        <div>
                            <p className="text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                Register at period end
                            </p>
                            <p className="mt-1 text-xl font-bold tabular-nums">
                                {currency(data.register_closing)}
                            </p>
                        </div>
                    </div>

                    {data.entries.length === 0 ? (
                        <p className="py-10 text-center text-sm text-slate-600 dark:text-slate-300">
                            No payable movements in this period.
                        </p>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="mt-2 w-full text-left text-sm">
                                <thead className="border-b-2 border-slate-200 text-xs font-semibold tracking-wide text-slate-500 uppercase dark:border-slate-700 dark:text-slate-400">
                                    <tr>
                                        <th className="py-3">Date</th>
                                        <th className="py-3">Source</th>
                                        <th className="py-3">Reference</th>
                                        <th className="py-3">Description</th>
                                        <th className="py-3 text-right">
                                            Debit
                                        </th>
                                        <th className="py-3 text-right">
                                            Credit
                                        </th>
                                        <th className="py-3 text-right">
                                            Balance
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {data.entries.map((entry, index) => (
                                        <tr
                                            key={`${entry.date}-${entry.reference}-${index}`}
                                            className="border-b border-slate-100 last:border-0 dark:border-slate-800"
                                        >
                                            <td className="py-3">
                                                {entry.date}
                                            </td>
                                            <td className="py-3 font-semibold uppercase">
                                                {entry.source_type ?? '—'}
                                            </td>
                                            <td className="py-3 font-mono text-xs">
                                                {entry.reference}
                                            </td>
                                            <td className="py-3">
                                                {entry.description ?? '—'}
                                            </td>
                                            <td className="py-3 text-right font-mono">
                                                {Number(entry.debit) !== 0
                                                    ? currency(entry.debit)
                                                    : '—'}
                                            </td>
                                            <td className="py-3 text-right font-mono">
                                                {Number(entry.credit) !== 0
                                                    ? currency(entry.credit)
                                                    : '—'}
                                            </td>
                                            <td className="py-3 text-right font-mono font-bold">
                                                {currency(entry.balance)}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                    <div
                        className={`mt-6 rounded-lg border p-4 text-sm ${Number(data.difference) === 0 ? 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300' : 'border-red-200 bg-red-50 text-red-800 dark:border-red-800 dark:bg-red-950/50 dark:text-red-300'}`}
                    >
                        <strong>
                            {Number(data.difference) === 0
                                ? 'Statement reconciles to the payable register.'
                                : 'Statement does not reconcile to the payable register.'}
                        </strong>{' '}
                        Difference: {currency(data.difference)}
                    </div>
                    <p className="mt-4 text-xs text-slate-500 dark:text-slate-400">
                        Period: {from} to {to}. Amounts are derived from posted
                        AP control-account movements, including payments,
                        advances, credits, and reversals.
                    </p>
                </div>
            </div>
        </>
    );
}

SupplierStatement.layout = (page: React.ReactNode) => (
    <AdminLayout title="Supplier Statement">{page}</AdminLayout>
);
