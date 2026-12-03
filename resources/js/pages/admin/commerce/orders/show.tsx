import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    BadgeCheck,
    Banknote,
    CircleSlash,
    Printer,
    Receipt,
    RotateCcw,
    Truck,
} from 'lucide-react';
import { useState } from 'react';
import AdminLayout from '@/layouts/AdminLayout';

function newIdempotencyKey(): string {
    if (
        typeof crypto !== 'undefined' &&
        typeof crypto.randomUUID === 'function'
    ) {
        return crypto.randomUUID();
    }

    return `${Date.now()}-${Math.random().toString(16).slice(2)}`;
}

interface OrderItem {
    id: string;
    product: string | null;
    sku: string | null;
    quantity: number;
    unit_price: number;
    subtotal: number;
    batch_id: string | null;
}

interface Payment {
    id: string;
    method: string;
    amount: number;
    status: string;
    reference: string | null;
    confirmed_by: string | null;
    confirmed_at: string | null;
}

interface ReceivableAllocation {
    id: string;
    type: string;
    amount: number;
    created_at: string | null;
}

interface Receivable {
    reference: string;
    amount: number;
    settled_amount: number;
    outstanding: number;
    status: string;
    allocations: ReceivableAllocation[];
}

interface ReturnLine {
    id: string;
    product: string | null;
    quantity: number;
    unit_price: number;
    restock: boolean;
}

interface SaleReturn {
    id: string;
    return_no: string;
    reason: string;
    status: string;
    refund_method: string | null;
    refund_amount: number;
    items: ReturnLine[];
}

interface TimelineEntry {
    id: string;
    action: string;
    actor_type: string;
    new_values: Record<string, unknown> | null;
    occurred_at: string | null;
}

interface Order {
    id: string;
    order_no: string;
    channel: string;
    sale_type: string;
    status: string;
    payment_status: string;
    payment_method: string | null;
    total_amount: number;
    subtotal: number;
    discount_total: number;
    delivery_fee: number;
    fulfilment_type: string;
    delivery_address: string | null;
    notes: string | null;
    placed_at: string | null;
    customer_name: string | null;
    customer_phone: string | null;
    member: { id: string; name: string; email: string } | null;
    processor: { name: string } | null;
    loan: {
        id: string;
        total_payable: number;
        balance: number;
        status: string;
    } | null;
    items: OrderItem[];
    payments: Payment[];
    receivable: Receivable | null;
    returns: SaleReturn[];
    returnable: Record<string, number>;
    timeline: TimelineEntry[];
}

interface Props {
    order: Order;
    can: {
        manage: boolean;
        approve: boolean;
        approve_loan: boolean;
        request_return: boolean;
    };
}

const currency = new Intl.NumberFormat('en-NG', {
    style: 'currency',
    currency: 'NGN',
});

const STATUS_STYLES: Record<string, string> = {
    pending_payment: 'bg-amber-50 text-amber-700 border-amber-200',
    paid: 'bg-sky-50 text-sky-700 border-sky-200',
    processing: 'bg-indigo-50 text-indigo-700 border-indigo-200',
    ready: 'bg-violet-50 text-violet-700 border-violet-200',
    dispatched: 'bg-cyan-50 text-cyan-700 border-cyan-200',
    fulfilled: 'bg-emerald-50 text-emerald-700 border-emerald-200',
    cancelled: 'bg-red-50 text-red-700 border-red-200',
    refunded: 'bg-rose-50 text-rose-700 border-rose-200',
    open: 'bg-amber-50 text-amber-700 border-amber-200',
    settled: 'bg-emerald-50 text-emerald-700 border-emerald-200',
};

function StatusBadge({ status }: { status: string }) {
    return (
        <span
            className={`inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-semibold capitalize ${STATUS_STYLES[status] ?? 'border-slate-200 bg-slate-100 text-slate-700'}`}
        >
            {status.replace('_', ' ')}
        </span>
    );
}

function timelineLabel(action: string): string {
    const labels: Record<string, string> = {
        'order.placed': 'Order placed',
        'order.payment.confirmed': 'Payment confirmed',
        'order.credit.partial': 'Partial credit payment',
        'order.cancelled': 'Order cancelled',
        'order.refunded': 'Order refunded',
        'order.status.pending_payment': 'Moved to pending payment',
        'order.status.paid': 'Marked as paid',
        'order.status.processing': 'Processing started',
        'order.status.ready': 'Ready for pickup / dispatch',
        'order.status.dispatched': 'Dispatched',
        'order.status.fulfilled': 'Fulfilled',
        'order.status.cancelled': 'Moved to cancelled',
        'order.status.refunded': 'Moved to refunded',
    };

    return labels[action] ?? action.replaceAll('.', ' ');
}

