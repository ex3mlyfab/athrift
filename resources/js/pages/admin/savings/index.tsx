import { Head, useForm } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { Plus, PiggyBank, Activity, CheckCircle2 } from 'lucide-react';
import React, { useMemo } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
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

interface SavingsPlan {
    id: string;
    name: string;
    type: string;
    interest_rate: string;
    minimum_balance: string;
    is_default: boolean;
}

interface Props {
    plans: SavingsPlan[];
    totalSavings: number;
    activeAccounts: number;
}

export default function AdminSavingsIndex({
    plans,
    totalSavings,
    activeAccounts,
}: Props) {
    const { data, setData, post, processing, errors, reset } = useForm({
        name: '',
        type: 'regular',
        interest_rate: '0',
        minimum_balance: '0',
        is_default: false,
    });

    const formatCurrency = (amount: number | string) => {
        return new Intl.NumberFormat('en-NG', {
            style: 'currency',
            currency: 'NGN',
        }).format(Number(amount));
    };

    const columns = useMemo<ColumnDef<SavingsPlan>[]>(
        () => [
            {
                accessorKey: 'name',
                header: 'Plan Name',
            },
            {
                accessorKey: 'type',
                header: 'Type',
                cell: ({ row }) => (
                    <span className="capitalize">{row.original.type}</span>
                ),
            },
            {
                accessorKey: 'interest_rate',
                header: 'Interest Rate (%)',
            },
            {
                accessorKey: 'minimum_balance',
                header: 'Minimum Balance',
                cell: ({ row }) => formatCurrency(row.original.minimum_balance),
            },
            {
                accessorKey: 'is_default',
                header: 'Default',
                cell: ({ row }) =>
                    row.original.is_default ? (
                        <CheckCircle2 className="h-5 w-5 text-emerald-600" />
                    ) : null,
            },
        ],
        [],
    );

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post('/admin/savings/plans', {
            onSuccess: () => reset(),
        });
    };

    return (
        <>
            <Head title="Savings Administration" />

            <div className="mb-8 grid gap-4 md:grid-cols-2">
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                        <CardTitle className="text-sm font-medium">
                            Total Member Savings
                        </CardTitle>
                        <PiggyBank className="h-4 w-4 text-emerald-600" />
                    </CardHeader>
                    <CardContent>
                        <div className="text-2xl font-bold">
                            {formatCurrency(totalSavings)}
                        </div>
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                        <CardTitle className="text-sm font-medium">
                            Active Savings Accounts
                        </CardTitle>
                        <Activity className="h-4 w-4 text-blue-600" />
                    </CardHeader>
                    <CardContent>
                        <div className="text-2xl font-bold">
                            {activeAccounts}
                        </div>
                    </CardContent>
                </Card>
            </div>

            <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                <div className="rounded-xl border border-gray-100 bg-white p-6 shadow-sm lg:col-span-2">
                    <h3 className="mb-4 text-lg font-medium">Savings Plans</h3>
                    <DataTable columns={columns} data={plans} />
                </div>

                <div className="h-fit rounded-xl border border-gray-100 bg-white p-6 shadow-sm">
                    <h3 className="mb-4 text-lg font-medium">
                        Create Savings Plan
                    </h3>
                    <form onSubmit={submit} className="space-y-4">
                        <div className="space-y-2">
                            <Label htmlFor="name">Plan Name</Label>
                            <Input
                                id="name"
                                value={data.name}
                                onChange={(e) =>
                                    setData('name', e.target.value)
                                }
                            />
                            <InputError message={errors.name} />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="type">Plan Type</Label>
                            <Select
                                value={data.type}
                                onValueChange={(v) => setData('type', v)}
                            >
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="regular">
                                        Regular Savings
                                    </SelectItem>
                                    <SelectItem value="target">
                                        Target Savings
                                    </SelectItem>
                                    <SelectItem value="fixed">
                                        Fixed Deposit
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError message={errors.type} />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="interest_rate">
                                Interest Rate (%)
                            </Label>
                            <Input
                                id="interest_rate"
                                type="number"
                                step="0.01"
                                value={data.interest_rate}
                                onChange={(e) =>
                                    setData('interest_rate', e.target.value)
                                }
                            />
                            <InputError message={errors.interest_rate} />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="minimum_balance">
                                Minimum Balance
                            </Label>
                            <Input
                                id="minimum_balance"
                                type="number"
                                step="0.01"
                                value={data.minimum_balance}
                                onChange={(e) =>
                                    setData('minimum_balance', e.target.value)
                                }
                            />
                            <InputError message={errors.minimum_balance} />
                        </div>

                        <div className="flex items-center space-x-2">
                            <Checkbox
                                id="is_default"
                                checked={data.is_default}
                                onCheckedChange={(checked) =>
                                    setData('is_default', checked as boolean)
                                }
                            />
                            <Label
                                htmlFor="is_default"
                                className="text-sm font-normal"
                            >
                                Set as Default Plan
                            </Label>
                        </div>
                        <InputError message={errors.is_default} />

                        <Button
                            type="submit"
                            className="w-full"
                            disabled={processing}
                        >
                            <Plus className="mr-2 h-4 w-4" /> Create Plan
                        </Button>
                    </form>
                </div>
            </div>
        </>
    );
}

AdminSavingsIndex.layout = (page: any) => (
    <AdminLayout title="Savings Core">{page}</AdminLayout>
);
