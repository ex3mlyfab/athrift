import { Head, Link } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { Plus } from 'lucide-react';
import React, { useMemo } from 'react';
import { AccountingPeriodFilter } from '@/components/accounting-period-filter';
import { Button } from '@/components/ui/button';
import { DataTable } from '@/components/ui/data-table';
import AdminLayout from '@/layouts/AdminLayout';

interface Bill {
    id: string;
    reference: string;
    supplier: {
        name: string;
    };
    issue_date: string;
    due_date: string;
    amount: string;
    status: string;
}

interface Props {
    bills: Bill[];
}

export default function BillsIndex({ bills }: Props) {
    const formatCurrency = (amount: number | string) => {
        return new Intl.NumberFormat('en-NG', {
            style: 'currency',
            currency: 'NGN',
        }).format(Number(amount));
    };

    const columns = useMemo<ColumnDef<Bill>[]>(
        () => [
            {
                accessorKey: 'issue_date',
                header: 'Issue Date',
                cell: ({ row }) =>
                    new Date(row.original.issue_date).toLocaleDateString(),
            },
            {
                accessorKey: 'reference',
                header: 'Reference',
            },
            {
                id: 'supplier',
                accessorFn: (row) => row.supplier?.name,
                header: 'Supplier',
            },
            {
                accessorKey: 'due_date',
                header: 'Due Date',
                cell: ({ row }) =>
                    new Date(row.original.due_date).toLocaleDateString(),
            },
            {
                accessorKey: 'amount',
                header: 'Amount',
                cell: ({ row }) => formatCurrency(row.original.amount),
            },
            {
                accessorKey: 'status',
                header: 'Status',
                cell: ({ row }) => {
                    const status = row.original.status;
                    let colorClass = 'bg-gray-100 text-gray-800';

                    if (status === 'pending') {
                        colorClass = 'bg-orange-100 text-orange-800';
                    }

                    if (status === 'paid') {
                        colorClass = 'bg-emerald-100 text-emerald-800';
                    }

                    if (status === 'overdue') {
                        colorClass = 'bg-red-100 text-red-800';
                    }

                    return (
                        <span
                            className={`rounded-full px-2 py-1 text-xs ${colorClass}`}
                        >
                            {status.toUpperCase()}
                        </span>
                    );
                },
            },
            {
                id: 'actions',
                cell: ({ row }) => (
                    <Link
                        href={`/admin/accounting/bills/${row.original.id}`}
                        className="text-sm font-medium text-primary hover:underline"
                    >
                        View
                    </Link>
                ),
            },
        ],
        [],
    );

    return (
        <>
            <Head title="Bills" />

            <div className="mb-6 flex items-center justify-between">
                <AccountingPeriodFilter
                    currentPeriod={
                        new URLSearchParams(window.location.search).get(
                            'period',
                        ) || 'all'
                    }
                />

                <Link href="/admin/accounting/bills/create">
                    <Button>
                        <Plus className="mr-2 h-4 w-4" /> Enter Bill
                    </Button>
                </Link>
            </div>

            <div className="rounded-xl border border-gray-100 bg-white p-6 shadow-sm">
                <DataTable columns={columns} data={bills} />
            </div>
        </>
    );
}

BillsIndex.layout = (page: any) => (
    <AdminLayout title="Supplier Bills">{page}</AdminLayout>
);
