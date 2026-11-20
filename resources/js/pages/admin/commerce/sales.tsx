import { Head } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { Banknote, CreditCard, ShoppingCart, TrendingUp } from 'lucide-react';
import React, { useMemo } from 'react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { DataTable } from '@/components/ui/data-table';
import AdminLayout from '@/layouts/AdminLayout';

interface Member {
    id: string;
    name: string;
    email: string;
}

interface Sale {
    id: string;
    sale_type: string;
    total_amount: number;
    status: string;
    sale_date: string;
    member: Member;
}

interface Metrics {
    total_sales: number;
    total_revenue: number;
    cash_revenue: number;
    loan_revenue: number;
}

interface Props {
    sales: Sale[];
    metrics: Metrics;
}

export default function Sales({ sales, metrics }: Props) {
    const columns = useMemo<ColumnDef<Sale>[]>(
        () => [
            {
                accessorKey: 'id',
                header: 'Sale ID',
                cell: ({ row }) => (
                    <span className="font-mono text-xs text-gray-500">
                        {String(row.original.id).substring(0, 8)}...
                    </span>
                ),
            },
            {
                accessorKey: 'member.name',
                header: 'Member',
                cell: ({ row }) => (
                    <div>
                        <div className="font-medium">
                            {row.original.member.name}
                        </div>
                        <div className="text-xs text-gray-500">
                            {row.original.member.email}
                        </div>
                    </div>
                ),
            },
            {
                accessorKey: 'sale_type',
                header: 'Type',
                cell: ({ row }) => (
                    <span
                        className={`inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ${
                            row.original.sale_type === 'CASH'
                                ? 'bg-emerald-100 text-emerald-800'
                                : 'bg-blue-100 text-blue-800'
                        }`}
                    >
                        {row.original.sale_type}
                    </span>
                ),
            },
            {
                accessorKey: 'total_amount',
                header: 'Amount',
                cell: ({ row }) => {
                    const amount = parseFloat(
                        String(row.original.total_amount),
                    );

                    return new Intl.NumberFormat('en-NG', {
                        style: 'currency',
                        currency: 'NGN',
                    }).format(amount);
                },
            },
            {
                accessorKey: 'sale_date',
                header: 'Date',
                cell: ({ row }) => {
                    return new Date(row.original.sale_date).toLocaleDateString(
                        'en-GB',
                        {
                            day: '2-digit',
                            month: 'short',
                            year: 'numeric',
                            hour: '2-digit',
                            minute: '2-digit',
                        },
                    );
                },
            },
            {
                accessorKey: 'status',
                header: 'Status',
                cell: ({ row }) => (
                    <span className="text-gray-600 capitalize">
                        {row.original.status}
                    </span>
                ),
            },
        ],
        [],
    );

    return (
        <>
            <Head title="Sale Tracker" />
            <div className="flex h-full flex-col gap-6">
                <header>
                    <h1 className="text-3xl font-bold tracking-tight text-gray-900">
                        Sales Tracker
                    </h1>
                    <p className="mt-2 text-sm text-gray-600">
                        Monitor all cooperative commerce activities, analyze
                        revenue, and filter historical records.
                    </p>
                </header>

                <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                            <CardTitle className="text-sm font-medium">
                                Total Revenue
                            </CardTitle>
                            <TrendingUp className="h-4 w-4 text-emerald-600" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                ₦
                                {metrics.total_revenue.toLocaleString('en-US', {
                                    minimumFractionDigits: 2,
                                })}
                            </div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                            <CardTitle className="text-sm font-medium">
                                Cash Sales
                            </CardTitle>
                            <Banknote className="h-4 w-4 text-emerald-600" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                ₦
                                {metrics.cash_revenue.toLocaleString('en-US', {
                                    minimumFractionDigits: 2,
                                })}
                            </div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                            <CardTitle className="text-sm font-medium">
                                Loan Sales
                            </CardTitle>
                            <CreditCard className="h-4 w-4 text-blue-600" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                ₦
                                {metrics.loan_revenue.toLocaleString('en-US', {
                                    minimumFractionDigits: 2,
                                })}
                            </div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                            <CardTitle className="text-sm font-medium">
                                Total Transactions
                            </CardTitle>
                            <ShoppingCart className="h-4 w-4 text-gray-600" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {metrics.total_sales}
                            </div>
                        </CardContent>
                    </Card>
                </div>

                <div className="flex-1 rounded-lg border border-gray-200 bg-white p-6 shadow-sm">
                    <h2 className="mb-4 text-lg font-semibold">
                        Transaction History
                    </h2>
                    <DataTable columns={columns} data={sales} />
                </div>
            </div>
        </>
    );
}

Sales.layout = (page: any) => (
    <AdminLayout title="Sale History & Tracker">{page}</AdminLayout>
);
