import { Head, Link } from '@inertiajs/react';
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

interface ProcurementMetrics {
    as_of: string;
    accounts_payable: string;
    overdue_accounts_payable: string;
    supplier_advances: string;
    unremitted_wht: string;
    open_commitments: string;
    match_exceptions: number;
    reconciliation_balanced: boolean;
}

interface Props {
    totalAssets: number;
    totalLiabilities: number;
    netIncome: number;
    accountsPayable: number | string;
    pettyCashBalance: number;
    recentActivity: Journal[];
    procurement: ProcurementMetrics;
}

export default function Dashboard({
    totalAssets,
    totalLiabilities,
    netIncome,
    accountsPayable,
    pettyCashBalance,
    recentActivity,
    procurement,
}: Props) {
    const formatCurrency = (amount: number | string) => {
        return new Intl.NumberFormat('en-NG', {
            style: 'currency',
            currency: 'NGN',
        }).format(Number(amount));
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
                <div className="mb-4 flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h2 className="text-lg font-semibold tracking-tight">
                            Procurement Control
                        </h2>
                        <p className="text-sm text-slate-600 dark:text-slate-300">
                            Posted balances and open commitments as of{' '}
                            {procurement.as_of}.
                        </p>
                    </div>
                    <Link
                        href="/admin/reports/procurement"
                        className="text-sm font-semibold text-indigo-700 underline underline-offset-4 hover:text-indigo-800 dark:text-indigo-300 dark:hover:text-indigo-200"
                    >
                        View procurement reports
                    </Link>
                </div>

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-semibold">
                                Overdue Accounts Payable
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold text-amber-700 tabular-nums dark:text-amber-300">
                                {formatCurrency(
                                    procurement.overdue_accounts_payable,
                                )}
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-semibold">
                                Supplier Advances
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold tabular-nums">
                                {formatCurrency(procurement.supplier_advances)}
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-semibold">
                                Unremitted Withholding Tax
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold tabular-nums">
                                {formatCurrency(procurement.unremitted_wht)}
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-semibold">
                                Open Purchase Commitments
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold tabular-nums">
                                {formatCurrency(procurement.open_commitments)}
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-semibold">
                                Match Exceptions
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold text-red-700 tabular-nums dark:text-red-300">
                                {procurement.match_exceptions}
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-semibold">
                                Supplier Reconciliation
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <span
                                className={`inline-flex rounded-full border px-3 py-1 text-sm font-semibold ${
                                    procurement.reconciliation_balanced
                                        ? 'border-emerald-300 bg-emerald-50 text-emerald-800 dark:border-emerald-700 dark:bg-emerald-950 dark:text-emerald-300'
                                        : 'border-red-300 bg-red-50 text-red-800 dark:border-red-700 dark:bg-red-950 dark:text-red-300'
                                }`}
                            >
                                {procurement.reconciliation_balanced
                                    ? 'Balanced'
                                    : 'Review differences'}
                            </span>
                        </CardContent>
                    </Card>
                </div>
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
