import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    CalendarRange,
    CheckCircle2,
    Clock,
    CreditCard,
    Download,
    Store,
} from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

interface Payment {
    id: string;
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

interface CreditOrder {
    id: string;
    order_no: string | null;
    status: string;
    payment_status: string;
    placed_at: string;
    total_amount: number;
    paid_amount: number;
    outstanding: number;
    payments: Payment[];
    returns: ReturnRow[];
}

interface Summary {
    purchased: number;
    paid: number;
    outstanding: number;
}

interface Filters {
    from: string | null;
    to: string | null;
}

interface Props {
    orders: CreditOrder[];
    summary: Summary;
    filters: Filters;
}

const currency = new Intl.NumberFormat('en-NG', {
    style: 'currency',
    currency: 'NGN',
});

const orderStatusStyles: Record<string, string> = {
    pending_payment:
        'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-800 dark:bg-amber-950/60 dark:text-amber-400',
    paid: 'border-sky-200 bg-sky-50 text-sky-700 dark:border-sky-800 dark:bg-sky-950/60 dark:text-sky-400',
    processing:
        'border-indigo-200 bg-indigo-50 text-indigo-700 dark:border-indigo-800 dark:bg-indigo-950/60 dark:text-indigo-400',
    ready: 'border-violet-200 bg-violet-50 text-violet-700 dark:border-violet-800 dark:bg-violet-950/60 dark:text-violet-400',
    dispatched:
        'border-cyan-200 bg-cyan-50 text-cyan-700 dark:border-cyan-800 dark:bg-cyan-950/60 dark:text-cyan-400',
    fulfilled:
        'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-400',
    cancelled:
        'border-slate-200 bg-slate-100 text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300',
    refunded:
        'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-800 dark:bg-rose-950/60 dark:text-rose-400',
};

const paymentStatusStyles: Record<string, string> = {
    confirmed:
        'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-400',
    pending:
        'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-800 dark:bg-amber-950/60 dark:text-amber-400',
    refunded:
        'border-slate-200 bg-slate-100 text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300',
    failed: 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-800 dark:bg-rose-950/60 dark:text-rose-400',
};

function formatDate(value: string | null): string {
    return value ? new Date(value).toLocaleString() : '-';
}

function formatDay(value: string): string {
    return new Date(`${value}T00:00:00`).toLocaleDateString('en-NG', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
}

export default function PortalCredit({ orders, summary, filters }: Props) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [from, setFrom] = useState(filters.from ?? '');
    const [to, setTo] = useState(filters.to ?? '');

    const hasRange = filters.from !== null || filters.to !== null;

    const pdfQuery = new URLSearchParams();
    if (filters.from) {
        pdfQuery.set('from', filters.from);
    }
    if (filters.to) {
        pdfQuery.set('to', filters.to);
    }
    const pdfHref = pdfQuery.toString()
        ? `/portal/credit/statement?${pdfQuery.toString()}`
        : '/portal/credit/statement';

    const applyFilters = (event: React.FormEvent) => {
        event.preventDefault();
        router.get(
            '/portal/credit',
            { from: from || undefined, to: to || undefined },
            { preserveState: true, preserveScroll: true },
        );
    };

    const clearFilters = () => {
        setFrom('');
        setTo('');
        router.get('/portal/credit', {}, { preserveScroll: true });
    };

    return (
        <>
            <Head title="Credit statement" />

            <div className="min-h-screen bg-slate-50 px-4 py-8 sm:px-8 dark:bg-slate-950">
                <div className="mx-auto max-w-4xl">
                    <div>
                        <Link
                            href="/portal/orders"
                            className="flex items-center gap-2 text-sm font-semibold text-slate-600 hover:text-indigo-700 dark:text-slate-300 dark:hover:text-indigo-400"
                        >
                            <ArrowLeft className="size-4" /> Back to orders
                        </Link>
                        <h1 className="mt-3 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl dark:text-slate-100">
                            Credit statement
                        </h1>
                        <div className="mt-1 flex flex-wrap items-end justify-between gap-3">
                            <div>
                                <p className="text-sm text-slate-600 dark:text-slate-400">
                                    Every credit purchase, the part payments
                                    received and the balance still owed.
                                </p>
                                {hasRange && (
                                    <p className="mt-1 flex items-center gap-1.5 text-sm font-semibold text-indigo-700 dark:text-indigo-400">
                                        <CalendarRange className="size-4" />
                                        Statement period:{' '}
                                        {filters.from
                                            ? formatDay(filters.from)
                                            : 'Beginning'}{' '}
                                        &ndash;{' '}
                                        {filters.to
                                            ? formatDay(filters.to)
                                            : 'Present'}
                                    </p>
                                )}
                            </div>
                            <a
                                href={pdfHref}
                                className="inline-flex h-10 shrink-0 items-center gap-2 rounded-lg border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 focus-visible:outline-none active:scale-[0.98] dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800"
                            >
                                <Download className="size-4" /> Download PDF
                            </a>
                        </div>
                    </div>

                    <form
                        onSubmit={applyFilters}
                        className="mt-6 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5 dark:border-slate-700 dark:bg-slate-900"
                    >
                        <div className="flex flex-col gap-4 sm:flex-row sm:items-end">
                            <div className="space-y-2 sm:w-48">
                                <Label htmlFor="from">From</Label>
                                <Input
                                    id="from"
                                    type="date"
                                    value={from}
                                    max={to || undefined}
                                    onChange={(event) =>
                                        setFrom(event.target.value)
                                    }
                                />
                                <InputError message={errors.from} />
                            </div>
                            <div className="space-y-2 sm:w-48">
                                <Label htmlFor="to">To</Label>
                                <Input
                                    id="to"
                                    type="date"
                                    value={to}
                                    min={from || undefined}
                                    onChange={(event) =>
                                        setTo(event.target.value)
                                    }
                                />
                                <InputError message={errors.to} />
                            </div>
                            <div className="flex items-center gap-3 pb-0.5">
                                <button
                                    type="submit"
                                    className="inline-flex h-10 items-center gap-2 rounded-lg bg-indigo-600 px-5 text-sm font-semibold text-white transition hover:bg-indigo-700 focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 focus-visible:outline-none active:scale-[0.98] dark:focus-visible:ring-offset-slate-900"
                                >
                                    Apply
                                </button>
                                {hasRange && (
                                    <button
                                        type="button"
                                        onClick={clearFilters}
                                        className="text-sm font-semibold text-slate-600 underline-offset-4 hover:text-indigo-700 hover:underline dark:text-slate-300 dark:hover:text-indigo-400"
                                    >
                                        Clear
                                    </button>
                                )}
                            </div>
                        </div>
                    </form>

                    <div className="mt-6 grid gap-4 sm:grid-cols-3">
                        <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-900">
                            <p className="text-xs font-semibold tracking-wide text-slate-500 uppercase dark:text-slate-400">
                                Credit purchases
                            </p>
                            <p className="mt-2 text-2xl font-bold text-slate-900 dark:text-slate-100">
                                {currency.format(summary.purchased)}
                            </p>
                            <p className="mt-1 text-xs text-slate-600 dark:text-slate-400">
                                {orders.length} credit order
                                {orders.length === 1 ? '' : 's'}
                            </p>
                        </div>
                        <div className="rounded-2xl border border-emerald-200 bg-emerald-50 p-5 dark:border-emerald-800 dark:bg-emerald-950/60">
                            <p className="text-xs font-semibold tracking-wide text-emerald-700 uppercase dark:text-emerald-400">
                                Total paid
                            </p>
                            <p className="mt-2 text-2xl font-bold text-emerald-700 dark:text-emerald-400">
                                {currency.format(summary.paid)}
                            </p>
                            <p className="mt-1 flex items-center gap-1 text-xs text-emerald-700 dark:text-emerald-400">
                                <CheckCircle2 className="size-3.5" /> Received
                                and confirmed
                            </p>
                        </div>
                        <div className="rounded-2xl border border-indigo-200 bg-indigo-50 p-5 dark:border-indigo-800 dark:bg-indigo-950/60">
                            <p className="text-xs font-semibold tracking-wide text-indigo-700 uppercase dark:text-indigo-400">
                                Outstanding
                            </p>
                            <p className="mt-2 text-2xl font-bold text-indigo-700 dark:text-indigo-300">
                                {currency.format(summary.outstanding)}
                            </p>
                            <p className="mt-1 flex items-center gap-1 text-xs text-indigo-700 dark:text-indigo-400">
                                <Clock className="size-3.5" /> Still to collect
                            </p>
                        </div>
                    </div>

                    {orders.length === 0 ? (
                        <div className="mt-8 rounded-2xl border border-dashed border-slate-300 bg-white p-12 text-center dark:border-slate-700 dark:bg-slate-900">
                            <CreditCard className="mx-auto size-10 text-slate-400 dark:text-slate-500" />
                            <p className="mt-3 font-semibold text-slate-800 dark:text-slate-200">
                                {hasRange
                                    ? 'No credit purchases in this period'
                                    : 'No credit purchases yet'}
                            </p>
                            <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
                                {hasRange
                                    ? 'Try a wider date range or clear the filter to see every purchase.'
                                    : 'Orders you buy on credit will appear here with every part payment.'}
                            </p>
                            {hasRange ? (
                                <button
                                    type="button"
                                    onClick={clearFilters}
                                    className="mt-5 inline-flex h-10 items-center gap-2 rounded-lg bg-indigo-600 px-5 text-sm font-semibold text-white transition hover:bg-indigo-700 focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 focus-visible:outline-none active:scale-[0.98]"
                                >
                                    Clear filter
                                </button>
                            ) : (
                                <Link
                                    href="/portal/shop"
                                    className="mt-5 inline-flex h-10 items-center gap-2 rounded-lg bg-indigo-600 px-5 text-sm font-semibold text-white transition hover:bg-indigo-700 focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 focus-visible:outline-none active:scale-[0.98]"
                                >
                                    <Store className="size-4" /> Browse the
                                    shop
                                </Link>
                            )}
                        </div>
                    ) : (
                        <ul className="mt-8 space-y-4">
                            {orders.map((order) => (
                                <li
                                    key={order.id}
                                    className="rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900"
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-3 border-b border-slate-200 p-5 dark:border-slate-700">
                                        <div>
                                            <Link
                                                href={`/portal/orders/${order.id}`}
                                                className="font-bold text-slate-900 underline-offset-4 hover:text-indigo-700 hover:underline dark:text-slate-100 dark:hover:text-indigo-400"
                                            >
                                                {order.order_no ??
                                                    'Credit order'}
                                            </Link>
                                            <p className="mt-1 text-xs text-slate-600 dark:text-slate-400">
                                                Placed{' '}
                                                {formatDate(order.placed_at)}
                                            </p>
                                        </div>
                                        <span
                                            className={`rounded-full border px-3 py-1 text-xs font-semibold capitalize ${orderStatusStyles[order.status] ?? 'border-slate-200 bg-slate-100 text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300'}`}
                                        >
                                            {order.status.replaceAll('_', ' ')}
                                        </span>
                                    </div>

                                    <div className="grid gap-3 border-b border-slate-200 p-5 sm:grid-cols-3 dark:border-slate-700">
                                        <div>
                                            <p className="text-xs font-semibold tracking-wide text-slate-500 uppercase dark:text-slate-400">
                                                Order total
                                            </p>
                                            <p className="mt-1 font-semibold text-slate-900 dark:text-slate-100">
                                                {currency.format(
                                                    order.total_amount,
                                                )}
                                            </p>
                                        </div>
                                        <div>
                                            <p className="text-xs font-semibold tracking-wide text-slate-500 uppercase dark:text-slate-400">
                                                Paid so far
                                            </p>
                                            <p className="mt-1 font-semibold text-emerald-700 dark:text-emerald-400">
                                                {currency.format(
                                                    order.paid_amount,
                                                )}
                                            </p>
                                        </div>
                                        <div>
                                            <p className="text-xs font-semibold tracking-wide text-slate-500 uppercase dark:text-slate-400">
                                                Outstanding
                                            </p>
                                            <p
                                                className={`mt-1 font-semibold ${order.outstanding > 0 ? 'text-amber-700 dark:text-amber-400' : 'text-slate-900 dark:text-slate-100'}`}
                                            >
                                                {currency.format(
                                                    order.outstanding,
                                                )}
                                            </p>
                                        </div>
                                    </div>

                                    <div className="p-5">
                                        <p className="text-xs font-semibold tracking-wide text-slate-500 uppercase dark:text-slate-400">
                                            Payments
                                        </p>
                                        {order.payments.length === 0 ? (
                                            <p className="mt-2 text-sm text-slate-600 dark:text-slate-400">
                                                No payment recorded yet.
                                            </p>
                                        ) : (
                                            <ul className="mt-3 divide-y divide-slate-200 dark:divide-slate-700">
                                                {order.payments.map(
                                                    (payment) => (
                                                        <li
                                                            key={payment.id}
                                                            className="flex flex-wrap items-center justify-between gap-2 py-2.5"
                                                        >
                                                            <div className="min-w-0">
                                                                <p className="text-sm font-semibold text-slate-900 capitalize dark:text-slate-100">
                                                                    {payment.method.replaceAll(
                                                                        '_',
                                                                        ' ',
                                                                    )}
                                                                </p>
                                                                <p className="text-xs text-slate-600 dark:text-slate-400">
                                                                    {payment.status ===
                                                                    'pending'
                                                                        ? 'Outstanding balance'
                                                                        : formatDate(
                                                                              payment.confirmed_at,
                                                                          )}
                                                                    {payment.reference
                                                                        ? ` - ${payment.reference}`
                                                                        : ''}
                                                                </p>
                                                            </div>
                                                            <div className="flex items-center gap-3">
                                                                <span
                                                                    className={`rounded-full border px-2.5 py-0.5 text-xs font-semibold capitalize ${paymentStatusStyles[payment.status] ?? 'border-slate-200 bg-slate-100 text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300'}`}
                                                                >
                                                                    {
                                                                        payment.status
                                                                    }
                                                                </span>
                                                                <span className="text-sm font-bold text-slate-900 dark:text-slate-100">
                                                                    {currency.format(
                                                                        payment.amount,
                                                                    )}
                                                                </span>
                                                            </div>
                                                        </li>
                                                    ),
                                                )}
                                            </ul>
                                        )}

                                        {order.returns.length > 0 && (
                                            <div className="mt-4 rounded-xl border border-slate-200 bg-slate-50 p-3 dark:border-slate-700 dark:bg-slate-800/60">
                                                <p className="text-xs font-semibold tracking-wide text-slate-500 uppercase dark:text-slate-400">
                                                    Returns
                                                </p>
                                                <ul className="mt-2 space-y-1">
                                                    {order.returns.map(
                                                        (item) => (
                                                            <li
                                                                key={
                                                                    item.return_no
                                                                }
                                                                className="flex flex-wrap items-center justify-between gap-2 text-sm"
                                                            >
                                                                <span className="text-slate-700 dark:text-slate-300">
                                                                    {
                                                                        item.return_no
                                                                    }{' '}
                                                                    -{' '}
                                                                    {
                                                                        item.status
                                                                    }
                                                                </span>
                                                                <span className="font-semibold text-slate-900 dark:text-slate-100">
                                                                    {currency.format(
                                                                        item.refund_amount,
                                                                    )}
                                                                </span>
                                                            </li>
                                                        ),
                                                    )}
                                                </ul>
                                            </div>
                                        )}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            </div>
        </>
    );
}
