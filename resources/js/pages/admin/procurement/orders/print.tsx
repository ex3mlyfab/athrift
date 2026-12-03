import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Building2, ClipboardCheck, Printer } from 'lucide-react';
import { show } from '@/actions/App/Http/Controllers/Admin/Procurement/PurchaseOrderController';
import {
    PurchaseOrderItemsTable,
    PurchaseOrderTotals,
} from '@/components/admin/procurement/purchase-order-items-table';
import { PurchaseOrderStatusBadge } from '@/components/admin/procurement/purchase-order-status-badge';
import {
    actorName,
    formatDate,
    formatKobo,
} from '@/components/admin/procurement/purchase-order-types';
import type {
    PurchaseOrder,
    ReceiptProgress,
} from '@/components/admin/procurement/purchase-order-types';
import { Button } from '@/components/ui/button';

interface Props {
    order: PurchaseOrder;
    progress: ReceiptProgress;
}

function snapshotText(value: unknown): string {
    return typeof value === 'string' || typeof value === 'number'
        ? String(value)
        : '—';
}

export default function PurchaseOrderPrint({ order, progress }: Props) {
    return (
        <>
            <Head title={`${order.po_number} — Printable Purchase Order`} />
            <div className="min-h-screen bg-slate-100 px-4 py-6 dark:bg-slate-950 print:bg-white print:px-0 print:py-0">
                <div className="mx-auto mb-5 flex max-w-5xl flex-wrap items-center justify-between gap-3 print:hidden">
                    <Link
                        href={show.url(order.id)}
                        className="inline-flex items-center gap-2 text-sm font-semibold text-indigo-700 hover:underline dark:text-indigo-300"
                    >
                        <ArrowLeft className="size-4" /> Back to purchase order
                    </Link>
                    <Button onClick={() => window.print()}>
                        <Printer className="size-4" /> Print / Save as PDF
                    </Button>
                </div>

                <article className="purchase-order-document mx-auto max-w-5xl rounded-xl border border-slate-200 bg-white p-6 text-slate-900 shadow-sm sm:p-9 print:rounded-none print:border-0 print:shadow-none">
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
                                PURCHASE ORDER
                            </h1>
                            <p className="mt-1 font-mono text-base font-bold text-indigo-700">
                                {order.po_number}
                            </p>
                        </div>
                        <div className="text-left sm:text-right">
                            <PurchaseOrderStatusBadge status={order.status} />
                            <p className="mt-4 text-xs font-bold tracking-wide text-slate-600 uppercase">
                                Order total
                            </p>
                            <p className="mt-1 text-3xl font-bold text-indigo-700 tabular-nums">
                                {formatKobo(order.total_kobo)}
                            </p>
                            <p className="mt-1 text-xs text-slate-600">
                                Revision {order.revision_number} ·{' '}
                                {order.currency}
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
                                {order.supplier?.name ??
                                    snapshotText(order.supplier_snapshot.name)}
                            </p>
                            <div className="mt-2 space-y-1 text-sm leading-relaxed">
                                <p>
                                    {snapshotText(
                                        order.supplier_snapshot.address,
                                    )}
                                </p>
                                <p>
                                    {snapshotText(
                                        order.supplier_snapshot.contact_person,
                                    )}{' '}
                                    ·{' '}
                                    {snapshotText(
                                        order.supplier_snapshot.phone,
                                    )}
                                </p>
                                <p>
                                    {snapshotText(
                                        order.supplier_snapshot.email,
                                    )}
                                </p>
                            </div>
                        </div>
                        <div className="sm:text-right">
                            <h2 className="flex items-center gap-2 text-xs font-bold tracking-wide text-slate-600 uppercase sm:justify-end">
                                <ClipboardCheck className="size-4 text-indigo-600" />{' '}
                                Deliver to
                            </h2>
                            <p className="mt-3 text-base font-bold">
                                {order.store?.name ??
                                    snapshotText(order.store_snapshot.name)}
                            </p>
                            <div className="mt-2 space-y-1 text-sm leading-relaxed">
                                <p>
                                    {snapshotText(
                                        order.store_snapshot.location,
                                    )}
                                </p>
                                <p>
                                    {snapshotText(order.store_snapshot.address)}
                                </p>
                                <p>
                                    {snapshotText(order.store_snapshot.phone)}
                                </p>
                            </div>
                        </div>
                    </section>

                    <dl className="grid grid-cols-2 gap-x-8 gap-y-4 border-b border-slate-200 py-6 sm:grid-cols-4">
                        {[
                            ['Order date', formatDate(order.order_date)],
                            ['Expected date', formatDate(order.expected_date)],
                            [
                                'Payment terms',
                                `${order.payment_terms_days} days`,
                            ],
                            ['Currency', order.currency],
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

                    <section className="py-6">
                        <h2 className="mb-4 text-xs font-bold tracking-wide text-slate-600 uppercase">
                            Items and commercial terms
                        </h2>
                        <div className="overflow-x-auto">
                            <PurchaseOrderItemsTable
                                items={order.items}
                                progressItems={progress.items}
                            />
                        </div>
                        <PurchaseOrderTotals
                            subtotal={order.subtotal}
                            taxTotal={order.tax_total}
                            total={order.total}
                        />
                    </section>

                    <section className="grid gap-6 border-t border-slate-200 py-6 sm:grid-cols-2">
                        <div>
                            <h2 className="text-xs font-bold tracking-wide text-slate-600 uppercase">
                                Instructions / notes
                            </h2>
                            <p className="mt-2 text-sm leading-relaxed">
                                {order.notes || 'No additional instructions.'}
                            </p>
                        </div>
                        <div>
                            <h2 className="text-xs font-bold tracking-wide text-slate-600 uppercase">
                                Confirmed receipt
                            </h2>
                            <p className="mt-2 text-sm font-semibold">
                                {progress.received_quantity.toLocaleString(
                                    'en-NG',
                                )}{' '}
                                of{' '}
                                {progress.ordered_quantity.toLocaleString(
                                    'en-NG',
                                )}{' '}
                                units ({progress.percentage}%)
                            </p>
                            <p className="mt-1 text-sm text-slate-600">
                                Only confirmed, PO-linked goods received notes
                                are counted.
                            </p>
                        </div>
                    </section>

                    <div className="rounded-lg border border-indigo-200 bg-indigo-50 p-4 text-sm leading-relaxed text-indigo-900 print:bg-white">
                        <strong>Commitment document:</strong> This purchase
                        order authorizes the stated commercial commitment only.
                        Approval does not itself create inventory, supplier
                        payables, expenses, cash movements, or ledger entries.
                    </div>

                    <footer className="mt-12 grid gap-10 border-t border-slate-200 pt-10 sm:grid-cols-2">
                        <div>
                            <div className="border-b border-slate-400 pb-2">
                                <p className="text-xs font-bold tracking-wide text-slate-600 uppercase">
                                    Prepared / submitted by
                                </p>
                                <p className="mt-1 text-sm font-semibold">
                                    {actorName(
                                        order.submitter ?? order.creator,
                                    )}
                                </p>
                            </div>
                            <p className="mt-2 text-xs text-slate-600">
                                Date:{' '}
                                {formatDate(
                                    order.submitted_at ?? order.created_at,
                                )}
                            </p>
                        </div>
                        <div>
                            <div className="border-b border-slate-400 pb-2">
                                <p className="text-xs font-bold tracking-wide text-slate-600 uppercase">
                                    Authorized approver
                                </p>
                                <p className="mt-1 text-sm font-semibold">
                                    {order.approver
                                        ? actorName(order.approver)
                                        : 'Pending approval'}
                                </p>
                            </div>
                            <p className="mt-2 text-xs text-slate-600">
                                Date: {formatDate(order.approved_at)}
                            </p>
                        </div>
                    </footer>

                    <p className="mt-10 border-t border-slate-200 pt-4 text-center text-xs text-slate-600">
                        {order.po_number} · Revision {order.revision_number} ·
                        Generated {new Date().toLocaleDateString('en-NG')}
                    </p>
                </article>
            </div>

            <style>{`
                @page {
                    size: A4 portrait;
                    margin: 14mm 12mm;
                }
                @media print {
                    body, #root {
                        background: #fff !important;
                    }
                    #nprogress {
                        display: none !important;
                    }
                    .purchase-order-document {
                        max-width: none !important;
                        margin: 0 !important;
                        padding: 0 !important;
                        break-inside: auto;
                    }
                    .purchase-order-document table {
                        font-size: 10px !important;
                    }
                    .purchase-order-document th,
                    .purchase-order-document td {
                        padding: 7px 6px !important;
                    }
                    .purchase-order-document footer,
                    .purchase-order-document section {
                        break-inside: avoid;
                    }
                    * {
                        -webkit-print-color-adjust: exact;
                        print-color-adjust: exact;
                    }
                }
            `}</style>
        </>
    );
}
