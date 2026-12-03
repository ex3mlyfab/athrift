import { Head, Link } from '@inertiajs/react';
import { ClipboardList, Plus, Search } from 'lucide-react';
import {
    create,
    index,
    show,
} from '@/actions/App/Http/Controllers/Admin/Procurement/PurchaseOrderController';
import { PurchaseOrderStatusBadge } from '@/components/admin/procurement/purchase-order-status-badge';
import {
    formatDate,
    formatKobo,
    statusLabel,
    statusValue,
} from '@/components/admin/procurement/purchase-order-types';
import type {
    PurchaseOrder,
    PurchaseOrderStatusOption,
    StoreOption,
    SupplierOption,
} from '@/components/admin/procurement/purchase-order-types';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AdminLayout from '@/layouts/AdminLayout';

interface Props {
    orders: {
        data: PurchaseOrder[];
        prev_page_url: string | null;
        next_page_url: string | null;
        current_page: number;
        last_page: number;
    };
    filters: {
        search: string;
        status: string;
        supplier_id: string;
        store_id: string;
    };
    suppliers: SupplierOption[];
    stores: StoreOption[];
    statuses: PurchaseOrderStatusOption[];
    canManage: boolean;
    snapshots: {
        total: number;
        awaiting_approval: number;
        open_commitment_kobo: number;
    };
}

const SELECT_CLASSNAME =
    'flex h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-sm outline-none transition focus-visible:border-indigo-500 focus-visible:ring-2 focus-visible:ring-indigo-500/30';

