import { Head, Link, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    BadgeCheck,
    Ban,
    Building2,
    CalendarDays,
    Check,
    CheckCircle2,
    CircleDollarSign,
    ClipboardCheck,
    FilePenLine,
    FileText,
    History,
    LockKeyhole,
    MapPin,
    PackageCheck,
    Pencil,
    Printer,
    Send,
    ShieldCheck,
    Store,
    XCircle,
} from 'lucide-react';
import {
    approve,
    approveRevision,
    cancel,
    close,
    edit,
    index,
    print,
    reject,
    rejectRevision,
    revisionCreate,
    submit,
} from '@/actions/App/Http/Controllers/Admin/Procurement/PurchaseOrderController';
import { PurchaseOrderActionButton } from '@/components/admin/procurement/purchase-order-action-button';
import {
    PurchaseOrderItemsTable,
    PurchaseOrderTotals,
} from '@/components/admin/procurement/purchase-order-items-table';
import { PurchaseOrderStatusBadge } from '@/components/admin/procurement/purchase-order-status-badge';
import {
    actorName,
    formatAmount,
    formatDate,
    formatDateTime,
    formatKobo,
} from '@/components/admin/procurement/purchase-order-types';
import type {
    CreditExposure,
    PurchaseOrder,
    PurchaseOrderActivity,
    PurchaseOrderStatus,
    ReceiptProgress,
} from '@/components/admin/procurement/purchase-order-types';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import AdminLayout from '@/layouts/AdminLayout';

interface Props {
    order: PurchaseOrder;
    progress: ReceiptProgress;
    creditExposure: CreditExposure;
    activities: PurchaseOrderActivity[];
    canManage: boolean;
    canApprove: boolean;
    canCancel: boolean;
}

interface SharedProps {
    auth: { user: { id: string } };
    flash?: { success?: string };
    errors: Record<string, string | undefined>;
    [key: string]: unknown;
}

const ACTION_LABELS: Record<string, string> = {
    'purchase_order.created': 'Draft created',
    'purchase_order.updated': 'Draft updated',
    'purchase_order.submitted': 'Submitted for approval',
    'purchase_order.approved': 'Purchase order approved',
    'purchase_order.rejected': 'Purchase order rejected',
    'purchase_order.revision_requested': 'Revision requested',
    'purchase_order.revision_approved': 'Revision approved and applied',
    'purchase_order.revision_rejected': 'Revision rejected',
    'purchase_order.cancelled': 'Purchase order cancelled',
    'purchase_order.closed': 'Remainder closed',
    'purchase_order.receipt_progress': 'Receipt progress updated',
};

const FLOW_STAGES: { label: string; statuses: PurchaseOrderStatus[] }[] = [
    { label: 'Draft', statuses: ['draft'] },
    { label: 'Approval', statuses: ['pending_approval'] },
    { label: 'Approved', statuses: ['approved'] },
    { label: 'Receipt', statuses: ['partially_received', 'received'] },
    { label: 'Closed', statuses: ['closed'] },
];

function snapshotText(value: unknown): string {
    return typeof value === 'string' || typeof value === 'number'
        ? String(value)
        : '—';
}