interface ReturnLineDraft {
    sale_item_id: string;
    name: string | null;
    max: number;
    quantity: number;
    restock: boolean;
}

const REFUND_METHODS = [
    { value: 'cash', label: 'Cash' },
    { value: 'bank', label: 'Bank transfer' },
    { value: 'savings', label: 'Member savings' },
    { value: 'credit_note', label: 'Credit note' },
    { value: 'loan', label: 'Reduce loan balance' },
];

function refundMethodsForOrder(order: Order): typeof REFUND_METHODS {
    return REFUND_METHODS.filter((option) => {
        if (order.sale_type === 'LOAN') {
            return option.value === 'loan';
        }

        if (order.sale_type === 'CREDIT') {
            return (
                option.value === 'credit_note' ||
                (option.value === 'savings' && order.payment_status === 'paid')
            );
        }

        return option.value !== 'loan';
    });
}

function defaultRefundMethod(order: Order): string {
    if (order.sale_type === 'LOAN') {
        return 'loan';
    }

    return order.sale_type === 'CREDIT' ? 'credit_note' : 'cash';
}

function ReturnRequestForm({ order }: { order: Order }) {
    const { errors } = usePage().props as unknown as {
        errors: Record<string, string>;
    };
    const [reason, setReason] = useState('');
    const [method, setMethod] = useState(defaultRefundMethod(order));
    const availableMethods = refundMethodsForOrder(order);
    const [processing, setProcessing] = useState(false);
    const [lines, setLines] = useState<ReturnLineDraft[]>(() =>
        order.items
            .filter((item) => (order.returnable[item.id] ?? 0) > 0)
            .map((item) => ({
                sale_item_id: item.id,
                name: item.product,
                max: order.returnable[item.id] ?? 0,
                quantity: 0,
                restock: true,
            })),
    );

    const selected = lines.filter((line) => line.quantity > 0);
    const fieldError =
        errors.order ??
        errors.reason ??
        errors.items ??
        Object.entries(errors).find(([key]) => key.startsWith('items.'))?.[1];

    const setQuantity = (saleItemId: string, value: string) => {
        const quantity = Math.max(0, Number.parseInt(value || '0', 10) || 0);

        setLines((previous) =>
            previous.map((line) =>
                line.sale_item_id === saleItemId
                    ? { ...line, quantity: Math.min(quantity, line.max) }
                    : line,
            ),
        );
    };

    const toggleRestock = (saleItemId: string) => {
        setLines((previous) =>
            previous.map((line) =>
                line.sale_item_id === saleItemId
                    ? { ...line, restock: !line.restock }
                    : line,
            ),
        );
    };

    const submit = (event: React.FormEvent) => {
        event.preventDefault();

        if (selected.length === 0 || reason.trim() === '') {
            return;
        }

        setProcessing(true);
        router.post(
            `/admin/commerce/orders/${order.id}/returns`,
            {
                reason,
                refund_method: method,
                items: selected.map((line) => ({
                    sale_item_id: line.sale_item_id,
                    quantity: line.quantity,
                    restock: line.restock,
                })),
            },
            { preserveScroll: true, onFinish: () => setProcessing(false) },
        );
    };

    if (lines.length === 0) {
        return (
            <div className="border-t border-slate-200 pt-4">
                <p className="text-sm text-slate-500">
                    Every item on this order has already been returned.
                </p>
            </div>
        );
    }

    return (
        <form
            onSubmit={submit}
            className="space-y-3 border-t border-slate-200 pt-4"
        >
            <div>
                <h3 className="text-sm font-semibold text-slate-900">
                    Request a return
                </h3>
                <p className="mt-1 text-xs text-slate-500">
                    Raise a refund request for all or part of this order.
                </p>
            </div>

            <ul className="space-y-2">
                {lines.map((line) => (
                    <li
                        key={line.sale_item_id}
                        className="rounded-lg border border-slate-200 p-3"
                    >
                        <div className="flex items-center justify-between gap-2">
                            <p className="text-sm font-medium text-slate-900">
                                {line.name ?? 'Product'}
                            </p>
                            <span className="text-xs text-slate-500">
                                {line.max} returnable
                            </span>
                        </div>
                        <div className="mt-2 flex items-center gap-3">
                            <label className="flex items-center gap-2 text-xs font-medium text-slate-600">
                                Qty
                                <input
                                    type="number"
                                    min={0}
                                    max={line.max}
                                    value={line.quantity}
                                    onChange={(event) =>
                                        setQuantity(
                                            line.sale_item_id,
                                            event.target.value,
                                        )
                                    }
                                    className="h-9 w-20 rounded-lg border border-slate-300 px-2 text-sm text-slate-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/30 focus:outline-none"
                                />
                            </label>
                            <label className="flex items-center gap-2 text-xs font-medium text-slate-600">
                                <input
                                    type="checkbox"
                                    checked={line.restock}
                                    onChange={() =>
                                        toggleRestock(line.sale_item_id)
                                    }
                                    className="h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-2 focus:ring-indigo-500/40"
                                />
                                Restock
                            </label>
                        </div>
                    </li>
                ))}
            </ul>

            <div>
                <label
                    className="block text-sm font-medium text-slate-700"
                    htmlFor="return-method"
                >
                    Refund method
                </label>
                <select
                    id="return-method"
                    value={method}
                    onChange={(event) => setMethod(event.target.value)}
                    className="mt-1 h-9 w-full rounded-lg border border-slate-300 bg-white px-2 text-sm text-slate-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/30 focus:outline-none"
                >
                    {availableMethods.map((option) => (
                        <option key={option.value} value={option.value}>
                            {option.label}
                        </option>
                    ))}
                </select>
                {order.sale_type === 'CREDIT' &&
                    order.payment_status !== 'paid' && (
                        <p className="mt-1 text-xs text-slate-600">
                            Unpaid or part-paid credit sales must be returned as
                            a credit note.
                        </p>
                    )}
            </div>

            <div>
                <label
                    className="block text-sm font-medium text-slate-700"
                    htmlFor="return-reason"
                >
                    Reason
                </label>
                <textarea
                    id="return-reason"
                    value={reason}
                    onChange={(event) => setReason(event.target.value)}
                    rows={2}
                    className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/30 focus:outline-none"
                    placeholder="Why is this being returned?"
                />
            </div>

            {fieldError && <p className="text-sm text-red-700">{fieldError}</p>}

            <button
                type="submit"
                disabled={
                    processing || selected.length === 0 || reason.trim() === ''
                }
                className="inline-flex h-10 w-full items-center justify-center gap-2 rounded-lg border border-amber-300 bg-amber-50 px-4 text-sm font-semibold text-amber-800 transition hover:bg-amber-100 focus-visible:ring-2 focus-visible:ring-amber-500 focus-visible:ring-offset-2 focus-visible:outline-none active:scale-[0.98] disabled:pointer-events-none disabled:opacity-60"
            >
                <RotateCcw className="h-4 w-4" /> Request return
            </button>
        </form>
    );
}

