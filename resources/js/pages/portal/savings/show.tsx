import { Head } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { PiggyBank, ArrowDownToLine, ArrowUpFromLine } from 'lucide-react';
import React, { useMemo } from 'react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { DataTable } from '@/components/ui/data-table';

export default function PortalSavingsShow({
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
                        className={`font-medium ${row.original.type === 'deposit' ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-600 dark:text-red-400'}`}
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
            <Head title={`Savings Details - ${account.savings_plan?.name}`} />

            <div className="flex h-full flex-1 flex-col gap-6 overflow-x-auto p-4 md:p-8">
                <div className="mb-2">
                    <h1 className="text-2xl font-bold tracking-tight text-foreground md:text-3xl">
                        {account.savings_plan?.name} Details
                    </h1>
                    <p className="mt-1 text-muted-foreground">
                        Review your account snapshots and contribution history
                    </p>
                </div>

                <div className="mb-2 grid gap-4 md:grid-cols-3">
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

                <div className="rounded-xl border border-border bg-card p-6 shadow-sm">
                    <h3 className="mb-4 text-lg font-medium">
                        Contribution History
                    </h3>
                    <DataTable
                        columns={columns}
                        data={contributions.data}
                        searchKey="reference"
                    />
                </div>
            </div>
        </>
    );
}

PortalSavingsShow.layout = {
    breadcrumbs: [
        {
            title: 'My Savings',
            href: '/portal/savings',
        },
        {
            title: 'Account Details',
            href: '#',
        },
    ],
};
