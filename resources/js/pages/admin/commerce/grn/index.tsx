import { Head, Link, router } from '@inertiajs/react';
import {
    CalendarDays,
    ClipboardList,
    FilePlus2,
    MapPin,
    Pencil,
    Printer,
    Search,
    UserRound,
    X,
} from 'lucide-react';
import { useState } from 'react';
import {
    create,
    edit,
    index,
    print,
    show,
} from '@/actions/App/Http/Controllers/Commerce/GoodsReceivedNoteController';
import { GoodsReceiptStatusBadge } from '@/components/admin/procurement/goods-receipt-document';
import type {
    GoodsReceipt,
    GoodsReceiptStatus,
} from '@/components/admin/procurement/goods-receipt-types';
import {
    formatDate,
    formatKobo,
} from '@/components/admin/procurement/purchase-order-types';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AdminLayout from '@/layouts/AdminLayout';

interface PaginatorLink {
    url: string | null;
    label: string;
    active: boolean;
}

interface Props {
    grns: {
        data: GoodsReceipt[];
        current_page: number;
        last_page: number;
        from: number | null;
        to: number | null;
        total: number;
        links: PaginatorLink[];
    };
    filters: {
        search: string;
        status: string;
        supplier_id: string;
        store_id: string;
    };
    suppliers: { id: string; name: string }[];
    stores: { id: string; name: string }[];
    statuses: GoodsReceiptStatus[];
    canManage: boolean;
    canConfirm: boolean;
    canReverse: boolean;
}

const selectClass =
    'mt-1 flex h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-sm outline-none focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/30';

