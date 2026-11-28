import { Head, router, useForm } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { DollarSign, ArrowDownRight, ArrowUpRight } from 'lucide-react';
import React, { useMemo } from 'react';
import { AccountingPeriodFilter } from '@/components/accounting-period-filter';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { DataTable } from '@/components/ui/data-table';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import AdminLayout from '@/layouts/AdminLayout';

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
    expensePurposes: Record<string, string>;
}

export default function PettyCashIndex({
    lines,
    currentBalance,
    inflow,
    outflow,
    expensePurposes,
}: Props) {
    const fundForm = useForm({ amount: '', reference: '' });
    const expenseForm = useForm({
        amount: '',
        purpose: 'expense.admin',
        reference: '',
    });

    const submitFunding = (e: React.FormEvent) => {
        e.preventDefault();
        fundForm.post('/admin/accounting/petty-cash/fund', {
            preserveScroll: true,
            onSuccess: () => fundForm.reset(),
        });
    };

    const submitExpense = (e: React.FormEvent) => {
        e.preventDefault();
        expenseForm.post('/admin/accounting/petty-cash/expenses', {
            preserveScroll: true,
            onSuccess: () => expenseForm.reset(),
        });
    };

    const formatCurrency = (amount: number | string) => {
        return new Intl.NumberFormat('en-NG', {
            style: 'currency',
            currency: 'NGN',
        }).format(Number(amount));
    };

    const columns = useMemo<ColumnDef<LedgerLine>[]>(
        () => [
            {
                accessorKey: 'recorded_at',
                header: 'Date',
                cell: ({ row }) =>
                    new Date(row.original.recorded_at).toLocaleDateString(),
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
                    <span
                        className={`rounded-full px-2 py-1 text-xs ${row.original.type === 'debit' ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800'}`}
                    >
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
                cell: ({ row }) => (
                    <span className="font-medium">
                        {formatCurrency(row.original.balance_after)}
                    </span>
                ),
            },
        ],
        [],
    );

    const filterPeriod = (e: React.FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        const formData = new FormData(e.currentTarget);
        router.get(
            '/admin/accounting/petty-cash',
            Object.fromEntries(formData),
        );
    };

    return (
        <>
            <Head title="Petty Cash Ledger" />

            <div className="mb-8 grid gap-4 md:grid-cols-3">
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                        <CardTitle className="text-sm font-medium">
                            Current Balance
                        </CardTitle>
                        <DollarSign className="h-4 w-4 text-emerald-600" />
                    </CardHeader>
                    <CardContent>
                        <div className="text-2xl font-bold">
                            {formatCurrency(currentBalance)}
                        </div>
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                        <CardTitle className="text-sm font-medium">
                            Total Inflow (Period)
                        </CardTitle>
                        <ArrowDownRight className="h-4 w-4 text-emerald-600" />
                    </CardHeader>
                    <CardContent>
                        <div className="text-2xl font-bold">
                            {formatCurrency(inflow)}
                        </div>
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                        <CardTitle className="text-sm font-medium">
                            Total Outflow (Period)
                        </CardTitle>
                        <ArrowUpRight className="h-4 w-4 text-red-600" />
                    </CardHeader>
                    <CardContent>
                        <div className="text-2xl font-bold">
                            {formatCurrency(outflow)}
                        </div>
                    </CardContent>
                </Card>
            </div>

            <div className="mb-8 grid gap-4 md:grid-cols-2">
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">
                            Fund Petty Cash
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={submitFunding} className="space-y-4">
                            <div className="space-y-2">
                                <Label htmlFor="fund-amount">
                                    Amount (NGN)
                                </Label>
                                <Input
                                    id="fund-amount"
                                    type="number"
                                    step="0.01"
                                    value={fundForm.data.amount}
                                    onChange={(e) =>
                                        fundForm.setData(
                                            'amount',
                                            e.target.value,
                                        )
                                    }
                                />
                                <InputError message={fundForm.errors.amount} />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="fund-reference">
                                    Reference (Optional)
                                </Label>
                                <Input
                                    id="fund-reference"
                                    value={fundForm.data.reference}
                                    onChange={(e) =>
                                        fundForm.setData(
                                            'reference',
                                            e.target.value,
                                        )
                                    }
                                />
                            </div>
                            <Button
                                type="submit"
                                disabled={fundForm.processing}
                            >
                                Post Funding
                            </Button>
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">
                            Record Expense
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={submitExpense} className="space-y-4">
                            <div className="space-y-2">
                                <Label>Expense Type</Label>
                                <Select
                                    value={expenseForm.data.purpose}
                                    onValueChange={(v) =>
                                        expenseForm.setData('purpose', v)
                                    }
                                >
                                    <SelectTrigger>
                                        <SelectValue placeholder="Select expense type" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {Object.entries(expensePurposes).map(
                                            ([value, label]) => (
                                                <SelectItem
                                                    key={value}
                                                    value={value}
                                                >
                                                    {label}
                                                </SelectItem>
                                            ),
                                        )}
                                    </SelectContent>
                                </Select>
                                <InputError
                                    message={expenseForm.errors.purpose}
                                />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="expense-amount">
                                    Amount (NGN)
                                </Label>
                                <Input
                                    id="expense-amount"
                                    type="number"
                                    step="0.01"
                                    value={expenseForm.data.amount}
                                    onChange={(e) =>
                                        expenseForm.setData(
                                            'amount',
                                            e.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={expenseForm.errors.amount}
                                />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="expense-reference">
                                    Reference (Optional)
                                </Label>
                                <Input
                                    id="expense-reference"
                                    value={expenseForm.data.reference}
                                    onChange={(e) =>
                                        expenseForm.setData(
                                            'reference',
                                            e.target.value,
                                        )
                                    }
                                />
                            </div>
                            <Button
                                type="submit"
                                disabled={expenseForm.processing}
                            >
                                Post Expense
                            </Button>
                        </form>
                    </CardContent>
                </Card>
            </div>

            <div className="rounded-xl border border-gray-100 bg-white p-6 shadow-sm">
                <div className="mb-6 flex flex-col justify-between gap-4 md:flex-row md:items-end">
                    <form
                        onSubmit={filterPeriod}
                        className="flex items-end gap-4"
                    >
                        <div className="space-y-1">
                            <label className="text-sm text-gray-600">
                                Start Date
                            </label>
                            <Input type="date" name="start_date" />
                        </div>
                        <div className="space-y-1">
                            <label className="text-sm text-gray-600">
                                End Date
                            </label>
                            <Input type="date" name="end_date" />
                        </div>
                        <Button type="submit" variant="secondary">
                            Filter
                        </Button>
                    </form>

                    <AccountingPeriodFilter
                        currentPeriod={
                            new URLSearchParams(window.location.search).get(
                                'period',
                            ) || 'all'
                        }
                    />
                </div>

                <DataTable columns={columns} data={lines} />
            </div>
        </>
    );
}

PettyCashIndex.layout = (page: any) => (
    <AdminLayout title="Petty Cash Ledger">{page}</AdminLayout>
);
