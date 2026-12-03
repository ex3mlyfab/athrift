import { Head, Link, useForm, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    BadgeCheck,
    Ban,
    Building2,
    CalendarDays,
    CheckCircle2,
    ClipboardCheck,
    FileText,
    History,
    LockKeyhole,
    MapPin,
    PackageCheck,
    Pencil,
    Printer,
    ReceiptText,
    RotateCcw,
    ShieldCheck,
    UserRound,
    WalletCards,
} from 'lucide-react';
import {
    cancel,
    confirm,
    edit,
    index,
    print,
    reverse,
} from '@/actions/App/Http/Controllers/Commerce/GoodsReceivedNoteController';
import {
    GoodsReceiptItemsTable,
    GoodsReceiptStatusBadge,
    GoodsReceiptTotals,
} from '@/components/admin/procurement/goods-receipt-document';
import type {
    GoodsReceipt,
    GoodsReceiptActivity,
    GoodsReceiptJournal,
} from '@/components/admin/procurement/goods-receipt-types';
import {
    actorName,
    decimalToKobo,
    formatAmount,
    formatDate,
    formatDateTime,
    formatKobo,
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
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import AdminLayout from '@/layouts/AdminLayout';

interface Props {
    grn: GoodsReceipt;
    activities: GoodsReceiptActivity[];
    canManage: boolean;
    canConfirm: boolean;
    canCancel: boolean;
    canReverse: boolean;
    reversalBlockers: string[];
}

interface SharedProps {
    auth: { user: { id: string } };
    flash?: { success?: string };
    errors: Record<string, string | undefined>;
    [key: string]: unknown;
}

const ACTIVITY_LABELS: Record<string, string> = {
    'goods_receipt.created': 'Receipt draft created',
    'goods_receipt.updated': 'Receipt draft updated',
    'goods_receipt.confirmed': 'Receipt confirmed and posted',
    'goods_receipt.cancelled': 'Receipt draft cancelled',
    'goods_receipt.reversed': 'Receipt reversed',
};

function snapshotText(value: unknown): string {
    return typeof value === 'string' || typeof value === 'number'
        ? String(value)
        : '—';
}

function JournalTable({ journal }: { journal: GoodsReceiptJournal }) {
    return (
        <div className="overflow-x-auto rounded-lg border border-slate-200 dark:border-slate-700">
            <table className="w-full text-left text-sm">
                <thead className="bg-slate-50 text-xs font-bold tracking-wide text-slate-600 uppercase dark:bg-slate-800/60 dark:text-slate-300">
                    <tr>
                        <th className="px-3 py-2">Account</th>
                        <th className="px-3 py-2">Type</th>
                        <th className="px-3 py-2">Memo</th>
                        <th className="px-3 py-2 text-right">Amount</th>
                    </tr>
                </thead>
                <tbody className="divide-y divide-slate-200 dark:divide-slate-700">
                    {journal.lines.map((line) => (
                        <tr key={line.id}>
                            <td className="px-3 py-2.5">
                                <span className="font-mono text-xs font-bold text-indigo-700 dark:text-indigo-300">
                                    {line.account?.code ?? '—'}
                                </span>
                                <p className="mt-0.5 font-medium">
                                    {line.account?.name ?? 'Mapped account'}
                                </p>
                            </td>
                            <td className="px-3 py-2.5">
                                <Badge
                                    variant={
                                        line.type === 'debit'
                                            ? 'secondary'
                                            : 'outline'
                                    }
                                >
                                    {line.type}
                                </Badge>
                            </td>
                            <td className="max-w-64 px-3 py-2.5 text-xs text-slate-600 dark:text-slate-300">
                                {line.memo ?? '—'}
                            </td>
                            <td className="px-3 py-2.5 text-right font-semibold tabular-nums">
                                {formatAmount(line.amount)}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

export default function GRNShow({
    grn,
    activities,
    canManage,
    canConfirm,
    canCancel,
    canReverse,
    reversalBlockers,
}: Props) {
    const page = usePage<SharedProps>();
    const currentAdminId = page.props.auth.user.id;
    const { data, setData, post, processing, errors, reset } = useForm({
        reason: '',
    });
    const isPrepared = ['draft', 'received'].includes(grn.status);
    const preparedByCurrentAdmin = grn.received_by_id === currentAdminId;
    const terminalReason =
        grn.cancellation_reason ?? grn.reversal_reason ?? null;

    const submitDecision = (url: string) => {
        post(url, {
            preserveScroll: true,
            onSuccess: () => reset(),
        });
    };

    return (
        <AdminLayout>
            <Head title={`${grn.grn_number} — Goods received note`} />
            <div className="dashboard-body space-y-6">
                <div>
                    <Link
                        href={index.url()}
                        className="mb-4 inline-flex items-center gap-2 text-sm font-semibold text-indigo-700 hover:underline dark:text-indigo-300"
                    >
                        <ArrowLeft className="size-4" /> Goods received notes
                    </Link>
                    <div className="flex flex-wrap items-start justify-between gap-5">
                        <div>
                            <div className="flex flex-wrap items-center gap-3">
                                <p className="text-xs font-bold tracking-wide text-indigo-700 uppercase dark:text-indigo-300">
                                    Goods received note
                                </p>
                                <GoodsReceiptStatusBadge status={grn.status} />
                            </div>
                            <h1 className="mt-1 font-mono text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl dark:text-slate-100">
                                {grn.grn_number}
                            </h1>
                            <div className="mt-3 flex flex-wrap gap-x-5 gap-y-2 text-sm text-slate-600 dark:text-slate-300">
                                <span className="inline-flex items-center gap-2">
                                    <Building2 className="size-4" />
                                    {grn.supplier?.name ??
                                        snapshotText(
                                            grn.supplier_snapshot.name,
                                        )}
                                </span>
                                <span className="inline-flex items-center gap-2">
                                    <MapPin className="size-4" />
                                    {grn.store?.name ??
                                        snapshotText(grn.store_snapshot.name)}
                                </span>
                                <span className="inline-flex items-center gap-2">
                                    <CalendarDays className="size-4" />
                                    {formatDate(grn.received_date)}
                                </span>
                                {grn.purchase_order && (
                                    <span className="inline-flex items-center gap-2">
                                        <ClipboardCheck className="size-4" />
                                        {grn.purchase_order.po_number}
                                    </span>
                                )}
                            </div>
                        </div>
                        <div className="text-left sm:text-right">
                            <p className="text-xs font-bold tracking-wide text-slate-600 uppercase dark:text-slate-300">
                                Supplier payable
                            </p>
                            <p className="mt-1 text-3xl font-bold text-indigo-700 tabular-nums dark:text-indigo-300">
                                {formatKobo(grn.total_kobo)}
                            </p>
                            <p className="mt-1 text-xs text-slate-600 dark:text-slate-300">
                                {grn.payment_terms_days}-day terms · NGN
                            </p>
                        </div>
                    </div>
                </div>

                {page.props.flash?.success && (
                    <Alert className="border-emerald-300 bg-emerald-50 text-emerald-950 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-100">
                        <CheckCircle2 />
                        <AlertTitle>Receipt updated</AlertTitle>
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
                            grn.status === 'cancelled'
                                ? 'default'
                                : 'destructive'
                        }
                    >
                        <FileText />
                        <AlertTitle>
                            {grn.status === 'cancelled'
                                ? 'Cancellation reason'
                                : 'Reversal reason'}
                        </AlertTitle>
                        <AlertDescription>{terminalReason}</AlertDescription>
                    </Alert>
                )}
                {isPrepared && preparedByCurrentAdmin && (
                    <Alert className="border-amber-300 bg-amber-50 text-amber-950 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100">
                        <ShieldCheck />
                        <AlertTitle>
                            Independent confirmation required
                        </AlertTitle>
                        <AlertDescription>
                            You prepared this receipt. Another administrator
                            must confirm it, even if both accounts have
                            super-admin access.
                        </AlertDescription>
                    </Alert>
                )}
                {grn.status === 'confirmed' && reversalBlockers.length > 0 && (
                    <Alert className="border-amber-300 bg-amber-50 text-amber-950 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100">
                        <LockKeyhole />
                        <AlertTitle>Reversal is blocked</AlertTitle>
                        <AlertDescription>
                            <ul className="list-disc space-y-1 pl-4">
                                {reversalBlockers.map((blocker) => (
                                    <li key={blocker}>{blocker}</li>
                                ))}
                            </ul>
                        </AlertDescription>
                    </Alert>
                )}

                <Card>
                    <CardContent className="flex flex-wrap items-center justify-between gap-4 pt-6">
                        <div className="flex flex-wrap items-center gap-3 text-sm">
                            <span className="inline-flex items-center gap-2 font-semibold text-slate-900 dark:text-slate-100">
                                <UserRound className="size-4 text-indigo-600 dark:text-indigo-400" />
                                Prepared by {actorName(grn.received_by)}
                            </span>
                            {grn.confirmer && (
                                <>
                                    <span
                                        className="text-slate-400"
                                        aria-hidden="true"
                                    >
                                        →
                                    </span>
                                    <span className="inline-flex items-center gap-2 font-semibold text-emerald-700 dark:text-emerald-300">
                                        <BadgeCheck className="size-4" />
                                        Confirmed by {actorName(grn.confirmer)}
                                    </span>
                                </>
                            )}
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <Link href={print.url(grn.id)}>
                                <Button variant="outline">
                                    <Printer className="size-4" /> Print / PDF
                                </Button>
                            </Link>
                            {isPrepared && canManage && (
                                <Link href={edit.url(grn.id)}>
                                    <Button variant="outline">
                                        <Pencil className="size-4" /> Edit draft
                                    </Button>
                                </Link>
                            )}
                            {canConfirm && (
                                <Button
                                    onClick={() =>
                                        submitDecision(confirm.url(grn.id))
                                    }
                                    disabled={processing}
                                    className="font-semibold"
                                >
                                    <PackageCheck className="size-4" />
                                    {processing
                                        ? 'Confirming…'
                                        : 'Confirm receipt'}
                                </Button>
                            )}
                            {canCancel && (
                                <Dialog>
                                    <DialogTrigger asChild>
                                        <Button variant="outline">
                                            <Ban className="size-4" /> Cancel
                                            draft
                                        </Button>
                                    </DialogTrigger>
                                    <DialogContent>
                                        <DialogHeader>
                                            <DialogTitle>
                                                Cancel this draft?
                                            </DialogTitle>
                                            <DialogDescription>
                                                Reserved purchase-order quantity
                                                will be released. No stock or
                                                accounting entries have been
                                                posted.
                                            </DialogDescription>
                                        </DialogHeader>
                                        <div>
                                            <Label htmlFor="cancel_reason">
                                                Cancellation reason
                                            </Label>
                                            <Textarea
                                                id="cancel_reason"
                                                value={data.reason}
                                                onChange={(event) =>
                                                    setData(
                                                        'reason',
                                                        event.target.value,
                                                    )
                                                }
                                                className="mt-2"
                                                required
                                            />
                                            {errors.reason && (
                                                <p className="mt-1 text-xs font-medium text-red-700 dark:text-red-300">
                                                    {errors.reason}
                                                </p>
                                            )}
                                        </div>
                                        <DialogFooter>
                                            <DialogTrigger asChild>
                                                <Button variant="outline">
                                                    Keep draft
                                                </Button>
                                            </DialogTrigger>
                                            <Button
                                                variant="destructive"
                                                disabled={
                                                    processing ||
                                                    !data.reason.trim()
                                                }
                                                onClick={() => {
                                                    submitDecision(
                                                        cancel.url(grn.id),
                                                    );
                                                }}
                                            >
                                                Cancel receipt
                                            </Button>
                                        </DialogFooter>
                                    </DialogContent>
                                </Dialog>
                            )}
                            {canReverse && (
                                <Dialog>
                                    <DialogTrigger asChild>
                                        <Button variant="destructive">
                                            <RotateCcw className="size-4" />{' '}
                                            Reverse receipt
                                        </Button>
                                    </DialogTrigger>
                                    <DialogContent>
                                        <DialogHeader>
                                            <DialogTitle>
                                                Reverse confirmed receipt?
                                            </DialogTitle>
                                            <DialogDescription>
                                                This posts a mirror journal,
                                                cancels the unpaid payable,
                                                removes untouched stock, and
                                                releases PO receipt progress.
                                            </DialogDescription>
                                        </DialogHeader>
                                        <div>
                                            <Label htmlFor="reversal_reason">
                                                Reversal reason
                                            </Label>
                                            <Textarea
                                                id="reversal_reason"
                                                value={data.reason}
                                                onChange={(event) =>
                                                    setData(
                                                        'reason',
                                                        event.target.value,
                                                    )
                                                }
                                                className="mt-2"
                                                required
                                            />
                                            {errors.reason && (
                                                <p className="mt-1 text-xs font-medium text-red-700 dark:text-red-300">
                                                    {errors.reason}
                                                </p>
                                            )}
                                        </div>
                                        <DialogFooter>
                                            <DialogTrigger asChild>
                                                <Button variant="outline">
                                                    Keep receipt
                                                </Button>
                                            </DialogTrigger>
                                            <Button
                                                variant="destructive"
                                                disabled={
                                                    processing ||
                                                    !data.reason.trim()
                                                }
                                                onClick={() => {
                                                    submitDecision(
                                                        reverse.url(grn.id),
                                                    );
                                                }}
                                            >
                                                Reverse receipt
                                            </Button>
                                        </DialogFooter>
                                    </DialogContent>
                                </Dialog>
                            )}
                        </div>
                    </CardContent>
                </Card>

                <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_340px]">
                    <div className="space-y-6">
                        <Card>
                            <CardHeader>
                                <CardTitle>
                                    Received goods and valuation
                                </CardTitle>
                                <CardDescription>
                                    Only accepted quantities are stocked and
                                    payable. Freight and nonrecoverable tax form
                                    landed cost.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <GoodsReceiptItemsTable items={grn.items} />
                                <GoodsReceiptTotals grn={grn} />
                            </CardContent>
                        </Card>

                        {grn.items.some((item) => item.batch) && (
                            <Card>
                                <CardHeader>
                                    <CardTitle>Batch traceability</CardTitle>
                                    <CardDescription>
                                        Exact residual kobo are retained on each
                                        batch so inventory valuation stays
                                        reconciled.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="space-y-3">
                                    {grn.items
                                        .filter((item) => item.batch)
                                        .map((item) => {
                                            const batch = item.batch!;
                                            const value =
                                                Number(
                                                    decimalToKobo(
                                                        batch.unit_cost,
                                                    ) ?? 0n,
                                                ) *
                                                    batch.quantity_current +
                                                batch.cost_adjustment_kobo;

                                            return (
                                                <div
                                                    key={item.id}
                                                    className="grid gap-3 rounded-lg border border-slate-200 p-4 sm:grid-cols-[1fr_auto] dark:border-slate-700"
                                                >
                                                    <div>
                                                        <p className="font-mono text-sm font-bold">
                                                            {batch.batch_number}
                                                        </p>
                                                        <p className="mt-1 text-sm text-slate-600 dark:text-slate-300">
                                                            {item.product?.name}{' '}
                                                            ·{' '}
                                                            {
                                                                batch.quantity_current
                                                            }{' '}
                                                            of{' '}
                                                            {
                                                                batch.quantity_received
                                                            }{' '}
                                                            units remaining
                                                        </p>
                                                        <p className="mt-1 text-xs text-slate-600 dark:text-slate-300">
                                                            Expiry{' '}
                                                            {formatDate(
                                                                batch.expiry_date,
                                                            )}
                                                        </p>
                                                    </div>
                                                    <div className="sm:text-right">
                                                        <p className="font-semibold tabular-nums">
                                                            {formatKobo(value)}
                                                        </p>
                                                        <p className="mt-1 text-xs text-slate-600 dark:text-slate-300">
                                                            Residual{' '}
                                                            {
                                                                batch.cost_adjustment_kobo
                                                            }{' '}
                                                            kobo
                                                        </p>
                                                    </div>
                                                </div>
                                            );
                                        })}
                                </CardContent>
                            </Card>
                        )}

                        {(grn.journal_entry || grn.reversal_journal_entry) && (
                            <Card>
                                <CardHeader>
                                    <CardTitle>Accounting trail</CardTitle>
                                    <CardDescription>
                                        Balanced journals posted through the
                                        central ledger service.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="space-y-5">
                                    {grn.journal_entry && (
                                        <div>
                                            <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
                                                <p className="font-mono text-sm font-bold">
                                                    {
                                                        grn.journal_entry
                                                            .reference
                                                    }
                                                </p>
                                                <Badge>
                                                    {grn.journal_entry.status}
                                                </Badge>
                                            </div>
                                            <JournalTable
                                                journal={grn.journal_entry}
                                            />
                                        </div>
                                    )}
                                    {grn.reversal_journal_entry && (
                                        <div>
                                            <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
                                                <p className="font-mono text-sm font-bold">
                                                    {
                                                        grn
                                                            .reversal_journal_entry
                                                            .reference
                                                    }
                                                </p>
                                                <Badge variant="outline">
                                                    Mirror journal
                                                </Badge>
                                            </div>
                                            <JournalTable
                                                journal={
                                                    grn.reversal_journal_entry
                                                }
                                            />
                                        </div>
                                    )}
                                </CardContent>
                            </Card>
                        )}
                    </div>

                    <aside className="space-y-6">
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <WalletCards className="size-5 text-indigo-600 dark:text-indigo-400" />
                                    Supplier payable
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                {grn.payable ? (
                                    <dl className="space-y-3 text-sm">
                                        {[
                                            [
                                                'Document',
                                                grn.payable.document_number,
                                            ],
                                            [
                                                'Recognized',
                                                grn.payable.recognized_amount,
                                            ],
                                            [
                                                'Settled',
                                                grn.payable.settled_amount,
                                            ],
                                            [
                                                'Outstanding',
                                                grn.payable.outstanding_amount,
                                            ],
                                            [
                                                'Due date',
                                                formatDate(
                                                    grn.payable.due_date,
                                                ),
                                            ],
                                        ].map(([label, value]) => (
                                            <div
                                                key={label}
                                                className="flex justify-between gap-4"
                                            >
                                                <dt className="text-slate-600 dark:text-slate-300">
                                                    {label}
                                                </dt>
                                                <dd className="text-right font-semibold tabular-nums">
                                                    {label === 'Recognized' ||
                                                    label === 'Settled' ||
                                                    label === 'Outstanding'
                                                        ? formatAmount(value)
                                                        : value}
                                                </dd>
                                            </div>
                                        ))}
                                        <div className="border-t border-slate-200 pt-3 dark:border-slate-700">
                                            <Badge variant="secondary">
                                                {grn.payable.status}
                                            </Badge>
                                        </div>
                                    </dl>
                                ) : (
                                    <p className="text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                                        No payable is posted for this draft or
                                        zero-value receipt.
                                    </p>
                                )}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <ReceiptText className="size-5 text-indigo-600 dark:text-indigo-400" />
                                    Receipt details
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4 text-sm">
                                <div>
                                    <p className="text-xs font-bold tracking-wide text-slate-600 uppercase dark:text-slate-300">
                                        Delivery notes
                                    </p>
                                    <p className="mt-1 leading-relaxed text-slate-700 dark:text-slate-200">
                                        {grn.notes ??
                                            'No additional delivery notes.'}
                                    </p>
                                </div>
                                <div className="grid grid-cols-2 gap-4 border-t border-slate-200 pt-4 dark:border-slate-700">
                                    <div>
                                        <p className="text-xs text-slate-600 dark:text-slate-300">
                                            Confirmed
                                        </p>
                                        <p className="mt-1 font-semibold">
                                            {formatDateTime(grn.confirmed_at)}
                                        </p>
                                    </div>
                                    <div>
                                        <p className="text-xs text-slate-600 dark:text-slate-300">
                                            Reversed
                                        </p>
                                        <p className="mt-1 font-semibold">
                                            {formatDateTime(grn.reversed_at)}
                                        </p>
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <History className="size-5 text-indigo-600 dark:text-indigo-400" />
                                    Audit history
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <ol className="space-y-4">
                                    {activities.map((activity) => (
                                        <li
                                            key={activity.id}
                                            className="flex gap-3"
                                        >
                                            <span className="mt-1.5 size-2 shrink-0 rounded-full bg-indigo-600 dark:bg-indigo-400" />
                                            <div>
                                                <p className="text-sm font-semibold">
                                                    {ACTIVITY_LABELS[
                                                        activity.action
                                                    ] ?? activity.action}
                                                </p>
                                                <p className="mt-1 text-xs text-slate-600 dark:text-slate-300">
                                                    {actorName(activity.actor)}{' '}
                                                    ·{' '}
                                                    {formatDateTime(
                                                        activity.occurred_at,
                                                    )}
                                                </p>
                                            </div>
                                        </li>
                                    ))}
                                </ol>
                            </CardContent>
                        </Card>
                    </aside>
                </div>
            </div>
        </AdminLayout>
    );
}
