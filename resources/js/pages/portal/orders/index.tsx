import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, ChevronLeft, ChevronRight, Receipt } from 'lucide-react';

interface Order {
    id: string;
    order_no: string;
    status: string;
    payment_status: string;
    payment_method: string | null;
    total_amount: string | number;
    placed_at: string | null;
    items_count: number;
}

interface Props {
    orders: {
        data: Order[];
        links: { url: string | null; label: string; active: boolean }[];
        current_page: number;
        last_page: number;
    };
    cartCount: number;
}

const currency = new Intl.NumberFormat('en-NG', {
    style: 'currency',
    currency: 'NGN',
});

const statusStyles: Record<string, string> = {
    pending_payment: 'bg-amber-100 text-amber-800',
    paid: 'bg-sky-100 text-sky-800',
    processing: 'bg-indigo-100 text-indigo-800',
    ready: 'bg-violet-100 text-violet-800',
    fulfilled: 'bg-emerald-100 text-emerald-800',
    cancelled: 'bg-slate-200 text-slate-600',
    refunded: 'bg-rose-100 text-rose-800',
};

export default function PortalOrders({ orders }: Props) {
    return (
        <>
            <Head title="My orders" />

            <div className="min-h-screen bg-slate-50 px-4 py-8 sm:px-8">
                <div className="mx-auto max-w-4xl">
                    <div className="flex flex-wrap items-center justify-between gap-4">
                        <div>
                            <Link
                                href="/portal/shop"
                                className="flex items-center gap-2 text-sm font-semibold text-slate-600 hover:text-indigo-700"
                            >
                                <ArrowLeft className="size-4" /> Back to shop
                            </Link>
                            <h1 className="mt-3 text-3xl font-black tracking-tight text-slate-900">
                                My orders
                            </h1>
                            <p className="mt-1 text-sm text-slate-500">
                                Track payments and collection for every
                                purchase.
                            </p>
                        </div>
                    </div>

                    {orders.data.length === 0 ? (
                        <div className="mt-10 rounded-2xl border border-dashed border-slate-300 bg-white p-12 text-center">
                            <Receipt className="mx-auto size-10 text-slate-300" />
                            <p className="mt-3 font-semibold text-slate-700">
                                No orders yet
                            </p>
                            <Link
                                href="/portal/shop"
                                className="mt-5 inline-block rounded-lg bg-indigo-600 px-4 py-2 text-sm font-bold text-white hover:bg-indigo-700"
                            >
                                Start shopping
                            </Link>
                        </div>
                    ) : (
                        <ul className="mt-6 space-y-3">
                            {orders.data.map((order) => (
                                <li key={order.id}>
                                    <Link
                                        href={`/portal/orders/${order.id}`}
                                        className="flex flex-wrap items-center gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition hover:border-indigo-300 hover:shadow-md"
                                    >
                                        <div className="flex size-11 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600">
                                            <Receipt className="size-5" />
                                        </div>
                                        <div className="min-w-0 flex-1">
                                            <p className="font-bold text-slate-900">
                                                {order.order_no}
                                            </p>
                                            <p className="text-xs text-slate-500">
                                                {order.items_count} item(s)
                                                {order.placed_at
                                                    ? ` - ${new Date(order.placed_at).toLocaleString()}`
                                                    : ''}
                                            </p>
                                        </div>
                                        <span
                                            className={`rounded-full px-3 py-1 text-xs font-bold capitalize ${statusStyles[order.status] ?? 'bg-slate-100 text-slate-700'}`}
                                        >
                                            {order.status.replaceAll('_', ' ')}
                                        </span>
                                        <span className="text-sm font-black text-slate-900">
                                            {currency.format(
                                                Number(order.total_amount),
                                            )}
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}

                    {orders.last_page > 1 && (
                        <nav
                            className="mt-8 flex items-center justify-center gap-2"
                            aria-label="Pagination"
                        >
                            {orders.links.map((link, index) => (
                                <Link
                                    key={`${link.label}-${index}`}
                                    href={link.url ?? '#'}
                                    preserveScroll
                                    className={`flex items-center gap-1 rounded-lg px-3 py-2 text-sm font-semibold ${
                                        link.active
                                            ? 'bg-indigo-600 text-white'
                                            : link.url
                                              ? 'bg-white text-slate-600 ring-1 ring-slate-200 hover:text-indigo-700'
                                              : 'cursor-not-allowed bg-white text-slate-300 ring-1 ring-slate-100'
                                    }`}
                                >
                                    {link.label.includes('Previous') && (
                                        <ChevronLeft className="size-4" />
                                    )}
                                    {link.label
                                        .replace('&laquo;', '')
                                        .replace('&raquo;', '')
                                        .trim()}
                                    {link.label.includes('Next') && (
                                        <ChevronRight className="size-4" />
                                    )}
                                </Link>
                            ))}
                        </nav>
                    )}
                </div>
            </div>
        </>
    );
}
