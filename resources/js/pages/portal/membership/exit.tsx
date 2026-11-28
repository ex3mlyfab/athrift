import { Head, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    CheckCircle2,
    DoorOpen,
    Landmark,
    ShieldCheck,
    Wallet,
} from 'lucide-react';
import type { FormEventHandler } from 'react';
import { useState } from 'react';
import InputError from '@/components/input-error';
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
import { Textarea } from '@/components/ui/textarea';

interface AccountBreakdown {
    id: string;
    name: string;
    balance: number;
    fee: number;
    payout: number;
}

interface BlockingLoan {
    id: string;
    status: string;
    balance: number;
}

interface PendingRequest {
    id: string;
    status: string;
    reason: string | null;
    payout_bank_name: string | null;
    payout_account_name: string | null;
    payout_account_number: string | null;
    total_savings: number;
    fee_percentage: number;
    fee_amount: number;
    net_payout: number;
    share_quantity: number;
    share_refund: number;
    total_payout: number;
    submitted_at: string | null;
}

interface Props {
    accounts: AccountBreakdown[];
    total_savings: number;
    fee_percentage: number;
    fee_amount: number;
    net_payout: number;
    share_quantity: number;
    share_refund: number;
    total_payout: number;
    pending_request: PendingRequest | null;
    blocking_loans: BlockingLoan[];
}

const LOAN_STATUS_LABELS: Record<string, string> = {
    pending: 'Awaiting approval',
    approved: 'Approved, not yet disbursed',
    active: 'Active',
    defaulted: 'In default',
};

function formatCurrency(amount: number | string): string {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: 'NGN',
    }).format(Number(amount));
}

