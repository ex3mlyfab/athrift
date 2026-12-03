import { Head, Link, useForm, usePage } from '@inertiajs/react';
import {
    ArrowDownLeft,
    ArrowLeft,
    ArrowUpRight,
    BadgeCheck,
    Ban,
    CalendarDays,
    CheckCircle2,
    CircleDollarSign,
    FileClock,
    History,
    Landmark,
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
    submit,
} from '@/actions/App/Http/Controllers/Admin/Accounting/SupplierAdvanceController';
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
import { Textarea } from '@/components/ui/textarea';
import AdminLayout from '@/layouts/AdminLayout';

interface Advance {
    id: string;
    advance_number: string;
    supplier: { id: string; name: string } | null;
    account: { id: string; code: string; name: string } | null;
    amount: number;
    available: number;
    payment_date: string;
    status: string;
    description: string;
    prepared_by: string | null;
    submitted_by: string | null;
    approved_by: string | null;
    cancellation_reason: string | null;
    created_at: string;
}

interface Transaction {
    id: string;
    type: string;
    direction: string;
    amount: number;
    balance_after: number;
    reason: string | null;
    created_at: string;
    application_number: string | null;
    document_number: string | null;
    account: { code: string; name: string } | null;
    journal_entry_number: string | null;
}

interface Activity {
    id: string;
    action: string;
    actor?: { first_name: string; last_name: string } | null;
    occurred_at: string;
    new_values: Record<string, unknown> | null;
}

