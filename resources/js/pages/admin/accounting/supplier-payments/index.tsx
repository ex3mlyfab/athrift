import { Head, Link, router, useForm } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { ArrowRight, Plus, Search } from 'lucide-react';
import { useMemo } from 'react';
import {
    create,
    index,
    show,
} from '@/actions/App/Http/Controllers/Admin/Accounting/SupplierPaymentController';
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

interface SupplierPayment {
    id: string;
    voucher_number: string;
    supplier: { id: string; name: string } | null;
    account: { id: string; code: string; name: string } | null;
    amount: string;
    wht_total: string;
    net_total: string;
    currency: string;
    payment_method: string | null;
    status: string;
    created_at: string;
}

interface Props {
    payments: {
        data: SupplierPayment[];
        prev_page_url: string | null;
        next_page_url: string | null;
        current_page: number;
        last_page: number;
    };
    suppliers: { id: string; name: string }[];
    filters: { search: string; supplier_id: string; status: string };
    canPrepare: boolean;
}

const currency = (amount: string, code = 'NGN') =>
    new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: code,
    }).format(Number(amount));
const titleCase = (value: string) =>
    value
        .replaceAll('_', ' ')
        .replace(/\b\w/g, (letter) => letter.toUpperCase());

function statusClass(status: string) {
    if (status === 'paid') {
        return 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-400';
    }

    if (['pending_approval', 'approved', 'failed'].includes(status)) {
        return 'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-800 dark:bg-amber-950/60 dark:text-amber-400';
    }

    if (status === 'reversed') {
        return 'border-red-200 bg-red-50 text-red-700 dark:border-red-800 dark:bg-red-950/60 dark:text-red-400';
    }

    return 'border-slate-300 bg-slate-100 text-slate-700 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200';
}