export default function GRNIndex({
    grns,
    filters: initialFilters,
    suppliers,
    stores,
    statuses,
    canManage,
}: Props) {
    const [filters, setFilters] = useState(initialFilters);

    const applyFilters = (event: React.FormEvent) => {
        event.preventDefault();
        router.get(index.url(), filters, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    return (
        <AdminLayout>
            <Head title="Goods received notes" />
            <div className="dashboard-body space-y-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <p className="text-xs font-bold tracking-wide text-indigo-700 uppercase dark:text-indigo-300">
                            Procurement · Receiving
                        </p>
                        <h1 className="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl dark:text-slate-100">
                            Goods received notes
                        </h1>
                        <p className="mt-2 text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                            {grns.total} receipts · accepted goods become stock
                            and supplier payables only after independent
                            confirmation.
                        </p>
                    </div>
                    {canManage && (
                        <Link href={create.url()}>
                            <Button size="lg" className="font-semibold">
                                <FilePlus2 className="size-4" /> Record receipt
                            </Button>
                        </Link>
                    )}
                </div>

                <Card>
                    <CardContent className="pt-6">
                        <form
                            onSubmit={applyFilters}
                            className="grid items-end gap-4 sm:grid-cols-2 xl:grid-cols-[minmax(220px,1fr)_180px_200px_200px_auto]"
                        >
                            <div>
                                <Label htmlFor="search">Search</Label>
                                <div className="relative mt-1">
                                    <Search className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-500" />
                                    <Input
                                        id="search"
                                        value={filters.search}
                                        onChange={(event) =>
                                            setFilters((current) => ({
                                                ...current,
                                                search: event.target.value,
                                            }))
                                        }
                                        className="pl-9"
                                        placeholder="GRN number or supplier"
                                    />
                                </div>
                            </div>
                            <div>
                                <Label htmlFor="status">Status</Label>
                                <select
                                    id="status"
                                    value={filters.status}
                                    onChange={(event) =>
                                        setFilters((current) => ({
                                            ...current,
                                            status: event.target.value,
                                        }))
                                    }
                                    className={selectClass}
                                >
                                    <option value="">All statuses</option>
                                    {statuses.map((status) => (
                                        <option key={status} value={status}>
                                            {status.replace('_', ' ')}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div>
                                <Label htmlFor="supplier_id">Supplier</Label>
                                <select
                                    id="supplier_id"
                                    value={filters.supplier_id}
                                    onChange={(event) =>
                                        setFilters((current) => ({
                                            ...current,
                                            supplier_id: event.target.value,
                                        }))
                                    }
                                    className={selectClass}
                                >
                                    <option value="">All suppliers</option>
                                    {suppliers.map((supplier) => (
                                        <option
                                            key={supplier.id}
                                            value={supplier.id}
                                        >
                                            {supplier.name}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div>
                                <Label htmlFor="store_id">Store</Label>
                                <select
                                    id="store_id"
                                    value={filters.store_id}
                                    onChange={(event) =>
                                        setFilters((current) => ({
                                            ...current,
                                            store_id: event.target.value,
                                        }))
                                    }
                                    className={selectClass}
                                >
                                    <option value="">All stores</option>
                                    {stores.map((store) => (
                                        <option key={store.id} value={store.id}>
                                            {store.name}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div className="flex gap-2">
                                <Button type="submit">Filter</Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    aria-label="Reset filters"
                                    onClick={() => {
                                        const cleared = {
                                            search: '',
                                            status: '',
                                            supplier_id: '',
                                            store_id: '',
                                        };
                                        setFilters(cleared);
                                        router.get(index.url(), cleared, {
                                            preserveState: true,
                                            replace: true,
                                        });
                                    }}
                                >
                                    <X className="size-4" />
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>

                <Card className="overflow-hidden">
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-5xl text-left text-sm">
                            <thead className="border-b border-slate-200 bg-slate-50 dark:border-slate-700 dark:bg-slate-800/60">
                                <tr className="text-xs font-bold tracking-wide text-slate-600 uppercase dark:text-slate-300">
                                    <th className="px-5 py-3">Receipt</th>
                                    <th className="px-5 py-3">
                                        Supplier / store
                                    </th>
                                    <th className="px-5 py-3">Received by</th>
                                    <th className="px-5 py-3">Status</th>
                                    <th className="px-5 py-3 text-right">
                                        Payable
                                    </th>
                                    <th className="px-5 py-3 text-right">
                                        Actions
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-200 dark:divide-slate-700">
                                {grns.data.map((grn) => (
                                    <tr
                                        key={grn.id}
                                        className="h-16 transition-colors hover:bg-slate-50 dark:hover:bg-slate-800/50"
                                    >
                                        <td className="px-5 py-3">
                                            <Link
                                                href={show.url(grn.id)}
                                                className="font-mono font-bold text-indigo-700 hover:underline dark:text-indigo-300"
                                            >
                                                {grn.grn_number}
                                            </Link>
                                            <p className="mt-1 flex items-center gap-1.5 text-xs text-slate-600 dark:text-slate-300">
                                                <CalendarDays className="size-3.5" />
                                                {formatDate(grn.received_date)}
                                            </p>
                                            {grn.purchase_order && (
                                                <p className="mt-1 text-xs text-slate-600 dark:text-slate-300">
                                                    PO{' '}
                                                    {
                                                        grn.purchase_order
                                                            .po_number
                                                    }
                                                </p>
                                            )}
                                        </td>
                                        <td className="px-5 py-3">
                                            <p className="font-semibold text-slate-900 dark:text-slate-100">
                                                {grn.supplier?.name ??
                                                    'Supplier'}
                                            </p>
                                            <p className="mt-1 flex items-center gap-1.5 text-xs text-slate-600 dark:text-slate-300">
                                                <MapPin className="size-3.5" />
                                                {grn.store?.name ?? 'Store'}
                                            </p>
                                        </td>
                                        <td className="px-5 py-3">
                                            <p className="flex items-center gap-1.5 text-slate-700 dark:text-slate-200">
                                                <UserRound className="size-3.5" />
                                                {grn.received_by?.first_name ??
                                                    'Administrator'}{' '}
                                                {grn.received_by?.last_name ??
                                                    ''}
                                            </p>
                                            {grn.confirmed_by && (
                                                <p className="mt-1 text-xs text-emerald-700 dark:text-emerald-300">
                                                    Checked by{' '}
                                                    {
                                                        grn.confirmed_by
                                                            .first_name
                                                    }{' '}
                                                    {grn.confirmed_by.last_name}
                                                </p>
                                            )}
                                        </td>
                                        <td className="px-5 py-3">
                                            <GoodsReceiptStatusBadge
                                                status={grn.status}
                                            />
                                        </td>
                                        <td className="px-5 py-3 text-right font-semibold tabular-nums">
                                            {formatKobo(grn.total_kobo)}
                                        </td>
                                        <td className="px-5 py-3">
                                            <div className="flex justify-end gap-1">
                                                {canManage &&
                                                    [
                                                        'draft',
                                                        'received',
                                                    ].includes(grn.status) && (
                                                        <Link
                                                            href={edit.url(
                                                                grn.id,
                                                            )}
                                                            aria-label={`Edit ${grn.grn_number}`}
                                                        >
                                                            <Button
                                                                variant="ghost"
                                                                size="icon"
                                                            >
                                                                <Pencil className="size-4" />
                                                            </Button>
                                                        </Link>
                                                    )}
                                                <Link
                                                    href={print.url(grn.id)}
                                                    aria-label={`Print ${grn.grn_number}`}
                                                >
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                    >
                                                        <Printer className="size-4" />
                                                    </Button>
                                                </Link>
                                                <Link href={show.url(grn.id)}>
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                    >
                                                        View
                                                    </Button>
                                                </Link>
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                                {grns.data.length === 0 && (
                                    <tr>
                                        <td
                                            colSpan={6}
                                            className="px-6 py-14 text-center"
                                        >
                                            <ClipboardList className="mx-auto size-8 text-slate-400" />
                                            <p className="mt-3 font-semibold text-slate-900 dark:text-slate-100">
                                                No goods receipts found
                                            </p>
                                            <p className="mt-1 text-sm text-slate-600 dark:text-slate-300">
                                                Adjust the filters or record a
                                                new delivery.
                                            </p>
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                    <div className="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 px-5 py-4 dark:border-slate-700">
                        <p className="text-sm text-slate-600 dark:text-slate-300">
                            Showing {grns.from ?? 0}–{grns.to ?? 0} of{' '}
                            {grns.total}
                        </p>
                        <div className="flex flex-wrap gap-1">
                            {grns.links.map((link, linkIndex) =>
                                link.url ? (
                                    <Link
                                        key={`${link.label}-${linkIndex}`}
                                        href={link.url}
                                        preserveScroll
                                        className={`inline-flex h-9 items-center rounded-md border px-3 text-sm font-semibold transition-colors ${link.active ? 'border-indigo-600 bg-indigo-600 text-white' : 'border-input bg-background text-slate-700 hover:bg-accent hover:text-accent-foreground dark:text-slate-200'}`}
                                        dangerouslySetInnerHTML={{
                                            __html: link.label,
                                        }}
                                    />
                                ) : null,
                            )}
                        </div>
                    </div>
                </Card>
            </div>
        </AdminLayout>
    );
}
