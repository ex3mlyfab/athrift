import { Head, Link, router, useForm } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { Plus, Search, WalletCards } from 'lucide-react';
import { useMemo } from 'react';
import {
    create,
    index,
    show,
} from '@/actions/App/Http/Controllers/Admin/Accounting/SupplierAdvanceController';
import { Button } from '@/components/ui/button';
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

interface SupplierAdvance {
    id: string;
    advance_number: string;
    supplier: { id: string; name: string } | null;
    account: { id: string; code: string; name: string } | null;
    amount: number;
    available: number;
    payment_date: string;
    status: string;
    created_at: string;
}

interface Props {
    advances: {
        data: SupplierAdvance[];
        prev_page_url: string | null;
        next_page_url: string | null;
        current_page: number;
        last_page: number;
    };
    suppliers: { id: string; name: string }[];
    filters: { supplier_id: string; status: string; search: string };
    canManage: boolean;
}

const currency = (amount: number) =>
    new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: 'NGN',
    }).format(amount);

const statusClass = (status: string) => {
    if (['paid', 'applied'].includes(status)) {
        return 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-400';
    }

    if (
        [
            'partially_applied',
            'partially_refunded',
            'pending_approval',
        ].includes(status)
    ) {
        return 'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-800 dark:bg-amber-950/60 dark:text-amber-400';
    }

    if (status === 'cancelled') {
        return 'border-red-200 bg-red-50 text-red-700 dark:border-red-800 dark:bg-red-950/60 dark:text-red-400';
    }

    return 'border-slate-300 bg-slate-100 text-slate-700 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200';
};

