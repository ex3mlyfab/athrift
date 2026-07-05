import React, { useMemo } from 'react';
import { Head, router } from '@inertiajs/react';
import AdminLayout from '@/layouts/AdminLayout';
import { DataTable } from '@/components/ui/data-table';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { DollarSign, ArrowDownRight, ArrowUpRight } from 'lucide-react';
import { Input } from '@/components/ui/input';
import { Button } from '@/components/ui/button';
import { ColumnDef } from '@tanstack/react-table';
import { AccountingPeriodFilter } from '@/components/accounting-period-filter';

interface LedgerLine {
    id: string;
    recorded_at: string;
    journalEntry: {
        reference: string;
        description: string;
    };
    type: string;
    amount: string;
    balance_after: string;
}

interface Props {
    lines: LedgerLine[];
    currentBalance: number;
    inflow: number;
    outflow: number;
}

export default function PettyCashIndex({ lines, currentBalance, inflow, outflow }: Props) {
    const formatCurrency = (amount: number | string) => {
        return new Intl.NumberFormat('en-NG', { style: 'currency', currency: 'NGN' }).format(Number(amount));
    };

    const columns = useMemo<ColumnDef<LedgerLine>[]>(() => [
        {
            accessorKey: 'recorded_at',
            header: 'Date',
            cell: ({ row }) => new Date(row.original.recorded_at).toLocaleDateString(),
        },
        {
            id: 'reference',
            accessorFn: (row) => row.journalEntry?.reference,
            header: 'Reference',
        },
        {
            id: 'description',
            accessorFn: (row) => row.journalEntry?.description,
            header: 'Description',
        },
        {
            accessorKey: 'type',
            header: 'Type',
            cell: ({ row }) => (
                <span className={`px-2 py-1 text-xs rounded-full ${row.original.type === 'debit' ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800'}`}>
                    {row.original.type.toUpperCase()}
                </span>
            ),
        },
        {
            accessorKey: 'amount',
            header: 'Amount',
            cell: ({ row }) => formatCurrency(row.original.amount),
        },
        {
            accessorKey: 'balance_after',
            header: 'Balance',
            cell: ({ row }) => <span className="font-medium">{formatCurrency(row.original.balance_after)}</span>,
        }
    ], []);

    const filterPeriod = (e: React.FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        const formData = new FormData(e.currentTarget);
        router.get('/admin/accounting/petty-cash', Object.fromEntries(formData));
    };

    return (
        <>
            <Head title="Petty Cash Ledger" />

            <div className="grid gap-4 md:grid-cols-3 mb-8">
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                        <CardTitle className="text-sm font-medium">Current Balance</CardTitle>
                        <DollarSign className="h-4 w-4 text-emerald-600" />
                    </CardHeader>
                    <CardContent>
                        <div className="text-2xl font-bold">{formatCurrency(currentBalance)}</div>
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                        <CardTitle className="text-sm font-medium">Total Inflow (Period)</CardTitle>
                        <ArrowDownRight className="h-4 w-4 text-emerald-600" />
                    </CardHeader>
                    <CardContent>
                        <div className="text-2xl font-bold">{formatCurrency(inflow)}</div>
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                        <CardTitle className="text-sm font-medium">Total Outflow (Period)</CardTitle>
                        <ArrowUpRight className="h-4 w-4 text-red-600" />
                    </CardHeader>
                    <CardContent>
                        <div className="text-2xl font-bold">{formatCurrency(outflow)}</div>
                    </CardContent>
                </Card>
            </div>

            <div className="bg-white p-6 rounded-xl shadow-sm border border-gray-100">
                <div className="flex flex-col md:flex-row justify-between md:items-end gap-4 mb-6">
                    <form onSubmit={filterPeriod} className="flex gap-4 items-end">
                        <div className="space-y-1">
                            <label className="text-sm text-gray-600">Start Date</label>
                            <Input type="date" name="start_date" />
                        </div>
                        <div className="space-y-1">
                            <label className="text-sm text-gray-600">End Date</label>
                            <Input type="date" name="end_date" />
                        </div>
                        <Button type="submit" variant="secondary">Filter</Button>
                    </form>
                    
                    <AccountingPeriodFilter currentPeriod={new URLSearchParams(window.location.search).get('period') || 'all'} />
                </div>

                <DataTable columns={columns} data={lines} />
            </div>
        </>
    );
}


PettyCashIndex.layout = (page: any) => (
    <AdminLayout title="Petty Cash Ledger">
        {page}
    </AdminLayout>
);
