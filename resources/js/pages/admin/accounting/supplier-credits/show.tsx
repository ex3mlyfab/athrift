import { Head, Link, useForm, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowDownLeft,
    ArrowLeft,
    ArrowUpRight,
    BadgeCheck,
    Ban,
    CalendarDays,
    CheckCircle2,
    CircleDollarSign,
    FileCheck2,
    History,
    Landmark,
    PackageCheck,
    RotateCcw,
    Send,
    ShieldCheck,
    WalletCards,
} from 'lucide-react';
import { useState } from 'react';
import {
    approve,
    apply,
    cancel,
    index,
    refund,
    reverse,
    submit,
} from '@/actions/App/Http/Controllers/Admin/Accounting/SupplierCreditController';
import InputError from '@/components/input-error';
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
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import AdminLayout from '@/layouts/AdminLayout';

interface Actor {
    id: string;
    first_name: string;
    last_name: string;
}

interface Credit {
    id: string;
    credit_number: string;
    supplier_credit_number: string;
    supplier: { id: string; name: string } | null;
    type: string;
    source_id: string;
    credit_date: string;
    amount: number;
    available: number;
    status: string;
    reason: string;
    created_at: string;
    source_snapshot: {
        type: string;
        reference?: string;
        supplier_invoice_number?: string;
        grn_number?: string;
        issue_date?: string;
        received_date?: string;
        status: string;
        total: string;
    } | null;
    prepared_by: Actor | null;
    submitted_by: string | null;
    approved_by: Actor | null;
    reversed_by: Actor | null;
    submitted_at: string | null;
    approved_at: string | null;
    reversed_at: string | null;
    override_reason: string | null;
    cancellation_reason: string | null;
    reversal_reason: string | null;
    journal_entry_id: string | null;
    reversal_journal_entry_id: string | null;
}

interface CreditItem {
    id: string;
    description: string;
    quantity: number;
    unit_amount: number;
    subtotal: number;
    vat_amount: number;
    inventory_amount: number;
    variance_amount: number;
    amount: number;
    batch_number: string | null;
}

interface Transaction {
    id: string;
    type: string;
    direction: string;
    amount: number;
    balance_after: number;
    reason: string | null;
    created_at: string;
    created_by: { first_name: string; last_name: string } | null;
    application_number: string | null;
    document_number: string | null;
    account: { code: string; name: string } | null;
    journal_entry_reference: string | null;
}

interface Activity {
    id: string;
    action: string;
    actor?: Actor | null;
    occurred_at: string;
}

interface Props {
    credit: Credit;
    items: CreditItem[];
    transactions: Transaction[];
    payables: {
        id: string;
        document_number: string;
        document_type: string;
        due_date: string;
        outstanding: number;
    }[];
    accounts: { id: string; code: string; name: string }[];
    activities: Activity[];
    authId: string | null;
    canManage: boolean;
    canApprove: boolean;
    canApply: boolean;
    reconciliation: {
        register_kobo: number;
        ledger_kobo: number;
        difference_kobo: number;
    };
}

const currency = (amount: number) =>
    new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: 'NGN',
    }).format(amount);
const titleCase = (value: string) =>
    value
        .replaceAll('_', ' ')
        .replace(/\b\w/g, (letter) => letter.toUpperCase());
const actorName = (actor?: Actor | null) =>
    actor ? `${actor.first_name} ${actor.last_name}` : '—';

function FormError({ message }: { message?: string }) {
    if (!message) {
        return null;
    }

    return (
        <p className="text-sm font-medium text-red-700 dark:text-red-400">
            {message}
        </p>
    );
}

function statusClass(status: string) {
    if (['approved', 'applied', 'refunded'].includes(status)) {
        return 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-400';
    }

    if (
        [
            'partially_applied',
            'partially_refunded',
            'pending_approval',
        ].includes(status)
    ) {
        return 'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-800 dark:bg-amber-950/60 dark:text-amber-400';
    }

    if (['cancelled', 'reversed'].includes(status)) {
        return 'border-red-200 bg-red-50 text-red-700 dark:border-red-800 dark:bg-red-950/60 dark:text-red-400';
    }

    return 'border-slate-300 bg-slate-100 text-slate-700 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200';
}

