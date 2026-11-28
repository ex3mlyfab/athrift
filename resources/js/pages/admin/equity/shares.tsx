import { Head, router } from '@inertiajs/react';
import { Coins, Plus, Users, Wallet } from 'lucide-react';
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
}

interface ShareRow {
    id: string;
    type: 'purchase' | 'refund';
    quantity: number;
    unit_price: string;
    amount: string;
    reference: string;
    created_at: string;
    user: { first_name: string; last_name: string; email: string };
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
    transactions: Paginated<ShareRow>;
    members: MemberOption[];
    filters: { search?: string; type?: string };
    parValue: number;
    summary: {
        total_shares: number;
        holders: number;
        purchased: number;
        refunded: number;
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

export default function SharesIndex({
    transactions,
    members,
    filters,
    parValue,
    summary,
    can,
}: Props) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [dialogOpen, setDialogOpen] = useState(false);
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [form, setForm] = useState({
        user_id: '',
        quantity: '1',
        note: '',
    });

    const applyFilters = (next: { search?: string; type?: string }) => {
        router.get(
            '/admin/equity/shares',
            { ...filters, ...next, page: 1 },
            { preserveState: true, preserveScroll: true },
        );
    };

    const quantity = Math.max(0, Number(form.quantity) || 0);
    const previewAmount = quantity * parValue;

    const openCreate = () => {
        setErrors({});
        setForm({ user_id: '', quantity: '1', note: '' });
        setDialogOpen(true);
    };

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        setProcessing(true);
        setErrors({});

        router.post('/admin/equity/shares', form, {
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
            <Head title="Share Register" />

            <div className="space-y-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 className="text-xl font-bold tracking-tight">
                            Share Register
                        </h2>
                        <p className="text-sm text-gray-500">
                            Whole shares at {currency.format(parValue)} each.
                            Purchases post to share capital.
                        </p>
                    </div>
                    {can.manage && (
                        <Button onClick={openCreate}>
                            <Plus className="mr-2 h-4 w-4" /> Record purchase
                        </Button>
                    )}
                </div>

                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between pb-2">
                            <CardTitle className="text-sm font-medium text-gray-500">
                                Shares outstanding
                            </CardTitle>
                            <Coins className="h-4 w-4 text-emerald-600" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {summary.total_shares.toLocaleString()}
                            </div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between pb-2">
                            <CardTitle className="text-sm font-medium text-gray-500">
                                Shareholders
                            </CardTitle>
                            <Users className="h-4 w-4 text-blue-600" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {summary.holders}
                            </div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between pb-2">
                            <CardTitle className="text-sm font-medium text-gray-500">
                                Total purchased
                            </CardTitle>
                            <Wallet className="h-4 w-4 text-emerald-600" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {currency.format(summary.purchased)}
                            </div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between pb-2">
                            <CardTitle className="text-sm font-medium text-gray-500">
                                Refunded
                            </CardTitle>
                            <Wallet className="h-4 w-4 text-gray-500" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {currency.format(summary.refunded)}
                            </div>
                        </CardContent>
                    </Card>
                </div>

                <div className="rounded-xl border border-gray-200 bg-white p-4">
                    <div className="flex flex-wrap items-end gap-3">
                        <div className="min-w-56 flex-1">
                            <Label htmlFor="share-search">Search</Label>
                            <form
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    applyFilters({ search });
                                }}
                            >
                                <Input
                                    id="share-search"
                                    placeholder="Member name or email"
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                />
                            </form>
                        </div>
                        <div>
                            <Label>Type</Label>
                            <Select
                                value={filters.type ?? 'all'}
                                onValueChange={(value) =>
                                    applyFilters({
                                        type:
                                            value === 'all' ? undefined : value,
                                    })
                                }
                            >
                                <SelectTrigger className="w-40">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        All types
                                    </SelectItem>
                                    <SelectItem value="purchase">
                                        Purchases
                                    </SelectItem>
                                    <SelectItem value="refund">
                                        Refunds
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
                                <th className="px-4 py-3">Type</th>
                                <th className="px-4 py-3 text-right">Shares</th>
                                <th className="px-4 py-3 text-right">
                                    Unit price
                                </th>
                                <th className="px-4 py-3 text-right">Amount</th>
                                <th className="px-4 py-3">Reference</th>
                                <th className="px-4 py-3">Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            {transactions.data.length === 0 ? (
                                <tr>
                                    <td
                                        colSpan={7}
                                        className="px-4 py-10 text-center text-gray-500"
                                    >
                                        <Coins className="mx-auto mb-2 h-8 w-8 text-gray-300" />
                                        No share transactions yet.
                                    </td>
                                </tr>
                            ) : (
                                transactions.data.map((row) => (
                                    <tr
                                        key={row.id}
                                        className="border-b last:border-0"
                                    >
                                        <td className="px-4 py-3">
                                            <div className="font-medium text-gray-900">
                                                {row.user.first_name}{' '}
                                                {row.user.last_name}
                                            </div>
                                            <div className="text-xs text-gray-500">
                                                {row.user.email}
                                            </div>
                                        </td>
                                        <td className="px-4 py-3">
                                            <span
                                                className={`rounded px-2 py-1 text-xs font-medium uppercase ${
                                                    row.type === 'purchase'
                                                        ? 'bg-emerald-100 text-emerald-800'
                                                        : 'bg-rose-100 text-rose-800'
                                                }`}
                                            >
                                                {row.type}
                                            </span>
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            {row.quantity.toLocaleString()}
                                        </td>
                                        <td className="px-4 py-3 text-right text-gray-600">
                                            {currency.format(
                                                Number(row.unit_price),
                                            )}
                                        </td>
                                        <td className="px-4 py-3 text-right font-medium">
                                            {currency.format(Number(row.amount))}
                                        </td>
                                        <td className="px-4 py-3 font-mono text-xs text-gray-500">
                                            {row.reference}
                                        </td>
                                        <td className="px-4 py-3 text-gray-600">
                                            {formatDate(row.created_at)}
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>

                <div className="flex flex-wrap items-center justify-between gap-2">
                    <p className="text-sm text-gray-500">
                        Showing {transactions.from ?? 0}–{transactions.to ?? 0}{' '}
                        of {transactions.total}
                    </p>
                    <div className="flex flex-wrap gap-1">
                        {transactions.links.map((link, index) => (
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
                        <DialogTitle>Record share purchase</DialogTitle>
                        <DialogDescription>
                            Whole shares at {currency.format(parValue)} each.
                            The member pays immediately into the cooperative
                            bank account.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submit} className="space-y-4">
                        {errors.error && (
                            <p className="rounded bg-red-50 p-3 text-sm text-red-700">
                                {errors.error}
                            </p>
                        )}
                        <div className="space-y-2">
                            <Label htmlFor="share-member">Member</Label>
                            <Select
                                value={form.user_id}
                                onValueChange={(value) =>
                                    setForm({ ...form, user_id: value })
                                }
                            >
                                <SelectTrigger id="share-member">
                                    <SelectValue placeholder="Select a member" />
                                </SelectTrigger>
                                <SelectContent>
                                    {members.map((member) => (
                                        <SelectItem
                                            key={member.id}
                                            value={member.id}
                                        >
                                            {member.name} — {member.email}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={errors.user_id} />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="share-quantity">Shares</Label>
                            <Input
                                id="share-quantity"
                                type="number"
                                min="1"
                                step="1"
                                value={form.quantity}
                                onChange={(event) =>
                                    setForm({
                                        ...form,
                                        quantity: event.target.value,
                                    })
                                }
                            />
                            <InputError message={errors.quantity} />
                            <p className="text-sm text-gray-500">
                                Amount due:{' '}
                                <span className="font-semibold text-gray-900">
                                    {currency.format(previewAmount)}
                                </span>
                            </p>
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="share-note">Note (optional)</Label>
                            <Input
                                id="share-note"
                                value={form.note}
                                onChange={(event) =>
                                    setForm({
                                        ...form,
                                        note: event.target.value,
                                    })
                                }
                            />
                            <InputError message={errors.note} />
                        </div>

                        <DialogFooter className="gap-2">
                            <DialogClose asChild>
                                <Button type="button" variant="outline">
                                    Cancel
                                </Button>
                            </DialogClose>
                            <Button
                                type="submit"
                                disabled={processing || !form.user_id}
                            >
                                Record purchase
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}

SharesIndex.layout = (page: any) => (
    <AdminLayout title="Share Register">{page}</AdminLayout>
);