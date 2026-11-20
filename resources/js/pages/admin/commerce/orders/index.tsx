import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowRight,
    ClipboardList,
    RotateCcw,
    Search,
    ShoppingBag,
    Truck,
    XCircle,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import AdminLayout from '@/layouts/AdminLayout';

interface OrderRow {
    id: string;
    order_no: string;
    channel: string;
    sale_type: string;
    status: string;
    payment_status: string;
    payment_method: string | null;
    total_amount: number;
    fulfilment_type: string;
    placed_at: string | null;
    member: { id: string; name: string; email: string } | null;
    customer_name: string | null;
}

interface Paginator {
    data: OrderRow[];
    links: { url: string | null; label: string; active: boolean }[];
    current_page: number;
    last_page: number;
    total: number;
}

interface Props {
    orders: Paginator;
    counts: Record<string, number>;
    filters: Record<string, string | null>;
}

const currency = new Intl.NumberFormat('en-NG', {
    style: 'currency',
    currency: 'NGN',
});

const STATUS_STYLES: Record<string, string> = {
    draft: 'bg-slate-100 text-slate-700 border-slate-200',
    pending_payment: 'bg-amber-50 text-amber-700 border-amber-200',
    paid: 'bg-sky-50 text-sky-700 border-sky-200',
    processing: 'bg-indigo-50 text-indigo-700 border-indigo-200',
    ready: 'bg-violet-50 text-violet-700 border-violet-200',
    fulfilled: 'bg-emerald-50 text-emerald-700 border-emerald-200',
    cancelled: 'bg-red-50 text-red-700 border-red-200',
    refunded: 'bg-rose-50 text-rose-700 border-rose-200',
};

const STATUS_LABELS: Record<string, string> = {
    draft: 'Draft',
    pending_payment: 'Pending payment',
    paid: 'Paid',
    processing: 'Processing',
    ready: 'Ready',
    fulfilled: 'Fulfilled',
    cancelled: 'Cancelled',
    refunded: 'Refunded',
};

function StatusBadge({ status }: { status: string }) {
    return (
        <span
            className={`inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-xs font-semibold ${STATUS_STYLES[status] ?? 'border-slate-200 bg-slate-100 text-slate-700'}`}
        >
            {STATUS_LABELS[status] ?? status}
        </span>
    );
}