function formatDate(value: string | null): string {
    if (!value) {
        return '—';
    }

    return new Date(value).toLocaleDateString('en-NG', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
}

export default function MembershipExit({
    accounts,
    total_savings,
    fee_percentage,
    fee_amount,
    net_payout,
    share_quantity,
    share_refund,
    total_payout,
    pending_request,
    blocking_loans,
}: Props) {
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [cancelOpen, setCancelOpen] = useState(false);

    const { data, setData, post, processing, errors, reset } = useForm({
        payout_bank_name: '',
        payout_account_name: '',
        payout_account_number: '',
        reason: '',
    });

    const { delete: cancelRequest, processing: cancelProcessing } = useForm({});

    const hasBlockingLoans = blocking_loans.length > 0;
    const hasPayout = total_payout > 0;
    const canApply = !hasBlockingLoans && hasPayout && pending_request === null;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        post('/portal/membership/exit', {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                setConfirmOpen(false);
            },
        });
    };

    const cancel: FormEventHandler = (e) => {
        e.preventDefault();

        cancelRequest('/portal/membership/exit', {
            preserveScroll: true,
            onSuccess: () => setCancelOpen(false),
        });
    };

    return (
        <>
            <Head title="End membership" />

            <div className="space-y-6 px-4 py-6 sm:px-6 lg:px-8">
                <div className="flex flex-col gap-2">
                    <h1 className="flex items-center gap-2 text-2xl font-bold tracking-tight sm:text-3xl">
                        <DoorOpen className="size-7 text-primary" />
                        End membership
                    </h1>
                    <p className="max-w-3xl text-sm leading-relaxed text-muted-foreground">
                        Savings can only be withdrawn by leaving the
                        cooperative. Submit an exit application and finance will
                        review it. Once approved, every open savings account is
                        closed, the exit fee is deducted, any share capital you
                        hold is refunded, and your membership ends.
                    </p>
                </div>

                {pending_request ? (
                    <Card className="border-amber-300 bg-amber-50/60 dark:border-amber-800 dark:bg-amber-950/30">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-amber-800 dark:text-amber-300">
                                <CheckCircle2 className="size-5" />
                                Application under review
                            </CardTitle>
                            <CardDescription className="text-amber-800/80 dark:text-amber-300/80">
                                Submitted{' '}
                                {formatDate(pending_request.submitted_at)}.
                                Finance will confirm the payout and close your
                                accounts.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                <div>
                                    <dt className="text-xs font-semibold tracking-wide text-amber-800/80 uppercase dark:text-amber-300/80">
                                        Total savings
                                    </dt>
                                    <dd className="text-lg font-bold">
                                        {formatCurrency(
                                            pending_request.total_savings,
                                        )}
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-xs font-semibold tracking-wide text-amber-800/80 uppercase dark:text-amber-300/80">
                                        Exit fee (
                                        {pending_request.fee_percentage}%)
                                    </dt>
                                    <dd className="text-lg font-bold text-red-700 dark:text-red-400">
                                        −
                                        {formatCurrency(
                                            pending_request.fee_amount,
                                        )}
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-xs font-semibold tracking-wide text-amber-800/80 uppercase dark:text-amber-300/80">
                                        Share refund (
                                        {pending_request.share_quantity})
                                    </dt>
                                    <dd className="text-lg font-bold text-emerald-700 dark:text-emerald-400">
                                        {formatCurrency(
                                            pending_request.share_refund,
                                        )}
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-xs font-semibold tracking-wide text-amber-800/80 uppercase dark:text-amber-300/80">
                                        Total payout
                                    </dt>
                                    <dd className="text-lg font-bold text-emerald-700 dark:text-emerald-400">
                                        {formatCurrency(
                                            pending_request.total_payout,
                                        )}
                                    </dd>
                                </div>
                            </dl>

                            {pending_request.payout_bank_name && (
                                <div className="flex items-start gap-3 rounded-lg border border-amber-200 bg-white/70 px-3 py-2 text-sm dark:border-amber-800 dark:bg-amber-950/40">
                                    <Landmark className="mt-0.5 size-4 shrink-0 text-amber-800 dark:text-amber-300" />
                                    <div>
                                        <p className="font-semibold text-amber-900 dark:text-amber-200">
                                            Payout account
                                        </p>
                                        <p className="text-amber-900/80 dark:text-amber-300/80">
                                            {
                                                pending_request.payout_account_name
                                            }{' '}
                                            · {pending_request.payout_bank_name}{' '}
                                            ·{' '}
                                            {
                                                pending_request.payout_account_number
                                            }
                                        </p>
                                    </div>
                                </div>
                            )}

                            {pending_request.reason && (
                                <p className="rounded-lg border border-amber-200 bg-white/70 px-3 py-2 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
                                    Your note: {pending_request.reason}
                                </p>
                            )}

                            <Dialog
                                open={cancelOpen}
                                onOpenChange={setCancelOpen}
                            >
                                <DialogTrigger asChild>
                                    <Button variant="outline">
                                        Cancel application
                                    </Button>
                                </DialogTrigger>
                                <DialogContent>
                                    <DialogHeader>
                                        <DialogTitle>
                                            Cancel exit application?
                                        </DialogTitle>
                                        <DialogDescription>
                                            Your savings stay untouched and your
                                            membership continues. You can apply
                                            again later.
                                        </DialogDescription>
                                    </DialogHeader>
                                    <form onSubmit={cancel}>
                                        <DialogFooter className="gap-2">
                                            <DialogClose asChild>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                >
                                                    Keep application
                                                </Button>
                                            </DialogClose>
                                            <Button
                                                type="submit"
                                                variant="destructive"
                                                disabled={cancelProcessing}
                                            >
                                                Cancel application
                                            </Button>
                                        </DialogFooter>
                                    </form>
                                </DialogContent>
                            </Dialog>
                        </CardContent>
                    </Card>
                ) : (
                    <>
                        {hasBlockingLoans && (
                            <Card className="border-red-300 bg-red-50/60 dark:border-red-800 dark:bg-red-950/30">
                                <CardHeader>
                                    <CardTitle className="flex items-center gap-2 text-red-800 dark:text-red-300">
                                        <AlertTriangle className="size-5" />
                                        Settle your loans first
                                    </CardTitle>
                                    <CardDescription className="text-red-800/80 dark:text-red-300/80">
                                        A member cannot exit while a loan is
                                        still being repaid. Clear the loans
                                        below, then apply again.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent>
                                    <ul className="divide-y divide-red-200 dark:divide-red-900">
                                        {blocking_loans.map((loan) => (
                                            <li
                                                key={loan.id}
                                                className="flex flex-wrap items-center justify-between gap-2 py-3 text-sm"
                                            >
                                                <span className="font-medium">
                                                    Loan #
                                                    {loan.id
                                                        .slice(-8)
                                                        .toUpperCase()}
                                                </span>
                                                <span className="rounded-full border border-red-300 bg-white px-2.5 py-0.5 text-xs font-semibold text-red-700 dark:border-red-800 dark:bg-red-950 dark:text-red-300">
                                                    {LOAN_STATUS_LABELS[
                                                        loan.status
                                                    ] ?? loan.status}
                                                </span>
                                                <span className="font-semibold">
                                                    Outstanding{' '}
                                                    {formatCurrency(
                                                        loan.balance,
                                                    )}
                                                </span>
                                            </li>
                                        ))}
                                    </ul>
                                </CardContent>
                            </Card>
                        )}

                        {!hasPayout && (
                            <Card>
                                <CardContent className="flex flex-col items-center gap-2 py-10 text-center">
                                    <Wallet className="size-8 text-muted-foreground" />
                                    <p className="font-semibold">
                                        Nothing to pay out
                                    </p>
                                    <p className="text-sm text-muted-foreground">
                                        You have no savings balance or share
                                        capital right now.
                                    </p>
                                </CardContent>
                            </Card>
                        )}

                        {hasPayout && (
                            <>
                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                    <Card>
                                        <CardContent className="space-y-1 pt-6">
                                            <div className="flex items-center gap-2 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                                <Wallet className="size-4 text-primary" />
                                                Total savings
                                            </div>
                                            <p className="text-2xl font-bold tracking-tight">
                                                {formatCurrency(total_savings)}
                                            </p>
                                        </CardContent>
                                    </Card>
                                    <Card>
                                        <CardContent className="space-y-1 pt-6">
                                            <div className="flex items-center gap-2 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                                <ShieldCheck className="size-4 text-red-600" />
                                                Exit fee ({fee_percentage}%)
                                            </div>
                                            <p className="text-2xl font-bold tracking-tight text-red-700 dark:text-red-400">
                                                −{formatCurrency(fee_amount)}
                                            </p>
                                        </CardContent>
                                    </Card>
                                    <Card>
                                        <CardContent className="space-y-1 pt-6">
                                            <div className="flex items-center gap-2 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                                <Landmark className="size-4 text-emerald-600" />
                                                Share refund ({share_quantity})
                                            </div>
                                            <p className="text-2xl font-bold tracking-tight text-emerald-700 dark:text-emerald-400">
                                                {formatCurrency(share_refund)}
                                            </p>
                                        </CardContent>
                                    </Card>
                                    <Card className="border-emerald-300 dark:border-emerald-800">
                                        <CardContent className="space-y-1 pt-6">
                                            <div className="flex items-center gap-2 text-xs font-semibold tracking-wide text-emerald-700 uppercase dark:text-emerald-400">
                                                <CheckCircle2 className="size-4" />
                                                Total payout
                                            </div>
                                            <p className="text-2xl font-bold tracking-tight text-emerald-700 dark:text-emerald-400">
                                                {formatCurrency(total_payout)}
                                            </p>
                                        </CardContent>
                                    </Card>
                                </div>

                                <Card>
                                    <CardHeader>
                                        <CardTitle>
                                            What will be paid out
                                        </CardTitle>
                                        <CardDescription>
                                            The fee is applied to each savings
                                            account balance. Share capital is
                                            refunded in full.
                                        </CardDescription>
                                    </CardHeader>
                                    <CardContent>
                                        {accounts.length > 0 ? (
                                            <div className="overflow-x-auto">
                                                <table className="w-full text-sm">
                                                    <thead>
                                                        <tr className="border-b-2 border-border text-left text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                                            <th className="py-2 pr-4">
                                                                Account
                                                            </th>
                                                            <th className="py-2 pr-4 text-right">
                                                                Balance
                                                            </th>
                                                            <th className="py-2 pr-4 text-right">
                                                                Fee
                                                            </th>
                                                            <th className="py-2 text-right">
                                                                Payout
                                                            </th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        {accounts.map(
                                                            (account) => (
                                                                <tr
                                                                    key={
                                                                        account.id
                                                                    }
                                                                    className="border-b border-border/60 last:border-0"
                                                                >
                                                                    <td className="py-3 pr-4 font-medium">
                                                                        {
                                                                            account.name
                                                                        }
                                                                    </td>
                                                                    <td className="py-3 pr-4 text-right tabular-nums">
                                                                        {formatCurrency(
                                                                            account.balance,
                                                                        )}
                                                                    </td>
                                                                    <td className="py-3 pr-4 text-right text-red-700 tabular-nums dark:text-red-400">
                                                                        −
                                                                        {formatCurrency(
                                                                            account.fee,
                                                                        )}
                                                                    </td>
                                                                    <td className="py-3 text-right font-semibold text-emerald-700 tabular-nums dark:text-emerald-400">
                                                                        {formatCurrency(
                                                                            account.payout,
                                                                        )}
                                                                    </td>
                                                                </tr>
                                                            ),
                                                        )}
                                                    </tbody>
                                                </table>
                                            </div>
                                        ) : (
                                            <p className="text-sm text-muted-foreground">
                                                No savings accounts to pay out.
                                            </p>
                                        )}

                                        {share_quantity > 0 && (
                                            <div className="mt-4 flex flex-wrap items-center justify-between gap-2 rounded-lg border border-emerald-200 bg-emerald-50/60 px-4 py-3 dark:border-emerald-800 dark:bg-emerald-950/30">
                                                <div>
                                                    <p className="font-semibold text-emerald-900 dark:text-emerald-200">
                                                        {share_quantity} share
                                                        {share_quantity === 1
                                                            ? ''
                                                            : 's'}{' '}
                                                        refunded
                                                    </p>
                                                    <p className="text-sm text-emerald-900/80 dark:text-emerald-300/80">
                                                        Share capital is
                                                        returned in full at the
                                                        amount you paid for it.
                                                    </p>
                                                </div>
                                                <p className="font-bold text-emerald-700 tabular-nums dark:text-emerald-400">
                                                    {formatCurrency(
                                                        share_refund,
                                                    )}
                                                </p>
                                            </div>
                                        )}
                                    </CardContent>
                                </Card>

                                <Card className="border-red-200 dark:border-red-900">
                                    <CardHeader>
                                        <CardTitle>
                                            Apply to end membership
                                        </CardTitle>
                                        <CardDescription>
                                            This closes all your savings
                                            accounts and ends your access to the
                                            member portal. Finance must approve
                                            the payout before it happens.
                                        </CardDescription>
                                    </CardHeader>
                                    <CardContent>
                                        <Dialog
                                            open={confirmOpen}
                                            onOpenChange={setConfirmOpen}
                                        >
                                            <DialogTrigger asChild>
                                                <Button
                                                    variant="destructive"
                                                    disabled={!canApply}
                                                    className="font-semibold"
                                                >
                                                    <DoorOpen className="size-4" />
                                                    Apply to end membership
                                                </Button>
                                            </DialogTrigger>
                                            <DialogContent>
                                                <DialogHeader>
                                                    <DialogTitle>
                                                        Submit exit application?
                                                    </DialogTitle>
                                                    <DialogDescription>
                                                        You will receive{' '}
                                                        <span className="font-semibold text-emerald-700 dark:text-emerald-400">
                                                            {formatCurrency(
                                                                total_payout,
                                                            )}
                                                        </span>{' '}
                                                        once finance approves:{' '}
                                                        {formatCurrency(
                                                            net_payout,
                                                        )}{' '}
                                                        savings after the{' '}
                                                        {fee_percentage}% fee
                                                        {share_quantity > 0 &&
                                                            ` plus ${formatCurrency(share_refund)} share capital`}
                                                        . Enter the bank account
                                                        that should receive the
                                                        payout. This cannot be
                                                        undone after approval.
                                                    </DialogDescription>
                                                </DialogHeader>
                                                <form
                                                    onSubmit={submit}
                                                    className="space-y-4"
                                                >
                                                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                                        <div className="space-y-2">
                                                            <Label htmlFor="payout_bank_name">
                                                                Bank
                                                            </Label>
                                                            <Input
                                                                id="payout_bank_name"
                                                                value={
                                                                    data.payout_bank_name
                                                                }
                                                                onChange={(e) =>
                                                                    setData(
                                                                        'payout_bank_name',
                                                                        e.target
                                                                            .value,
                                                                    )
                                                                }
                                                                placeholder="e.g. GTBank"
                                                            />
                                                            <InputError
                                                                message={
                                                                    errors.payout_bank_name
                                                                }
                                                            />
                                                        </div>
                                                        <div className="space-y-2">
                                                            <Label htmlFor="payout_account_number">
                                                                Account number
                                                            </Label>
                                                            <Input
                                                                id="payout_account_number"
                                                                inputMode="numeric"
                                                                maxLength={10}
                                                                value={
                                                                    data.payout_account_number
                                                                }
                                                                onChange={(e) =>
                                                                    setData(
                                                                        'payout_account_number',
                                                                        e.target.value.replace(
                                                                            /\D/g,
                                                                            '',
                                                                        ),
                                                                    )
                                                                }
                                                                placeholder="10-digit NUBAN"
                                                            />
                                                            <InputError
                                                                message={
                                                                    errors.payout_account_number
                                                                }
                                                            />
                                                        </div>
                                                        <div className="space-y-2 sm:col-span-2">
                                                            <Label htmlFor="payout_account_name">
                                                                Account name
                                                            </Label>
                                                            <Input
                                                                id="payout_account_name"
                                                                value={
                                                                    data.payout_account_name
                                                                }
                                                                onChange={(e) =>
                                                                    setData(
                                                                        'payout_account_name',
                                                                        e.target
                                                                            .value,
                                                                    )
                                                                }
                                                                placeholder="Name on the bank account"
                                                            />
                                                            <InputError
                                                                message={
                                                                    errors.payout_account_name
                                                                }
                                                            />
                                                        </div>
                                                    </div>

                                                    <div className="space-y-2">
                                                        <Label htmlFor="reason">
                                                            Reason for leaving
                                                            (optional)
                                                        </Label>
                                                        <Textarea
                                                            id="reason"
                                                            value={data.reason}
                                                            onChange={(e) =>
                                                                setData(
                                                                    'reason',
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                            placeholder="Tell the cooperative why you are leaving"
                                                            rows={3}
                                                        />
                                                        <InputError
                                                            message={
                                                                errors.reason
                                                            }
                                                        />
                                                    </div>
                                                    <DialogFooter className="gap-2">
                                                        <DialogClose asChild>
                                                            <Button
                                                                type="button"
                                                                variant="outline"
                                                            >
                                                                Not now
                                                            </Button>
                                                        </DialogClose>
                                                        <Button
                                                            type="submit"
                                                            variant="destructive"
                                                            disabled={
                                                                processing
                                                            }
                                                        >
                                                            Submit application
                                                        </Button>
                                                    </DialogFooter>
                                                </form>
                                            </DialogContent>
                                        </Dialog>
                                    </CardContent>
                                </Card>
                            </>
                        )}
                    </>
                )}
            </div>
        </>
    );
}

MembershipExit.layout = {
    breadcrumbs: [
        {
            title: 'End membership',
            href: '/portal/membership/exit',
        },
    ],
};
