import { Head, Link } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { Plus } from 'lucide-react';
import { useMemo } from 'react';
import type { ReactNode } from 'react';
import { create } from '@/actions/App/Http/Controllers/Admin/Accounting/PaymentVoucherController';
import { AccountingPeriodFilter } from '@/components/accounting-period-filter';
import { Button } from '@/components/ui/button';
import { DataTable } from '@/components/ui/data-table';
import AdminLayout from '@/layouts/AdminLayout';

interface Voucher {
    voucher_number: string;
    expense_purpose: string;
    description: string;
    amount: string;
    currency: string;
    status: string;
    paid_at: string | null;
    created_at: string;
}

interface Props {
    vouchers: Voucher[];
}

const expensePurposeLabels: Record<string, string> = {
    'expense.admin': 'Administrative Expense',
    'expense.bank_charges': 'Bank Charges',
    'expense.interest': 'Interest Expense',
    'expense.software': 'Software Expense',
};

function formatCurrency(amount: string, currency: string): string {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: currency || 'NGN',
    }).format(Number(amount));
}

function formatDate(value: string | null): string {
    if (!value) {
        return '—';
    }

    return new Intl.DateTimeFormat('en-NG', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(new Date(`${value.slice(0, 10)}T00:00:00Z`));
}

function formatExpensePurpose(value: string): string {
    if (expensePurposeLabels[value]) {
        return expensePurposeLabels[value];
    }

    return value
        .replace(/^expense\./, '')
        .replaceAll('_', ' ')
        .replace(/\b\w/g, (letter) => letter.toUpperCase());
}

function formatStatus(value: string): string {
    return value
        .replaceAll('_', ' ')
        .replace(/\b\w/g, (letter) => letter.toUpperCase());
}

function statusClass(status: string): string {
    if (['paid', 'approved'].includes(status)) {
        return 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-400';
    }

    if (status === 'pending_approval') {
        return 'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-800 dark:bg-amber-950/60 dark:text-amber-400';
    }

    if (['failed', 'reversed', 'rejected'].includes(status)) {
        return 'border-red-200 bg-red-50 text-red-700 dark:border-red-800 dark:bg-red-950/60 dark:text-red-400';
    }

    return 'border-slate-300 bg-slate-100 text-slate-700 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200';
}

export default function VouchersIndex({ vouchers }: Props) {
    const columns = useMemo<ColumnDef<Voucher>[]>(
        () => [
            {
                accessorKey: 'voucher_number',
                header: 'Voucher No.',
                cell: ({ row }) => (
                    <span className="font-mono text-sm font-semibold text-indigo-700 dark:text-indigo-300">
                        {row.original.voucher_number}
                    </span>
                ),
            },
            {
                accessorKey: 'expense_purpose',
                header: 'Expense Purpose',
                cell: ({ row }) => (
                    <span
                        className="font-medium text-slate-800 dark:text-slate-200"
                        title={row.original.expense_purpose}
                    >
                        {formatExpensePurpose(row.original.expense_purpose)}
                    </span>
                ),
            },
            {
                accessorKey: 'description',
                header: 'Description',
                cell: ({ row }) => (
                    <span
                        className="block max-w-xs truncate text-slate-600 dark:text-slate-300"
                        title={row.original.description}
                    >
                        {row.original.description}
                    </span>
                ),
            },
            {
                accessorKey: 'amount',
                header: 'Amount',
                cell: ({ row }) => (
                    <div className="text-right font-mono text-sm font-semibold tabular-nums">
                        {formatCurrency(
                            row.original.amount,
                            row.original.currency,
                        )}
                    </div>
                ),
            },
            {
                accessorKey: 'status',
                header: 'Status',
                cell: ({ row }) => (
                    <span
                        className={`inline-flex rounded-full border px-2.5 py-1 text-xs font-semibold ${statusClass(row.original.status)}`}
                    >
                        {formatStatus(row.original.status)}
                    </span>
                ),
            },
            {
                id: 'date',
                header: 'Date',
                cell: ({ row }) => {
                    const date =
                        row.original.paid_at ?? row.original.created_at;

                    return (
                        <time
                            dateTime={date}
                            className="whitespace-nowrap text-slate-600 dark:text-slate-300"
                        >
                            {formatDate(date)}
                        </time>
                    );
                },
            },
        ],
        [],
    );

    return (
        <>
            <Head title="Expense Vouchers — Accounting" />
            <div className="dashboard-body space-y-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div className="flex flex-wrap items-center gap-4">
                        <div>
                            <h1 className="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl dark:text-slate-100">
                                Expense Vouchers
                            </h1>
                            <p className="mt-1 text-sm text-slate-600 dark:text-slate-300">
                                Direct expenses paid from mapped bank or cash
                                accounts.
                            </p>
                        </div>
                        <AccountingPeriodFilter
                            currentPeriod={
                                new URLSearchParams(window.location.search).get(
                                    'period',
                                ) || 'all'
                            }
                        />
                    </div>

                    <Button
                        asChild
                        size="lg"
                        className="h-11 px-5 font-semibold"
                    >
                        <Link href={create.url()}>
                            <Plus className="size-4" /> Create Voucher
                        </Link>
                    </Button>
                </div>

                <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6 dark:border-slate-700 dark:bg-slate-900">
                    <DataTable columns={columns} data={vouchers} />
                </div>
            </div>
        </>
    );
}

VouchersIndex.layout = (page: ReactNode) => (
    <AdminLayout title="Expense Vouchers">{page}</AdminLayout>
);
