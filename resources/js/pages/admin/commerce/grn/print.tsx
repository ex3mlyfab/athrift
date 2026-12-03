import { Head, Link } from '@inertiajs/react';
import {
    ArrowLeft,
    Building2,
    ClipboardCheck,
    MapPin,
    Printer,
} from 'lucide-react';
import { show } from '@/actions/App/Http/Controllers/Commerce/GoodsReceivedNoteController';
import {
    GoodsReceiptItemsTable,
    GoodsReceiptStatusBadge,
    GoodsReceiptTotals,
} from '@/components/admin/procurement/goods-receipt-document';
import type { GoodsReceipt } from '@/components/admin/procurement/goods-receipt-types';
import {
    actorName,
    formatDate,
    formatKobo,
} from '@/components/admin/procurement/purchase-order-types';
import { Button } from '@/components/ui/button';

interface Props {
    grn: GoodsReceipt;
}

function snapshotText(value: unknown): string {
    return typeof value === 'string' || typeof value === 'number'
        ? String(value)
        : '—';
}

export default function GRNPrint({ grn }: Props) {
    return (
        <>
            <Head title={`${grn.grn_number} — Printable goods receipt`} />
            <div className="min-h-screen bg-slate-100 px-4 py-6 dark:bg-slate-950 print:bg-white print:px-0 print:py-0">
                <div className="mx-auto mb-5 flex max-w-5xl flex-wrap items-center justify-between gap-3 print:hidden">
                    <Link
                        href={show.url(grn.id)}
                        className="inline-flex items-center gap-2 text-sm font-semibold text-indigo-700 hover:underline dark:text-indigo-300"
                    >
                        <ArrowLeft className="size-4" /> Back to receipt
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
                                        Procurement document
                                    </p>
                                </div>
                            </div>
                            <h1 className="mt-6 text-2xl font-bold tracking-tight sm:text-3xl">
                                GOODS RECEIVED NOTE
                            </h1>
                            <p className="mt-1 font-mono text-base font-bold text-indigo-700">
                                {grn.grn_number}
                            </p>
                        </div>
                        <div className="text-left sm:text-right">
                            <GoodsReceiptStatusBadge status={grn.status} />
                            <p className="mt-4 text-xs font-bold tracking-wide text-slate-600 uppercase">
                                Supplier payable
                            </p>
                            <p className="mt-1 text-3xl font-bold text-indigo-700 tabular-nums">
                                {formatKobo(grn.total_kobo)}
                            </p>
                            <p className="mt-1 text-xs text-slate-600">
                                {grn.payment_terms_days}-day terms · NGN
                            </p>
                        </div>
                    </header>

                    <section className="grid gap-8 border-b border-slate-200 py-7 sm:grid-cols-2">
                        <div>
                            <h2 className="flex items-center gap-2 text-xs font-bold tracking-wide text-slate-600 uppercase">
                                <Building2 className="size-4 text-indigo-600" />{' '}
                                Supplier
                            </h2>
                            <p className="mt-3 text-base font-bold">
                                {grn.supplier?.name ??
                                    snapshotText(grn.supplier_snapshot.name)}
                            </p>
                            <div className="mt-2 space-y-1 text-sm text-slate-700">
                                <p>
                                    Tax ID:{' '}
                                    {snapshotText(grn.supplier_snapshot.tax_id)}
                                </p>
                                <p>
                                    Terms: {grn.payment_terms_days} days from
                                    receipt
                                </p>
                            </div>
                        </div>
                        <div className="sm:text-right">
                            <h2 className="flex items-center gap-2 text-xs font-bold tracking-wide text-slate-600 uppercase sm:justify-end">
                                <MapPin className="size-4 text-indigo-600" />{' '}
                                Received into
                            </h2>
                            <p className="mt-3 text-base font-bold">
                                {grn.store?.name ??
                                    snapshotText(grn.store_snapshot.name)}
                            </p>
                            <p className="mt-2 text-sm text-slate-700">
                                {snapshotText(grn.store_snapshot.location)}
                            </p>
                        </div>
                    </section>

                    <dl className="grid grid-cols-2 gap-x-8 gap-y-4 border-b border-slate-200 py-6 sm:grid-cols-4">
                        {[
                            ['Receipt date', formatDate(grn.received_date)],
                            [
                                'Purchase order',
                                grn.purchase_order?.po_number ??
                                    'Non-PO receipt',
                            ],
                            [
                                'Payable due',
                                grn.payable
                                    ? formatDate(grn.payable.due_date)
                                    : 'Not posted',
                            ],
                            [
                                'Journal',
                                grn.journal_entry?.reference ?? 'Not posted',
                            ],
                        ].map(([label, value]) => (
                            <div key={label}>
                                <dt className="text-xs font-bold tracking-wide text-slate-600 uppercase">
                                    {label}
                                </dt>
                                <dd className="mt-1 text-sm font-semibold">
                                    {value}
                                </dd>
                            </div>
                        ))}
                    </dl>

                    <section className="py-7">
                        <h2 className="mb-4 flex items-center gap-2 text-xs font-bold tracking-wide text-slate-600 uppercase">
                            <ClipboardCheck className="size-4 text-indigo-600" />
                            Goods received
                        </h2>
                        <GoodsReceiptItemsTable items={grn.items} />
                        <GoodsReceiptTotals grn={grn} />
                    </section>

                    <section className="border-t border-slate-200 py-6">
                        <h2 className="text-xs font-bold tracking-wide text-slate-600 uppercase">
                            Delivery / inspection notes
                        </h2>
                        <p className="mt-2 text-sm leading-relaxed">
                            {grn.notes ?? 'No additional delivery notes.'}
                        </p>
                    </section>

                    {(grn.cancellation_reason || grn.reversal_reason) && (
                        <section className="border-t border-slate-200 py-6">
                            <h2 className="text-xs font-bold tracking-wide text-slate-600 uppercase">
                                {grn.status === 'cancelled'
                                    ? 'Cancellation reason'
                                    : 'Reversal reason'}
                            </h2>
                            <p className="mt-2 text-sm leading-relaxed">
                                {grn.cancellation_reason ?? grn.reversal_reason}
                            </p>
                        </section>
                    )}

                    <div className="rounded-lg border border-indigo-200 bg-indigo-50 p-4 text-sm leading-relaxed text-indigo-950 print:bg-white">
                        <strong>Recognition control:</strong> Inventory and the
                        supplier payable are recognized only when this receipt
                        is confirmed by an administrator other than its
                        preparer. Rejected units are excluded from stock and
                        payable value.
                    </div>

                    <footer className="mt-12 grid gap-10 border-t border-slate-200 pt-10 sm:grid-cols-2">
                        <div>
                            <p className="text-xs font-bold tracking-wide text-slate-600 uppercase">
                                Received / prepared by
                            </p>
                            <div className="mt-8 border-b border-slate-400 pb-2 text-sm font-semibold">
                                {actorName(grn.received_by)}
                            </div>
                            <p className="mt-2 text-xs text-slate-600">
                                Receiver signature and date
                            </p>
                        </div>
                        <div>
                            <p className="text-xs font-bold tracking-wide text-slate-600 uppercase">
                                Confirmed / checked by
                            </p>
                            <div className="mt-8 border-b border-slate-400 pb-2 text-sm font-semibold">
                                {grn.confirmer
                                    ? actorName(grn.confirmer)
                                    : 'Pending independent confirmation'}
                            </div>
                            <p className="mt-2 text-xs text-slate-600">
                                Checker signature and date
                            </p>
                        </div>
                    </footer>
                </article>
            </div>
        </>
    );
}