function LifecycleStrip({ status }: { status: PurchaseOrderStatus }) {
    if (status === 'cancelled' || status === 'rejected') {
        return (
            <div className="flex flex-wrap items-center gap-3 rounded-lg border border-red-200 bg-red-50 px-4 py-3 dark:border-red-800 dark:bg-red-950/40">
                <XCircle className="size-5 text-red-700 dark:text-red-300" />
                <p className="text-sm font-semibold text-red-800 dark:text-red-200">
                    Workflow stopped — this purchase order is{' '}
                    {status.replace('_', ' ')}.
                </p>
            </div>
        );
    }

    const currentIndex = FLOW_STAGES.findIndex((stage) =>
        stage.statuses.includes(status),
    );

    return (
        <ol
            className="grid grid-cols-5 gap-2"
            aria-label="Purchase order lifecycle"
        >
            {FLOW_STAGES.map((stage, stageIndex) => {
                const complete = stageIndex < currentIndex;
                const active = stageIndex === currentIndex;

                return (
                    <li key={stage.label} className="min-w-0">
                        <div className="flex items-center gap-2">
                            <span
                                className={`flex size-7 shrink-0 items-center justify-center rounded-full border text-xs font-bold ${complete ? 'border-emerald-600 bg-emerald-600 text-white' : active ? 'border-indigo-600 bg-indigo-600 text-white' : 'border-slate-300 bg-white text-slate-600 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-300'}`}
                                aria-current={active ? 'step' : undefined}
                            >
                                {complete ? (
                                    <Check className="size-4" />
                                ) : (
                                    stageIndex + 1
                                )}
                            </span>
                            {stageIndex < FLOW_STAGES.length - 1 && (
                                <span
                                    className={`hidden h-0.5 flex-1 sm:block ${complete ? 'bg-emerald-500' : 'bg-slate-200 dark:bg-slate-700'}`}
                                    aria-hidden="true"
                                />
                            )}
                        </div>
                        <p
                            className={`mt-2 truncate text-xs font-bold ${active ? 'text-indigo-700 dark:text-indigo-300' : 'text-slate-600 dark:text-slate-300'}`}
                        >
                            {stage.label}
                        </p>
                    </li>
                );
            })}
        </ol>
    );
}

