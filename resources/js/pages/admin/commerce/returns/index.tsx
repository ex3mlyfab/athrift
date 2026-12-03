import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, RotateCcw, XCircle } from 'lucide-react';
import { useState } from 'react';
import AdminLayout from '@/layouts/AdminLayout';

interface ReturnLine {
    id: string;
    product: string | null;
    quantity: number;
    unit_price: number;
    restock: boolean;
}

interface ReturnRow {
    id: string;
    return_no: string;
    reason: string;
    status: string;
    refund_method: string | null;
    refund_amount: number;
    created_at: string | null;
    sale: {
        id: string;
        order_no: string | null;
        sale_type: string;
        payment_status: string;
        member: { first_name: string; last_name: string } | null;
    } | null;
    items: ReturnLine[];
}

interface Paginator {
    data: ReturnRow[];
    links: { url: string | null; label: string; active: boolean }[];
    current_page: number;
    last_page: number;
    total: number;
}

interface Props {
    returns: Paginator;
    can: { approve: boolean };
}

const currency = new Intl.NumberFormat('en-NG', {
    style: 'currency',
    currency: 'NGN',
});

const STATUS_STYLES: Record<string, string> = {
    requested: 'bg-amber-50 text-amber-700 border-amber-200',
    approved: 'bg-sky-50 text-sky-700 border-sky-200',
    rejected: 'bg-red-50 text-red-700 border-red-200',
    completed: 'bg-emerald-50 text-emerald-700 border-emerald-200',
};

const REFUND_METHODS = [
    { value: 'cash', label: 'Cash' },
    { value: 'bank', label: 'Bank transfer' },
    { value: 'savings', label: 'Member savings' },
    { value: 'credit_note', label: 'Credit note' },
    { value: 'loan', label: 'Reduce loan balance' },
];

function refundMethodsForSale(sale: ReturnRow['sale']): typeof REFUND_METHODS {
    return REFUND_METHODS.filter((option) => {
        if (sale?.sale_type === 'LOAN') {
            return option.value === 'loan';
        }

        if (sale?.sale_type === 'CREDIT') {
            return (
                option.value === 'credit_note' ||
                (option.value === 'savings' && sale.payment_status === 'paid')
            );
        }

        return option.value !== 'loan';
    });
}

function defaultRefundMethod(sale: ReturnRow['sale']): string {
    if (sale?.sale_type === 'LOAN') {
        return 'loan';
    }

    return sale?.sale_type === 'CREDIT' ? 'credit_note' : 'cash';
}