interface Props {
    advance: Advance;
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

export default function SupplierAdvanceShow({
    advance,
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
        page.props.errors as Record<string, string | undefined>
    ).error;
    const [payableId, setPayableId] = useState('');
    const [accountId, setAccountId] = useState('');
    const selectedPayable = payables.find(
        (payable) => payable.id === payableId,
    );
    const maxApplication = Math.min(
        advance.available,
        selectedPayable?.outstanding ?? advance.available,
    );
    const canUseBalance =
        canApply &&
        advance.available > 0 &&
        ['paid', 'partially_applied', 'partially_refunded'].includes(
            advance.status,
        );
    const canCancel =
        canManage && ['draft', 'pending_approval'].includes(advance.status);
    const canSubmit = canManage && advance.status === 'draft';
    const canApproveAdvance =
        canApprove &&
        advance.status === 'pending_approval' &&
        advance.prepared_by !== authId &&
        advance.submitted_by !== authId;

    const submitAdvance = useForm({});
    const approveAdvance = useForm({});
    const cancelAdvance = useForm({ reason: '' });
    const applyAdvance = useForm({
        idempotency_key: crypto.randomUUID(),
        supplier_payable_id: '',
        amount: '',
    });
    const refundAdvance = useForm({
        idempotency_key: crypto.randomUUID(),
        account_id: '',
        amount: '',
        reason: '',
    });

    const cancelError = (
        cancelAdvance.errors as Record<string, string | undefined>
    ).error;
    const applicationError = (
        applyAdvance.errors as Record<string, string | undefined>
    ).error;
    const refundError = (
        refundAdvance.errors as Record<string, string | undefined>
    ).error;

    const submitApplication = (event: React.FormEvent) => {
        event.preventDefault();
        applyAdvance.post(apply.url(advance.id));
    };

    const submitRefund = (event: React.FormEvent) => {
        event.preventDefault();
        refundAdvance.post(refund.url(advance.id));
    };

    return (
        <>
            <Head title={`${advance.advance_number} — Supplier Advance`} />
            <div className="dashboard-body space-y-6">
                <Link
                    href={index.url()}
                    className="inline-flex items-center gap-2 text-sm font-semibold text-indigo-700 hover:underline dark:text-indigo-400"
                >
                    <ArrowLeft className="h-4 w-4" /> Back to supplier advances
                </Link>

                <div className="flex flex-wrap items-start justify-between gap-5">
                    <div>
                        <div className="flex flex-wrap items-center gap-3">
                            <h1 className="font-mono text-2xl font-bold tracking-tight sm:text-3xl">
                                {advance.advance_number}
                            </h1>
                            <Badge
                                variant="secondary"
                                className="font-semibold"
                            >
                                {titleCase(advance.status)}
                            </Badge>
                        </div>
                        <p className="mt-2 text-base text-slate-700 dark:text-slate-300">
                            {advance.supplier?.name ?? 'Supplier unavailable'}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {canSubmit && (
                            <Button
                                onClick={() =>
                                    submitAdvance.post(submit.url(advance.id))
                                }
                                disabled={submitAdvance.processing}
                            >
                                <Send className="mr-2 h-4 w-4" /> Submit
                            </Button>
                        )}
                        {canApproveAdvance && (
                            <Button
                                onClick={() =>
                                    approveAdvance.post(approve.url(advance.id))
                                }
                                disabled={approveAdvance.processing}
                            >
                                <BadgeCheck className="mr-2 h-4 w-4" /> Approve
                                & post
                            </Button>
                        )}
                        {canCancel && (
                            <Dialog>
                                <DialogTrigger asChild>
                                    <Button variant="destructive">
                                        <Ban className="mr-2 h-4 w-4" /> Cancel
                                        advance
                                    </Button>
                                </DialogTrigger>
                                <DialogContent>
                                    <form
                                        onSubmit={(event) => {
                                            event.preventDefault();
                                            cancelAdvance.post(
                                                cancel.url(advance.id),
                                            );
                                        }}
                                    >
                                        <DialogHeader>
                                            <DialogTitle>
                                                Cancel this unapproved advance?
                                            </DialogTitle>
                                            <DialogDescription>
                                                This cannot be undone. No cash
                                                or ledger entry has been
                                                recorded for this draft.
                                            </DialogDescription>
                                        </DialogHeader>
                                        <div className="space-y-2 py-4">
                                            <Label htmlFor="cancel_reason">
                                                Reason *
                                            </Label>
                                            <Textarea
                                                id="cancel_reason"
                                                rows={3}
                                                required
                                                value={
                                                    cancelAdvance.data.reason
                                                }
                                                onChange={(event) =>
                                                    cancelAdvance.setData(
                                                        'reason',
                                                        event.target.value,
                                                    )
                                                }
                                            />
                                            <InputError
                                                message={
                                                    cancelAdvance.errors.reason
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
                                                    Keep advance
                                                </Button>
                                            </DialogClose>
                                            <Button
                                                type="submit"
                                                variant="destructive"
                                                disabled={
                                                    cancelAdvance.processing
                                                }
                                            >
                                                {cancelAdvance.processing
                                                    ? 'Cancelling…'
                                                    : 'Cancel advance'}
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
                        <AlertTitle>Action not completed</AlertTitle>
                        <AlertDescription>{serverError}</AlertDescription>
                    </Alert>
                )}
                {advance.cancellation_reason && (
                    <Alert variant="destructive">
                        <AlertTitle>Cancellation reason</AlertTitle>
                        <AlertDescription>
                            {advance.cancellation_reason}
                        </AlertDescription>
                    </Alert>
                )}
                {canApprove &&
                    advance.status === 'pending_approval' &&
                    !canApproveAdvance && (
                        <Alert>
                            <ShieldCheck className="h-4 w-4" />
                            <AlertTitle>
                                Independent approval required
                            </AlertTitle>
                            <AlertDescription>
                                The administrator who prepared or submitted this
                                advance cannot approve it, including a super
                                administrator.
                            </AlertDescription>
                        </Alert>
                    )}

                <div className="grid gap-5 lg:grid-cols-3">
                    <Card className="border-indigo-200 bg-indigo-50/60 lg:col-span-2 dark:border-indigo-800 dark:bg-indigo-950/40">
                        <CardHeader>
                            <CardDescription>Unapplied balance</CardDescription>
                            <CardTitle className="text-3xl font-bold text-indigo-700 tabular-nums dark:text-indigo-300">
                                {currency(advance.available)}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="grid gap-4 text-sm sm:grid-cols-3">
                            <div>
                                <p className="text-slate-500 dark:text-slate-400">
                                    Original prepayment
                                </p>
                                <p className="mt-1 font-mono font-semibold">
                                    {currency(advance.amount)}
                                </p>
                            </div>
                            <div>
                                <p className="text-slate-500 dark:text-slate-400">
                                    Applied / refunded
                                </p>
                                <p className="mt-1 font-mono font-semibold">
                                    {currency(
                                        advance.amount - advance.available,
                                    )}
                                </p>
                            </div>
                            <div>
                                <p className="text-slate-500 dark:text-slate-400">
                                    Register vs ledger
                                </p>
                                <p
                                    className={`mt-1 font-semibold ${reconciliation.difference_kobo === 0 ? 'text-emerald-700 dark:text-emerald-400' : 'text-red-700 dark:text-red-400'}`}
                                >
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
                                <Landmark className="h-5 w-5 text-indigo-600 dark:text-indigo-400" />{' '}
                                Payment account
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3 text-sm">
                            <p className="font-semibold">
                                {advance.account
                                    ? `${advance.account.code} · ${advance.account.name}`
                                    : '—'}
                            </p>
                            <p className="flex items-center gap-2 text-slate-600 dark:text-slate-300">
                                <CalendarDays className="h-4 w-4" />{' '}
                                {advance.payment_date}
                            </p>
                            <p className="flex items-center gap-2 text-slate-600 dark:text-slate-300">
                                <FileClock className="h-4 w-4" /> Created{' '}
                                {new Date(
                                    advance.created_at,
                                ).toLocaleDateString('en-NG')}
                            </p>
                        </CardContent>
                    </Card>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Purpose</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <p className="text-sm leading-relaxed whitespace-pre-line text-slate-700 dark:text-slate-300">
                            {advance.description}
                        </p>
                    </CardContent>
                </Card>

                {canUseBalance && (
                    <div className="grid gap-5 xl:grid-cols-2">
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <CircleDollarSign className="h-5 w-5 text-indigo-600 dark:text-indigo-400" />{' '}
                                    Apply to a payable
                                </CardTitle>
                                <CardDescription>
                                    Clears accounts payable only. No cash moves.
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
                                                applyAdvance.setData(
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
                                                            due
                                                        </SelectItem>
                                                    ))
                                                )}
                                            </SelectContent>
                                        </Select>
                                        <InputError
                                            message={
                                                applyAdvance.errors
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
                                            value={applyAdvance.data.amount}
                                            onChange={(event) =>
                                                applyAdvance.setData(
                                                    'amount',
                                                    event.target.value,
                                                )
                                            }
                                            placeholder="0.00"
                                        />
                                        <p className="text-xs text-slate-500 dark:text-slate-400">
                                            Maximum {currency(maxApplication)}.
                                            The application is capped at both
                                            balances.
                                        </p>
                                        <InputError
                                            message={applyAdvance.errors.amount}
                                        />
                                    </div>
                                    <FormError message={applicationError} />
                                    <Button
                                        type="submit"
                                        disabled={
                                            applyAdvance.processing ||
                                            !payableId ||
                                            !applyAdvance.data.amount
                                        }
                                        className="w-full"
                                    >
                                        {applyAdvance.processing
                                            ? 'Applying…'
                                            : 'Apply to payable'}
                                    </Button>
                                </form>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <WalletCards className="h-5 w-5 text-indigo-600 dark:text-indigo-400" />{' '}
                                    Refund unused balance
                                </CardTitle>
                                <CardDescription>
                                    Returns cash and reduces the supplier
                                    advance asset.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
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
                                                refundAdvance.setData(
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
                                                refundAdvance.errors.account_id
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
                                            max={advance.available}
                                            step="0.0001"
                                            value={refundAdvance.data.amount}
                                            onChange={(event) =>
                                                refundAdvance.setData(
                                                    'amount',
                                                    event.target.value,
                                                )
                                            }
                                            placeholder="0.00"
                                        />
                                        <p className="text-xs text-slate-500 dark:text-slate-400">
                                            Only the unapplied balance of{' '}
                                            {currency(advance.available)} can be
                                            refunded.
                                        </p>
                                        <InputError
                                            message={
                                                refundAdvance.errors.amount
                                            }
                                        />
                                    </div>
                                    <div className="space-y-2">
                                        <Label htmlFor="refund_reason">
                                            Reason *
                                        </Label>
                                        <Textarea
                                            id="refund_reason"
                                            rows={2}
                                            required
                                            maxLength={2000}
                                            value={refundAdvance.data.reason}
                                            onChange={(event) =>
                                                refundAdvance.setData(
                                                    'reason',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                        <InputError
                                            message={
                                                refundAdvance.errors.reason
                                            }
                                        />
                                    </div>
                                    <FormError message={refundError} />
                                    <Button
                                        type="submit"
                                        disabled={
                                            refundAdvance.processing ||
                                            !accountId ||
                                            !refundAdvance.data.amount ||
                                            !refundAdvance.data.reason
                                        }
                                        className="w-full"
                                    >
                                        {refundAdvance.processing
                                            ? 'Recording…'
                                            : 'Record refund'}
                                    </Button>
                                </form>
                            </CardContent>
                        </Card>
                    </div>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <History className="h-5 w-5 text-indigo-600 dark:text-indigo-400" />{' '}
                            Append-only register
                        </CardTitle>
                        <CardDescription>
                            Every prepayment, application, and refund with its
                            resulting balance.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        {transactions.length === 0 ? (
                            <p className="py-6 text-center text-sm text-slate-600 dark:text-slate-300">
                                No register entries yet. Approval records the
                                initial prepayment.
                            </p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-left text-sm">
                                    <thead className="border-b-2 border-slate-200 text-xs font-semibold tracking-wide text-slate-500 uppercase dark:border-slate-700 dark:text-slate-400">
                                        <tr>
                                            <th className="px-3 py-3">Event</th>
                                            <th className="px-3 py-3">
                                                Reference
                                            </th>
                                            <th className="px-3 py-3 text-right">
                                                Movement
                                            </th>
                                            <th className="px-3 py-3 text-right">
                                                Balance
                                            </th>
                                            <th className="px-3 py-3">
                                                Journal
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-200 dark:divide-slate-700">
                                        {transactions.map((transaction) => (
                                            <tr
                                                key={transaction.id}
                                                className="hover:bg-slate-50 dark:hover:bg-slate-800/50"
                                            >
                                                <td className="px-3 py-4">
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
                                                    <span className="mt-1 block text-xs text-slate-500 dark:text-slate-400">
                                                        {new Date(
                                                            transaction.created_at,
                                                        ).toLocaleString(
                                                            'en-NG',
                                                        )}
                                                    </span>
                                                </td>
                                                <td className="px-3 py-4">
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
                                                </td>
                                                <td
                                                    className={`px-3 py-4 text-right font-mono font-semibold tabular-nums ${transaction.direction === 'debit' ? 'text-emerald-700 dark:text-emerald-400' : 'text-amber-700 dark:text-amber-400'}`}
                                                >
                                                    {transaction.direction ===
                                                    'debit'
                                                        ? '+'
                                                        : '−'}
                                                    {currency(
                                                        transaction.amount,
                                                    )}
                                                </td>
                                                <td className="px-3 py-4 text-right font-mono font-semibold tabular-nums">
                                                    {currency(
                                                        transaction.balance_after,
                                                    )}
                                                </td>
                                                <td className="px-3 py-4 font-mono text-xs">
                                                    {transaction.journal_entry_number ??
                                                        '—'}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Audit trail</CardTitle>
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
                                            <p className="mt-1 text-xs text-slate-500 dark:text-slate-400">
                                                {activity.actor
                                                    ? `${activity.actor.first_name} ${activity.actor.last_name}`
                                                    : 'System'}{' '}
                                                ·{' '}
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

SupplierAdvanceShow.layout = (page: React.ReactNode) => (
    <AdminLayout title="Supplier Advance">{page}</AdminLayout>
);