export default function OrderShow({ order, can }: Props) {
    const { errors } = usePage().props as unknown as {
        errors: Record<string, string>;
    };

    const referenceForm = useForm({
        reference: '',
        amount: '',
        idempotency_key: newIdempotencyKey(),
    });
    const cancelForm = useForm({ reason: '' });
    const refundForm = useForm({ reason: '' });
    const rejectLoanForm = useForm({ reason: '' });

    const pendingPayment = order.payments.find(
        (payment) => payment.status === 'pending',
    );

    const isSettled = [
        'paid',
        'processing',
        'ready',
        'dispatched',
        'fulfilled',
    ].includes(order.status);
    const canConfirmPayment =
        can.manage &&
        order.payment_method !== 'loan' &&
        !['cancelled', 'refunded'].includes(order.status) &&
        (order.status === 'pending_payment' ||
            (order.sale_type === 'CREDIT' && order.payment_status !== 'paid'));
    const canApproveLoan =
        can.approve_loan &&
        order.payment_method === 'loan' &&
        order.status === 'pending_payment';
    const canCancel =
        can.manage &&
        !['cancelled', 'refunded', 'fulfilled'].includes(order.status);
    const canRefund = can.approve && isSettled && order.sale_type !== 'LOAN';
    const canMarkReady = can.manage && order.status === 'processing';
    const canDispatch =
        can.manage &&
        order.status === 'ready' &&
        order.fulfilment_type === 'delivery';
    const canFulfilPickup =
        can.manage &&
        order.status === 'ready' &&
        order.fulfilment_type === 'pickup';
    const canFulfilDelivery = can.manage && order.status === 'dispatched';
    const hasFulfilmentAction =
        canMarkReady || canDispatch || canFulfilPickup || canFulfilDelivery;

    const postAction = (path: string) => {
        router.post(
            `/admin/commerce/orders/${order.id}/${path}`,
            {},
            { preserveScroll: true },
        );
    };

    const confirmPayment = (event: React.FormEvent) => {
        event.preventDefault();
        referenceForm.post(
            `/admin/commerce/orders/${order.id}/confirm-payment`,
            {
                preserveScroll: true,
                onSuccess: () => {
                    referenceForm.reset('reference', 'amount');
                    referenceForm.setData(
                        'idempotency_key',
                        newIdempotencyKey(),
                    );
                },
            },
        );
    };

    const cancelOrder = (event: React.FormEvent) => {
        event.preventDefault();
        cancelForm.post(`/admin/commerce/orders/${order.id}/cancel`, {
            preserveScroll: true,
        });
    };

    const refundOrder = (event: React.FormEvent) => {
        event.preventDefault();
        refundForm.post(`/admin/commerce/orders/${order.id}/refund`, {
            preserveScroll: true,
        });
    };

    const approveLoan = () => {
        router.post(
            `/admin/commerce/orders/${order.id}/approve-loan`,
            {},
            { preserveScroll: true },
        );
    };

    const rejectLoan = (event: React.FormEvent) => {
        event.preventDefault();
        rejectLoanForm.post(`/admin/commerce/orders/${order.id}/reject-loan`, {
            preserveScroll: true,
        });
    };

    return (
        <>
            <Head title={`Order ${order.order_no}`} />

            <div className="space-y-6">
                <header className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <Link
                            href="/admin/commerce/orders"
                            className="inline-flex items-center gap-1 text-sm font-semibold text-indigo-700 hover:text-indigo-900"
                        >
                            <ArrowLeft className="h-4 w-4" /> Back to orders
                        </Link>
                        <h1 className="mt-2 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">
                            {order.order_no}
                        </h1>
                        <div className="mt-3 flex flex-wrap items-center gap-2">
                            <StatusBadge status={order.status} />
                            <span className="rounded-full border border-slate-200 bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700 capitalize">
                                {order.channel === 'portal'
                                    ? 'Member portal'
                                    : 'Counter (POS)'}
                            </span>
                            <span className="rounded-full border border-slate-200 bg-white px-2.5 py-0.5 text-xs font-semibold text-slate-700 capitalize">
                                {order.payment_status} payment
                            </span>
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={() => window.print()}
                        className="inline-flex h-10 items-center gap-2 rounded-lg border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 focus-visible:outline-none"
                    >
                        <Printer className="h-4 w-4" /> Print receipt
                    </button>
                </header>

                {(errors.order || errors.return || errors.items) && (
                    <div className="rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">
                        {errors.order ?? errors.return ?? errors.items}
                    </div>
                )}

                <div className="grid gap-6 lg:grid-cols-3">
                    <div className="space-y-6 lg:col-span-2">
                        <section className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                            <div className="flex items-center gap-2 border-b border-slate-200 px-5 py-4">
                                <Receipt className="h-5 w-5 text-indigo-600" />
                                <h2 className="text-base font-semibold text-slate-900">
                                    Items
                                </h2>
                            </div>
                            <table className="w-full text-left text-sm">
                                <thead className="border-b border-slate-200 bg-slate-50 text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                    <tr>
                                        <th className="px-5 py-3">Product</th>
                                        <th className="px-5 py-3 text-right">
                                            Qty
                                        </th>
                                        <th className="px-5 py-3 text-right">
                                            Unit price
                                        </th>
                                        <th className="px-5 py-3 text-right">
                                            Subtotal
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {order.items.map((item) => (
                                        <tr key={item.id}>
                                            <td className="px-5 py-3">
                                                <p className="font-medium text-slate-900">
                                                    {item.product ??
                                                        'Product removed'}
                                                </p>
                                                <p className="text-xs text-slate-500">
                                                    {item.sku ?? '—'}
                                                    {item.batch_id
                                                        ? ' · batch allocated'
                                                        : ''}
                                                </p>
                                            </td>
                                            <td className="px-5 py-3 text-right text-slate-700">
                                                {item.quantity}
                                            </td>
                                            <td className="px-5 py-3 text-right text-slate-700">
                                                {currency.format(
                                                    item.unit_price,
                                                )}
                                            </td>
                                            <td className="px-5 py-3 text-right font-semibold text-slate-900">
                                                {currency.format(item.subtotal)}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                                <tfoot className="border-t border-slate-200 bg-slate-50 text-sm">
                                    <tr>
                                        <td
                                            colSpan={3}
                                            className="px-5 py-2 text-right text-slate-600"
                                        >
                                            Subtotal
                                        </td>
                                        <td className="px-5 py-2 text-right font-medium text-slate-800">
                                            {currency.format(order.subtotal)}
                                        </td>
                                    </tr>
                                    {order.delivery_fee > 0 && (
                                        <tr>
                                            <td
                                                colSpan={3}
                                                className="px-5 py-2 text-right text-slate-600"
                                            >
                                                Delivery
                                            </td>
                                            <td className="px-5 py-2 text-right font-medium text-slate-800">
                                                {currency.format(
                                                    order.delivery_fee,
                                                )}
                                            </td>
                                        </tr>
                                    )}
                                    <tr>
                                        <td
                                            colSpan={3}
                                            className="px-5 py-3 text-right text-base font-semibold text-slate-900"
                                        >
                                            Total
                                        </td>
                                        <td className="px-5 py-3 text-right text-base font-bold text-slate-900">
                                            {currency.format(
                                                order.total_amount,
                                            )}
                                        </td>
                                    </tr>
                                </tfoot>
                            </table>
                        </section>

                        <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                            <h2 className="text-base font-semibold text-slate-900">
                                Timeline
                            </h2>
                            <ol className="mt-4 space-y-4 border-l-2 border-slate-200 pl-4">
                                {order.timeline.map((entry) => (
                                    <li key={entry.id} className="relative">
                                        <span className="absolute top-1.5 -left-[21px] h-2.5 w-2.5 rounded-full bg-indigo-600 ring-4 ring-white" />
                                        <p className="text-sm font-semibold text-slate-900">
                                            {timelineLabel(entry.action)}
                                        </p>
                                        <p className="text-xs text-slate-500">
                                            {entry.occurred_at
                                                ? new Date(
                                                      entry.occurred_at,
                                                  ).toLocaleString('en-NG')
                                                : 'Unknown time'}
                                            {' · '}
                                            {entry.actor_type}
                                        </p>
                                    </li>
                                ))}
                                {order.timeline.length === 0 && (
                                    <li className="text-sm text-slate-500">
                                        No activity recorded yet.
                                    </li>
                                )}
                            </ol>
                        </section>

                        {order.returns.length > 0 && (
                            <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                                <h2 className="text-base font-semibold text-slate-900">
                                    Returns
                                </h2>
                                <div className="mt-3 space-y-3">
                                    {order.returns.map((saleReturn) => (
                                        <div
                                            key={saleReturn.id}
                                            className="rounded-lg border border-slate-200 p-3"
                                        >
                                            <div className="flex items-center justify-between">
                                                <p className="font-semibold text-slate-900">
                                                    {saleReturn.return_no}
                                                </p>
                                                <StatusBadge
                                                    status={saleReturn.status}
                                                />
                                            </div>
                                            <p className="mt-1 text-sm text-slate-600">
                                                {saleReturn.reason}
                                            </p>
                                            <p className="mt-1 text-xs text-slate-500">
                                                Refund{' '}
                                                {currency.format(
                                                    saleReturn.refund_amount,
                                                )}{' '}
                                                via{' '}
                                                {saleReturn.refund_method ??
                                                    'pending method'}
                                            </p>
                                        </div>
                                    ))}
                                </div>
                            </section>
                        )}
                    </div>

                    <aside className="space-y-6">
                        <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                            <h2 className="text-base font-semibold text-slate-900">
                                Customer
                            </h2>
                            <dl className="mt-3 space-y-2 text-sm">
                                <div>
                                    <dt className="text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                        Name
                                    </dt>
                                    <dd className="font-medium text-slate-900">
                                        {order.member?.name ??
                                            order.customer_name ??
                                            'Walk-in customer'}
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                        Contact
                                    </dt>
                                    <dd className="text-slate-700">
                                        {order.member?.email ??
                                            order.customer_phone ??
                                            '—'}
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                        Fulfilment
                                    </dt>
                                    <dd className="flex items-center gap-1 text-slate-700 capitalize">
                                        <Truck className="h-4 w-4 text-slate-400" />{' '}
                                        {order.fulfilment_type}
                                    </dd>
                                </div>
                                {order.delivery_address && (
                                    <div>
                                        <dt className="text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                            Delivery address
                                        </dt>
                                        <dd className="text-slate-700">
                                            {order.delivery_address}
                                        </dd>
                                    </div>
                                )}
                                {order.processor && (
                                    <div>
                                        <dt className="text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                            Processed by
                                        </dt>
                                        <dd className="text-slate-700">
                                            {order.processor.name}
                                        </dd>
                                    </div>
                                )}
                            </dl>
                        </section>

                        <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                            <h2 className="text-base font-semibold text-slate-900">
                                Payments
                            </h2>
                            <div className="mt-3 space-y-3">
                                {order.payments.map((payment) => (
                                    <div
                                        key={payment.id}
                                        className="rounded-lg border border-slate-200 p-3"
                                    >
                                        <div className="flex items-center justify-between">
                                            <p className="font-semibold text-slate-900 capitalize">
                                                {payment.method}
                                            </p>
                                            <StatusBadge
                                                status={payment.status}
                                            />
                                        </div>
                                        <p className="mt-1 text-sm font-medium text-slate-800">
                                            {currency.format(payment.amount)}
                                        </p>
                                        <p className="text-xs text-slate-500">
                                            {payment.reference
                                                ? `Ref ${payment.reference}`
                                                : 'No bank reference'}
                                            {payment.confirmed_at
                                                ? ` · ${new Date(payment.confirmed_at).toLocaleString('en-NG')}`
                                                : ''}
                                        </p>
                                    </div>
                                ))}
                                {order.payments.length === 0 && (
                                    <p className="text-sm text-slate-500">
                                        No payment recorded.
                                    </p>
                                )}
                                {order.loan && (
                                    <div className="rounded-lg border border-indigo-200 bg-indigo-50 p-3 text-sm">
                                        <p className="font-semibold text-indigo-900">
                                            Loan funded order
                                        </p>
                                        <p className="text-indigo-700">
                                            Payable{' '}
                                            {currency.format(
                                                order.loan.total_payable,
                                            )}{' '}
                                            · Balance{' '}
                                            {currency.format(
                                                order.loan.balance,
                                            )}
                                        </p>
                                    </div>
                                )}
                            </div>
                        </section>

                        {order.receivable && (
                            <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                                <div className="flex items-center justify-between">
                                    <h2 className="text-base font-semibold text-slate-900">
                                        Member receivable
                                    </h2>
                                    <StatusBadge
                                        status={order.receivable.status}
                                    />
                                </div>
                                <div className="mt-3 grid gap-3 sm:grid-cols-3">
                                    <div>
                                        <p className="text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                            Charged
                                        </p>
                                        <p className="font-semibold text-slate-900">
                                            {currency.format(
                                                order.receivable.amount,
                                            )}
                                        </p>
                                    </div>
                                    <div>
                                        <p className="text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                            Settled
                                        </p>
                                        <p className="font-semibold text-slate-900">
                                            {currency.format(
                                                order.receivable.settled_amount,
                                            )}
                                        </p>
                                    </div>
                                    <div>
                                        <p className="text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                            Outstanding
                                        </p>
                                        <p className="font-semibold text-slate-900">
                                            {currency.format(
                                                order.receivable.outstanding,
                                            )}
                                        </p>
                                    </div>
                                </div>
                                <p className="mt-2 text-xs text-slate-500">
                                    Register {order.receivable.reference}
                                </p>
                                {order.receivable.allocations.length > 0 ? (
                                    <ul className="mt-3 space-y-2">
                                        {order.receivable.allocations.map(
                                            (allocation) => (
                                                <li
                                                    key={allocation.id}
                                                    className="flex items-center justify-between rounded-lg border border-slate-200 px-3 py-2 text-sm"
                                                >
                                                    <span className="text-slate-700 capitalize">
                                                        {allocation.type}
                                                    </span>
                                                    <span className="font-semibold text-slate-900">
                                                        {currency.format(
                                                            allocation.amount,
                                                        )}
                                                    </span>
                                                    <span className="text-xs text-slate-500">
                                                        {allocation.created_at
                                                            ? new Date(
                                                                  allocation.created_at,
                                                              ).toLocaleDateString(
                                                                  'en-NG',
                                                              )
                                                            : ''}
                                                    </span>
                                                </li>
                                            ),
                                        )}
                                    </ul>
                                ) : (
                                    <p className="mt-3 text-sm text-slate-500">
                                        No settlement or return applied yet.
                                    </p>
                                )}
                            </section>
                        )}

                        {(canConfirmPayment ||
                            canApproveLoan ||
                            canCancel ||
                            canRefund ||
                            hasFulfilmentAction ||
                            can.request_return) && (
                            <section className="space-y-4 rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                                <h2 className="text-base font-semibold text-slate-900">
                                    Actions
                                </h2>

                                {hasFulfilmentAction && (
                                    <div className="space-y-2">
                                        {canMarkReady && (
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    postAction('ready')
                                                }
                                                className="inline-flex h-10 w-full items-center justify-center gap-2 rounded-lg bg-violet-600 px-4 text-sm font-semibold text-white transition hover:bg-violet-700 focus-visible:ring-2 focus-visible:ring-violet-500 focus-visible:ring-offset-2 focus-visible:outline-none active:scale-[0.98]"
                                            >
                                                <BadgeCheck className="h-4 w-4" />{' '}
                                                Mark ready
                                            </button>
                                        )}
                                        {canDispatch && (
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    postAction('dispatch')
                                                }
                                                className="inline-flex h-10 w-full items-center justify-center gap-2 rounded-lg bg-cyan-600 px-4 text-sm font-semibold text-white transition hover:bg-cyan-700 focus-visible:ring-2 focus-visible:ring-cyan-500 focus-visible:ring-offset-2 focus-visible:outline-none active:scale-[0.98]"
                                            >
                                                <Truck className="h-4 w-4" />{' '}
                                                Dispatch delivery
                                            </button>
                                        )}
                                        {(canFulfilPickup ||
                                            canFulfilDelivery) && (
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    postAction('fulfil')
                                                }
                                                className="inline-flex h-10 w-full items-center justify-center gap-2 rounded-lg bg-emerald-600 px-4 text-sm font-semibold text-white transition hover:bg-emerald-700 focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2 focus-visible:outline-none active:scale-[0.98]"
                                            >
                                                <BadgeCheck className="h-4 w-4" />{' '}
                                                {canFulfilDelivery
                                                    ? 'Mark delivered'
                                                    : 'Mark collected'}
                                            </button>
                                        )}
                                    </div>
                                )}

                                {canConfirmPayment && (
                                    <form
                                        onSubmit={confirmPayment}
                                        className="space-y-2"
                                    >
                                        {order.sale_type === 'CREDIT' && (
                                            <div className="space-y-1">
                                                <label
                                                    className="block text-sm font-medium text-slate-700"
                                                    htmlFor="settlement-amount"
                                                >
                                                    Amount received
                                                </label>
                                                <input
                                                    id="settlement-amount"
                                                    type="number"
                                                    min="0.01"
                                                    step="0.01"
                                                    value={
                                                        referenceForm.data
                                                            .amount
                                                    }
                                                    onChange={(event) =>
                                                        referenceForm.setData(
                                                            'amount',
                                                            event.target.value,
                                                        )
                                                    }
                                                    className="h-10 w-full rounded-lg border border-slate-300 px-3 text-sm text-slate-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/30 focus:outline-none"
                                                    placeholder={
                                                        pendingPayment
                                                            ? `Full balance ${currency.format(pendingPayment.amount)}`
                                                            : 'Full outstanding balance'
                                                    }
                                                />
                                                <p className="text-xs text-slate-500">
                                                    Leave blank to settle the
                                                    full outstanding balance.
                                                </p>
                                                {referenceForm.errors
                                                    .amount && (
                                                    <p className="text-sm text-red-700">
                                                        {
                                                            referenceForm.errors
                                                                .amount
                                                        }
                                                    </p>
                                                )}
                                            </div>
                                        )}
                                        <label
                                            className="block text-sm font-medium text-slate-700"
                                            htmlFor="reference"
                                        >
                                            Bank / transfer reference
                                        </label>
                                        <input
                                            id="reference"
                                            value={referenceForm.data.reference}
                                            onChange={(event) =>
                                                referenceForm.setData(
                                                    'reference',
                                                    event.target.value,
                                                )
                                            }
                                            className="h-10 w-full rounded-lg border border-slate-300 px-3 text-sm text-slate-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/30 focus:outline-none"
                                            placeholder="e.g. TRX-8891"
                                        />
                                        {referenceForm.errors.reference && (
                                            <p className="text-sm text-red-700">
                                                {referenceForm.errors.reference}
                                            </p>
                                        )}
                                        <button
                                            type="submit"
                                            disabled={referenceForm.processing}
                                            className="inline-flex h-10 w-full items-center justify-center gap-2 rounded-lg bg-indigo-600 px-4 text-sm font-semibold text-white transition hover:bg-indigo-700 active:scale-[0.98] disabled:pointer-events-none disabled:opacity-60"
                                        >
                                            <BadgeCheck className="h-4 w-4" />{' '}
                                            Confirm payment
                                        </button>
                                    </form>
                                )}

                                {canApproveLoan && (
                                    <div className="space-y-2">
                                        <button
                                            type="button"
                                            onClick={approveLoan}
                                            className="inline-flex h-10 w-full items-center justify-center gap-2 rounded-lg bg-emerald-600 px-4 text-sm font-semibold text-white transition hover:bg-emerald-700 focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2 focus-visible:outline-none active:scale-[0.98]"
                                        >
                                            <BadgeCheck className="h-4 w-4" />{' '}
                                            Approve loan &amp; settle order
                                        </button>
                                        <form
                                            onSubmit={rejectLoan}
                                            className="space-y-2 border-t border-slate-200 pt-4"
                                        >
                                            <label
                                                className="block text-sm font-medium text-slate-700"
                                                htmlFor="loan-reject-reason"
                                            >
                                                Rejection reason
                                            </label>
                                            <textarea
                                                id="loan-reject-reason"
                                                value={
                                                    rejectLoanForm.data.reason
                                                }
                                                onChange={(event) =>
                                                    rejectLoanForm.setData(
                                                        'reason',
                                                        event.target.value,
                                                    )
                                                }
                                                rows={2}
                                                className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-red-500 focus:ring-2 focus:ring-red-500/30 focus:outline-none"
                                                placeholder="Required for the audit trail"
                                            />
                                            {rejectLoanForm.errors.reason && (
                                                <p className="text-sm text-red-700">
                                                    {
                                                        rejectLoanForm.errors
                                                            .reason
                                                    }
                                                </p>
                                            )}
                                            <button
                                                type="submit"
                                                disabled={
                                                    rejectLoanForm.processing ||
                                                    rejectLoanForm.data.reason.trim() ===
                                                        ''
                                                }
                                                className="inline-flex h-10 w-full items-center justify-center gap-2 rounded-lg border border-red-300 bg-white px-4 text-sm font-semibold text-red-700 transition hover:bg-red-50 active:scale-[0.98] disabled:pointer-events-none disabled:opacity-60"
                                            >
                                                <CircleSlash className="h-4 w-4" />{' '}
                                                Reject loan order
                                            </button>
                                        </form>
                                    </div>
                                )}

                                {canCancel && (
                                    <form
                                        onSubmit={cancelOrder}
                                        className="space-y-2 border-t border-slate-200 pt-4"
                                    >
                                        <label
                                            className="block text-sm font-medium text-slate-700"
                                            htmlFor="cancel-reason"
                                        >
                                            Cancellation reason
                                        </label>
                                        <textarea
                                            id="cancel-reason"
                                            value={cancelForm.data.reason}
                                            onChange={(event) =>
                                                cancelForm.setData(
                                                    'reason',
                                                    event.target.value,
                                                )
                                            }
                                            rows={2}
                                            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-red-500 focus:ring-2 focus:ring-red-500/30 focus:outline-none"
                                            placeholder="Required for the audit trail"
                                        />
                                        {cancelForm.errors.reason && (
                                            <p className="text-sm text-red-700">
                                                {cancelForm.errors.reason}
                                            </p>
                                        )}
                                        <button
                                            type="submit"
                                            disabled={cancelForm.processing}
                                            className="inline-flex h-10 w-full items-center justify-center gap-2 rounded-lg border border-red-300 bg-white px-4 text-sm font-semibold text-red-700 transition hover:bg-red-50 active:scale-[0.98] disabled:pointer-events-none disabled:opacity-60"
                                        >
                                            <CircleSlash className="h-4 w-4" />{' '}
                                            Cancel order
                                        </button>
                                    </form>
                                )}

                                {canRefund && (
                                    <form
                                        onSubmit={refundOrder}
                                        className="space-y-2 border-t border-slate-200 pt-4"
                                    >
                                        <label
                                            className="block text-sm font-medium text-slate-700"
                                            htmlFor="refund-reason"
                                        >
                                            Refund reason
                                        </label>
                                        <textarea
                                            id="refund-reason"
                                            value={refundForm.data.reason}
                                            onChange={(event) =>
                                                refundForm.setData(
                                                    'reason',
                                                    event.target.value,
                                                )
                                            }
                                            rows={2}
                                            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-red-500 focus:ring-2 focus:ring-red-500/30 focus:outline-none"
                                            placeholder="Required for the audit trail"
                                        />
                                        {refundForm.errors.reason && (
                                            <p className="text-sm text-red-700">
                                                {refundForm.errors.reason}
                                            </p>
                                        )}
                                        <button
                                            type="submit"
                                            disabled={refundForm.processing}
                                            className="inline-flex h-10 w-full items-center justify-center gap-2 rounded-lg bg-red-600 px-4 text-sm font-semibold text-white transition hover:bg-red-700 active:scale-[0.98] disabled:pointer-events-none disabled:opacity-60"
                                        >
                                            <RotateCcw className="h-4 w-4" />{' '}
                                            Refund order
                                        </button>
                                    </form>
                                )}

                                {can.request_return && (
                                    <ReturnRequestForm order={order} />
                                )}

                                {!canCancel &&
                                    !canRefund &&
                                    !canConfirmPayment &&
                                    !canApproveLoan &&
                                    !hasFulfilmentAction &&
                                    !can.request_return && (
                                        <p className="flex items-center gap-2 text-sm text-slate-500">
                                            <Banknote className="h-4 w-4" /> No
                                            actions available for this order
                                            state.
                                        </p>
                                    )}
                            </section>
                        )}
                    </aside>
                </div>
            </div>
        </>
    );
}

OrderShow.layout = (page: React.ReactNode) => (
    <AdminLayout title="Order Detail">{page}</AdminLayout>
);