function ReturnActions({ row }: { row: ReturnRow }) {
    const availableMethods = refundMethodsForSale(row.sale);
    const [method, setMethod] = useState(() => {
        const requestedMethod = row.refund_method;

        return requestedMethod !== null &&
            availableMethods.some((option) => option.value === requestedMethod)
            ? requestedMethod
            : defaultRefundMethod(row.sale);
    });
    const [processing, setProcessing] = useState(false);

    const approve = () => {
        setProcessing(true);
        router.post(
            `/admin/commerce/returns/${row.id}/approve`,
            { refund_method: method },
            { preserveScroll: true, onFinish: () => setProcessing(false) },
        );
    };

    const reject = () => {
        if (
            !window.confirm(
                `Reject return ${row.return_no}? The held stock quantities will be released.`,
            )
        ) {
            return;
        }

        router.post(
            `/admin/commerce/returns/${row.id}/reject`,
            {},
            { preserveScroll: true },
        );
    };

    return (
        <div className="flex flex-col gap-2">
            <label className="sr-only" htmlFor={`refund-method-${row.id}`}>
                Refund method
            </label>
            <select
                id={`refund-method-${row.id}`}
                value={method}
                onChange={(event) => setMethod(event.target.value)}
                className="h-9 rounded-lg border border-slate-300 bg-white px-2 text-sm text-slate-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/30 focus:outline-none"
            >
                {availableMethods.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
            <div className="flex gap-2">
                <button
                    type="button"
                    onClick={approve}
                    disabled={processing}
                    className="inline-flex h-9 flex-1 items-center justify-center gap-1.5 rounded-lg bg-emerald-600 px-3 text-xs font-semibold text-white transition hover:bg-emerald-700 focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2 focus-visible:outline-none active:scale-[0.98] disabled:pointer-events-none disabled:opacity-60"
                >
                    <CheckCircle2 className="h-3.5 w-3.5" /> Approve
                </button>
                <button
                    type="button"
                    onClick={reject}
                    className="inline-flex h-9 items-center justify-center gap-1.5 rounded-lg border border-red-300 bg-white px-3 text-xs font-semibold text-red-700 transition hover:bg-red-50 focus-visible:ring-2 focus-visible:ring-red-500 focus-visible:ring-offset-2 focus-visible:outline-none active:scale-[0.98]"
                >
                    <XCircle className="h-3.5 w-3.5" /> Reject
                </button>
            </div>
        </div>
    );
}

export default function ReturnsIndex({ returns, can }: Props) {
    return (
        <>
            <Head title="Order Returns" />

            <div className="space-y-6">
                <header className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <p className="text-xs font-semibold tracking-wide text-indigo-600 uppercase">
                            Commerce
                        </p>
                        <h1 className="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">
                            Returns
                        </h1>
                        <p className="mt-2 max-w-2xl text-sm leading-relaxed text-slate-600">
                            Every refund and restock request raised against a
                            customer order. Approving a return restocks flagged
                            lines and posts the reversal to the ledger.
                        </p>
                    </div>
                    <Link
                        href="/admin/commerce/orders"
                        className="inline-flex h-10 items-center gap-2 rounded-lg border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 focus-visible:outline-none"
                    >
                        <ArrowLeft className="h-4 w-4" /> Back to orders
                    </Link>
                </header>

                <div className="overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm">
                    <table className="w-full min-w-[960px] text-left text-sm">
                        <thead className="border-b-2 border-slate-200 bg-slate-50 text-xs font-semibold tracking-wide text-slate-500 uppercase">
                            <tr>
                                <th className="px-4 py-3">Return</th>
                                <th className="px-4 py-3">Order</th>
                                <th className="px-4 py-3">Customer</th>
                                <th className="px-4 py-3">Reason</th>
                                <th className="px-4 py-3 text-right">Refund</th>
                                <th className="px-4 py-3">Status</th>
                                <th className="px-4 py-3">Raised</th>
                                {can.approve && (
                                    <th className="px-4 py-3">Decision</th>
                                )}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {returns.data.map((row) => (
                                <tr
                                    key={row.id}
                                    className="align-top transition hover:bg-slate-50"
                                >
                                    <td className="px-4 py-3">
                                        <p className="font-semibold text-slate-900">
                                            {row.return_no}
                                        </p>
                                        <ul className="mt-1 space-y-0.5 text-xs text-slate-500">
                                            {row.items.map((item) => (
                                                <li key={item.id}>
                                                    {item.product ?? 'Product'}{' '}
                                                    ×{item.quantity}
                                                    {item.restock && (
                                                        <span className="ml-1 font-semibold text-emerald-700">
                                                            restock
                                                        </span>
                                                    )}
                                                </li>
                                            ))}
                                        </ul>
                                    </td>
                                    <td className="px-4 py-3">
                                        {row.sale ? (
                                            <Link
                                                href={`/admin/commerce/orders/${row.sale.id}`}
                                                className="font-semibold text-indigo-700 underline-offset-4 hover:underline"
                                            >
                                                {row.sale.order_no ??
                                                    row.sale.id.slice(0, 8)}
                                            </Link>
                                        ) : (
                                            <span className="text-slate-500">
                                                —
                                            </span>
                                        )}
                                    </td>
                                    <td className="px-4 py-3 text-slate-700">
                                        {row.sale?.member
                                            ? `${row.sale.member.first_name} ${row.sale.member.last_name}`
                                            : 'Walk-in customer'}
                                    </td>
                                    <td className="px-4 py-3 text-slate-600">
                                        {row.reason}
                                    </td>
                                    <td className="px-4 py-3 text-right font-semibold text-slate-900">
                                        {currency.format(
                                            Number(row.refund_amount),
                                        )}
                                        <p className="text-xs font-normal text-slate-500 capitalize">
                                            {row.refund_method ?? 'pending'}
                                        </p>
                                    </td>
                                    <td className="px-4 py-3">
                                        <span
                                            className={`inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-semibold capitalize ${STATUS_STYLES[row.status] ?? 'border-slate-200 bg-slate-100 text-slate-700'}`}
                                        >
                                            {row.status}
                                        </span>
                                    </td>
                                    <td className="px-4 py-3 text-slate-600">
                                        {row.created_at
                                            ? new Date(
                                                  row.created_at,
                                              ).toLocaleDateString('en-NG', {
                                                  day: '2-digit',
                                                  month: 'short',
                                                  year: 'numeric',
                                              })
                                            : '—'}
                                    </td>
                                    {can.approve && (
                                        <td className="px-4 py-3">
                                            {row.status === 'requested' ? (
                                                <ReturnActions row={row} />
                                            ) : (
                                                <span className="text-xs font-semibold tracking-wide text-slate-400 uppercase">
                                                    Settled
                                                </span>
                                            )}
                                        </td>
                                    )}
                                </tr>
                            ))}
                            {returns.data.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={can.approve ? 8 : 7}
                                        className="px-4 py-12 text-center"
                                    >
                                        <RotateCcw className="mx-auto h-8 w-8 text-slate-300" />
                                        <p className="mt-2 font-semibold text-slate-700">
                                            No returns recorded
                                        </p>
                                        <p className="mt-1 text-sm text-slate-500">
                                            Refunds and restock requests will
                                            appear here.
                                        </p>
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>

                {returns.last_page > 1 && (
                    <nav className="flex flex-wrap items-center justify-between gap-3 text-sm">
                        <p className="text-slate-500">
                            Page {returns.current_page} of {returns.last_page} ·{' '}
                            {returns.total} total
                        </p>
                        <div className="flex flex-wrap gap-1">
                            {returns.links.map((link, index) =>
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

ReturnsIndex.layout = (page: React.ReactNode) => (
    <AdminLayout title="Order Returns">{page}</AdminLayout>
);
