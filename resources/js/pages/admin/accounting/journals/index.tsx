import { Head, Link } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { Plus } from 'lucide-react';
import React, { useMemo } from 'react';
import { AccountingPeriodFilter } from '@/components/accounting-period-filter';
import { Button } from '@/components/ui/button';
import { DataTable } from '@/components/ui/data-table';
import AdminLayout from '@/layouts/AdminLayout';

interface Journal {
    id: string;
    reference: string;
    description: string;
    transaction_date: string;
    status: string;
    creator: {
        name: string;
    };
}

interface Props {
    journals: Journal[];
}

export default function JournalsIndex({ journals }: Props) {
    const columns = useMemo<ColumnDef<Journal>[]>(
        () => [
            {
                accessorKey: 'transaction_date',
                header: 'Date',
                cell: ({ row }) =>
                    new Date(
                        row.original.transaction_date,
                    ).toLocaleDateString(),
            },
            {
                accessorKey: 'reference',
                header: 'Reference',
            },
            {
                accessorKey: 'description',
                header: 'Description',
            },
            {
                accessorKey: 'creator.name',
                header: 'Created By',
            },
            {
                accessorKey: 'status',
                header: 'Status',
                cell: ({ row }) => (
                    <span
                        className={`rounded-full px-2 py-1 text-xs ${row.original.status === 'posted' ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-100 text-gray-800'}`}
                    >
                        {row.original.status.toUpperCase()}
                    </span>
                ),
            },
        ],
        [],
    );

    return (
        <>
            <Head title="General Journals" />

            <div className="mb-6 flex items-center justify-between">
                <AccountingPeriodFilter
                    currentPeriod={
                        new URLSearchParams(window.location.search).get(
                            'period',
                        ) || 'all'
                    }
                />

                <Link href="/admin/accounting/journals/create">
                    <Button>
                        <Plus className="mr-2 h-4 w-4" /> Create Journal
                    </Button>
                </Link>
            </div>

            <div className="rounded-xl border border-gray-100 bg-white p-6 shadow-sm">
                <DataTable columns={columns} data={journals} />
            </div>
        </>
    );
}

JournalsIndex.layout = (page: any) => (
    <AdminLayout title="General Journals">{page}</AdminLayout>
);
