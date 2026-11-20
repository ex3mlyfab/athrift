import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    CheckCircle2,
    Clock,
    MapPin,
    Printer,
    RotateCcw,
    Truck,
} from 'lucide-react';
import { useState } from 'react';

interface OrderItem {
    id: string;
    name: string | null;
    quantity: number;
    unit_price: number;
    subtotal: number;
}

interface Payment {
    method: string;
    amount: number;
    status: string;
    reference: string | null;
    confirmed_at: string | null;
}

interface ReturnRow {
    return_no: string;
    status: string;
    refund_amount: number;
    reason: string;
}

interface Order {
    id: string;
    order_no: string;
    status: string;
    payment_status: string;
    payment_method: string | null;
    sale_type: string;
    fulfilment_type: string;
    delivery_address: string | null;
    total_amount: number;
    delivery_fee: number;
    placed_at: string | null;
    fulfilled_at: string | null;
    notes: string | null;
    items: OrderItem[];
    payments: Payment[];
    returns: ReturnRow[];
}

interface Props {
    order: Order;
    returnable: Record<string, number>;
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
    dispatched: 'bg-cyan-100 text-cyan-800',
    fulfilled: 'bg-emerald-100 text-emerald-800',
    cancelled: 'bg-slate-200 text-slate-600',
    refunded: 'bg-rose-100 text-rose-800',
};

const timeline: { key: string; label: string }[] = [
    { key: 'pending_payment', label: 'Placed' },
    { key: 'paid', label: 'Paid' },
    { key: 'processing', label: 'Preparing' },
    { key: 'ready', label: 'Ready' },
    { key: 'dispatched', label: 'Dispatched' },
    { key: 'fulfilled', label: 'Completed' },
];

