import { Head, Link, router } from '@inertiajs/react';
import { Coins, Plus, Receipt } from 'lucide-react';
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
import { Textarea } from '@/components/ui/textarea';
import AdminLayout from '@/layouts/AdminLayout';

interface DividendRow {
    id: string;
    reference: string;
    financial_year: string;
    basis_date: string;
    total_amount: string;
    total_shares: number;
    status: 'declared' | 'completed';
    pending_count: number;
    paid_count: number;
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
    dividends: Paginated<DividendRow>;
    filters: { status?: string };
    summary: {
        declared_total: number;
        pending_amount: number;
        pending_count: number;
        paid_amount: number;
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

export default function DividendsIndex({
    dividends,
    filters,
    summary,
    can,
}: Props) {
    const [dialogOpen, setDialogOpen] = useState(false);
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [form, setForm] = useState({
        financial_year: String(new Date().getFullYear()),
        basis_date: new Date().toISOString().slice(0, 10),
        amount: '',
        notes: '',
    });

    const openCreate = () => {
        setErrors({});
        setForm({
            financial_year: String(new Date().getFullYear()),
            basis_date: new Date().toISOString().slice(0, 10),
            amount: '',
            notes: '',
        });
        setDialogOpen(true);
    };

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        setProcessing(true);
        setErrors({});

        router.post('/admin/equity/dividends', form, {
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
            <Head title="Dividends" />

            <div className="space-y-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 className="text-xl font-bold tracking-tight">
                            Dividends
                        </h2>
                        <p className="text-sm text-gray-500">
                            Declare a dividend and split it across members in
                            proportion to their shares.
                        </p>
                    </div>
                    {can.manage && (
                        <Button onClick={openCreate}>
                            <Plus className="mr-2 h-4 w-4" /> Declare dividend
                        </Button>
                    )}
                </div>

                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between pb-2">
                            <CardTitle className="text-sm font-medium text-gray-500">
                                Total declared
                            </CardTitle>
                            <Coins className="h-4 w-4 text-blue-600" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {currency.format(summary.declared_total)}
                            </div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between pb-2">
                            <CardTitle className="text-sm font-medium text-gray-500">
                                Pending payout
                            </CardTitle>
                            <Receipt className="h-4 w-4 text-amber-600" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {currency.format(summary.pending_amount)}
                            </div>
                            <p className="text-xs text-gray-500">
                                {summary.pending_count} unpaid allocation
                                {summary.pending_count === 1 ? '' : 's'}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between pb-2">
                            <CardTitle className="text-sm font-medium text-gray-500">
                                Paid out
                            </CardTitle>
                            <Receipt className="h-4 w-4 text-emerald-600" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {currency.format(summary.paid_amount)}
                            </div>
                        </CardContent>
                    </Card>
                </div>

                <div className="rounded-xl border border-gray-200 bg-white p-4">
                    <div className="flex flex-wrap items-end gap-3">
                        <div>
                            <Label>Status</Label>
                            <Select
                                value={filters.status ?? 'all'}
                                onValueChange={(value) =>
                                    router.get(
                                        '/admin/equity/dividends',
                                        {
                                            status:
                                                value === 'all'
                                                    ? undefined
                                                    : value,
                                            page: 1,
                                        },
                                        {
                                            preserveState: true,
                                            preserveScroll: true,
                                        },
                                    )
                                }
                            >
                                <SelectTrigger className="w-44">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        All statuses
                                    </SelectItem>
                                    <SelectItem value="declared">
                                        Declared
                                    </SelectItem>
                                    <SelectItem value="completed">
                                        Completed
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
                                <th className="px-4 py-3">Year</th>
                                <th className="px-4 py-3">Basis date</th>
                                <th className="px-4 py-3 text-right">
                                    Total amount
                                </th>
                                <th className="px-4 py-3 text-right">Shares</th>
                                <th className="px-4 py-3">Allocations</th>
                                <th className="px-4 py-3">Status</th>
                                <th className="px-4 py-3 text-right">
                                    Actions
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {dividends.data.length === 0 ? (
                                <tr>
                                    <td
                                        colSpan={7}
                                        className="px-4 py-10 text-center text-gray-500"
                                    >
                                        <Coins className="mx-auto mb-2 h-8 w-8 text-gray-300" />
                                        No dividends declared yet.
                                    </td>
                                </tr>
                            ) : (
                                dividends.data.map((dividend) => (
                                    <tr
                                        key={dividend.id}
                                        className="border-b last:border-0"
                                    >
                                        <td className="px-4 py-3 font-medium">
                                            {dividend.financial_year}
                                        </td>
                                        <td className="px-4 py-3 text-gray-600">
                                            {formatDate(dividend.basis_date)}
                                        </td>
                                        <td className="px-4 py-3 text-right font-medium">
                                            {currency.format(
                                                Number(dividend.total_amount),
                                            )}
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            {dividend.total_shares.toLocaleString()}
                                        </td>
                                        <td className="px-4 py-3 text-xs text-gray-600">
                                            {dividend.paid_count} paid ·{' '}
                                            {dividend.pending_count} pending
                                        </td>
                                        <td className="px-4 py-3">
                                            <span
                                                className={`rounded px-2 py-1 text-xs font-medium uppercase ${
                                                    dividend.status ===
                                                    'completed'
                                                        ? 'bg-emerald-100 text-emerald-800'
                                                        : 'bg-amber-100 text-amber-800'
                                                }`}
                                            >
                                                {dividend.status}
                                            </span>
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            <Link
                                                href={`/admin/equity/dividends/${dividend.id}`}
                                                className="text-sm font-medium text-emerald-700 hover:underline"
                                            >
                                                View
                                            </Link>
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>

                <div className="flex flex-wrap items-center justify-between gap-2">
                    <p className="text-sm text-gray-500">
                        Showing {dividends.from ?? 0}–{dividends.to ?? 0} of{' '}
                        {dividends.total}
                    </p>
                    <div className="flex flex-wrap gap-1">
                        {dividends.links.map((link, index) => (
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
                        <DialogTitle>Declare dividend</DialogTitle>
                        <DialogDescription>
                            The amount is split across members holding shares on
                            the basis date, in proportion to their holdings.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submit} className="space-y-4">
                        {errors.error && (
                            <p className="rounded bg-red-50 p-3 text-sm text-red-700">
                                {errors.error}
                            </p>
                        )}
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="space-y-2">
                                <Label htmlFor="dividend-year">
                                    Financial year
                                </Label>
                                <Input
                                    id="dividend-year"
                                    inputMode="numeric"
                                    value={form.financial_year}
                                    onChange={(event) =>
                                        setForm({
                                            ...form,
                                            financial_year: event.target.value,
                                        })
                                    }
                                />
                                <InputError message={errors.financial_year} />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="dividend-basis">
                                    Basis date
                                </Label>
                                <Input
                                    id="dividend-basis"
                                    type="date"
                                    value={form.basis_date}
                                    onChange={(event) =>
                                        setForm({
                                            ...form,
                                            basis_date: event.target.value,
                                        })
                                    }
                                />
                                <InputError message={errors.basis_date} />
                            </div>
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="dividend-amount">
                                Total amount (₦)
                            </Label>
                            <Input
                                id="dividend-amount"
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
                            <Label htmlFor="dividend-notes">
                                Notes (optional)
                            </Label>
                            <Textarea
                                id="dividend-notes"
                                rows={2}
                                value={form.notes}
                                onChange={(event) =>
                                    setForm({
                                        ...form,
                                        notes: event.target.value,
                                    })
                                }
                            />
                            <InputError message={errors.notes} />
                        </div>

                        <DialogFooter className="gap-2">
                            <DialogClose asChild>
                                <Button type="button" variant="outline">
                                    Cancel
                                </Button>
                            </DialogClose>
                            <Button type="submit" disabled={processing}>
                                Declare dividend
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}

DividendsIndex.layout = (page: any) => (
    <AdminLayout title="Dividends">{page}</AdminLayout>
);