export default function PurchaseOrderShow({
    order,
    progress,
    creditExposure,
    activities,
    canManage,
    canApprove,
    canCancel,
}: Props) {
    const page = usePage<SharedProps>();
    const currentAdminId = page.props.auth.user.id;
    const pendingRevision = order.pending_revision;
    const revisionAllowed = [
        'approved',
        'partially_received',
        'rejected',
    ].includes(order.status);
    const cancellable = [
        'draft',
        'pending_approval',
        'rejected',
        'approved',
    ].includes(order.status);
    const closable = ['partially_received', 'received'].includes(order.status);
    const canDecide = canApprove && order.submitted_by !== currentAdminId;
    const canDecideRevision =
        canApprove && pendingRevision?.created_by !== currentAdminId;
    const supplierSnapshot = order.supplier_snapshot;
    const storeSnapshot = order.store_snapshot;
    const terminalReason =
        order.rejection_reason ??
        order.cancellation_reason ??
        order.closure_reason;

    return (
        <AdminLayout>
            <>
                <Head title={`${order.po_number} — Purchase Order`} />
                <div className="dashboard-body space-y-6">
                    <div>
                        <Link
                            href={index.url()}
                            className="mb-4 inline-flex items-center gap-2 text-sm font-semibold text-indigo-700 hover:underline dark:text-indigo-300"
                        >
                            <ArrowLeft className="size-4" /> Purchase orders
                        </Link>
                        <div className="flex flex-wrap items-start justify-between gap-5">
                            <div>
                                <div className="flex flex-wrap items-center gap-3">
                                    <h1 className="font-mono text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl dark:text-slate-100">
                                        {order.po_number}
                                    </h1>
                                    <PurchaseOrderStatusBadge
                                        status={order.status}
                                    />
                                </div>
                                <div className="mt-3 flex flex-wrap gap-x-5 gap-y-2 text-sm text-slate-600 dark:text-slate-300">
                                    <span className="inline-flex items-center gap-2">
                                        <Building2 className="size-4" />{' '}
                                        {order.supplier?.name ??
                                            snapshotText(supplierSnapshot.name)}
                                    </span>
                                    <span className="inline-flex items-center gap-2">
                                        <MapPin className="size-4" />{' '}
                                        {order.store?.name ??
                                            snapshotText(storeSnapshot.name)}
                                    </span>
                                    <span className="inline-flex items-center gap-2">
                                        <CalendarDays className="size-4" />{' '}
                                        Ordered {formatDate(order.order_date)}
                                    </span>
                                </div>
                            </div>
                            <div className="text-left sm:text-right">
                                <p className="text-xs font-bold tracking-wide text-slate-600 uppercase dark:text-slate-300">
                                    Committed value
                                </p>
                                <p className="mt-1 text-3xl font-bold text-indigo-700 tabular-nums dark:text-indigo-300">
                                    {formatKobo(order.total_kobo)}
                                </p>
                                <p className="mt-1 text-xs text-slate-600 dark:text-slate-300">
                                    Revision {order.revision_number} ·{' '}
                                    {order.currency}
                                </p>
                            </div>
                        </div>
                    </div>

                    {page.props.flash?.success && (
                        <Alert className="border-emerald-300 bg-emerald-50 text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-200">
                            <CheckCircle2 />
                            <AlertTitle>Success</AlertTitle>
                            <AlertDescription>
                                {page.props.flash.success}
                            </AlertDescription>
                        </Alert>
                    )}
                    {page.props.errors.error && (
                        <Alert variant="destructive">
                            <AlertTriangle />
                            <AlertTitle>Action not completed</AlertTitle>
                            <AlertDescription>
                                {page.props.errors.error}
                            </AlertDescription>
                        </Alert>
                    )}
                    {terminalReason && (
                        <Alert
                            variant={
                                order.status === 'closed'
                                    ? 'default'
                                    : 'destructive'
                            }
                        >
                            <FileText />
                            <AlertTitle>
                                {order.status === 'closed'
                                    ? 'Closure reason'
                                    : 'Decision reason'}
                            </AlertTitle>
                            <AlertDescription>
                                {terminalReason}
                            </AlertDescription>
                        </Alert>
                    )}

                    <Card>
                        <CardContent className="space-y-5">
                            <LifecycleStrip status={order.status} />
                            <div className="flex flex-wrap items-center gap-2 border-t border-slate-200 pt-4 dark:border-slate-700">
                                <Link href={print.url(order.id)}>
                                    <Button variant="outline">
                                        <Printer className="size-4" /> Print /
                                        PDF
                                    </Button>
                                </Link>
                                {order.status === 'draft' &&
                                    canManage &&
                                    !pendingRevision && (
                                        <>
                                            <Link href={edit.url(order.id)}>
                                                <Button variant="outline">
                                                    <Pencil className="size-4" />{' '}
                                                    Edit draft
                                                </Button>
                                            </Link>
                                            <PurchaseOrderActionButton
                                                url={submit.url(order.id)}
                                                label="Submit for approval"
                                                confirmLabel="Submit purchase order"
                                                description="The submitted values become read-only. A different administrator must approve or reject this purchase order."
                                                variant="default"
                                                icon={Send}
                                            />
                                        </>
                                    )}
                                {order.status === 'pending_approval' &&
                                    canDecide &&
                                    !pendingRevision && (
                                        <>
                                            <PurchaseOrderActionButton
                                                url={approve.url(order.id)}
                                                label="Approve"
                                                confirmLabel="Approve purchase order"
                                                description="Approval records a supplier commitment only. It does not create inventory, payables, expenses, cash, or ledger entries."
                                                variant="default"
                                                icon={BadgeCheck}
                                            />
                                            <PurchaseOrderActionButton
                                                url={reject.url(order.id)}
                                                label="Reject"
                                                confirmLabel="Reject purchase order"
                                                description="Rejection stops approval and requires a reason. The maker can then submit an audited revision."
                                                reasonRequired
                                                variant="destructive"
                                                icon={XCircle}
                                            />
                                        </>
                                    )}
                                {order.status === 'pending_approval' &&
                                    canApprove &&
                                    !canDecide && (
                                        <Alert className="border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950/50 dark:text-amber-200">
                                            <LockKeyhole />
                                            <AlertTitle>
                                                Maker/checker separation
                                            </AlertTitle>
                                            <AlertDescription>
                                                You submitted this purchase
                                                order. Another administrator
                                                must decide it, even if you hold
                                                approval permission.
                                            </AlertDescription>
                                        </Alert>
                                    )}
                                {revisionAllowed &&
                                    canManage &&
                                    !pendingRevision && (
                                        <Link
                                            href={revisionCreate.url(order.id)}
                                        >
                                            <Button
                                                variant={
                                                    order.status === 'rejected'
                                                        ? 'default'
                                                        : 'outline'
                                                }
                                            >
                                                <FilePenLine className="size-4" />{' '}
                                                Request revision
                                            </Button>
                                        </Link>
                                    )}
                                {cancellable &&
                                    canCancel &&
                                    !pendingRevision &&
                                    progress.received_quantity === 0 && (
                                        <PurchaseOrderActionButton
                                            url={cancel.url(order.id)}
                                            label="Cancel"
                                            confirmLabel="Cancel purchase order"
                                            description="Cancellation is permanent and requires no confirmed receipt. Record why the supplier commitment is being stopped."
                                            reasonRequired
                                            variant="destructive"
                                            icon={Ban}
                                        />
                                    )}
                                {closable && canCancel && !pendingRevision && (
                                    <PurchaseOrderActionButton
                                        url={close.url(order.id)}
                                        label="Close remainder"
                                        confirmLabel="Close purchase order"
                                        description="Close the undelivered remainder without creating a cancellation or financial reversal. Record why no further delivery is expected."
                                        reasonRequired
                                        variant="destructive"
                                        icon={ClipboardCheck}
                                    />
                                )}
                            </div>
                        </CardContent>
                    </Card>

                    {pendingRevision && (
                        <Card className="border-amber-300 dark:border-amber-700">
                            <CardHeader>
                                <div className="flex flex-wrap items-center justify-between gap-3">
                                    <CardTitle className="flex items-center gap-2 text-lg">
                                        <FilePenLine className="size-5 text-amber-700 dark:text-amber-300" />{' '}
                                        Revision{' '}
                                        {pendingRevision.revision_number}{' '}
                                        awaiting approval
                                    </CardTitle>
                                    <Badge
                                        variant="outline"
                                        className="border-amber-300 bg-amber-50 font-bold text-amber-800 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-300"
                                    >
                                        Pending
                                    </Badge>
                                </div>
                                <CardDescription>
                                    Requested by{' '}
                                    {actorName(pendingRevision.creator)} on{' '}
                                    {formatDateTime(pendingRevision.created_at)}
                                    . Approved values remain unchanged until
                                    this revision is approved.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div className="grid gap-4 sm:grid-cols-3">
                                    <div className="rounded-lg bg-slate-50 p-4 dark:bg-slate-800/60">
                                        <p className="text-xs font-bold tracking-wide text-slate-600 uppercase dark:text-slate-300">
                                            Current total
                                        </p>
                                        <p className="mt-2 text-lg font-bold tabular-nums">
                                            {formatAmount(order.total)}
                                        </p>
                                    </div>
                                    <div className="rounded-lg bg-amber-50 p-4 dark:bg-amber-950/40">
                                        <p className="text-xs font-bold tracking-wide text-amber-800 uppercase dark:text-amber-300">
                                            Proposed total
                                        </p>
                                        <p className="mt-2 text-lg font-bold text-amber-900 tabular-nums dark:text-amber-200">
                                            {formatAmount(
                                                pendingRevision.after_snapshot
                                                    .total,
                                            )}
                                        </p>
                                    </div>
                                    <div className="rounded-lg bg-slate-50 p-4 dark:bg-slate-800/60">
                                        <p className="text-xs font-bold tracking-wide text-slate-600 uppercase dark:text-slate-300">
                                            Proposed lines
                                        </p>
                                        <p className="mt-2 text-lg font-bold tabular-nums">
                                            {
                                                pendingRevision.after_snapshot
                                                    .lines.length
                                            }
                                        </p>
                                    </div>
                                </div>
                                <div>
                                    <p className="text-xs font-bold tracking-wide text-slate-600 uppercase dark:text-slate-300">
                                        Revision reason
                                    </p>
                                    <p className="mt-2 text-sm leading-relaxed">
                                        {pendingRevision.reason}
                                    </p>
                                </div>
                                {canDecideRevision ? (
                                    <div className="flex flex-wrap gap-2">
                                        <PurchaseOrderActionButton
                                            url={approveRevision.url(order.id)}
                                            label="Approve revision"
                                            confirmLabel="Apply revision"
                                            description="Apply the proposed values, increment the revision number, and recheck the supplier credit limit. A different administrator must make this decision."
                                            variant="default"
                                            icon={ShieldCheck}
                                        />
                                        <PurchaseOrderActionButton
                                            url={rejectRevision.url(order.id)}
                                            label="Reject revision"
                                            confirmLabel="Reject revision"
                                            description="The proposed snapshot stays in the audit trail and the current purchase order values remain unchanged."
                                            reasonRequired
                                            variant="destructive"
                                            icon={XCircle}
                                        />
                                    </div>
                                ) : canApprove ? (
                                    <Alert>
                                        <LockKeyhole />
                                        <AlertTitle>
                                            Separate approval required
                                        </AlertTitle>
                                        <AlertDescription>
                                            You requested this revision and
                                            cannot approve or reject it.
                                        </AlertDescription>
                                    </Alert>
                                ) : null}
                            </CardContent>
                        </Card>
                    )}

                    <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_340px]">
                        <Card>
                            <CardHeader>
                                <div className="flex flex-wrap items-center justify-between gap-3">
                                    <CardTitle className="flex items-center gap-2 text-lg">
                                        <PackageCheck className="size-5 text-indigo-600 dark:text-indigo-400" />{' '}
                                        Order lines
                                    </CardTitle>
                                    <span className="text-xs font-semibold text-slate-600 dark:text-slate-300">
                                        Server-calculated amounts
                                    </span>
                                </div>
                            </CardHeader>
                            <CardContent className="space-y-5">
                                <div>
                                    <div className="mb-2 flex items-center justify-between gap-4 text-sm">
                                        <span className="font-semibold">
                                            Confirmed receipt progress
                                        </span>
                                        <span className="font-bold tabular-nums">
                                            {progress.percentage}%
                                        </span>
                                    </div>
                                    <div
                                        className="h-2.5 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700"
                                        role="progressbar"
                                        aria-label="Confirmed receipt progress"
                                        aria-valuemin={0}
                                        aria-valuemax={100}
                                        aria-valuenow={progress.percentage}
                                    >
                                        <div
                                            className="h-full rounded-full bg-emerald-600 transition-all dark:bg-emerald-500"
                                            style={{
                                                width: `${progress.percentage}%`,
                                            }}
                                        />
                                    </div>
                                    <div className="mt-2 flex flex-wrap gap-x-5 gap-y-1 text-xs text-slate-600 dark:text-slate-300">
                                        <span>
                                            Ordered:{' '}
                                            <strong className="text-slate-900 dark:text-slate-100">
                                                {progress.ordered_quantity.toLocaleString(
                                                    'en-NG',
                                                )}
                                            </strong>
                                        </span>
                                        <span>
                                            Confirmed:{' '}
                                            <strong className="text-emerald-700 dark:text-emerald-400">
                                                {progress.received_quantity.toLocaleString(
                                                    'en-NG',
                                                )}
                                            </strong>
                                        </span>
                                        <span>
                                            Remaining:{' '}
                                            <strong className="text-slate-900 dark:text-slate-100">
                                                {progress.remaining_quantity.toLocaleString(
                                                    'en-NG',
                                                )}
                                            </strong>
                                        </span>
                                    </div>
                                </div>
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
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-lg">
                                    <CircleDollarSign className="size-5 text-indigo-600 dark:text-indigo-400" />{' '}
                                    Supplier exposure
                                </CardTitle>
                                <CardDescription>
                                    Payables plus other approved commitments and
                                    this order.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <dl className="space-y-3 text-sm">
                                    {[
                                        [
                                            'Outstanding payables',
                                            creditExposure.payables_kobo,
                                        ],
                                        [
                                            'Other approved POs',
                                            creditExposure.commitments_kobo,
                                        ],
                                        [
                                            'This purchase order',
                                            creditExposure.proposed_kobo,
                                        ],
                                    ].map(([label, value]) => (
                                        <div
                                            key={String(label)}
                                            className="flex justify-between gap-4"
                                        >
                                            <dt className="text-slate-600 dark:text-slate-300">
                                                {label}
                                            </dt>
                                            <dd className="font-semibold tabular-nums">
                                                {formatKobo(Number(value))}
                                            </dd>
                                        </div>
                                    ))}
                                    <div className="flex justify-between gap-4 border-t border-slate-200 pt-3 dark:border-slate-700">
                                        <dt className="font-bold">
                                            Projected exposure
                                        </dt>
                                        <dd className="font-bold text-indigo-700 tabular-nums dark:text-indigo-300">
                                            {formatKobo(
                                                creditExposure.exposure_kobo,
                                            )}
                                        </dd>
                                    </div>
                                    <div className="flex justify-between gap-4">
                                        <dt className="text-slate-600 dark:text-slate-300">
                                            Credit limit
                                        </dt>
                                        <dd className="font-semibold tabular-nums">
                                            {creditExposure.limit_kobo === null
                                                ? 'Unlimited'
                                                : formatKobo(
                                                      creditExposure.limit_kobo,
                                                  )}
                                        </dd>
                                    </div>
                                    {creditExposure.remaining_kobo !== null && (
                                        <div
                                            className={`flex justify-between gap-4 rounded-md px-3 py-2 ${creditExposure.remaining_kobo < 0 ? 'bg-red-50 text-red-800 dark:bg-red-950/50 dark:text-red-200' : 'bg-emerald-50 text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-200'}`}
                                        >
                                            <dt className="font-semibold">
                                                Remaining headroom
                                            </dt>
                                            <dd className="font-bold tabular-nums">
                                                {formatKobo(
                                                    creditExposure.remaining_kobo,
                                                )}
                                            </dd>
                                        </div>
                                    )}
                                </dl>
                                <Alert>
                                    <LockKeyhole />
                                    <AlertTitle>Commitment only</AlertTitle>
                                    <AlertDescription>
                                        Credit is checked again at approval. No
                                        payable or ledger balance is created by
                                        this document.
                                    </AlertDescription>
                                </Alert>
                            </CardContent>
                        </Card>
                    </div>

                    <div className="grid items-start gap-6 lg:grid-cols-2">
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-lg">
                                    <Building2 className="size-5 text-indigo-600 dark:text-indigo-400" />{' '}
                                    Commercial snapshot
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <dl className="grid gap-x-6 gap-y-5 sm:grid-cols-2">
                                    {[
                                        [
                                            'Supplier contact',
                                            snapshotText(
                                                supplierSnapshot.contact_person,
                                            ),
                                        ],
                                        [
                                            'Supplier phone',
                                            snapshotText(
                                                supplierSnapshot.phone,
                                            ),
                                        ],
                                        [
                                            'Supplier email',
                                            snapshotText(
                                                supplierSnapshot.email,
                                            ),
                                        ],
                                        [
                                            'Payment terms',
                                            `${order.payment_terms_days} days`,
                                        ],
                                        [
                                            'Order date',
                                            formatDate(order.order_date),
                                        ],
                                        [
                                            'Expected date',
                                            formatDate(order.expected_date),
                                        ],
                                        [
                                            'Destination',
                                            snapshotText(storeSnapshot.name),
                                        ],
                                        [
                                            'Location',
                                            snapshotText(
                                                storeSnapshot.location,
                                            ),
                                        ],
                                        [
                                            'Created by',
                                            actorName(order.creator),
                                        ],
                                        [
                                            'Submitted by',
                                            order.submitter
                                                ? actorName(order.submitter)
                                                : '—',
                                        ],
                                        [
                                            'Approved by',
                                            order.approver
                                                ? actorName(order.approver)
                                                : '—',
                                        ],
                                        [
                                            'Approved at',
                                            formatDateTime(order.approved_at),
                                        ],
                                    ].map(([label, value]) => (
                                        <div key={label}>
                                            <dt className="text-xs font-bold tracking-wide text-slate-600 uppercase dark:text-slate-300">
                                                {label}
                                            </dt>
                                            <dd className="mt-1 text-sm leading-relaxed font-medium">
                                                {value}
                                            </dd>
                                        </div>
                                    ))}
                                    <div className="sm:col-span-2">
                                        <dt className="text-xs font-bold tracking-wide text-slate-600 uppercase dark:text-slate-300">
                                            Notes
                                        </dt>
                                        <dd className="mt-1 text-sm leading-relaxed">
                                            {order.notes || '—'}
                                        </dd>
                                    </div>
                                </dl>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-lg">
                                    <ClipboardCheck className="size-5 text-indigo-600 dark:text-indigo-400" />{' '}
                                    Linked goods received notes
                                </CardTitle>
                                <CardDescription>
                                    Only confirmed GRNs linked to this PO and
                                    its lines count toward progress.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                {(order.goods_received_notes ?? []).length ===
                                0 ? (
                                    <div className="rounded-lg border border-dashed border-slate-300 px-4 py-10 text-center dark:border-slate-600">
                                        <Store className="mx-auto size-6 text-slate-500" />
                                        <p className="mt-3 text-sm font-semibold">
                                            No goods received notes linked
                                        </p>
                                        <p className="mt-1 text-sm text-slate-600 dark:text-slate-300">
                                            Receipt progress remains zero until
                                            a linked GRN is confirmed.
                                        </p>
                                    </div>
                                ) : (
                                    <ul className="divide-y divide-slate-200 dark:divide-slate-700">
                                        {(order.goods_received_notes ?? []).map(
                                            (grn) => (
                                                <li
                                                    key={grn.id}
                                                    className="flex flex-wrap items-center justify-between gap-3 py-3 first:pt-0 last:pb-0"
                                                >
                                                    <div>
                                                        <p className="font-mono text-sm font-bold">
                                                            {grn.grn_number}
                                                        </p>
                                                        <p className="mt-1 text-xs text-slate-600 dark:text-slate-300">
                                                            Received{' '}
                                                            {formatDate(
                                                                grn.received_date,
                                                            )}
                                                        </p>
                                                    </div>
                                                    <Badge
                                                        variant="outline"
                                                        className={
                                                            grn.status ===
                                                            'confirmed'
                                                                ? 'border-emerald-300 bg-emerald-50 font-bold text-emerald-800 dark:border-emerald-700 dark:bg-emerald-950 dark:text-emerald-300'
                                                                : 'border-amber-300 bg-amber-50 font-bold text-amber-800 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-300'
                                                        }
                                                    >
                                                        {grn.status}
                                                    </Badge>
                                                </li>
                                            ),
                                        )}
                                    </ul>
                                )}
                            </CardContent>
                        </Card>
                    </div>

                    <div className="grid items-start gap-6 lg:grid-cols-2">
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-lg">
                                    <History className="size-5 text-indigo-600 dark:text-indigo-400" />{' '}
                                    Revision history
                                </CardTitle>
                                <CardDescription>
                                    Immutable before-and-after snapshots with
                                    separate decisions.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                {(order.revisions ?? []).length === 0 ? (
                                    <p className="py-6 text-center text-sm text-slate-600 dark:text-slate-300">
                                        No revisions have been requested.
                                    </p>
                                ) : (
                                    <div className="space-y-4">
                                        {(order.revisions ?? []).map(
                                            (revision) => (
                                                <div
                                                    key={revision.id}
                                                    className="rounded-lg border border-slate-200 p-4 dark:border-slate-700"
                                                >
                                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                                        <p className="font-bold">
                                                            Revision{' '}
                                                            {
                                                                revision.revision_number
                                                            }
                                                        </p>
                                                        <Badge
                                                            variant="outline"
                                                            className="font-bold capitalize"
                                                        >
                                                            {revision.status}
                                                        </Badge>
                                                    </div>
                                                    <p className="mt-2 text-sm leading-relaxed">
                                                        {revision.reason}
                                                    </p>
                                                    <div className="mt-3 grid gap-3 text-xs sm:grid-cols-2">
                                                        <div>
                                                            <span className="text-slate-600 dark:text-slate-300">
                                                                Before
                                                            </span>
                                                            <p className="mt-1 font-semibold tabular-nums">
                                                                {formatAmount(
                                                                    revision
                                                                        .before_snapshot
                                                                        .total,
                                                                )}
                                                            </p>
                                                        </div>
                                                        <div>
                                                            <span className="text-slate-600 dark:text-slate-300">
                                                                After
                                                            </span>
                                                            <p className="mt-1 font-semibold tabular-nums">
                                                                {formatAmount(
                                                                    revision
                                                                        .after_snapshot
                                                                        .total,
                                                                )}
                                                            </p>
                                                        </div>
                                                    </div>
                                                    <p className="mt-3 text-xs leading-relaxed text-slate-600 dark:text-slate-300">
                                                        {actorName(
                                                            revision.creator,
                                                        )}{' '}
                                                        ·{' '}
                                                        {formatDateTime(
                                                            revision.created_at,
                                                        )}
                                                        {revision.decider
                                                            ? ` · Decided by ${actorName(revision.decider)}`
                                                            : ''}
                                                    </p>
                                                    {revision.decision_reason && (
                                                        <p className="mt-2 text-sm">
                                                            <strong>
                                                                Decision:
                                                            </strong>{' '}
                                                            {
                                                                revision.decision_reason
                                                            }
                                                        </p>
                                                    )}
                                                </div>
                                            ),
                                        )}
                                    </div>
                                )}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-lg">
                                    <History className="size-5 text-indigo-600 dark:text-indigo-400" />{' '}
                                    Audit trail
                                </CardTitle>
                                <CardDescription>
                                    Append-only activity for this purchase
                                    order.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <ol className="space-y-4">
                                    {activities.map((activity) => (
                                        <li
                                            key={activity.id}
                                            className="relative pl-6"
                                        >
                                            <span
                                                className="absolute top-1.5 left-0 size-2.5 rounded-full bg-indigo-600 dark:bg-indigo-400"
                                                aria-hidden="true"
                                            />
                                            <p className="text-sm font-semibold">
                                                {ACTION_LABELS[
                                                    activity.action
                                                ] ?? activity.action}
                                            </p>
                                            <p className="mt-1 text-xs leading-relaxed text-slate-600 dark:text-slate-300">
                                                {activity.actor
                                                    ? actorName(activity.actor)
                                                    : 'System'}{' '}
                                                ·{' '}
                                                {formatDateTime(
                                                    activity.occurred_at,
                                                )}
                                            </p>
                                        </li>
                                    ))}
                                </ol>
                            </CardContent>
                        </Card>
                    </div>
                </div>
            </>
        </AdminLayout>
    );
}