export default function PurchaseOrdersIndex({
    orders,
    filters,
    suppliers,
    stores,
    statuses,
    canManage,
    snapshots,
}: Props) {
    return (
        <AdminLayout>
            <>
                <Head title="Purchase Orders — Procurement" />
                <div className="dashboard-body space-y-6">
                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <h1 className="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl dark:text-slate-100">
                                Purchase orders
                            </h1>
                            <p className="mt-2 text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                                Approve supplier commitments before goods are
                                received. Purchase orders never move stock or
                                post accounting entries.
                            </p>
                        </div>
                        {canManage && (
                            <Link href={create.url()}>
                                <Button size="lg" className="font-semibold">
                                    <Plus className="size-4" /> New purchase
                                    order
                                </Button>
                            </Link>
                        )}
                    </div>

                    <Card>
                        <CardContent className="grid divide-y divide-slate-200 py-0 sm:grid-cols-3 sm:divide-x sm:divide-y-0 dark:divide-slate-700">
                            <div className="px-5 py-5 first:pt-5">
                                <p className="text-xs font-bold tracking-wide text-slate-600 uppercase dark:text-slate-300">
                                    Total documents
                                </p>
                                <p className="mt-2 text-2xl font-bold tabular-nums">
                                    {snapshots.total.toLocaleString('en-NG')}
                                </p>
                            </div>
                            <div className="px-5 py-5">
                                <p className="text-xs font-bold tracking-wide text-amber-700 uppercase dark:text-amber-300">
                                    Awaiting approval
                                </p>
                                <p className="mt-2 text-2xl font-bold text-amber-700 tabular-nums dark:text-amber-300">
                                    {snapshots.awaiting_approval.toLocaleString(
                                        'en-NG',
                                    )}
                                </p>
                            </div>
                            <div className="px-5 py-5">
                                <p className="text-xs font-bold tracking-wide text-indigo-700 uppercase dark:text-indigo-300">
                                    Open commitment
                                </p>
                                <p className="mt-2 text-2xl font-bold text-indigo-700 tabular-nums dark:text-indigo-300">
                                    {formatKobo(snapshots.open_commitment_kobo)}
                                </p>
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="border-b border-slate-200 dark:border-slate-700">
                            <form
                                {...index.form()}
                                className="grid gap-3 md:grid-cols-2 xl:grid-cols-[minmax(220px,1fr)_180px_200px_200px_auto]"
                            >
                                <div className="relative">
                                    <label
                                        htmlFor="po-search"
                                        className="sr-only"
                                    >
                                        Search purchase orders
                                    </label>
                                    <Search
                                        className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-500"
                                        aria-hidden="true"
                                    />
                                    <Input
                                        id="po-search"
                                        name="search"
                                        type="search"
                                        defaultValue={filters.search}
                                        placeholder="PO number or supplier"
                                        className="pl-9"
                                    />
                                </div>
                                <div>
                                    <label
                                        htmlFor="po-status"
                                        className="sr-only"
                                    >
                                        Status
                                    </label>
                                    <select
                                        id="po-status"
                                        name="status"
                                        defaultValue={filters.status}
                                        className={SELECT_CLASSNAME}
                                    >
                                        <option value="">All statuses</option>
                                        {statuses.map((status) => (
                                            <option
                                                key={statusValue(status)}
                                                value={statusValue(status)}
                                            >
                                                {statusLabel(status)}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <div>
                                    <label
                                        htmlFor="po-supplier"
                                        className="sr-only"
                                    >
                                        Supplier
                                    </label>
                                    <select
                                        id="po-supplier"
                                        name="supplier_id"
                                        defaultValue={filters.supplier_id}
                                        className={SELECT_CLASSNAME}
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
                                    <label
                                        htmlFor="po-store"
                                        className="sr-only"
                                    >
                                        Store
                                    </label>
                                    <select
                                        id="po-store"
                                        name="store_id"
                                        defaultValue={filters.store_id}
                                        className={SELECT_CLASSNAME}
                                    >
                                        <option value="">All stores</option>
                                        {stores.map((store) => (
                                            <option
                                                key={store.id}
                                                value={store.id}
                                            >
                                                {store.name}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <Button
                                    type="submit"
                                    variant="outline"
                                    className="xl:w-fit"
                                >
                                    Filter
                                </Button>
                            </form>
                        </CardHeader>
                        <CardContent className="p-0">
                            {orders.data.length === 0 ? (
                                <div className="flex flex-col items-center px-6 py-16 text-center">
                                    <span className="mb-4 flex size-12 items-center justify-center rounded-full bg-indigo-50 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300">
                                        <ClipboardList className="size-6" />
                                    </span>
                                    <h2 className="text-lg font-bold">
                                        No purchase orders found
                                    </h2>
                                    <p className="mt-2 max-w-md text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                                        Adjust the filters or create a draft to
                                        start the approval workflow.
                                    </p>
                                </div>
                            ) : (
                                <div className="overflow-x-auto">
                                    <table className="w-full min-w-[920px] text-left text-sm">
                                        <thead className="border-b-2 border-slate-200 bg-slate-50 dark:border-slate-700 dark:bg-slate-800/50">
                                            <tr>
                                                {[
                                                    'Purchase order',
                                                    'Supplier',
                                                    'Destination',
                                                    'Order date',
                                                    'Status',
                                                    'Total',
                                                    '',
                                                ].map((heading) => (
                                                    <th
                                                        key={heading}
                                                        className="px-5 py-3 text-xs font-bold tracking-wide text-slate-600 uppercase dark:text-slate-300"
                                                    >
                                                        {heading || (
                                                            <span className="sr-only">
                                                                Actions
                                                            </span>
                                                        )}
                                                    </th>
                                                ))}
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {orders.data.map((order) => (
                                                <tr
                                                    key={order.id}
                                                    className="border-b border-slate-200 transition last:border-0 hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800/50"
                                                >
                                                    <td className="px-5 py-4">
                                                        <Link
                                                            href={show.url(
                                                                order.id,
                                                            )}
                                                            className="font-mono text-sm font-bold text-indigo-700 hover:underline dark:text-indigo-300"
                                                        >
                                                            {order.po_number}
                                                        </Link>
                                                        <p className="mt-1 text-xs text-slate-600 dark:text-slate-300">
                                                            Revision{' '}
                                                            {
                                                                order.revision_number
                                                            }
                                                        </p>
                                                    </td>
                                                    <td className="px-5 py-4 font-semibold">
                                                        {order.supplier?.name ??
                                                            '—'}
                                                    </td>
                                                    <td className="px-5 py-4">
                                                        {order.store?.name ??
                                                            '—'}
                                                    </td>
                                                    <td className="px-5 py-4 tabular-nums">
                                                        {formatDate(
                                                            order.order_date,
                                                        )}
                                                    </td>
                                                    <td className="px-5 py-4">
                                                        <PurchaseOrderStatusBadge
                                                            status={
                                                                order.status
                                                            }
                                                        />
                                                    </td>
                                                    <td className="px-5 py-4 text-right font-bold tabular-nums">
                                                        {formatKobo(
                                                            order.total_kobo,
                                                        )}
                                                    </td>
                                                    <td className="px-5 py-4 text-right">
                                                        <Link
                                                            href={show.url(
                                                                order.id,
                                                            )}
                                                            className="font-semibold text-indigo-700 hover:underline dark:text-indigo-300"
                                                        >
                                                            View
                                                        </Link>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                            <div className="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 px-5 py-4 text-sm dark:border-slate-700">
                                <span className="text-slate-600 dark:text-slate-300">
                                    Page {orders.current_page} of{' '}
                                    {orders.last_page}
                                </span>
                                <div className="flex gap-2">
                                    {orders.prev_page_url && (
                                        <Link href={orders.prev_page_url}>
                                            <Button variant="outline" size="sm">
                                                Previous
                                            </Button>
                                        </Link>
                                    )}
                                    {orders.next_page_url && (
                                        <Link href={orders.next_page_url}>
                                            <Button variant="outline" size="sm">
                                                Next
                                            </Button>
                                        </Link>
                                    )}
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                </div>
            </>
        </AdminLayout>
    );
}
