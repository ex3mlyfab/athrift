import { Head } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import {
    Wallet,
    TrendingUp,
    TrendingDown,
    DollarSign,
    Receipt,
} from 'lucide-react';
import React from 'react';
import { useMemo } from 'react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { DataTable } from '@/components/ui/data-table';
import AdminLayout from '@/layouts/AdminLayout';

interface Journal {
    id: string;
    reference: string;
    description: string;
    transaction_date: string;
    status: string;
}

interface Props {
    totalAssets: number;
    totalLiabilities: number;
    netIncome: number;
    accountsPayable: number;
    pettyCashBalance: number;
    recentActivity: Journal[];
}

export default function Dashboard({
    totalAssets,
    totalLiabilities,
    netIncome,
    accountsPayable,
    pettyCashBalance,
    recentActivity,
}: Props) {
    const formatCurrency = (amount: number) => {
        return new Intl.NumberFormat('en-NG', {
            style: 'currency',
            currency: 'NGN',
        }).format(amount);
    };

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
            <Head title="Accounting Overview" />

            <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5">
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                        <CardTitle className="text-sm font-medium">
                            Total Assets
                        </CardTitle>
                        <Wallet className="h-4 w-4 text-emerald-600" />
                    </CardHeader>
                    <CardContent>
                        <div className="text-2xl font-bold">
                            {formatCurrency(totalAssets)}
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                        <CardTitle className="text-sm font-medium">
                            Total Liabilities
                        </CardTitle>
                        <TrendingDown className="h-4 w-4 text-red-600" />
                    </CardHeader>
                    <CardContent>
                        <div className="text-2xl font-bold">
                            {formatCurrency(totalLiabilities)}
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                        <CardTitle className="text-sm font-medium">
                            Net Income
                        </CardTitle>
                        <TrendingUp className="h-4 w-4 text-blue-600" />
                    </CardHeader>
                    <CardContent>
                        <div className="text-2xl font-bold">
                            {formatCurrency(netIncome)}
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                        <CardTitle className="text-sm font-medium">
                            Accounts Payable
                        </CardTitle>
                        <Receipt className="h-4 w-4 text-orange-600" />
                    </CardHeader>
                    <CardContent>
                        <div className="text-2xl font-bold">
                            {formatCurrency(accountsPayable)}
                        </div>
                        <p className="text-xs text-muted-foreground">
                            Unpaid Bills
                        </p>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                        <CardTitle className="text-sm font-medium">
                            Petty Cash
                        </CardTitle>
                        <DollarSign className="h-4 w-4 text-emerald-500" />
                    </CardHeader>
                    <CardContent>
                        <div className="text-2xl font-bold">
                            {formatCurrency(pettyCashBalance)}
                        </div>
                        <p className="text-xs text-muted-foreground">
                            A/C 1100
                        </p>
                    </CardContent>
                </Card>
            </div>

            <div className="mt-8">
                <Card>
                    <CardHeader>
                        <CardTitle>Recent Journal Entries</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <DataTable columns={columns} data={recentActivity} />
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

Dashboard.layout = (page: any) => (
    <AdminLayout title="Accounting Overview">{page}</AdminLayout>
);
