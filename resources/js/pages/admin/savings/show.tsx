import { Head } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { PiggyBank, ArrowDownToLine, ArrowUpFromLine } from 'lucide-react';
import React, { useMemo } from 'react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { DataTable } from '@/components/ui/data-table';
import AdminLayout from '@/layouts/AdminLayout';

export default function AdminSavingsShow({
    account,
    contributions,
    snapshots,
}: any) {
    const formatCurrency = (amount: number | string) => {
        return new Intl.NumberFormat('en-NG', {
            style: 'currency',
            currency: 'NGN',
        }).format(Number(amount));
    };

    const columns = useMemo<ColumnDef<any>[]>(
        () => [
            {
                accessorKey: 'created_at',
                header: 'Date',
                cell: ({ row }) =>
                    new Date(row.original.created_at).toLocaleDateString(),
            },
            {
                accessorKey: 'reference',
                header: 'Reference',
            },
            {
                accessorKey: 'type',
                header: 'Type',
                cell: ({ row }) => (
                    <span className="capitalize">{row.original.type}</span>
                ),
            },
            {
                accessorKey: 'amount',
                header: 'Amount',
                cell: ({ row }) => (
                    <span
                        className={`font-medium ${row.original.type === 'deposit' ? 'text-emerald-600' : 'text-red-600'}`}
                    >
                        {row.original.type === 'deposit' ? '+' : '-'}
                        {formatCurrency(Math.abs(row.original.amount))}
                    </span>
                ),
            },
            {
                accessorKey: 'status',
                header: 'Status',
                cell: ({ row }) => (
                    <span className="capitalize">{row.original.status}</span>
                ),
            },
        ],
        [],
    );

    return (
        <>
            <Head
                title={`Savings Details - ${account.user?.name || 'Member'}`}
            />

            <div className="mb-6">
                <h1 className="text-2xl font-bold text-gray-900">
                    {account.savings_plan?.name}
                </h1>
                <p className="text-sm text-gray-500">
                    Member: {account.user?.name}
                </p>
            </div>

            <div className="mb-8 grid gap-4 md:grid-cols-3">
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                        <CardTitle className="text-sm font-medium">
                            Current Balance
                        </CardTitle>
                        <PiggyBank className="h-4 w-4 text-emerald-600" />
                    </CardHeader>
                    <CardContent>
                        <div className="text-2xl font-bold">
                            {formatCurrency(snapshots.current_balance)}
                        </div>
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                        <CardTitle className="text-sm font-medium">
                            Total Deposited
                        </CardTitle>
                        <ArrowDownToLine className="h-4 w-4 text-blue-600" />
                    </CardHeader>
                    <CardContent>
                        <div className="text-2xl font-bold">
                            {formatCurrency(snapshots.total_deposited)}
                        </div>
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                        <CardTitle className="text-sm font-medium">
                            Total Withdrawn
                        </CardTitle>
                        <ArrowUpFromLine className="h-4 w-4 text-red-600" />
                    </CardHeader>
                    <CardContent>
                        <div className="text-2xl font-bold">
                            {formatCurrency(snapshots.total_withdrawn)}
                        </div>
                    </CardContent>
                </Card>
            </div>

            <div className="rounded-xl border border-gray-100 bg-white p-6 shadow-sm">
                <h3 className="mb-4 text-lg font-medium">
                    Contribution History
                </h3>
                <DataTable
                    columns={columns}
                    data={contributions.data}
                    searchKey="reference"
                />
            </div>
        </>
    );
}

AdminSavingsShow.layout = (page: any) => (
    <AdminLayout title="Savings Account Details">{page}</AdminLayout>
);
