import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Printer, ShieldCheck } from 'lucide-react';
import { show } from '@/actions/App/Http/Controllers/Admin/Accounting/SupplierPaymentController';
import { Button } from '@/components/ui/button';

interface Actor {
    id: string;
    name: string;
}

interface Props {
    payment: {
        id: string;
        voucher_number: string;
        supplier: { id: string; name: string; tax_id: string | null } | null;
        account: { id: string; code: string; name: string } | null;
        amount: string;
        wht_rate: string;
        wht_total: string;
        net_total: string;
        currency: string;
        description: string;
        payment_method: string | null;
        payment_reference: string | null;
        payment_date: string | null;
        status: string;
        prepared_by: Actor | null;
        submitted_by: Actor | null;
        approved_by: Actor | null;
        confirmed_by: Actor | null;
        reversed_by: Actor | null;
        prepared_at: string | null;
        submitted_at: string | null;
        approved_at: string | null;
        confirmed_at: string | null;
        paid_at: string | null;
        reversed_at: string | null;
        reversal_reason: string | null;
        journal_entry_id: string | null;
        reversal_journal_entry_id: string | null;
    };
    allocations: {
        id: string;
        document_number: string;
        amount: string;
        wht_amount: string;
        wht_remitted: string;
        reversal_of_id: string | null;
    }[];
    attempts: {
        id: string;
        attempt_number: number;
        status: string;
        payment_reference: string | null;
        failure_reason: string | null;
        created_by: Actor | null;
        created_at: string;
    }[];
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
const formatDate = (value: string | null) =>
    value ? new Date(value).toLocaleString() : 'Pending';
const snapshotText = (value: unknown) =>
    typeof value === 'string' && value !== '' ? value : '—';
const actorName = (actor: Actor | null) => actor?.name ?? 'Pending';

export default function SupplierPaymentPrint({
    payment,
    allocations,
    attempts,
}: Props) {
    const signatories: {
        label: string;
        actor: Actor | null;
        at: string | null;
    }[] = [
        {
            label: 'Prepared by',
            actor: payment.prepared_by,
            at: payment.prepared_at,
        },
        {
            label: 'Approved by',
            actor: payment.approved_by,
            at: payment.approved_at,
        },
        {
            label: 'Confirmed by',
            actor: payment.confirmed_by,
            at: payment.confirmed_at,
        },
        { label: 'Checked / authorized by', actor: null, at: null },
    ];

    return (
        <>
            <Head title={`${payment.voucher_number} — Supplier Payment`} />
            <div className="min-h-screen bg-slate-100 px-4 py-6 print:bg-white print:px-0 print:py-0">
                <div className="mx-auto mb-5 flex max-w-5xl flex-wrap items-center justify-between gap-3 print:hidden">
                    <Link
                        href={show.url(payment.id)}
                        className="inline-flex items-center gap-2 text-sm font-semibold text-indigo-700 hover:underline dark:text-indigo-400"
                    >
                        <ArrowLeft className="size-4" /> Back to payment
                    </Link>
                    <Button onClick={() => window.print()}>
                        <Printer className="size-4" /> Print / Save as PDF
                    </Button>
                </div>

                <article className="mx-auto max-w-5xl rounded-xl border border-slate-200 bg-white p-6 text-slate-900 shadow-sm sm:p-9 print:rounded-none print:border-0 print:shadow-none">
                    <header className="flex flex-wrap items-start justify-between gap-6 border-b-2 border-slate-200 pb-7">
                        <div>
                            <div className="flex items-center gap-3">
                                <span className="flex size-11 items-center justify-center rounded-lg bg-indigo-600 text-lg font-bold text-white">
                                    A
                                </span>
                                <div>
                                    <p className="text-xl font-bold tracking-tight">
                                        ATHRIFT
                                    </p>
                                    <p className="text-xs font-semibold tracking-wide text-slate-600 uppercase">
                                        Supplier settlement voucher
                                    </p>
                                </div>
                            </div>
                            <h1 className="mt-6 text-2xl font-bold tracking-tight sm:text-3xl">
                                SUPPLIER PAYMENT
                            </h1>
                            <p className="mt-1 font-mono text-base font-bold text-indigo-700">
                                {payment.voucher_number}
                            </p>
                        </div>
                        <div className="text-left sm:text-right">
                            <span
                                className={`inline-flex rounded-full border px-3 py-1 text-xs font-bold uppercase ${
                                    payment.status === 'paid'
                                        ? 'border-emerald-300 bg-emerald-50 text-emerald-800'
                                        : payment.status === 'reversed'
                                          ? 'border-red-300 bg-red-50 text-red-800'
                                          : 'border-amber-300 bg-amber-50 text-amber-800'
                                }`}
                            >
                                {titleCase(payment.status)}
                            </span>
                            <p className="mt-4 text-xs font-bold tracking-wide text-slate-600 uppercase">
                                Net cash
                            </p>
                            <p className="mt-1 font-mono text-3xl font-bold text-indigo-700 tabular-nums">
                                {currency(payment.net_total, payment.currency)}
                            </p>
                            <p className="mt-1 text-xs text-slate-600">
                                {payment.currency}
                            </p>
                        </div>
                    </header>

                    <section className="grid gap-8 border-b border-slate-200 py-7 sm:grid-cols-2">
                        <div>
                            <h2 className="text-xs font-bold tracking-wide text-slate-600 uppercase">
                                Supplier
                            </h2>
                            <p className="mt-3 text-base font-bold">
                                {payment.supplier?.name ?? 'Unknown supplier'}
                            </p>
                            <p className="mt-2 text-sm text-slate-700">
                                Tax ID: {snapshotText(payment.supplier?.tax_id)}
                            </p>
                        </div>
                        <div className="sm:text-right">
                            <h2 className="text-xs font-bold tracking-wide text-slate-600 uppercase">
                                Payment details
                            </h2>
                            <p className="mt-3 text-base font-bold">
                                {payment.account?.code} —{' '}
                                {payment.account?.name}
                            </p>
                            <p className="mt-2 text-sm text-slate-700">
                                {titleCase(payment.payment_method ?? 'Payment')}
                                {' · '}
                                {payment.payment_date ?? 'Date not set'}
                            </p>
                            <p className="mt-1 font-mono text-xs text-slate-700">
                                Ref: {snapshotText(payment.payment_reference)}
                            </p>
                        </div>
                    </section>

                    <dl className="grid grid-cols-3 gap-6 border-b border-slate-200 py-6">
                        <div>
                            <dt className="text-xs font-bold tracking-wide text-slate-600 uppercase">
                                Gross AP settlement
                            </dt>
                            <dd className="mt-1 font-mono text-xl font-bold tabular-nums">
                                {currency(payment.amount, payment.currency)}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs font-bold tracking-wide text-slate-600 uppercase">
                                Withholding tax
                            </dt>
                            <dd className="mt-1 font-mono text-xl font-bold tabular-nums">
                                −{' '}
                                {currency(payment.wht_total, payment.currency)}
                            </dd>
                            <p className="mt-1 text-xs text-slate-600">
                                {(Number(payment.wht_rate) * 100).toFixed(4)}%
                                snapshot
                            </p>
                        </div>
                        <div>
                            <dt className="text-xs font-bold tracking-wide text-slate-600 uppercase">
                                Net cash
                            </dt>
                            <dd className="mt-1 font-mono text-xl font-bold text-emerald-800 tabular-nums">
                                {currency(payment.net_total, payment.currency)}
                            </dd>
                        </div>
                    </dl>

                    <section className="py-7">
                        <h2 className="mb-4 text-xs font-bold tracking-wide text-slate-600 uppercase">
                            Payable allocations
                        </h2>
                        <table className="w-full border-collapse text-left text-sm">
                            <thead>
                                <tr className="border-y-2 border-slate-200 text-xs tracking-wide text-slate-600 uppercase">
                                    <th className="py-3 pr-4 font-bold">
                                        Supplier bill
                                    </th>
                                    <th className="px-4 py-3 text-right font-bold">
                                        Gross
                                    </th>
                                    <th className="px-4 py-3 text-right font-bold">
                                        WHT
                                    </th>
                                    <th className="py-3 pl-4 text-right font-bold">
                                        Remitted WHT
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {allocations.map((allocation) => (
                                    <tr
                                        key={allocation.id}
                                        className="border-b border-slate-200"
                                    >
                                        <td className="py-3 pr-4 font-mono font-semibold">
                                            {allocation.document_number}
                                            {allocation.reversal_of_id && (
                                                <span className="mt-1 block text-xs text-red-700">
                                                    Reversal entry
                                                </span>
                                            )}
                                        </td>
                                        <td className="px-4 py-3 text-right font-mono tabular-nums">
                                            {currency(
                                                allocation.amount,
                                                payment.currency,
                                            )}
                                        </td>
                                        <td className="px-4 py-3 text-right font-mono tabular-nums">
                                            {currency(
                                                allocation.wht_amount,
                                                payment.currency,
                                            )}
                                        </td>
                                        <td className="py-3 pl-4 text-right font-mono tabular-nums">
                                            {currency(
                                                allocation.wht_remitted,
                                                payment.currency,
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </section>

                    <section className="border-t border-slate-200 py-6">
                        <h2 className="text-xs font-bold tracking-wide text-slate-600 uppercase">
                            Description
                        </h2>
                        <p className="mt-2 text-sm leading-relaxed">
                            {payment.description}
                        </p>
                    </section>

                    <section className="border-t border-slate-200 py-6">
                        <h2 className="mb-3 text-xs font-bold tracking-wide text-slate-600 uppercase">
                            Payment attempts
                        </h2>
                        {attempts.length === 0 ? (
                            <p className="text-sm">
                                No payment attempts recorded.
                            </p>
                        ) : (
                            <ul className="space-y-2 text-sm">
                                {attempts.map((attempt) => (
                                    <li
                                        key={attempt.id}
                                        className="flex flex-wrap justify-between gap-2"
                                    >
                                        <span className="font-semibold">
                                            #{attempt.attempt_number} —{' '}
                                            {titleCase(attempt.status)}
                                        </span>
                                        <span className="font-mono text-xs">
                                            {snapshotText(
                                                attempt.payment_reference,
                                            )}
                                        </span>
                                        <span className="text-xs text-slate-600">
                                            {actorName(attempt.created_by)} ·{' '}
                                            {formatDate(attempt.created_at)}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>

                    <section className="border-t border-slate-200 py-6">
                        <h2 className="text-xs font-bold tracking-wide text-slate-600 uppercase">
                            Journal evidence
                        </h2>
                        <div className="mt-3 grid gap-4 text-sm sm:grid-cols-2">
                            <p>
                                Original journal:{' '}
                                <span className="font-mono">
                                    {snapshotText(payment.journal_entry_id)}
                                </span>
                            </p>
                            <p>
                                Reversal journal:{' '}
                                <span className="font-mono">
                                    {snapshotText(
                                        payment.reversal_journal_entry_id,
                                    )}
                                </span>
                            </p>
                        </div>
                        {payment.reversal_reason && (
                            <p className="mt-4 text-sm">
                                <strong>Reversal reason:</strong>{' '}
                                {payment.reversal_reason}
                            </p>
                        )}
                    </section>

                    <div className="rounded-lg border border-indigo-200 bg-indigo-50 p-4 text-sm leading-relaxed text-indigo-950 print:bg-white">
                        <strong>Recognition control:</strong> Approval moves no
                        cash. Confirmation alone settles the gross supplier
                        payable, credits the net amount to the paying account,
                        and credits withholding tax to its control account.
                        Reversal is blocked after related WHT has been remitted.
                    </div>

                    <footer className="mt-12 grid gap-10 border-t border-slate-200 pt-10 sm:grid-cols-2">
                        {signatories.map(({ label, actor, at }) => (
                            <div key={label}>
                                <p className="flex items-center gap-2 text-xs font-bold tracking-wide text-slate-600 uppercase">
                                    <ShieldCheck className="size-4 text-indigo-600" />{' '}
                                    {label}
                                </p>
                                <div className="mt-8 border-b border-slate-400 pb-2 text-sm font-semibold">
                                    {actorName(actor)}
                                </div>
                                <p className="mt-2 text-xs text-slate-600">
                                    {at ? formatDate(at) : 'Signature and date'}
                                </p>
                            </div>
                        ))}
                    </footer>
                </article>
            </div>
        </>
    );
}
