import { Head, router } from '@inertiajs/react';
import { BadgeCheck, Banknote, Inbox, XCircle } from 'lucide-react';
import { useState } from 'react';
import AdminLayout from '@/layouts/AdminLayout';

interface ContributionRow {
    id: string;
    amount: number;
    channel: string | null;
    reference: string | null;
    external_reference: string | null;
    declared_at: string | null;
    member: string;
    account: string;
    payment: {
        provider: string;
        reference: string;
        status: string;
    } | null;
}

interface Paginator {
    data: ContributionRow[];
    links: { url: string | null; label: string; active: boolean }[];
    current_page: number;
    last_page: number;
    total: number;
}

interface Props {
    contributions: Paginator;
    can: { approve: boolean };
}

const currency = new Intl.NumberFormat('en-NG', {
    style: 'currency',
    currency: 'NGN',
});

const CHANNEL_LABELS: Record<string, string> = {
    bank_transfer: 'Bank transfer',
    cash_deposit: 'Cash deposit',
    pos: 'POS deposit',
};

const PAYMENT_STATUS_CLASSES: Record<string, string> = {
    pending: 'bg-amber-100 text-amber-800',
    successful: 'bg-emerald-100 text-emerald-800',
    failed: 'bg-red-100 text-red-800',
};

export default function PendingContributions({ contributions, can }: Props) {
    const [rejectingId, setRejectingId] = useState<string | null>(null);
    const [reason, setReason] = useState('');
    const [processing, setProcessing] = useState(false);

    const confirm = (row: ContributionRow) => {
        router.post(
            `/admin/savings/contributions/${row.id}/confirm`,
            {},
            { preserveScroll: true },
        );
    };

    const reject = (event: React.FormEvent) => {
        event.preventDefault();

        if (rejectingId === null) {
            return;
        }

        router.post(
            `/admin/savings/contributions/${rejectingId}/reject`,
            { reason },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: () => {
                    setRejectingId(null);
                    setReason('');
                },
            },
        );
    };

    return (
        <>
            <Head title="Deposit Confirmations" />

            <div className="space-y-6">
                <header className="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">
                            Deposit confirmations
                        </h1>
                        <p className="mt-1 text-sm text-slate-600">
                            Member-declared deposits only reach their balance
                            once finance confirms the money arrived.
                        </p>
                    </div>
                    <div className="inline-flex items-center gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm font-semibold text-amber-800">
                        <Inbox className="h-4 w-4" />
                        {contributions.total} awaiting confirmation
                    </div>
                </header>

                {contributions.data.length === 0 ? (
                    <div className="rounded-xl border border-slate-200 bg-white p-12 text-center shadow-sm">
                        <div className="mx-auto mb-4 flex h-16 w-16 items-center justify-center rounded-full bg-emerald-50">
                            <BadgeCheck className="h-8 w-8 text-emerald-600" />
                        </div>
                        <h2 className="text-lg font-semibold text-slate-900">
                            Nothing to confirm
                        </h2>
                        <p className="mt-1 text-sm text-slate-600">
                            Every declared deposit has been reviewed.
                        </p>
                    </div>
                ) : (
                    <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                        <table className="min-w-full divide-y divide-slate-200 text-sm">
                            <thead className="bg-slate-50 text-left text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                <tr>
                                    <th className="px-4 py-3">Member</th>
                                    <th className="px-4 py-3">Account</th>
                                    <th className="px-4 py-3">Amount</th>
                                    <th className="px-4 py-3">Channel</th>
                                    <th className="px-4 py-3">Payment</th>
                                    <th className="px-4 py-3">Reference</th>
                                    <th className="px-4 py-3">Declared</th>
                                    <th className="px-4 py-3 text-right">
                                        Actions
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {contributions.data.map((row) => (
                                    <tr key={row.id} className="align-top">
                                        <td className="px-4 py-3 font-medium text-slate-900">
                                            {row.member}
                                        </td>
                                        <td className="px-4 py-3 text-slate-700">
                                            {row.account}
                                        </td>
                                        <td className="px-4 py-3 font-semibold text-emerald-700">
                                            {currency.format(row.amount)}
                                        </td>
                                        <td className="px-4 py-3 text-slate-700">
                                            {CHANNEL_LABELS[
                                                row.channel ?? ''
                                            ] ??
                                                row.channel ??
                                                '—'}
                                        </td>
                                        <td className="px-4 py-3 text-slate-700">
                                            {row.payment ? (
                                                <div className="space-y-1">
                                                    <div className="flex items-center gap-2">
                                                        <span className="text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                                            {
                                                                row.payment
                                                                    .provider
                                                            }
                                                        </span>
                                                        <span
                                                            className={`inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-semibold ${PAYMENT_STATUS_CLASSES[row.payment.status] ?? 'bg-slate-100 text-slate-700'}`}
                                                        >
                                                            {row.payment.status}
                                                        </span>
                                                    </div>
                                                    <div className="font-mono text-xs text-slate-600">
                                                        {row.payment.reference}
                                                    </div>
                                                </div>
                                            ) : (
                                                <span className="text-xs text-slate-400">
                                                    Manual
                                                </span>
                                            )}
                                        </td>
                                        <td className="px-4 py-3 text-slate-700">
                                            <div className="font-mono text-xs">
                                                {row.external_reference ??
                                                    row.reference ??
                                                    '—'}
                                            </div>
                                        </td>
                                        <td className="px-4 py-3 text-slate-600">
                                            {row.declared_at
                                                ? new Date(
                                                      row.declared_at,
                                                  ).toLocaleString()
                                                : '—'}
                                        </td>
                                        <td className="px-4 py-3">
                                            {can.approve ? (
                                                <div className="flex flex-col items-end gap-2">
                                                    <div className="flex gap-2">
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                confirm(row)
                                                            }
                                                            className="inline-flex h-9 items-center gap-1.5 rounded-lg bg-emerald-600 px-3 text-xs font-semibold text-white transition hover:bg-emerald-700 active:scale-[0.98]"
                                                        >
                                                            <Banknote className="h-3.5 w-3.5" />{' '}
                                                            Confirm
                                                        </button>
                                                        <button
                                                            type="button"
                                                            onClick={() => {
                                                                setRejectingId(
                                                                    rejectingId ===
                                                                        row.id
                                                                        ? null
                                                                        : row.id,
                                                                );
                                                                setReason('');
                                                            }}
                                                            className="inline-flex h-9 items-center gap-1.5 rounded-lg border border-red-300 bg-white px-3 text-xs font-semibold text-red-700 transition hover:bg-red-50 active:scale-[0.98]"
                                                        >
                                                            <XCircle className="h-3.5 w-3.5" />{' '}
                                                            Reject
                                                        </button>
                                                    </div>
                                                    {rejectingId === row.id && (
                                                        <form
                                                            onSubmit={reject}
                                                            className="w-64 space-y-2 rounded-lg border border-red-200 bg-red-50/60 p-3 text-left"
                                                        >
                                                            <label
                                                                className="block text-xs font-semibold text-red-800"
                                                                htmlFor={`reason-${row.id}`}
                                                            >
                                                                Rejection reason
                                                            </label>
                                                            <textarea
                                                                id={`reason-${row.id}`}
                                                                value={reason}
                                                                onChange={(e) =>
                                                                    setReason(
                                                                        e.target
                                                                            .value,
                                                                    )
                                                                }
                                                                rows={2}
                                                                className="w-full rounded-md border border-red-200 px-2 py-1.5 text-xs text-slate-900 focus:border-red-400 focus:ring-2 focus:ring-red-300/40 focus:outline-none"
                                                                placeholder="Why is this deposit rejected?"
                                                            />
                                                            <button
                                                                type="submit"
                                                                disabled={
                                                                    processing ||
                                                                    reason.trim() ===
                                                                        ''
                                                                }
                                                                className="inline-flex h-8 w-full items-center justify-center rounded-md bg-red-600 text-xs font-semibold text-white transition hover:bg-red-700 disabled:pointer-events-none disabled:opacity-60"
                                                            >
                                                                Submit rejection
                                                            </button>
                                                        </form>
                                                    )}
                                                </div>
                                            ) : (
                                                <span className="text-xs text-slate-400">
                                                    View only
                                                </span>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}

                {contributions.last_page > 1 && (
                    <div className="flex justify-end gap-1">
                        {contributions.links.map((link, index) =>
                            link.url ? (
                                <button
                                    key={index}
                                    type="button"
                                    onClick={() =>
                                        router.get(
                                            link.url as string,
                                            {},
                                            { preserveScroll: true },
                                        )
                                    }
                                    className={`h-8 min-w-8 rounded-md border px-2 text-xs font-semibold ${
                                        link.active
                                            ? 'border-emerald-600 bg-emerald-600 text-white'
                                            : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50'
                                    }`}
                                    dangerouslySetInnerHTML={{
                                        __html: link.label,
                                    }}
                                />
                            ) : (
                                <span
                                    key={index}
                                    className="flex h-8 min-w-8 items-center justify-center rounded-md border border-slate-200 px-2 text-xs text-slate-400"
                                    dangerouslySetInnerHTML={{
                                        __html: link.label,
                                    }}
                                />
                            ),
                        )}
                    </div>
                )}
            </div>
        </>
    );
}

PendingContributions.layout = (page: React.ReactNode) => (
    <AdminLayout title="Deposit Confirmations">{page}</AdminLayout>
);