export default function SupplierAdvancesIndex({
    advances,
    suppliers,
    filters,
    canManage,
}: Props) {
    const { data, setData, processing } = useForm({ ...filters });

    const columns = useMemo<ColumnDef<SupplierAdvance>[]>(
        () => [
            {
                accessorKey: 'advance_number',
                header: 'Advance',
                cell: ({ row }) => (
                    <div>
                        <div className="font-mono text-xs font-semibold text-indigo-700 dark:text-indigo-400">
                            {row.original.advance_number}
                        </div>
                        <div className="mt-1 text-xs text-slate-500 dark:text-slate-400">
                            {row.original.payment_date}
                        </div>
                    </div>
                ),
            },
            {
                accessorKey: 'supplier.name',
                header: 'Supplier',
                cell: ({ row }) => row.original.supplier?.name ?? '—',
            },
            {
                accessorKey: 'amount',
                header: 'Original',
                cell: ({ row }) => (
                    <span className="font-mono tabular-nums">
                        {currency(row.original.amount)}
                    </span>
                ),
            },
            {
                accessorKey: 'available',
                header: 'Available',
                cell: ({ row }) => (
                    <span className="font-mono font-semibold text-emerald-700 tabular-nums dark:text-emerald-400">
                        {currency(row.original.available)}
                    </span>
                ),
            },
            {
                accessorKey: 'account.name',
                header: 'Cash account',
                cell: ({ row }) =>
                    row.original.account
                        ? `${row.original.account.code} · ${row.original.account.name}`
                        : '—',
            },
            {
                accessorKey: 'status',
                header: 'Status',
                cell: ({ row }) => (
                    <span
                        className={`rounded-full border px-2.5 py-1 text-xs font-semibold ${statusClass(row.original.status)}`}
                    >
                        {row.original.status.replaceAll('_', ' ')}
                    </span>
                ),
            },
            {
                id: 'actions',
                header: 'Actions',
                cell: ({ row }) => (
                    <Link
                        href={show.url(row.original.id)}
                        className="font-semibold text-indigo-700 hover:underline dark:text-indigo-400"
                    >
                        View register
                    </Link>
                ),
            },
        ],
        [],
    );

    const filter = (event: React.FormEvent) => {
        event.preventDefault();
        router.get(index.url(), data, { preserveState: true, replace: true });
    };

    return (
        <>
            <Head title="Supplier Advances — Accounting" />
            <div className="dashboard-body space-y-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                            Supplier advances
                        </h1>
                        <p className="mt-1 text-sm text-slate-600 dark:text-slate-300">
                            Prepayments stay outside accounts payable until
                            applied to a named bill.
                        </p>
                    </div>
                    {canManage && (
                        <Button
                            asChild
                            size="lg"
                            className="h-11 px-5 font-semibold"
                        >
                            <Link href={create.url()}>
                                <Plus className="mr-2 h-4 w-4" /> Record advance
                            </Link>
                        </Button>
                    )}
                </div>

                <form
                    onSubmit={filter}
                    className="grid gap-4 rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:grid-cols-2 lg:grid-cols-4 lg:items-end dark:border-slate-700 dark:bg-slate-900"
                >
                    <div className="space-y-2 lg:col-span-2">
                        <Label htmlFor="search">Search</Label>
                        <div className="relative">
                            <Search className="absolute top-3 left-3 h-4 w-4 text-slate-500" />
                            <Input
                                id="search"
                                className="pl-9"
                                value={data.search}
                                onChange={(event) =>
                                    setData('search', event.target.value)
                                }
                                placeholder="Advance number or supplier"
                            />
                        </div>
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="supplier">Supplier</Label>
                        <Select
                            value={data.supplier_id || undefined}
                            onValueChange={(value) =>
                                setData(
                                    'supplier_id',
                                    value === 'all' ? '' : value,
                                )
                            }
                        >
                            <SelectTrigger id="supplier">
                                <SelectValue placeholder="All suppliers" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">
                                    All suppliers
                                </SelectItem>
                                {suppliers.map((supplier) => (
                                    <SelectItem
                                        key={supplier.id}
                                        value={supplier.id}
                                    >
                                        {supplier.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="status">Status</Label>
                        <Select
                            value={data.status || undefined}
                            onValueChange={(value) =>
                                setData('status', value === 'all' ? '' : value)
                            }
                        >
                            <SelectTrigger id="status">
                                <SelectValue placeholder="All statuses" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">
                                    All statuses
                                </SelectItem>
                                {[
                                    'draft',
                                    'pending_approval',
                                    'paid',
                                    'partially_applied',
                                    'applied',
                                    'partially_refunded',
                                    'refunded',
                                    'cancelled',
                                ].map((status) => (
                                    <SelectItem key={status} value={status}>
                                        {status.replaceAll('_', ' ')}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                    <div className="flex gap-2 lg:col-span-4">
                        <Button type="submit" disabled={processing}>
                            Apply filters
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() =>
                                router.get(
                                    index.url(),
                                    {},
                                    { preserveState: true, replace: true },
                                )
                            }
                        >
                            Clear
                        </Button>
                    </div>
                </form>

                <div className="rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900">
                    {advances.data.length === 0 ? (
                        <div className="flex flex-col items-center p-12 text-center">
                            <WalletCards className="mb-4 h-10 w-10 text-indigo-600 dark:text-indigo-400" />
                            <h2 className="text-lg font-semibold">
                                No supplier advances found
                            </h2>
                            <p className="mt-2 text-sm text-slate-600 dark:text-slate-300">
                                Record a prepayment or adjust the register
                                filters.
                            </p>
                        </div>
                    ) : (
                        <div className="p-5 sm:p-6">
                            <DataTable columns={columns} data={advances.data} />
                            <div className="mt-5 flex items-center justify-between border-t border-slate-200 pt-4 text-sm dark:border-slate-700">
                                <span className="text-slate-600 dark:text-slate-300">
                                    Page {advances.current_page} of{' '}
                                    {advances.last_page}
                                </span>
                                <div className="flex gap-2">
                                    {advances.prev_page_url && (
                                        <Button asChild variant="outline">
                                            <Link href={advances.prev_page_url}>
                                                Previous
                                            </Link>
                                        </Button>
                                    )}
                                    {advances.next_page_url && (
                                        <Button asChild variant="outline">
                                            <Link href={advances.next_page_url}>
                                                Next
                                            </Link>
                                        </Button>
                                    )}
                                </div>
                            </div>
                        </div>
                    )}
                </div>
            </div>
        </>
    );
}

SupplierAdvancesIndex.layout = (page: React.ReactNode) => (
    <AdminLayout title="Supplier Advances">{page}</AdminLayout>
);
