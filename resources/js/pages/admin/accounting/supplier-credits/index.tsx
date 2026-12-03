import { Head, Link, router, useForm } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { FileCheck2, Plus, Search } from 'lucide-react';
import { useMemo } from 'react';
import {
    create,
    index,
    show,
} from '@/actions/App/Http/Controllers/Admin/Accounting/SupplierCreditController';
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

interface SupplierCredit {
    id: string;
    credit_number: string;
    supplier_credit_number: string;
    supplier: { id: string; name: string } | null;
    type: string;
    source_id: string;
    amount: number;
    available: number;
    credit_date: string;
    status: string;
}

interface Props {
    credits: {
        data: SupplierCredit[];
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
const titleCase = (value: string) =>
    value
        .replaceAll('_', ' ')
        .replace(/\b\w/g, (letter) => letter.toUpperCase());

function statusClass(status: string) {
    if (['approved', 'applied', 'refunded'].includes(status)) {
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

    if (['cancelled', 'reversed'].includes(status)) {
        return 'border-red-200 bg-red-50 text-red-700 dark:border-red-800 dark:bg-red-950/60 dark:text-red-400';
    }

    return 'border-slate-300 bg-slate-100 text-slate-700 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200';
}

export default function SupplierCreditsIndex({
    credits,
    suppliers,
    filters,
    canManage,
}: Props) {
    const { data, setData, processing } = useForm({ ...filters });

    const columns = useMemo<ColumnDef<SupplierCredit>[]>(
        () => [
            {
                accessorKey: 'credit_number',
                header: 'Credit',
                cell: ({ row }) => (
                    <div>
                        <div className="font-mono text-xs font-semibold text-indigo-700 dark:text-indigo-400">
                            {row.original.credit_number}
                        </div>
                        <div className="mt-1 text-xs text-slate-600 dark:text-slate-300">
                            Supplier ref: {row.original.supplier_credit_number}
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
                accessorKey: 'type',
                header: 'Basis',
                cell: ({ row }) => (
                    <span className="font-medium">
                        {row.original.type === 'return'
                            ? 'Stock return'
                            : 'Price credit'}
                    </span>
                ),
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
                accessorKey: 'status',
                header: 'Status',
                cell: ({ row }) => (
                    <span
                        className={`rounded-full border px-2.5 py-1 text-xs font-semibold ${statusClass(row.original.status)}`}
                    >
                        {titleCase(row.original.status)}
                    </span>
                ),
            },
            {
                accessorKey: 'credit_date',
                header: 'Credit date',
            },
            {
                id: 'actions',
                header: 'Actions',
                cell: ({ row }) => (
                    <Link
                        href={show.url(row.original.id)}
                        className="font-semibold text-indigo-700 hover:underline dark:text-indigo-400"
                    >
                        View credit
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
            <Head title="Supplier Credits — Accounting" />
            <div className="dashboard-body space-y-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                            Supplier credits
                        </h1>
                        <p className="mt-1 max-w-2xl text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                            Price adjustments and physical returns become
                            supplier assets only after independent approval.
                        </p>
                    </div>
                    {canManage && (
                        <Button
                            asChild
                            size="lg"
                            className="h-11 px-5 font-semibold"
                        >
                            <Link href={create.url()}>
                                <Plus className="mr-2 h-4 w-4" /> New credit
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
                            <Search className="absolute top-3 left-3 h-4 w-4 text-slate-600 dark:text-slate-300" />
                            <Input
                                id="search"
                                className="pl-9"
                                value={data.search}
                                onChange={(event) =>
                                    setData('search', event.target.value)
                                }
                                placeholder="Credit number or supplier"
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
                                    'approved',
                                    'partially_applied',
                                    'applied',
                                    'partially_refunded',
                                    'refunded',
                                    'cancelled',
                                    'reversed',
                                ].map((status) => (
                                    <SelectItem key={status} value={status}>
                                        {titleCase(status)}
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
                    {credits.data.length === 0 ? (
                        <div className="flex flex-col items-center p-12 text-center">
                            <FileCheck2 className="mb-4 h-10 w-10 text-indigo-600 dark:text-indigo-400" />
                            <h2 className="text-lg font-semibold">
                                No supplier credits found
                            </h2>
                            <p className="mt-2 text-sm text-slate-600 dark:text-slate-300">
                                Create a credit from a posted invoice or
                                confirmed goods receipt, or adjust the filters.
                            </p>
                        </div>
                    ) : (
                        <div className="p-5 sm:p-6">
                            <DataTable columns={columns} data={credits.data} />
                            <div className="mt-5 flex items-center justify-between border-t border-slate-200 pt-4 text-sm dark:border-slate-700">
                                <span className="text-slate-600 dark:text-slate-300">
                                    Page {credits.current_page} of{' '}
                                    {credits.last_page}
                                </span>
                                <div className="flex gap-2">
                                    {credits.prev_page_url && (
                                        <Button asChild variant="outline">
                                            <Link href={credits.prev_page_url}>
                                                Previous
                                            </Link>
                                        </Button>
                                    )}
                                    {credits.next_page_url && (
                                        <Button asChild variant="outline">
                                            <Link href={credits.next_page_url}>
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

SupplierCreditsIndex.layout = (page: React.ReactNode) => (
    <AdminLayout title="Supplier Credits">{page}</AdminLayout>
);