export default function PortalOrderShow({ order, returnable }: Props) {
    const { errors } = usePage().props as unknown as {
        errors: Record<string, string>;
    };
    const [quantities, setQuantities] = useState<Record<string, string>>({});
    const [reason, setReason] = useState('');

    const steps =
        order.fulfilment_type === 'delivery'
            ? timeline
            : timeline.filter((step) => step.key !== 'dispatched');
    const currentIndex = steps.findIndex((step) => step.key === order.status);
    const isCancelled =
        order.status === 'cancelled' || order.status === 'refunded';
    const canRequestReturn =
        order.status === 'fulfilled' &&
        Object.values(returnable).some((quantity) => quantity > 0);

    const submitReturn = (event: React.FormEvent) => {
        event.preventDefault();

        const items = Object.entries(quantities)
            .map(([saleItemId, quantity]) => ({
                sale_item_id: saleItemId,
                quantity: Number(quantity),
            }))
            .filter((item) => item.quantity > 0);

        router.post(
            `/portal/orders/${order.id}/returns`,
            { reason, items },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setQuantities({});
                    setReason('');
                },
            },
        );
    };

    return (
        <>
            <Head title={`Order ${order.order_no}`} />

            <div className="min-h-screen bg-slate-50 px-4 py-8 sm:px-8">
                <div className="mx-auto max-w-3xl">
                    <div className="flex items-center justify-between">
                        <Link
                            href="/portal/orders"
                            className="flex items-center gap-2 text-sm font-semibold text-slate-600 hover:text-indigo-700"
                        >
                            <ArrowLeft className="size-4" /> All orders
                        </Link>
                        <button
                            type="button"
                            onClick={() => window.print()}
                            className="flex items-center gap-2 rounded-full bg-white px-4 py-2 text-sm font-bold text-slate-700 ring-1 ring-slate-200 hover:text-indigo-700"
                        >
                            <Printer className="size-4" /> Print receipt
                        </button>
                    </div>

                    <div className="mt-5 overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
                        <div className="bg-gradient-to-br from-indigo-700 via-violet-700 to-fuchsia-600 px-6 py-7 text-white">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <p className="text-xs font-bold tracking-[0.2em] text-indigo-200 uppercase">
                                        Order
                                    </p>
                                    <h1 className="mt-1 text-2xl font-black">
                                        {order.order_no}
                                    </h1>
                                    <p className="mt-1 text-xs text-indigo-100">
                                        {order.placed_at
                                            ? new Date(
                                                  order.placed_at,
                                              ).toLocaleString()
                                            : ''}
                                    </p>
                                </div>
                                <div className="text-right">
                                    <span
                                        className={`inline-block rounded-full px-3 py-1 text-xs font-bold capitalize ${statusStyles[order.status] ?? 'bg-white/20 text-white'}`}
                                    >
                                        {order.status.replaceAll('_', ' ')}
                                    </span>
                                    <p className="mt-2 text-2xl font-black">
                                        {currency.format(order.total_amount)}
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div className="space-y-6 p-6">
                            {!isCancelled && (
                                <ol className="flex items-center justify-between gap-1">
                                    {steps.map((step, index) => {
                                        const done = currentIndex >= index;

                                        return (
                                            <li
                                                key={step.key}
                                                className="flex flex-1 flex-col items-center gap-1 text-center"
                                            >
                                                <span
                                                    className={`flex size-8 items-center justify-center rounded-full text-xs font-black ${done ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-400'}`}
                                                >
                                                    {done ? (
                                                        <CheckCircle2 className="size-4" />
                                                    ) : (
                                                        index + 1
                                                    )}
                                                </span>
                                                <span
                                                    className={`text-[10px] font-bold tracking-wide uppercase ${done ? 'text-indigo-700' : 'text-slate-400'}`}
                                                >
                                                    {step.label}
                                                </span>
                                            </li>
                                        );
                                    })}
                                </ol>
                            )}

                            <section>
                                <h2 className="text-xs font-black tracking-wide text-slate-500 uppercase">
                                    Items
                                </h2>
                                <ul className="mt-3 divide-y divide-slate-100">
                                    {order.items.map((item) => (
                                        <li
                                            key={item.id}
                                            className="flex items-center justify-between gap-3 py-3 text-sm"
                                        >
                                            <span className="font-semibold text-slate-800">
                                                {item.name ?? 'Product'}{' '}
                                                <span className="text-slate-400">
                                                    x{item.quantity}
                                                </span>
                                            </span>
                                            <span className="font-bold text-slate-900">
                                                {currency.format(item.subtotal)}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                                <div className="mt-2 flex justify-between border-t border-slate-100 pt-3 text-base">
                                    <span className="font-bold text-slate-900">
                                        Total
                                    </span>
                                    <span className="font-black text-indigo-700">
                                        {currency.format(order.total_amount)}
                                    </span>
                                </div>
                            </section>

                            <div className="grid gap-4 sm:grid-cols-2">
                                <section className="rounded-xl bg-slate-50 p-4">
                                    <h2 className="flex items-center gap-2 text-xs font-black tracking-wide text-slate-500 uppercase">
                                        <Clock className="size-3.5" /> Payment
                                    </h2>
                                    {order.payments.length === 0 ? (
                                        <p className="mt-2 text-sm text-slate-600">
                                            No payment recorded.
                                        </p>
                                    ) : (
                                        <ul className="mt-2 space-y-1 text-sm">
                                            {order.payments.map(
                                                (payment, index) => (
                                                    <li
                                                        key={index}
                                                        className="text-slate-700"
                                                    >
                                                        <span className="font-semibold capitalize">
                                                            {payment.method}
                                                        </span>{' '}
                                                        -{' '}
                                                        {currency.format(
                                                            payment.amount,
                                                        )}
                                                        <span className="ml-2 rounded-full bg-white px-2 py-0.5 text-[10px] font-bold text-slate-500 uppercase ring-1 ring-slate-200">
                                                            {payment.status}
                                                        </span>
                                                        {payment.reference && (
                                                            <span className="block text-xs text-slate-400">
                                                                Ref:{' '}
                                                                {
                                                                    payment.reference
                                                                }
                                                            </span>
                                                        )}
                                                    </li>
                                                ),
                                            )}
                                        </ul>
                                    )}
                                    <p className="mt-2 text-xs font-semibold text-slate-500 capitalize">
                                        Payment status: {order.payment_status}
                                    </p>
                                </section>

                                <section className="rounded-xl bg-slate-50 p-4">
                                    <h2 className="flex items-center gap-2 text-xs font-black tracking-wide text-slate-500 uppercase">
                                        {order.fulfilment_type ===
                                        'delivery' ? (
                                            <Truck className="size-3.5" />
                                        ) : (
                                            <MapPin className="size-3.5" />
                                        )}
                                        {order.fulfilment_type === 'delivery'
                                            ? 'Delivery'
                                            : 'Pickup'}
                                    </h2>
                                    <p className="mt-2 text-sm text-slate-700">
                                        {order.fulfilment_type === 'delivery'
                                            ? (order.delivery_address ??
                                              'Address on file')
                                            : 'Collect at the cooperative store when the order is ready.'}
                                    </p>
                                    {order.fulfilled_at && (
                                        <p className="mt-2 text-xs font-semibold text-emerald-700">
                                            Completed{' '}
                                            {new Date(
                                                order.fulfilled_at,
                                            ).toLocaleDateString()}
                                        </p>
                                    )}
                                </section>
                            </div>

                            {order.returns.length > 0 && (
                                <section>
                                    <h2 className="text-xs font-black tracking-wide text-slate-500 uppercase">
                                        Returns
                                    </h2>
                                    <ul className="mt-2 space-y-2 text-sm">
                                        {order.returns.map((row) => (
                                            <li
                                                key={row.return_no}
                                                className="rounded-lg bg-rose-50 px-3 py-2 text-rose-800"
                                            >
                                                <span className="font-bold">
                                                    {row.return_no}
                                                </span>{' '}
                                                - {row.status} -{' '}
                                                {currency.format(
                                                    row.refund_amount,
                                                )}
                                                <span className="block text-xs">
                                                    {row.reason}
                                                </span>
                                            </li>
                                        ))}
                                    </ul>
                                </section>
                            )}

                            {canRequestReturn && (
                                <section className="rounded-xl border border-amber-200 bg-amber-50/60 p-4">
                                    <h2 className="flex items-center gap-2 text-xs font-black tracking-wide text-amber-800 uppercase">
                                        <RotateCcw className="size-3.5" />{' '}
                                        Request a return
                                    </h2>
                                    <p className="mt-1 text-xs text-amber-700">
                                        Tell us which items are coming back.
                                        Staff will approve the refund.
                                    </p>

                                    {errors.return && (
                                        <p className="mt-2 rounded-lg bg-rose-100 px-3 py-2 text-xs font-semibold text-rose-800">
                                            {errors.return}
                                        </p>
                                    )}

                                    <form
                                        onSubmit={submitReturn}
                                        className="mt-3 space-y-3"
                                    >
                                        <ul className="space-y-2">
                                            {order.items
                                                .filter(
                                                    (item) =>
                                                        (returnable[item.id] ??
                                                            0) > 0,
                                                )
                                                .map((item) => (
                                                    <li
                                                        key={item.id}
                                                        className="flex items-center justify-between gap-3 text-sm"
                                                    >
                                                        <span className="font-semibold text-slate-800">
                                                            {item.name ??
                                                                'Product'}{' '}
                                                            <span className="text-slate-500">
                                                                (
                                                                {
                                                                    returnable[
                                                                        item.id
                                                                    ]
                                                                }{' '}
                                                                returnable)
                                                            </span>
                                                        </span>
                                                        <input
                                                            type="number"
                                                            min={0}
                                                            max={
                                                                returnable[
                                                                    item.id
                                                                ]
                                                            }
                                                            value={
                                                                quantities[
                                                                    item.id
                                                                ] ?? ''
                                                            }
                                                            placeholder="0"
                                                            onChange={(event) =>
                                                                setQuantities(
                                                                    (
                                                                        current,
                                                                    ) => ({
                                                                        ...current,
                                                                        [item.id]:
                                                                            event
                                                                                .target
                                                                                .value,
                                                                    }),
                                                                )
                                                            }
                                                            className="h-9 w-20 rounded-lg border border-amber-300 bg-white px-2 text-right text-sm font-semibold text-slate-900 focus:border-amber-500 focus:ring-2 focus:ring-amber-500/30 focus:outline-none"
                                                        />
                                                    </li>
                                                ))}
                                        </ul>
                                        <textarea
                                            value={reason}
                                            onChange={(event) =>
                                                setReason(event.target.value)
                                            }
                                            rows={2}
                                            placeholder="Why are you returning these items?"
                                            className="w-full rounded-lg border border-amber-300 bg-white px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-amber-500 focus:ring-2 focus:ring-amber-500/30 focus:outline-none"
                                        />
                                        <button
                                            type="submit"
                                            className="inline-flex h-10 w-full items-center justify-center gap-2 rounded-lg bg-amber-600 px-4 text-sm font-bold text-white transition hover:bg-amber-700 focus-visible:ring-2 focus-visible:ring-amber-500 focus-visible:ring-offset-2 focus-visible:outline-none active:scale-[0.98]"
                                        >
                                            <RotateCcw className="size-4" />{' '}
                                            Submit return request
                                        </button>
                                    </form>
                                </section>
                            )}

                            {order.notes && (
                                <p className="text-xs text-slate-500">
                                    <span className="font-bold tracking-wide text-slate-400 uppercase">
                                        Note:{' '}
                                    </span>
                                    {order.notes}
                                </p>
                            )}
                        </div>
                    </div>
                </div>
            </div>
        </>
    );
}