export default function SupplierPaymentsIndex({
    payments,
    suppliers,
    filters,
    canPrepare,
}: Props) {
    const { data, setData } = useForm({ ...filters });
    const columns = useMemo<ColumnDef<SupplierPayment>[]>(
        () => [
            {
                accessorKey: 'voucher_number',
                header: 'Payment',
                cell: ({ row }) => (
                    <div>
                        <div className="font-mono text-sm font-semibold text-indigo-700 dark:text-indigo-400">
                            {row.original.voucher_number}
                        </div>
                        <div className="mt-1 text-xs text-slate-600 dark:text-slate-300">
                            {new Date(
                                row.original.created_at,
                            ).toLocaleDateString()}
                        </div>
                    </div>
                ),
            },
            {
                accessorKey: 'supplier.name',
                header: 'Supplier',
                cell: ({ row }) => (
                    <span className="font-medium">
                        {row.original.supplier?.name ?? '—'}
                    </span>
                ),
            },
            {
                accessorKey: 'amount',
                header: 'Gross AP',
                cell: ({ row }) => (
                    <span className="font-mono font-semibold tabular-nums">
                        {currency(row.original.amount, row.original.currency)}
                    </span>
                ),
            },
            {
                accessorKey: 'wht_total',
                header: 'Withheld',
                cell: ({ row }) => (
                    <span className="font-mono text-amber-700 tabular-nums dark:text-amber-400">
                        {currency(
                            row.original.wht_total,
                            row.original.currency,
                        )}
                    </span>
                ),
            },
            {
                accessorKey: 'net_total',
                header: 'Net cash',
                cell: ({ row }) => (
                    <span className="font-mono tabular-nums">
                        {currency(
                            row.original.net_total,
                            row.original.currency,
                        )}
                    </span>
                ),
            },
            {
                accessorKey: 'status',
                header: 'Status',
                cell: ({ row }) => (
                    <span
                        className={`inline-flex rounded-full border px-2.5 py-1 text-xs font-semibold ${statusClass(row.original.status)}`}
                    >
                        {titleCase(row.original.status)}
                    </span>
                ),
            },
            {
                id: 'actions',
                header: '',
                cell: ({ row }) => (
                    <Link
                        href={show.url(row.original.id)}
                        className="inline-flex items-center gap-1 font-semibold text-indigo-700 hover:underline dark:text-indigo-400"
                    >
                        Review <ArrowRight className="size-4" />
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
            <Head title="Supplier Payments — Accounting" />
            <div className="dashboard-body space-y-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                            Supplier payments
                        </h1>
                        <p className="mt-1 max-w-2xl text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                            Prepare exact payable allocations, secure
                            independent approval, then confirm the net cash and
                            withholding split.
                        </p>
                    </div>
                    {canPrepare && (
                        <Button
                            asChild
                            size="lg"
                            className="h-11 px-5 font-semibold"
                        >
                            <Link href={create.url()}>
                                <Plus className="size-4" /> Prepare payment
                            </Link>
                        </Button>
                    )}
                </div>

                <form
                    onSubmit={filter}
                    className="grid gap-4 rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:grid-cols-2 lg:grid-cols-4 lg:items-end dark:border-slate-700 dark:bg-slate-900"
                >
                    <div className="space-y-2 lg:col-span-2">
                        <Label htmlFor="payment-search">Search</Label>
                        <div className="relative">
                            <Search className="absolute top-3 left-3 size-4 text-slate-600 dark:text-slate-300" />
                            <Input
                                id="payment-search"
                                className="pl-9"
                                value={data.search}
                                onChange={(event) =>
                                    setData('search', event.target.value)
                                }
                                placeholder="Voucher number or supplier"
                            />
                        </div>
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="payment-supplier">Supplier</Label>
                        <Select
                            value={data.supplier_id || undefined}
                            onValueChange={(value) =>
                                setData(
                                    'supplier_id',
                                    value === 'all' ? '' : value,
                                )
                            }
                        >
                            <SelectTrigger id="payment-supplier">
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
                        <Label htmlFor="payment-status">Status</Label>
                        <Select
                            value={data.status || undefined}
                            onValueChange={(value) =>
                                setData('status', value === 'all' ? '' : value)
                            }
                        >
                            <SelectTrigger id="payment-status">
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
                                    'failed',
                                    'paid',
                                    'reversed',
                                ].map((status) => (
                                    <SelectItem key={status} value={status}>
                                        {titleCase(status)}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                    <div className="flex gap-3 sm:col-span-2 lg:col-span-4">
                        <Button type="submit" variant="outline">
                            <Search className="size-4" /> Apply filters
                        </Button>
                        {(data.search || data.supplier_id || data.status) && (
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={() => router.get(index.url())}
                            >
                                Clear
                            </Button>
                        )}
                    </div>
                </form>

                <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6 dark:border-slate-700 dark:bg-slate-900">
                    <div className="mb-4 flex items-center justify-between gap-4">
                        <h2 className="text-lg font-semibold">
                            Payment register
                        </h2>
                        <span className="text-sm text-slate-600 dark:text-slate-300">
                            Page {payments.current_page} of {payments.last_page}
                        </span>
                    </div>
                    <DataTable columns={columns} data={payments.data} />
                    <div className="flex justify-end gap-3 border-t border-slate-200 pt-4 dark:border-slate-700">
                        <Button
                            variant="outline"
                            size="sm"
                            disabled={!payments.prev_page_url}
                            onClick={() =>
                                payments.prev_page_url &&
                                router.get(payments.prev_page_url)
                            }
                        >
                            Previous
                        </Button>
                        <Button
                            variant="outline"
                            size="sm"
                            disabled={!payments.next_page_url}
                            onClick={() =>
                                payments.next_page_url &&
                                router.get(payments.next_page_url)
                            }
                        >
                            Next
                        </Button>
                    </div>
                </section>
            </div>
        </>
    );
}

SupplierPaymentsIndex.layout = (page: React.ReactNode) => (
    <AdminLayout title="Supplier Payments">{page}</AdminLayout>
);