export default function SupplierCreditShow({
    credit,
    items,
    transactions,
    payables,
    accounts,
    activities,
    authId,
    canManage,
    canApprove,
    canApply,
    reconciliation,
}: Props) {
    const page = usePage();
    const serverError = (
        (page.props.errors ?? {}) as Record<string, string | undefined>
    ).error;
    const [payableId, setPayableId] = useState('');
    const [accountId, setAccountId] = useState('');
    const selectedPayable = payables.find(
        (payable) => payable.id === payableId,
    );
    const maxApplication = Math.min(
        credit.available,
        selectedPayable?.outstanding ?? credit.available,
    );
    const canUseBalance =
        canApply &&
        credit.available > 0 &&
        ['approved', 'partially_applied', 'partially_refunded'].includes(
            credit.status,
        );
    const canCancel =
        canManage && ['draft', 'pending_approval'].includes(credit.status);
    const canSubmit = canManage && credit.status === 'draft';
    const canApproveCredit =
        canApprove &&
        credit.status === 'pending_approval' &&
        credit.prepared_by?.id !== authId &&
        credit.submitted_by !== authId;
    const canReverse =
        canApprove &&
        credit.status === 'approved' &&
        credit.available === credit.amount &&
        credit.prepared_by?.id !== authId &&
        credit.approved_by?.id !== authId;

    const submitCredit = useForm({});
    const approveCredit = useForm({ override_reason: '' });
    const cancelCredit = useForm({ reason: '' });
    const reverseCredit = useForm({ reason: '' });
    const applyCredit = useForm({
        idempotency_key: crypto.randomUUID(),
        supplier_payable_id: '',
        amount: '',
    });
    const refundCredit = useForm({
        idempotency_key: crypto.randomUUID(),
        account_id: '',
        amount: '',
        reason: '',
    });
    const cancelError = (
        cancelCredit.errors as Record<string, string | undefined>
    ).error;
    const reverseError = (
        reverseCredit.errors as Record<string, string | undefined>
    ).error;
    const applicationError = (
        applyCredit.errors as Record<string, string | undefined>
    ).error;
    const refundError = (
        refundCredit.errors as Record<string, string | undefined>
    ).error;

    const submitApplication = (event: React.FormEvent) => {
        event.preventDefault();
        applyCredit.post(apply.url(credit.id), {
            onSuccess: () => {
                applyCredit.setData('idempotency_key', crypto.randomUUID());
                applyCredit.setData('amount', '');
            },
        });
    };

    const submitRefund = (event: React.FormEvent) => {
        event.preventDefault();
        refundCredit.post(refund.url(credit.id), {
            onSuccess: () => {
                refundCredit.setData('idempotency_key', crypto.randomUUID());
                refundCredit.setData('amount', '');
                refundCredit.setData('reason', '');
            },
        });
    };

    const sourceReference = credit.source_snapshot
        ? credit.type === 'return'
            ? credit.source_snapshot.grn_number
            : `${credit.source_snapshot.reference ?? 'Invoice'}${credit.source_snapshot.supplier_invoice_number ? ` · ${credit.source_snapshot.supplier_invoice_number}` : ''}`
        : null;

    return (
        <>
            <Head title={`${credit.credit_number} — Supplier Credit`} />
            <div className="dashboard-body space-y-6">
                <Link
                    href={index.url()}
                    className="inline-flex items-center gap-2 text-sm font-semibold text-indigo-700 hover:underline dark:text-indigo-400"
                >
                    <ArrowLeft className="h-4 w-4" /> Back to supplier credits
                </Link>

                <div className="flex flex-wrap items-start justify-between gap-5">
                    <div>
                        <div className="flex flex-wrap items-center gap-3">
                            <h1 className="font-mono text-2xl font-bold tracking-tight sm:text-3xl">
                                {credit.credit_number}
                            </h1>
                            <Badge
                                variant="secondary"
                                className={`font-semibold ${statusClass(credit.status)}`}
                            >
                                {titleCase(credit.status)}
                            </Badge>
                        </div>
                        <p className="mt-2 text-base text-slate-700 dark:text-slate-300">
                            {credit.supplier?.name ?? 'Supplier unavailable'} ·
                            Supplier ref {credit.supplier_credit_number}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {canSubmit && (
                            <Button
                                onClick={() =>
                                    submitCredit.post(submit.url(credit.id))
                                }
                                disabled={submitCredit.processing}
                            >
                                <Send className="mr-2 h-4 w-4" /> Submit for
                                approval
                            </Button>
                        )}
                        {canApproveCredit && (
                            <Dialog>
                                <DialogTrigger asChild>
                                    <Button>
                                        <BadgeCheck className="mr-2 h-4 w-4" />{' '}
                                        Approve & post
                                    </Button>
                                </DialogTrigger>
                                <DialogContent>
                                    <form
                                        onSubmit={(event) => {
                                            event.preventDefault();
                                            approveCredit.post(
                                                approve.url(credit.id),
                                            );
                                        }}
                                    >
                                        <DialogHeader>
                                            <DialogTitle>
                                                Approve this supplier credit?
                                            </DialogTitle>
                                            <DialogDescription>
                                                Approval revalidates the source
                                                cap. For returns, stock is
                                                removed from the original batch
                                                and the journal is posted
                                                immediately.
                                            </DialogDescription>
                                        </DialogHeader>
                                        <div className="space-y-2 py-4">
                                            <Label htmlFor="override_reason">
                                                Finance override reason (only if
                                                source cap is exceeded)
                                            </Label>
                                            <Textarea
                                                id="override_reason"
                                                rows={3}
                                                maxLength={2000}
                                                value={
                                                    approveCredit.data
                                                        .override_reason
                                                }
                                                onChange={(event) =>
                                                    approveCredit.setData(
                                                        'override_reason',
                                                        event.target.value,
                                                    )
                                                }
                                                placeholder="Required only for an approved over-cap settlement."
                                            />
                                            <InputError
                                                message={
                                                    approveCredit.errors
                                                        .override_reason
                                                }
                                            />
                                            <FormError
                                                message={
                                                    (
                                                        approveCredit.errors as Record<
                                                            string,
                                                            string | undefined
                                                        >
                                                    ).error
                                                }
                                            />
                                        </div>
                                        <DialogFooter>
                                            <DialogClose asChild>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                >
                                                    Keep pending
                                                </Button>
                                            </DialogClose>
                                            <Button
                                                type="submit"
                                                disabled={
                                                    approveCredit.processing
                                                }
                                            >
                                                {approveCredit.processing
                                                    ? 'Approving…'
                                                    : 'Approve & post'}
                                            </Button>
                                        </DialogFooter>
                                    </form>
                                </DialogContent>
                            </Dialog>
                        )}
                        {canCancel && (
                            <Dialog>
                                <DialogTrigger asChild>
                                    <Button variant="destructive">
                                        <Ban className="mr-2 h-4 w-4" /> Cancel
                                        credit
                                    </Button>
                                </DialogTrigger>
                                <DialogContent>
                                    <form
                                        onSubmit={(event) => {
                                            event.preventDefault();
                                            cancelCredit.post(
                                                cancel.url(credit.id),
                                            );
                                        }}
                                    >
                                        <DialogHeader>
                                            <DialogTitle>
                                                Cancel this unapproved credit?
                                            </DialogTitle>
                                            <DialogDescription>
                                                The source-cap reservation is
                                                released. No stock or ledger
                                                movement has occurred.
                                            </DialogDescription>
                                        </DialogHeader>
                                        <div className="space-y-2 py-4">
                                            <Label htmlFor="cancel_reason">
                                                Cancellation reason *
                                            </Label>
                                            <Textarea
                                                id="cancel_reason"
                                                rows={3}
                                                required
                                                value={cancelCredit.data.reason}
                                                onChange={(event) =>
                                                    cancelCredit.setData(
                                                        'reason',
                                                        event.target.value,
                                                    )
                                                }
                                            />
                                            <InputError
                                                message={
                                                    cancelCredit.errors.reason
                                                }
                                            />
                                            <FormError message={cancelError} />
                                        </div>
                                        <DialogFooter>
                                            <DialogClose asChild>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                >
                                                    Keep credit
                                                </Button>
                                            </DialogClose>
                                            <Button
                                                type="submit"
                                                variant="destructive"
                                                disabled={
                                                    cancelCredit.processing
                                                }
                                            >
                                                Cancel credit
                                            </Button>
                                        </DialogFooter>
                                    </form>
                                </DialogContent>
                            </Dialog>
                        )}
                        {canReverse && (
                            <Dialog>
                                <DialogTrigger asChild>
                                    <Button variant="destructive">
                                        <RotateCcw className="mr-2 h-4 w-4" />{' '}
                                        Reverse unused credit
                                    </Button>
                                </DialogTrigger>
                                <DialogContent>
                                    <form
                                        onSubmit={(event) => {
                                            event.preventDefault();
                                            reverseCredit.post(
                                                reverse.url(credit.id),
                                            );
                                        }}
                                    >
                                        <DialogHeader>
                                            <DialogTitle>
                                                Reverse the full unused credit?
                                            </DialogTitle>
                                            <DialogDescription>
                                                The original journal is reversed
                                                and the supplier asset removed.
                                                Returned stock is restored to
                                                its original batch. Applied or
                                                refunded credits cannot be
                                                reversed here.
                                            </DialogDescription>
                                        </DialogHeader>
                                        <div className="space-y-2 py-4">
                                            <Label htmlFor="reversal_reason">
                                                Reversal reason *
                                            </Label>
                                            <Textarea
                                                id="reversal_reason"
                                                rows={3}
                                                required
                                                value={
                                                    reverseCredit.data.reason
                                                }
                                                onChange={(event) =>
                                                    reverseCredit.setData(
                                                        'reason',
                                                        event.target.value,
                                                    )
                                                }
                                            />
                                            <InputError
                                                message={
                                                    reverseCredit.errors.reason
                                                }
                                            />
                                            <FormError message={reverseError} />
                                        </div>
                                        <DialogFooter>
                                            <DialogClose asChild>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                >
                                                    Keep credit
                                                </Button>
                                            </DialogClose>
                                            <Button
                                                type="submit"
                                                variant="destructive"
                                                disabled={
                                                    reverseCredit.processing
                                                }
                                            >
                                                Reverse credit
                                            </Button>
                                        </DialogFooter>
                                    </form>
                                </DialogContent>
                            </Dialog>
                        )}
                    </div>
                </div>

                {serverError && (
                    <Alert variant="destructive">
                        <AlertTriangle />
                        <AlertTitle>Action not completed</AlertTitle>
                        <AlertDescription>{serverError}</AlertDescription>
                    </Alert>
                )}
                {credit.cancellation_reason && (
                    <Alert variant="destructive">
                        <AlertTitle>Cancellation reason</AlertTitle>
                        <AlertDescription>
                            {credit.cancellation_reason}
                        </AlertDescription>
                    </Alert>
                )}
                {credit.reversal_reason && (
                    <Alert variant="destructive">
                        <AlertTitle>Reversal reason</AlertTitle>
                        <AlertDescription>
                            {credit.reversal_reason}
                        </AlertDescription>
                    </Alert>
                )}
                {credit.override_reason && (
                    <Alert className="border-amber-200 bg-amber-50 text-amber-950 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100">
                        <ShieldCheck />
                        <AlertTitle>Finance override recorded</AlertTitle>
                        <AlertDescription>
                            {credit.override_reason}
                        </AlertDescription>
                    </Alert>
                )}
                {canApprove &&
                    credit.status === 'pending_approval' &&
                    !canApproveCredit && (
                        <Alert>
                            <ShieldCheck className="h-4 w-4" />
                            <AlertTitle>
                                Independent approval required
                            </AlertTitle>
                            <AlertDescription>
                                The administrator who prepared or submitted this
                                credit cannot approve it, including a super
                                administrator.
                            </AlertDescription>
                        </Alert>
                    )}

                <div className="grid gap-5 lg:grid-cols-3">
                    <Card className="border-emerald-200 bg-emerald-50/60 lg:col-span-2 dark:border-emerald-800 dark:bg-emerald-950/40">
                        <CardHeader>
                            <CardDescription>
                                Available supplier credit
                            </CardDescription>
                            <CardTitle className="text-3xl font-bold text-emerald-700 tabular-nums dark:text-emerald-400">
                                {currency(credit.available)}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="grid gap-4 text-sm sm:grid-cols-3">
                            <div>
                                <p className="text-slate-600 dark:text-slate-300">
                                    Original credit
                                </p>
                                <p className="mt-1 font-mono font-semibold">
                                    {currency(credit.amount)}
                                </p>
                            </div>
                            <div>
                                <p className="text-slate-600 dark:text-slate-300">
                                    Applied / refunded
                                </p>
                                <p className="mt-1 font-mono font-semibold">
                                    {currency(credit.amount - credit.available)}
                                </p>
                            </div>
                            <div>
                                <p className="text-slate-600 dark:text-slate-300">
                                    Supplier register vs ledger
                                </p>
                                <p
                                    className={`mt-1 flex items-center gap-1.5 font-semibold ${reconciliation.difference_kobo === 0 ? 'text-emerald-700 dark:text-emerald-400' : 'text-red-700 dark:text-red-400'}`}
                                >
                                    {reconciliation.difference_kobo === 0 && (
                                        <CheckCircle2 className="h-4 w-4" />
                                    )}
                                    {reconciliation.difference_kobo === 0
                                        ? 'Reconciled'
                                        : `${currency(reconciliation.difference_kobo / 100)} difference`}
                                </p>
                            </div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                {credit.type === 'return' ? (
                                    <PackageCheck className="h-5 w-5 text-indigo-600 dark:text-indigo-400" />
                                ) : (
                                    <FileCheck2 className="h-5 w-5 text-indigo-600 dark:text-indigo-400" />
                                )}
                                {credit.type === 'return'
                                    ? 'Physical return'
                                    : 'Price credit'}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3 text-sm">
                            <p className="font-semibold">
                                {sourceReference ?? 'Source unavailable'}
                            </p>
                            <p className="flex items-center gap-2 text-slate-600 dark:text-slate-300">
                                <CalendarDays className="h-4 w-4" />{' '}
                                {credit.credit_date}
                            </p>
                            <p className="text-slate-600 dark:text-slate-300">
                                Prepared by {actorName(credit.prepared_by)}
                            </p>
                            {credit.approved_by && (
                                <p className="text-slate-600 dark:text-slate-300">
                                    Approved by {actorName(credit.approved_by)}
                                </p>
                            )}
                        </CardContent>
                    </Card>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Reason and source evidence</CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-6 lg:grid-cols-2">
                        <div>
                            <p className="text-xs font-semibold tracking-wide text-slate-600 uppercase dark:text-slate-300">
                                Credit reason
                            </p>
                            <p className="mt-2 text-sm leading-relaxed whitespace-pre-line text-slate-700 dark:text-slate-300">
                                {credit.reason}
                            </p>
                        </div>
                        <dl className="grid grid-cols-2 gap-4 text-sm">
                            <div>
                                <dt className="text-slate-600 dark:text-slate-300">
                                    Source type
                                </dt>
                                <dd className="mt-1 font-semibold">
                                    {credit.source_snapshot?.type === 'grn'
                                        ? 'Goods receipt'
                                        : 'Supplier invoice'}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-slate-600 dark:text-slate-300">
                                    Source value
                                </dt>
                                <dd className="mt-1 font-mono font-semibold">
                                    {credit.source_snapshot
                                        ? currency(
                                              Number(
                                                  credit.source_snapshot.total,
                                              ),
                                          )
                                        : '—'}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-slate-600 dark:text-slate-300">
                                    Submitted
                                </dt>
                                <dd className="mt-1 font-semibold">
                                    {credit.submitted_at
                                        ? new Date(
                                              credit.submitted_at,
                                          ).toLocaleString('en-NG')
                                        : 'Not submitted'}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-slate-600 dark:text-slate-300">
                                    Approved
                                </dt>
                                <dd className="mt-1 font-semibold">
                                    {credit.approved_at
                                        ? new Date(
                                              credit.approved_at,
                                          ).toLocaleString('en-NG')
                                        : 'Not approved'}
                                </dd>
                            </div>
                        </dl>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Credit composition</CardTitle>
                        <CardDescription>
                            {credit.type === 'return'
                                ? 'Inventory is valued from the original batch; any difference is a return-cost true-up.'
                                : 'Price credits do not move inventory. Recoverable VAT and purchase variance are posted on approval.'}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Line</TableHead>
                                    <TableHead>Original batch</TableHead>
                                    <TableHead className="text-right">
                                        Qty
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Net / VAT
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Inventory
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Variance
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Total
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {items.map((item) => (
                                    <TableRow key={item.id}>
                                        <TableCell className="max-w-xs">
                                            <span className="font-medium">
                                                {item.description}
                                            </span>
                                            <span className="mt-1 block text-xs text-slate-600 dark:text-slate-300">
                                                {currency(item.unit_amount)} /
                                                unit
                                            </span>
                                        </TableCell>
                                        <TableCell className="font-mono text-xs">
                                            {item.batch_number ?? '—'}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {item.quantity}
                                        </TableCell>
                                        <TableCell className="text-right font-mono text-xs tabular-nums">
                                            {currency(item.subtotal)}
                                            <span className="mt-1 block text-slate-600 dark:text-slate-300">
                                                VAT {currency(item.vat_amount)}
                                            </span>
                                        </TableCell>
                                        <TableCell className="text-right font-mono tabular-nums">
                                            {currency(item.inventory_amount)}
                                        </TableCell>
                                        <TableCell
                                            className={`text-right font-mono tabular-nums ${item.variance_amount < 0 ? 'text-amber-700 dark:text-amber-400' : ''}`}
                                        >
                                            {currency(item.variance_amount)}
                                        </TableCell>
                                        <TableCell className="text-right font-mono font-semibold tabular-nums">
                                            {currency(item.amount)}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>

                {canUseBalance && (
                    <div className="grid gap-5 xl:grid-cols-2">
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <CircleDollarSign className="h-5 w-5 text-indigo-600 dark:text-indigo-400" />
                                    Apply to a payable
                                </CardTitle>
                                <CardDescription>
                                    Settles a named payable for this supplier.
                                    No cash moves.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <form
                                    onSubmit={submitApplication}
                                    className="space-y-4"
                                >
                                    <div className="space-y-2">
                                        <Label htmlFor="payable_id">
                                            Open payable *
                                        </Label>
                                        <Select
                                            value={payableId || undefined}
                                            onValueChange={(value) => {
                                                setPayableId(value);
                                                applyCredit.setData(
                                                    'supplier_payable_id',
                                                    value,
                                                );
                                            }}
                                        >
                                            <SelectTrigger id="payable_id">
                                                <SelectValue placeholder="Choose payable" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {payables.length === 0 ? (
                                                    <SelectItem
                                                        value="none"
                                                        disabled
                                                    >
                                                        No open payables
                                                    </SelectItem>
                                                ) : (
                                                    payables.map((payable) => (
                                                        <SelectItem
                                                            key={payable.id}
                                                            value={payable.id}
                                                        >
                                                            {
                                                                payable.document_number
                                                            }{' '}
                                                            ·{' '}
                                                            {currency(
                                                                payable.outstanding,
                                                            )}{' '}
                                                            · due{' '}
                                                            {payable.due_date}
                                                        </SelectItem>
                                                    ))
                                                )}
                                            </SelectContent>
                                        </Select>
                                        <InputError
                                            message={
                                                applyCredit.errors
                                                    .supplier_payable_id
                                            }
                                        />
                                    </div>
                                    <div className="space-y-2">
                                        <Label htmlFor="apply_amount">
                                            Amount (NGN) *
                                        </Label>
                                        <Input
                                            id="apply_amount"
                                            inputMode="decimal"
                                            required
                                            max={maxApplication}
                                            step="0.0001"
                                            value={applyCredit.data.amount}
                                            onChange={(event) =>
                                                applyCredit.setData(
                                                    'amount',
                                                    event.target.value,
                                                )
                                            }
                                            placeholder="0.0000"
                                        />
                                        <p className="text-xs text-slate-600 dark:text-slate-300">
                                            Maximum {currency(maxApplication)}.
                                            Capped at both available credit and
                                            payable outstanding.
                                        </p>
                                        <InputError
                                            message={applyCredit.errors.amount}
                                        />
                                    </div>
                                    <FormError message={applicationError} />
                                    <Button
                                        type="submit"
                                        className="w-full"
                                        disabled={
                                            applyCredit.processing ||
                                            !payableId ||
                                            !applyCredit.data.amount
                                        }
                                    >
                                        {applyCredit.processing
                                            ? 'Applying…'
                                            : 'Apply to payable'}
                                    </Button>
                                </form>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <WalletCards className="h-5 w-5 text-indigo-600 dark:text-indigo-400" />
                                    Refund unused balance
                                </CardTitle>
                                <CardDescription>
                                    Returns cash and reduces the supplier credit
                                    asset.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                {accounts.length === 0 ? (
                                    <Alert>
                                        <Landmark className="h-4 w-4" />
                                        <AlertTitle>
                                            No refund account available
                                        </AlertTitle>
                                        <AlertDescription>
                                            Map and activate a bank or cash
                                            account before recording refunds.
                                        </AlertDescription>
                                    </Alert>
                                ) : (
                                    <form
                                        onSubmit={submitRefund}
                                        className="space-y-4"
                                    >
                                        <div className="space-y-2">
                                            <Label htmlFor="refund_account">
                                                Refund account *
                                            </Label>
                                            <Select
                                                value={accountId || undefined}
                                                onValueChange={(value) => {
                                                    setAccountId(value);
                                                    refundCredit.setData(
                                                        'account_id',
                                                        value,
                                                    );
                                                }}
                                            >
                                                <SelectTrigger id="refund_account">
                                                    <SelectValue placeholder="Choose bank or cash" />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    {accounts.map((account) => (
                                                        <SelectItem
                                                            key={account.id}
                                                            value={account.id}
                                                        >
                                                            {account.code} ·{' '}
                                                            {account.name}
                                                        </SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>
                                            <InputError
                                                message={
                                                    refundCredit.errors
                                                        .account_id
                                                }
                                            />
                                        </div>
                                        <div className="space-y-2">
                                            <Label htmlFor="refund_amount">
                                                Amount (NGN) *
                                            </Label>
                                            <Input
                                                id="refund_amount"
                                                inputMode="decimal"
                                                required
                                                max={credit.available}
                                                step="0.0001"
                                                value={refundCredit.data.amount}
                                                onChange={(event) =>
                                                    refundCredit.setData(
                                                        'amount',
                                                        event.target.value,
                                                    )
                                                }
                                                placeholder="0.0000"
                                            />
                                            <p className="text-xs text-slate-600 dark:text-slate-300">
                                                Only the unapplied balance of{' '}
                                                {currency(credit.available)} can
                                                be refunded.
                                            </p>
                                            <InputError
                                                message={
                                                    refundCredit.errors.amount
                                                }
                                            />
                                        </div>
                                        <div className="space-y-2">
                                            <Label htmlFor="refund_reason">
                                                Refund reason *
                                            </Label>
                                            <Textarea
                                                id="refund_reason"
                                                rows={2}
                                                required
                                                maxLength={2000}
                                                value={refundCredit.data.reason}
                                                onChange={(event) =>
                                                    refundCredit.setData(
                                                        'reason',
                                                        event.target.value,
                                                    )
                                                }
                                            />
                                            <InputError
                                                message={
                                                    refundCredit.errors.reason
                                                }
                                            />
                                        </div>
                                        <FormError message={refundError} />
                                        <Button
                                            type="submit"
                                            className="w-full"
                                            disabled={
                                                refundCredit.processing ||
                                                !accountId ||
                                                !refundCredit.data.amount ||
                                                !refundCredit.data.reason
                                            }
                                        >
                                            {refundCredit.processing
                                                ? 'Recording…'
                                                : 'Record refund'}
                                        </Button>
                                    </form>
                                )}
                            </CardContent>
                        </Card>
                    </div>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <History className="h-5 w-5 text-indigo-600 dark:text-indigo-400" />
                            Append-only register
                        </CardTitle>
                        <CardDescription>
                            Debits increase available credit; credits reduce it
                            through application, refund or reversal.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="overflow-x-auto">
                        {transactions.length === 0 ? (
                            <p className="py-6 text-center text-sm text-slate-600 dark:text-slate-300">
                                No register entries yet. Approval creates the
                                initial supplier credit asset.
                            </p>
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Event</TableHead>
                                        <TableHead>Reference</TableHead>
                                        <TableHead className="text-right">
                                            Movement
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Balance
                                        </TableHead>
                                        <TableHead>Journal</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {transactions.map((transaction) => (
                                        <TableRow key={transaction.id}>
                                            <TableCell>
                                                <span className="flex items-center gap-2 font-semibold">
                                                    {transaction.direction ===
                                                    'debit' ? (
                                                        <ArrowDownLeft className="h-4 w-4 text-emerald-600 dark:text-emerald-400" />
                                                    ) : (
                                                        <ArrowUpRight className="h-4 w-4 text-amber-600 dark:text-amber-400" />
                                                    )}
                                                    {titleCase(
                                                        transaction.type,
                                                    )}
                                                </span>
                                                <span className="mt-1 block text-xs text-slate-600 dark:text-slate-300">
                                                    {new Date(
                                                        transaction.created_at,
                                                    ).toLocaleString('en-NG')}
                                                </span>
                                            </TableCell>
                                            <TableCell>
                                                <span className="font-mono text-xs font-semibold">
                                                    {transaction.application_number ??
                                                        transaction.document_number ??
                                                        transaction.account
                                                            ?.code ??
                                                        '—'}
                                                </span>
                                                {transaction.reason && (
                                                    <span className="mt-1 block max-w-xs text-xs text-slate-600 dark:text-slate-300">
                                                        {transaction.reason}
                                                    </span>
                                                )}
                                            </TableCell>
                                            <TableCell
                                                className={`text-right font-mono font-semibold tabular-nums ${transaction.direction === 'debit' ? 'text-emerald-700 dark:text-emerald-400' : 'text-amber-700 dark:text-amber-400'}`}
                                            >
                                                {transaction.direction ===
                                                'debit'
                                                    ? '+'
                                                    : '−'}
                                                {currency(transaction.amount)}
                                            </TableCell>
                                            <TableCell className="text-right font-mono font-semibold tabular-nums">
                                                {currency(
                                                    transaction.balance_after,
                                                )}
                                            </TableCell>
                                            <TableCell className="font-mono text-xs">
                                                {transaction.journal_entry_reference ??
                                                    '—'}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Audit trail</CardTitle>
                        <CardDescription>
                            Workflow events are retained independently of the
                            financial register.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        {activities.length === 0 ? (
                            <p className="text-sm text-slate-600 dark:text-slate-300">
                                No workflow activity recorded.
                            </p>
                        ) : (
                            <ol className="space-y-4">
                                {activities.map((activity) => (
                                    <li
                                        key={activity.id}
                                        className="flex gap-3"
                                    >
                                        <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0 text-indigo-600 dark:text-indigo-400" />
                                        <div>
                                            <p className="text-sm font-semibold">
                                                {titleCase(activity.action)}
                                            </p>
                                            <p className="mt-1 text-xs text-slate-600 dark:text-slate-300">
                                                {actorName(activity.actor)} ·{' '}
                                                {new Date(
                                                    activity.occurred_at,
                                                ).toLocaleString('en-NG')}
                                            </p>
                                        </div>
                                    </li>
                                ))}
                            </ol>
                        )}
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

SupplierCreditShow.layout = (page: React.ReactNode) => (
    <AdminLayout title="Supplier Credit">{page}</AdminLayout>
);
