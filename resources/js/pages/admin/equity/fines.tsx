import { Head, router } from '@inertiajs/react';
import { Banknote, Landmark, Plus, Receipt } from 'lucide-react';
import React, { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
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

interface MemberOption {
    id: string;
    name: string;
    email: string;
    savings_balance: number;
}

interface FineRow {
    id: string;
    reference: string;
    amount: string;
    reason: string;
    collected_via: 'cash' | 'savings';
    status: string;
    created_at: string;
    user: { first_name: string; last_name: string; email: string };
    charged_by: { first_name: string; last_name: string } | null;
}

interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
    links: { url: string | null; label: string; active: boolean }[];
}

interface Props {
    fines: Paginated<FineRow>;
    members: MemberOption[];
    filters: { search?: string; channel?: string };
    summary: {
        total: number;
        this_month: number;
        cash: number;
        savings: number;
    };
    can: { manage: boolean };
}

const currency = new Intl.NumberFormat('en-NG', {
    style: 'currency',
    currency: 'NGN',
    minimumFractionDigits: 2,
});

function formatDate(value: string): string {
    return new Date(value).toLocaleDateString('en-NG', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
}

export default function FinesIndex({
    fines,
    members,
    filters,
    summary,
    can,
}: Props) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [dialogOpen, setDialogOpen] = useState(false);
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [form, setForm] = useState({
        user_id: '',
        amount: '',
        reason: '',
        channel: 'cash',
    });

    const selectedMember = members.find((member) => member.id === form.user_id);

    const applyFilters = (next: { search?: string; channel?: string }) => {
        router.get(
            '/admin/equity/fines',
            { ...filters, ...next, page: 1 },
            { preserveState: true, preserveScroll: true },
        );
    };

    const openCreate = () => {
        setErrors({});
        setForm({ user_id: '', amount: '', reason: '', channel: 'cash' });
        setDialogOpen(true);
    };

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        setProcessing(true);
        setErrors({});

        router.post('/admin/equity/fines', form, {
            preserveScroll: true,
            onSuccess: () => {
                setDialogOpen(false);
                setProcessing(false);
            },
            onError: (validationErrors: Record<string, string>) => {
                setErrors(validationErrors);
                setProcessing(false);
            },
        });
    };

    return (
        <>
            <Head title="Fines" />

            <div className="space-y-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 className="text-xl font-bold tracking-tight">
                            Member Fines
                        </h2>
                        <p className="text-sm text-gray-500">
                            Fines collected immediately from cash or the
                            member's savings.
                        </p>
                    </div>
                    {can.manage && (
                        <Button onClick={openCreate}>
                            <Plus className="mr-2 h-4 w-4" /> Record fine
                        </Button>
                    )}
                </div>

                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between pb-2">
                            <CardTitle className="text-sm font-medium text-gray-500">
                                Total fines
                            </CardTitle>
                            <Receipt className="h-4 w-4 text-rose-600" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {currency.format(summary.total)}
                            </div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between pb-2">
                            <CardTitle className="text-sm font-medium text-gray-500">
                                This month
                            </CardTitle>
                            <Receipt className="h-4 w-4 text-amber-600" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {currency.format(summary.this_month)}
                            </div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between pb-2">
                            <CardTitle className="text-sm font-medium text-gray-500">
                                Collected in cash
                            </CardTitle>
                            <Banknote className="h-4 w-4 text-emerald-600" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {currency.format(summary.cash)}
                            </div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between pb-2">
                            <CardTitle className="text-sm font-medium text-gray-500">
                                From savings
                            </CardTitle>
                            <Landmark className="h-4 w-4 text-blue-600" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {currency.format(summary.savings)}
                            </div>
                        </CardContent>
                    </Card>
                </div>

                <div className="rounded-xl border border-gray-200 bg-white p-4">
                    <div className="flex flex-wrap items-end gap-3">
                        <div className="min-w-56 flex-1">
                            <Label htmlFor="fine-search">Search</Label>
                            <form
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    applyFilters({ search });
                                }}
                            >
                                <Input
                                    id="fine-search"
                                    placeholder="Member name or email"
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                />
                            </form>
                        </div>
                        <div>
                            <Label>Channel</Label>
                            <Select
                                value={filters.channel ?? 'all'}
                                onValueChange={(value) =>
                                    applyFilters({
                                        channel:
                                            value === 'all' ? undefined : value,
                                    })
                                }
                            >
                                <SelectTrigger className="w-40">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        All channels
                                    </SelectItem>
                                    <SelectItem value="cash">Cash</SelectItem>
                                    <SelectItem value="savings">
                                        Savings
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </div>
                </div>

                <div className="overflow-hidden rounded-xl border border-gray-200 bg-white">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b bg-gray-50 text-xs font-semibold text-gray-600 uppercase">
                            <tr>
                                <th className="px-4 py-3">Member</th>
                                <th className="px-4 py-3 text-right">Amount</th>
                                <th className="px-4 py-3">Reason</th>
                                <th className="px-4 py-3">Channel</th>
                                <th className="px-4 py-3">Recorded by</th>
                                <th className="px-4 py-3">Date</th>
                                <th className="px-4 py-3">Reference</th>
                            </tr>
                        </thead>
                        <tbody>
                            {fines.data.length === 0 ? (
                                <tr>
                                    <td
                                        colSpan={7}
                                        className="px-4 py-10 text-center text-gray-500"
                                    >
                                        <Receipt className="mx-auto mb-2 h-8 w-8 text-gray-300" />
                                        No fines recorded yet.
                                    </td>
                                </tr>
                            ) : (
                                fines.data.map((fine) => (
                                    <tr
                                        key={fine.id}
                                        className="border-b last:border-0"
                                    >
                                        <td className="px-4 py-3">
                                            <div className="font-medium text-gray-900">
                                                {fine.user.first_name}{' '}
                                                {fine.user.last_name}
                                            </div>
                                            <div className="text-xs text-gray-500">
                                                {fine.user.email}
                                            </div>
                                        </td>
                                        <td className="px-4 py-3 text-right font-medium">
                                            {currency.format(
                                                Number(fine.amount),
                                            )}
                                        </td>
                                        <td className="px-4 py-3 text-gray-600">
                                            {fine.reason}
                                        </td>
                                        <td className="px-4 py-3">
                                            <span
                                                className={`rounded px-2 py-1 text-xs font-medium uppercase ${
                                                    fine.collected_via === 'cash'
                                                        ? 'bg-emerald-100 text-emerald-800'
                                                        : 'bg-blue-100 text-blue-800'
                                                }`}
                                            >
                                                {fine.collected_via}
                                            </span>
                                        </td>
                                        <td className="px-4 py-3 text-gray-600">
                                            {fine.charged_by
                                                ? `${fine.charged_by.first_name} ${fine.charged_by.last_name}`
                                                : '—'}
                                        </td>
                                        <td className="px-4 py-3 text-gray-600">
                                            {formatDate(fine.created_at)}
                                        </td>
                                        <td className="px-4 py-3 font-mono text-xs text-gray-500">
                                            {fine.reference}
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>

                <div className="flex flex-wrap items-center justify-between gap-2">
                    <p className="text-sm text-gray-500">
                        Showing {fines.from ?? 0}–{fines.to ?? 0} of{' '}
                        {fines.total}
                    </p>
                    <div className="flex flex-wrap gap-1">
                        {fines.links.map((link, index) => (
                            <button
                                key={`${link.label}-${index}`}
                                type="button"
                                disabled={!link.url || link.active}
                                onClick={() => {
                                    if (link.url) {
                                        router.get(link.url);
                                    }
                                }}
                                className={`rounded border px-3 py-1 text-xs ${
                                    link.active
                                        ? 'border-emerald-600 bg-emerald-600 text-white'
                                        : 'border-gray-300 bg-white text-gray-700 disabled:opacity-40'
                                }`}
                                dangerouslySetInnerHTML={{
                                    __html: link.label,
                                }}
                            />
                        ))}
                    </div>
                </div>
            </div>

            <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Record fine</DialogTitle>
                        <DialogDescription>
                            Fines are collected immediately. Savings deductions
                            use the member's active balance.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submit} className="space-y-4">
                        {errors.error && (
                            <p className="rounded bg-red-50 p-3 text-sm text-red-700">
                                {errors.error}
                            </p>
                        )}
                        <div className="space-y-2">
                            <Label htmlFor="fine-member">Member</Label>
                            <Select
                                value={form.user_id}
                                onValueChange={(value) =>
                                    setForm({ ...form, user_id: value })
                                }
                            >
                                <SelectTrigger id="fine-member">
                                    <SelectValue placeholder="Select a member" />
                                </SelectTrigger>
                                <SelectContent>
                                    {members.map((member) => (
                                        <SelectItem
                                            key={member.id}
                                            value={member.id}
                                        >
                                            {member.name} —{' '}
                                            {currency.format(
                                                member.savings_balance,
                                            )}{' '}
                                            savings
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={errors.user_id} />
                        </div>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="space-y-2">
                                <Label htmlFor="fine-amount">Amount (₦)</Label>
                                <Input
                                    id="fine-amount"
                                    type="number"
                                    min="0.01"
                                    step="0.01"
                                    value={form.amount}
                                    onChange={(event) =>
                                        setForm({
                                            ...form,
                                            amount: event.target.value,
                                        })
                                    }
                                />
                                <InputError message={errors.amount} />
                            </div>
                            <div className="space-y-2">
                                <Label>Collected via</Label>
                                <Select
                                    value={form.channel}
                                    onValueChange={(value) =>
                                        setForm({ ...form, channel: value })
                                    }
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="cash">
                                            Cash
                                        </SelectItem>
                                        <SelectItem value="savings">
                                            Savings
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.channel} />
                            </div>
                        </div>

                        {form.channel === 'savings' && selectedMember && (
                            <p className="text-xs text-gray-500">
                                Available savings:{' '}
                                <span className="font-semibold text-gray-900">
                                    {currency.format(
                                        selectedMember.savings_balance,
                                    )}
                                </span>
                            </p>
                        )}

                        <div className="space-y-2">
                            <Label htmlFor="fine-reason">Reason</Label>
                            <Input
                                id="fine-reason"
                                value={form.reason}
                                onChange={(event) =>
                                    setForm({
                                        ...form,
                                        reason: event.target.value,
                                    })
                                }
                                placeholder="e.g. Late savings contribution"
                            />
                            <InputError message={errors.reason} />
                        </div>

                        <DialogFooter className="gap-2">
                            <DialogClose asChild>
                                <Button type="button" variant="outline">
                                    Cancel
                                </Button>
                            </DialogClose>
                            <Button type="submit" disabled={processing}>
                                Record fine
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}

FinesIndex.layout = (page: any) => (
    <AdminLayout title="Fines">{page}</AdminLayout>
);