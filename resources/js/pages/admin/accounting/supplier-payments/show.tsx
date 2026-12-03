import { Head, Link, useForm, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    BadgeCheck,
    Building2,
    CheckCircle2,
    Clock3,
    FileText,
    History,
    Landmark,
    LockKeyhole,
    Printer,
    RotateCcw,
    Send,
    ShieldCheck,
    WalletCards,
    XCircle,
} from 'lucide-react';
import {
    approve,
    confirm,
    fail,
    index,
    print,
    reverse,
    submit,
} from '@/actions/App/Http/Controllers/Admin/Accounting/SupplierPaymentController';
import { create as createWhtRemittance } from '@/actions/App/Http/Controllers/Admin/Accounting/SupplierWhtController';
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
    name: string;
}

interface Payment {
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
}

interface Allocation {
    id: string;
    supplier_payable_id: string;
    document_type: string;
    document_number: string;
    outstanding: string;
    amount: string;
    wht_amount: string;
    wht_remitted: string;
    reversal_of_id: string | null;
}

interface Attempt {
    id: string;
    attempt_type: string;
    attempt_number: number;
    status: string;
    payment_reference: string | null;
    failure_reason: string | null;
    created_by: Actor | null;
    created_at: string;
}

interface Activity {
    id: string;
    action: string;
    actor: Actor | null;
    occurred_at: string;
}