export default function OrdersIndex({ orders, counts, filters }: Props) {
    const [search, setSearch] = useState(filters.q ?? '');
    const [channel, setChannel] = useState(filters.channel ?? '');
    const [status, setStatus] = useState(filters.status ?? '');
    const [paymentStatus, setPaymentStatus] = useState(
        filters.payment_status ?? '',
    );
    const [from, setFrom] = useState(filters.from ?? '');
    const [to, setTo] = useState(filters.to ?? '');

    const stats = useMemo(
        () => [
            {
                key: 'pending_payment',
                label: 'Awaiting payment',
                icon: ClipboardList,
                tone: 'text-amber-600 bg-amber-50 border-amber-200',
            },
            {
                key: 'processing',
                label: 'Processing',
                icon: ShoppingBag,
                tone: 'text-indigo-600 bg-indigo-50 border-indigo-200',
            },
            {
                key: 'fulfilled',
                label: 'Fulfilled',
                icon: Truck,
                tone: 'text-emerald-600 bg-emerald-50 border-emerald-200',
            },
            {
                key: 'cancelled',
                label: 'Cancelled',
                icon: XCircle,
                tone: 'text-red-600 bg-red-50 border-red-200',
            },
        ],
        [],
    );

    const applyFilters = (event: React.FormEvent) => {
        event.preventDefault();
        router.get(
            '/admin/commerce/orders',
            {
                q: search || undefined,
                channel: channel || undefined,
                status: status || undefined,
                payment_status: paymentStatus || undefined,
                from: from || undefined,
                to: to || undefined,
            },
            { preserveState: true, preserveScroll: true },
        );
    };

    const resetFilters = () => {
        setSearch('');
        setChannel('');
        setStatus('');
        setPaymentStatus('');
        setFrom('');
        setTo('');
        router.get('/admin/commerce/orders', {}, { preserveState: true });
    };

    return (
        <>
            <Head title="Orders" />

            <div className="space-y-6">
                <header className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <p className="text-xs font-semibold tracking-wide text-indigo-600 uppercase">
                            Commerce
                        </p>
                        <h1 className="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">
                            Orders
                        </h1>
                        <p className="mt-2 max-w-2xl text-sm leading-relaxed text-slate-600">
                            Track storefront and counter orders from placement
                            through payment, fulfilment and refund.
                        </p>
                    </div>
                    <Link
                        href="/admin/commerce/returns"
                        className="inline-flex h-10 items-center gap-2 rounded-lg border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 focus-visible:outline-none"
                    >
                        <RotateCcw className="h-4 w-4" />
                        Returns
                    </Link>
                </header>

                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    {stats.map(({ key, label, icon: Icon, tone }) => (
                        <div
                            key={key}
                            className={`flex items-center gap-3 rounded-xl border bg-white p-4 ${tone.split(' ').slice(2).join(' ')}`}
                        >
                            <span
                                className={`flex h-10 w-10 items-center justify-center rounded-lg border ${tone}`}
                            >
                                <Icon className="h-5 w-5" />
                            </span>
                            <div>
                                <p className="text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                    {label}
                                </p>
                                <p className="text-xl font-bold text-slate-900">
                                    {counts[key] ?? 0}
                                </p>
                            </div>
                        </div>
                    ))}
                </div>

                <form
                    onSubmit={applyFilters}
                    className="rounded-xl border border-slate-200 bg-white p-4 shadow-sm"
                >
                    <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-6">
                        <label className="xl:col-span-2">
                            <span className="text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                Search
                            </span>
                            <div className="relative mt-1">
                                <Search className="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-slate-400" />
                                <input
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                    placeholder="Order number, customer or phone"
                                    className="h-10 w-full rounded-lg border border-slate-300 bg-white pr-3 pl-9 text-sm text-slate-900 placeholder:text-slate-400 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/30 focus:outline-none"
                                />
                            </div>
                        </label>

                        <label>
                            <span className="text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                Channel
                            </span>
                            <select
                                value={channel}
                                onChange={(event) =>
                                    setChannel(event.target.value)
                                }
                                className="mt-1 h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/30 focus:outline-none"
                            >
                                <option value="">All channels</option>
                                <option value="pos">Counter (POS)</option>
                                <option value="portal">Member portal</option>
                            </select>
                        </label>

                        <label>
                            <span className="text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                Status
                            </span>
                            <select
                                value={status}
                                onChange={(event) =>
                                    setStatus(event.target.value)
                                }
                                className="mt-1 h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/30 focus:outline-none"
                            >
                                <option value="">All statuses</option>
                                {Object.entries(STATUS_LABELS).map(
                                    ([value, label]) => (
                                        <option key={value} value={value}>
                                            {label}
                                        </option>
                                    ),
                                )}
                            </select>
                        </label>

                        <label>
                            <span className="text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                Payment
                            </span>
                            <select
                                value={paymentStatus}
                                onChange={(event) =>
                                    setPaymentStatus(event.target.value)
                                }
                                className="mt-1 h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/30 focus:outline-none"
                            >
                                <option value="">Any payment</option>
                                <option value="unpaid">Unpaid</option>
                                <option value="partial">Partial</option>
                                <option value="paid">Paid</option>
                                <option value="refunded">Refunded</option>
                            </select>
                        </label>

                        <div className="grid grid-cols-2 gap-2">
                            <label>
                                <span className="text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                    From
                                </span>
                                <input
                                    type="date"
                                    value={from}
                                    onChange={(event) =>
                                        setFrom(event.target.value)
                                    }
                                    className="mt-1 h-10 w-full rounded-lg border border-slate-300 bg-white px-2 text-sm text-slate-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/30 focus:outline-none"
                                />
                            </label>
                            <label>
                                <span className="text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                    To
                                </span>
                                <input
                                    type="date"
                                    value={to}
                                    onChange={(event) =>
                                        setTo(event.target.value)
                                    }
                                    className="mt-1 h-10 w-full rounded-lg border border-slate-300 bg-white px-2 text-sm text-slate-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/30 focus:outline-none"
                                />
                            </label>
                        </div>
                    </div>

                    <div className="mt-4 flex items-center gap-2">
                        <button
                            type="submit"
                            className="inline-flex h-10 items-center gap-2 rounded-lg bg-indigo-600 px-5 text-sm font-semibold text-white transition hover:bg-indigo-700 focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 focus-visible:outline-none active:scale-[0.98]"
                        >
                            <Search className="h-4 w-4" />
                            Apply filters
                        </button>
                        <button
                            type="button"
                            onClick={resetFilters}
                            className="inline-flex h-10 items-center gap-2 rounded-lg px-4 text-sm font-semibold text-slate-600 transition hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 focus-visible:outline-none"
                        >
                            Reset
                        </button>
                        <span className="ml-auto text-sm text-slate-500">
                            {orders.total} order{orders.total === 1 ? '' : 's'}
                        </span>
                    </div>
                </form>

                <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b-2 border-slate-200 bg-slate-50 text-xs font-semibold tracking-wide text-slate-500 uppercase">
                            <tr>
                                <th className="px-4 py-3">Order</th>
                                <th className="px-4 py-3">Customer</th>
                                <th className="px-4 py-3">Channel</th>
                                <th className="px-4 py-3">Status</th>
                                <th className="px-4 py-3">Payment</th>
                                <th className="px-4 py-3 text-right">Total</th>
                                <th className="px-4 py-3">Placed</th>
                                <th className="px-4 py-3" />
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {orders.data.map((order) => (
                                <tr
                                    key={order.id}
                                    className="h-14 transition hover:bg-slate-50"
                                >
                                    <td className="px-4 py-3">
                                        <Link
                                            href={`/admin/commerce/orders/${order.id}`}
                                            className="font-semibold text-indigo-700 underline-offset-4 hover:underline"
                                        >
                                            {order.order_no}
                                        </Link>
                                        <p className="text-xs text-slate-500">
                                            {order.sale_type}
                                        </p>
                                    </td>
                                    <td className="px-4 py-3">
                                        <p className="font-medium text-slate-900">
                                            {order.member?.name ??
                                                order.customer_name ??
                                                'Walk-in customer'}
                                        </p>
                                        <p className="text-xs text-slate-500">
                                            {order.member?.email ??
                                                'No member account'}
                                        </p>
                                    </td>
                                    <td className="px-4 py-3">
                                        <span className="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700">
                                            {order.channel === 'portal'
                                                ? 'Portal'
                                                : 'POS'}
                                        </span>
                                    </td>
                                    <td className="px-4 py-3">
                                        <StatusBadge status={order.status} />
                                    </td>
                                    <td className="px-4 py-3">
                                        <p className="font-medium text-slate-800 capitalize">
                                            {order.payment_status}
                                        </p>
                                        <p className="text-xs text-slate-500 capitalize">
                                            {order.payment_method ?? 'pending'}
                                        </p>
                                    </td>
                                    <td className="px-4 py-3 text-right font-semibold text-slate-900">
                                        {currency.format(
                                            Number(order.total_amount),
                                        )}
                                    </td>
                                    <td className="px-4 py-3 text-slate-600">
                                        {order.placed_at
                                            ? new Date(
                                                  order.placed_at,
                                              ).toLocaleDateString('en-NG', {
                                                  day: '2-digit',
                                                  month: 'short',
                                                  year: 'numeric',
                                              })
                                            : '—'}
                                    </td>
                                    <td className="px-4 py-3 text-right">
                                        <Link
                                            href={`/admin/commerce/orders/${order.id}`}
                                            className="inline-flex items-center gap-1 text-sm font-semibold text-indigo-700 hover:text-indigo-900"
                                        >
                                            Open{' '}
                                            <ArrowRight className="h-4 w-4" />
                                        </Link>
                                    </td>
                                </tr>
                            ))}
                            {orders.data.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={8}
                                        className="px-4 py-12 text-center"
                                    >
                                        <p className="font-semibold text-slate-700">
                                            No orders match these filters
                                        </p>
                                        <p className="mt-1 text-sm text-slate-500">
                                            Clear the filters or place an order
                                            from the POS or member storefront.
                                        </p>
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>

                {orders.last_page > 1 && (
                    <nav className="flex flex-wrap items-center justify-between gap-3 text-sm">
                        <p className="text-slate-500">
                            Page {orders.current_page} of {orders.last_page}
                        </p>
                        <div className="flex flex-wrap gap-1">
                            {orders.links.map((link, index) =>
                                link.url ? (
                                    <Link
                                        key={index}
                                        href={link.url}
                                        className={`rounded-lg border px-3 py-1.5 font-medium ${
                                            link.active
                                                ? 'border-indigo-600 bg-indigo-600 text-white'
                                                : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50'
                                        }`}
                                        dangerouslySetInnerHTML={{
                                            __html: link.label,
                                        }}
                                    />
                                ) : (
                                    <span
                                        key={index}
                                        className="rounded-lg border border-slate-200 px-3 py-1.5 text-slate-400"
                                        dangerouslySetInnerHTML={{
                                            __html: link.label,
                                        }}
                                    />
                                ),
                            )}
                        </div>
                    </nav>
                )}
            </div>
        </>
    );
}

OrdersIndex.layout = (page: React.ReactNode) => (
    <AdminLayout title="Orders">{page}</AdminLayout>
);