interface Props {
    payment: Payment;
    allocations: Allocation[];
    attempts: Attempt[];
    activities: Activity[];
    authId: string | null;
    canPrepare: boolean;
    canApprove: boolean;
    canConfirm: boolean;
    canReverse: boolean;
    canRemitWht: boolean;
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
    value ? new Date(value).toLocaleString() : '—';
const actorName = (actor: Actor | null) => actor?.name ?? '—';

function statusClass(status: string) {
    if (status === 'paid') {
        return 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-400';
    }

    if (['pending_approval', 'approved', 'failed'].includes(status)) {
        return 'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-800 dark:bg-amber-950/60 dark:text-amber-400';
    }

    if (status === 'reversed') {
        return 'border-red-200 bg-red-50 text-red-700 dark:border-red-800 dark:bg-red-950/60 dark:text-red-400';
    }

    return 'border-slate-300 bg-slate-100 text-slate-700 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200';
}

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

export default function SupplierPaymentShow({
    payment,
    allocations,
    attempts,
    activities,
    authId,
    canPrepare,
    canApprove,
    canConfirm,
    canReverse,
    canRemitWht,
}: Props) {
    const page = usePage();
    const serverError = (
        page.props.errors as Record<string, string | undefined> | undefined
    )?.error;
    const submitPayment = useForm({});
    const approvePayment = useForm({});
    const confirmPayment = useForm({
        idempotency_key: crypto.randomUUID(),
        payment_reference: payment.payment_reference ?? '',
        paid_at: payment.payment_date ?? new Date().toISOString().split('T')[0],
    });
    const failPayment = useForm({
        idempotency_key: crypto.randomUUID(),
        payment_reference: payment.payment_reference ?? '',
        failure_reason: '',
    });
    const reversePayment = useForm({
        idempotency_key: crypto.randomUUID(),
        reason: '',
    });
    const chain = [
        payment.prepared_by?.id,
        payment.submitted_by?.id,
        payment.approved_by?.id,
        payment.confirmed_by?.id,
    ].filter(Boolean);
    const isOutsideChain = !authId || !chain.includes(authId);
    const canSubmit = canPrepare && payment.status === 'draft';
    const canApprovePayment =
        canApprove &&
        payment.status === 'pending_approval' &&
        payment.prepared_by?.id !== authId &&
        payment.submitted_by?.id !== authId;
    const canAttempt =
        canConfirm &&
        ['approved', 'failed'].includes(payment.status) &&
        payment.prepared_by?.id !== authId &&
        payment.submitted_by?.id !== authId &&
        payment.approved_by?.id !== authId;
    const hasRemittedWht = allocations.some(
        (allocation) => Number(allocation.wht_remitted) > 0,
    );
    const canReversePayment =
        canReverse &&
        payment.status === 'paid' &&
        isOutsideChain &&
        !hasRemittedWht;
    const confirmError = (
        confirmPayment.errors as Record<string, string | undefined>
    ).error;
    const failError = (failPayment.errors as Record<string, string | undefined>)
        .error;
    const reverseError = (
        reversePayment.errors as Record<string, string | undefined>
    ).error;

    const submitConfirmation = (event: React.FormEvent) => {
        event.preventDefault();
        confirmPayment.post(confirm.url(payment.id), {
            onSuccess: () =>
                confirmPayment.setData('idempotency_key', crypto.randomUUID()),
        });
    };

    const submitFailure = (event: React.FormEvent) => {
        event.preventDefault();
        failPayment.post(fail.url(payment.id), {
            onSuccess: () => {
                failPayment.setData('idempotency_key', crypto.randomUUID());
                failPayment.setData('failure_reason', '');
            },
        });
    };

    const submitReversal = (event: React.FormEvent) => {
        event.preventDefault();
        reversePayment.post(reverse.url(payment.id), {
            onSuccess: () => {
                reversePayment.setData('idempotency_key', crypto.randomUUID());
                reversePayment.setData('reason', '');
            },
        });
    };

    const workflow = [
        {
            label: 'Prepared',
            actor: payment.prepared_by,
            at: payment.prepared_at,
            icon: FileText,
            complete: Boolean(payment.prepared_at),
        },
        {
            label: 'Approved',
            actor: payment.approved_by,
            at: payment.approved_at,
            icon: ShieldCheck,
            complete: Boolean(payment.approved_at),
        },
        {
            label: 'Confirmed',
            actor: payment.confirmed_by,
            at: payment.confirmed_at,
            icon: BadgeCheck,
            complete: Boolean(payment.confirmed_at),
        },
        {
            label: 'Reversed',
            actor: payment.reversed_by,
            at: payment.reversed_at,
            icon: RotateCcw,
            complete: Boolean(payment.reversed_at),
        },
    ];

    return (
        <>
            <Head title={`${payment.voucher_number} — Supplier Payment`} />
            <div className="dashboard-body space-y-6">
                <div>
                    <Link
                        href={index.url()}
                        className="inline-flex items-center gap-2 text-sm font-semibold text-indigo-700 hover:underline dark:text-indigo-400"
                    >
                        <ArrowLeft className="size-4" /> Back to supplier
                        payments
                    </Link>
                    <div className="mt-4 flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <div className="flex flex-wrap items-center gap-3">
                                <h1 className="font-mono text-2xl font-bold tracking-tight sm:text-3xl">
                                    {payment.voucher_number}
                                </h1>
                                <Badge className={statusClass(payment.status)}>
                                    {titleCase(payment.status)}
                                </Badge>
                            </div>
                            <p className="mt-2 flex items-center gap-2 text-sm text-slate-600 dark:text-slate-300">
                                <Building2 className="size-4" />
                                {payment.supplier?.name ?? 'Unknown supplier'}
                                <span aria-hidden="true">·</span>
                                {titleCase(payment.payment_method ?? 'payment')}
                            </p>
                        </div>
                        <div className="flex flex-wrap gap-3">
                            {canRemitWht &&
                                payment.supplier &&
                                Number(payment.wht_total) > 0 && (
                                    <Button asChild variant="outline">
                                        <Link
                                            href={`${createWhtRemittance.url()}?supplier_id=${encodeURIComponent(payment.supplier.id)}`}
                                        >
                                            <WalletCards className="size-4" />{' '}
                                            Remit WHT
                                        </Link>
                                    </Button>
                                )}
                            <Button asChild variant="outline">
                                <Link href={print.url(payment.id)}>
                                    <Printer className="size-4" /> Print
                                </Link>
                            </Button>
                            {canSubmit && (
                                <Button
                                    onClick={() =>
                                        submitPayment.post(
                                            submit.url(payment.id),
                                        )
                                    }
                                    disabled={submitPayment.processing}
                                >
                                    <Send className="size-4" /> Submit for
                                    approval
                                </Button>
                            )}
                            {canApprovePayment && (
                                <Button
                                    onClick={() =>
                                        approvePayment.post(
                                            approve.url(payment.id),
                                        )
                                    }
                                    disabled={approvePayment.processing}
                                >
                                    <ShieldCheck className="size-4" /> Approve
                                </Button>
                            )}
                        </div>
                    </div>
                </div>

                {serverError && (
                    <Alert variant="destructive">
                        <AlertTriangle className="size-4" />
                        <AlertTitle>Action not completed</AlertTitle>
                        <AlertDescription>{serverError}</AlertDescription>
                    </Alert>
                )}

                <Card className="overflow-hidden border-indigo-200 dark:border-indigo-800">
                    <CardContent className="grid gap-6 p-6 sm:p-8 lg:grid-cols-[1.4fr_1fr_1fr]">
                        <div>
                            <p className="text-xs font-semibold tracking-wide text-indigo-700 uppercase dark:text-indigo-300">
                                Gross AP settlement
                            </p>
                            <p className="mt-2 font-mono text-3xl font-bold tracking-tight text-indigo-950 tabular-nums sm:text-4xl dark:text-white">
                                {currency(payment.amount, payment.currency)}
                            </p>
                            <p className="mt-2 text-sm text-slate-600 dark:text-slate-300">
                                {payment.account?.code} —{' '}
                                {payment.account?.name}
                            </p>
                        </div>
                        <div className="border-indigo-200 lg:border-l lg:pl-8 dark:border-indigo-800">
                            <p className="flex items-center gap-2 text-xs font-semibold tracking-wide text-amber-700 uppercase dark:text-amber-400">
                                <WalletCards className="size-4" /> Withholding
                                tax
                            </p>
                            <p className="mt-2 font-mono text-2xl font-bold tabular-nums">
                                {currency(payment.wht_total, payment.currency)}
                            </p>
                            <p className="mt-1 text-sm text-slate-600 dark:text-slate-300">
                                Snapshot rate{' '}
                                {(Number(payment.wht_rate) * 100).toFixed(4)}%
                            </p>
                        </div>
                        <div className="border-indigo-200 lg:border-l lg:pl-8 dark:border-indigo-800">
                            <p className="flex items-center gap-2 text-xs font-semibold tracking-wide text-emerald-700 uppercase dark:text-emerald-400">
                                <Landmark className="size-4" /> Net cash
                            </p>
                            <p className="mt-2 font-mono text-2xl font-bold tabular-nums">
                                {currency(payment.net_total, payment.currency)}
                            </p>
                            <p className="mt-1 text-sm text-slate-600 dark:text-slate-300">
                                Posted only on confirmation
                            </p>
                        </div>
                    </CardContent>
                </Card>

                <section className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    {workflow.map((step) => {
                        const Icon = step.icon;

                        return (
                            <Card
                                key={step.label}
                                className={
                                    step.complete
                                        ? 'border-emerald-200 dark:border-emerald-800'
                                        : 'border-slate-200 dark:border-slate-700'
                                }
                            >
                                <CardContent className="flex items-start gap-3 p-5">
                                    <span
                                        className={`flex size-9 shrink-0 items-center justify-center rounded-lg ${
                                            step.complete
                                                ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-400'
                                                : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300'
                                        }`}
                                    >
                                        <Icon className="size-4" />
                                    </span>
                                    <div>
                                        <p className="text-sm font-semibold">
                                            {step.label}
                                        </p>
                                        <p className="mt-1 text-sm text-slate-600 dark:text-slate-300">
                                            {actorName(step.actor)}
                                        </p>
                                        <p className="mt-1 text-xs text-slate-600 dark:text-slate-300">
                                            {formatDate(step.at)}
                                        </p>
                                    </div>
                                </CardContent>
                            </Card>
                        );
                    })}
                </section>

                {canAttempt && (
                    <Card className="border-amber-200 bg-amber-50 dark:border-amber-800 dark:bg-amber-950/40">
                        <CardContent className="flex flex-wrap items-center justify-between gap-4 p-5">
                            <div className="flex items-start gap-3">
                                <LockKeyhole className="mt-0.5 size-5 text-amber-700 dark:text-amber-400" />
                                <div>
                                    <h2 className="font-semibold">
                                        Third-person confirmation
                                    </h2>
                                    <p className="mt-1 text-sm text-amber-900 dark:text-amber-200">
                                        Confirmation posts the journal and
                                        settles the allocated bills. A failed
                                        attempt moves neither.
                                    </p>
                                </div>
                            </div>
                            <div className="flex flex-wrap gap-3">
                                <Dialog>
                                    <DialogTrigger asChild>
                                        <Button variant="outline">
                                            <XCircle className="size-4" />{' '}
                                            Record failed attempt
                                        </Button>
                                    </DialogTrigger>
                                    <DialogContent>
                                        <form onSubmit={submitFailure}>
                                            <DialogHeader>
                                                <DialogTitle>
                                                    Record failed transfer
                                                </DialogTitle>
                                                <DialogDescription>
                                                    No journal or payable
                                                    movement will be made.
                                                </DialogDescription>
                                            </DialogHeader>
                                            <div className="space-y-4 py-4">
                                                <div className="space-y-2">
                                                    <Label htmlFor="failure_reference">
                                                        Transfer reference
                                                    </Label>
                                                    <Input
                                                        id="failure_reference"
                                                        value={
                                                            failPayment.data
                                                                .payment_reference
                                                        }
                                                        onChange={(event) =>
                                                            failPayment.setData(
                                                                'payment_reference',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                    />
                                                    <InputError
                                                        message={
                                                            failPayment.errors
                                                                .payment_reference
                                                        }
                                                    />
                                                </div>
                                                <div className="space-y-2">
                                                    <Label htmlFor="failure_reason">
                                                        Failure reason
                                                    </Label>
                                                    <Textarea
                                                        id="failure_reason"
                                                        value={
                                                            failPayment.data
                                                                .failure_reason
                                                        }
                                                        onChange={(event) =>
                                                            failPayment.setData(
                                                                'failure_reason',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        rows={3}
                                                    />
                                                    <InputError
                                                        message={
                                                            failPayment.errors
                                                                .failure_reason
                                                        }
                                                    />
                                                </div>
                                                <FormError
                                                    message={failError}
                                                />
                                            </div>
                                            <DialogFooter>
                                                <DialogClose asChild>
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                    >
                                                        Cancel
                                                    </Button>
                                                </DialogClose>
                                                <Button
                                                    type="submit"
                                                    disabled={
                                                        failPayment.processing
                                                    }
                                                >
                                                    Record failure
                                                </Button>
                                            </DialogFooter>
                                        </form>
                                    </DialogContent>
                                </Dialog>
                                <Dialog>
                                    <DialogTrigger asChild>
                                        <Button>
                                            <CheckCircle2 className="size-4" />{' '}
                                            Confirm payment
                                        </Button>
                                    </DialogTrigger>
                                    <DialogContent>
                                        <form onSubmit={submitConfirmation}>
                                            <DialogHeader>
                                                <DialogTitle>
                                                    Confirm supplier payment
                                                </DialogTitle>
                                                <DialogDescription>
                                                    Gross{' '}
                                                    {currency(
                                                        payment.amount,
                                                        payment.currency,
                                                    )}{' '}
                                                    settles AP; net{' '}
                                                    {currency(
                                                        payment.net_total,
                                                        payment.currency,
                                                    )}{' '}
                                                    leaves the paying account.
                                                </DialogDescription>
                                            </DialogHeader>
                                            <div className="space-y-4 py-4">
                                                <div className="space-y-2">
                                                    <Label htmlFor="confirmation_reference">
                                                        Payment reference
                                                    </Label>
                                                    <Input
                                                        id="confirmation_reference"
                                                        value={
                                                            confirmPayment.data
                                                                .payment_reference
                                                        }
                                                        onChange={(event) =>
                                                            confirmPayment.setData(
                                                                'payment_reference',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                    />
                                                    <InputError
                                                        message={
                                                            confirmPayment
                                                                .errors
                                                                .payment_reference
                                                        }
                                                    />
                                                </div>
                                                <div className="space-y-2">
                                                    <Label htmlFor="paid_at">
                                                        Payment date
                                                    </Label>
                                                    <Input
                                                        id="paid_at"
                                                        type="date"
                                                        value={
                                                            confirmPayment.data
                                                                .paid_at
                                                        }
                                                        onChange={(event) =>
                                                            confirmPayment.setData(
                                                                'paid_at',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                    />
                                                    <InputError
                                                        message={
                                                            confirmPayment
                                                                .errors.paid_at
                                                        }
                                                    />
                                                </div>
                                                <FormError
                                                    message={confirmError}
                                                />
                                            </div>
                                            <DialogFooter>
                                                <DialogClose asChild>
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                    >
                                                        Cancel
                                                    </Button>
                                                </DialogClose>
                                                <Button
                                                    type="submit"
                                                    disabled={
                                                        confirmPayment.processing
                                                    }
                                                >
                                                    Confirm and post
                                                </Button>
                                            </DialogFooter>
                                        </form>
                                    </DialogContent>
                                </Dialog>
                            </div>
                        </CardContent>
                    </Card>
                )}

                {payment.status === 'paid' && (
                    <Card
                        className={
                            hasRemittedWht
                                ? 'border-amber-200 dark:border-amber-800'
                                : 'border-slate-200 dark:border-slate-700'
                        }
                    >
                        <CardContent className="flex flex-wrap items-center justify-between gap-4 p-5">
                            <div className="flex items-start gap-3">
                                {hasRemittedWht ? (
                                    <AlertTriangle className="mt-0.5 size-5 text-amber-700 dark:text-amber-400" />
                                ) : (
                                    <RotateCcw className="mt-0.5 size-5 text-slate-600 dark:text-slate-300" />
                                )}
                                <div>
                                    <h2 className="font-semibold">
                                        Payment reversal
                                    </h2>
                                    <p className="mt-1 max-w-2xl text-sm text-slate-600 dark:text-slate-300">
                                        {hasRemittedWht
                                            ? 'Reversal is blocked because withholding tax has already been remitted against this payment.'
                                            : 'An administrator outside the preparation and approval chain may restore the payables with an inverse journal.'}
                                    </p>
                                </div>
                            </div>
                            {canReversePayment && (
                                <Dialog>
                                    <DialogTrigger asChild>
                                        <Button variant="destructive">
                                            <RotateCcw className="size-4" />{' '}
                                            Reverse payment
                                        </Button>
                                    </DialogTrigger>
                                    <DialogContent>
                                        <form onSubmit={submitReversal}>
                                            <DialogHeader>
                                                <DialogTitle>
                                                    Reverse confirmed payment
                                                </DialogTitle>
                                                <DialogDescription>
                                                    This posts an inverse
                                                    journal and restores the
                                                    original payable balances.
                                                </DialogDescription>
                                            </DialogHeader>
                                            <div className="space-y-4 py-4">
                                                <div className="space-y-2">
                                                    <Label htmlFor="reversal_reason">
                                                        Reversal reason
                                                    </Label>
                                                    <Textarea
                                                        id="reversal_reason"
                                                        value={
                                                            reversePayment.data
                                                                .reason
                                                        }
                                                        onChange={(event) =>
                                                            reversePayment.setData(
                                                                'reason',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        rows={3}
                                                    />
                                                    <InputError
                                                        message={
                                                            reversePayment
                                                                .errors.reason
                                                        }
                                                    />
                                                </div>
                                                <FormError
                                                    message={reverseError}
                                                />
                                            </div>
                                            <DialogFooter>
                                                <DialogClose asChild>
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                    >
                                                        Cancel
                                                    </Button>
                                                </DialogClose>
                                                <Button
                                                    type="submit"
                                                    variant="destructive"
                                                    disabled={
                                                        reversePayment.processing
                                                    }
                                                >
                                                    Confirm reversal
                                                </Button>
                                            </DialogFooter>
                                        </form>
                                    </DialogContent>
                                </Dialog>
                            )}
                        </CardContent>
                    </Card>
                )}

                <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,1.5fr)_minmax(320px,1fr)]">
                    <div className="space-y-6">
                        <Card className="border-slate-200 dark:border-slate-700">
                            <CardHeader>
                                <CardTitle>Payable allocations</CardTitle>
                                <CardDescription>
                                    Gross settlement and withholding evidence by
                                    supplier bill.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="overflow-x-auto">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Bill</TableHead>
                                            <TableHead className="text-right">
                                                Gross
                                            </TableHead>
                                            <TableHead className="text-right">
                                                WHT
                                            </TableHead>
                                            <TableHead className="text-right">
                                                Remitted
                                            </TableHead>
                                            <TableHead className="text-right">
                                                Outstanding
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {allocations.map((allocation) => (
                                            <TableRow key={allocation.id}>
                                                <TableCell>
                                                    <span className="font-mono font-semibold">
                                                        {
                                                            allocation.document_number
                                                        }
                                                    </span>
                                                    {allocation.reversal_of_id && (
                                                        <span className="mt-1 block text-xs font-semibold text-red-700 dark:text-red-400">
                                                            Reversal entry
                                                        </span>
                                                    )}
                                                </TableCell>
                                                <TableCell className="text-right font-mono tabular-nums">
                                                    {currency(
                                                        allocation.amount,
                                                        payment.currency,
                                                    )}
                                                </TableCell>
                                                <TableCell className="text-right font-mono text-amber-700 tabular-nums dark:text-amber-400">
                                                    {currency(
                                                        allocation.wht_amount,
                                                        payment.currency,
                                                    )}
                                                </TableCell>
                                                <TableCell className="text-right font-mono tabular-nums">
                                                    {currency(
                                                        allocation.wht_remitted,
                                                        payment.currency,
                                                    )}
                                                </TableCell>
                                                <TableCell className="text-right font-mono tabular-nums">
                                                    {currency(
                                                        allocation.outstanding,
                                                        payment.currency,
                                                    )}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </CardContent>
                        </Card>

                        <Card className="border-slate-200 dark:border-slate-700">
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <History className="size-5" /> Payment
                                    attempts
                                </CardTitle>
                                <CardDescription>
                                    Failed and successful attempts are
                                    append-only and keyed by idempotency token.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                {attempts.length === 0 ? (
                                    <p className="text-sm text-slate-600 dark:text-slate-300">
                                        No payment attempts have been recorded.
                                    </p>
                                ) : (
                                    <Table>
                                        <TableHeader>
                                            <TableRow>
                                                <TableHead>Attempt</TableHead>
                                                <TableHead>Status</TableHead>
                                                <TableHead>Reference</TableHead>
                                                <TableHead>
                                                    Recorded by
                                                </TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {attempts.map((attempt) => (
                                                <TableRow key={attempt.id}>
                                                    <TableCell className="font-mono">
                                                        #
                                                        {attempt.attempt_number}
                                                    </TableCell>
                                                    <TableCell>
                                                        <span
                                                            className={
                                                                attempt.status ===
                                                                'successful'
                                                                    ? 'font-semibold text-emerald-700 dark:text-emerald-400'
                                                                    : 'font-semibold text-amber-700 dark:text-amber-400'
                                                            }
                                                        >
                                                            {titleCase(
                                                                attempt.status,
                                                            )}
                                                        </span>
                                                        {attempt.failure_reason && (
                                                            <p className="mt-1 max-w-xs text-xs text-slate-600 dark:text-slate-300">
                                                                {
                                                                    attempt.failure_reason
                                                                }
                                                            </p>
                                                        )}
                                                    </TableCell>
                                                    <TableCell className="font-mono text-xs">
                                                        {attempt.payment_reference ??
                                                            '—'}
                                                    </TableCell>
                                                    <TableCell>
                                                        <span className="block">
                                                            {actorName(
                                                                attempt.created_by,
                                                            )}
                                                        </span>
                                                        <span className="text-xs text-slate-600 dark:text-slate-300">
                                                            {formatDate(
                                                                attempt.created_at,
                                                            )}
                                                        </span>
                                                    </TableCell>
                                                </TableRow>
                                            ))}
                                        </TableBody>
                                    </Table>
                                )}
                            </CardContent>
                        </Card>
                    </div>

                    <div className="space-y-6">
                        <Card className="border-slate-200 dark:border-slate-700">
                            <CardHeader>
                                <CardTitle>Payment record</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4 text-sm">
                                <Detail
                                    label="Description"
                                    value={payment.description}
                                />
                                <Detail
                                    label="Payment reference"
                                    value={payment.payment_reference ?? '—'}
                                />
                                <Detail
                                    label="Payment date"
                                    value={payment.payment_date ?? '—'}
                                />
                                <Detail
                                    label="Paying account"
                                    value={
                                        payment.account
                                            ? `${payment.account.code} — ${payment.account.name}`
                                            : '—'
                                    }
                                />
                                <Detail
                                    label="Original journal"
                                    value={
                                        payment.journal_entry_id ?? 'Not posted'
                                    }
                                    mono
                                />
                                <Detail
                                    label="Reversal journal"
                                    value={
                                        payment.reversal_journal_entry_id ?? '—'
                                    }
                                    mono
                                />
                                {payment.reversal_reason && (
                                    <Detail
                                        label="Reversal reason"
                                        value={payment.reversal_reason}
                                    />
                                )}
                            </CardContent>
                        </Card>

                        <Card className="border-slate-200 dark:border-slate-700">
                            <CardHeader>
                                <CardTitle>Activity trail</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <ol className="space-y-4">
                                    {activities.map((activity) => (
                                        <li
                                            key={activity.id}
                                            className="flex gap-3"
                                        >
                                            <Clock3 className="mt-0.5 size-4 shrink-0 text-indigo-600 dark:text-indigo-400" />
                                            <div>
                                                <p className="text-sm font-semibold">
                                                    {titleCase(activity.action)}
                                                </p>
                                                <p className="mt-1 text-xs text-slate-600 dark:text-slate-300">
                                                    {actorName(activity.actor)}{' '}
                                                    ·{' '}
                                                    {formatDate(
                                                        activity.occurred_at,
                                                    )}
                                                </p>
                                            </div>
                                        </li>
                                    ))}
                                </ol>
                            </CardContent>
                        </Card>
                    </div>
                </div>
            </div>
        </>
    );
}

function Detail({
    label,
    value,
    mono = false,
}: {
    label: string;
    value: string;
    mono?: boolean;
}) {
    return (
        <div>
            <p className="text-xs font-semibold tracking-wide text-slate-600 uppercase dark:text-slate-300">
                {label}
            </p>
            <p
                className={`mt-1 break-words ${mono ? 'font-mono text-xs' : ''}`}
            >
                {value}
            </p>
        </div>
    );
}

SupplierPaymentShow.layout = (page: React.ReactNode) => (
    <AdminLayout title="Supplier Payment">{page}</AdminLayout>
);
