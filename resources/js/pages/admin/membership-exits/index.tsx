import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    Banknote,
    CheckCircle2,
    Clock,
    DoorOpen,
    FileText,
    Undo2,
    XCircle,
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
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import AdminLayout from '@/layouts/AdminLayout';

interface ExitRequestUser {
    id: string;
    name: string;
    email: string;
    status: string;
}

interface ExitRequest {
    id: string;
    status: 'pending' | 'approved' | 'paid' | 'rejected' | 'cancelled';
    reason: string | null;
    payout_bank_name: string | null;
    payout_account_name: string | null;
    payout_account_number: string | null;
    total_savings: string;
    fee_percentage: string;
    fee_amount: string;
    net_payout: string;
    share_quantity: number;
    share_refund: string;
    payout_reference: string | null;
    paid_at: string | null;
    payout_attempts: number;
    rejection_reason: string | null;
    created_at: string;
    reviewed_at: string | null;
    user: ExitRequestUser;
    reviewer: ExitRequestUser | null;
    payer: ExitRequestUser | null;
}

interface PaginatedRequests {
    data: ExitRequest[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
    links: { url: string | null; label: string; active: boolean }[];
}

interface Props {
    requests: PaginatedRequests;
    filters: { status?: string };
    summary: {
        pending: number;
        approved: number;
        paid: number;
        rejected: number;
    };
}

const STATUS_META: Record<
    ExitRequest['status'],
    { label: string; className: string }
> = {
    pending: {
        label: 'Pending',
        className:
            'border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-800 dark:bg-amber-950/50 dark:text-amber-300',
    },
    approved: {
        label: 'Awaiting payout',
        className:
            'border-sky-300 bg-sky-50 text-sky-800 dark:border-sky-800 dark:bg-sky-950/50 dark:text-sky-300',
    },
    paid: {
        label: 'Paid',
        className:
            'border-emerald-300 bg-emerald-50 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300',
    },
    rejected: {
        label: 'Rejected',
        className:
            'border-red-300 bg-red-50 text-red-800 dark:border-red-800 dark:bg-red-950/50 dark:text-red-300',
    },
    cancelled: {
        label: 'Cancelled',
        className:
            'border-slate-300 bg-slate-100 text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300',
    },
};

const FILTERS = [
    { label: 'All', value: '' },
    { label: 'Pending', value: 'pending' },
    { label: 'Awaiting payout', value: 'approved' },
    { label: 'Paid', value: 'paid' },
    { label: 'Rejected', value: 'rejected' },
];

function formatCurrency(amount: string | number): string {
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

function totalPayout(request: ExitRequest): number {
    return Number(request.net_payout) + Number(request.share_refund);
}

export default function MembershipExitsIndex({
    requests,
    filters,
    summary,
}: Props) {
    const [approving, setApproving] = useState<ExitRequest | null>(null);
    const [rejecting, setRejecting] = useState<ExitRequest | null>(null);
    const [paying, setPaying] = useState<ExitRequest | null>(null);
    const [reversing, setReversing] = useState<ExitRequest | null>(null);
    const [approveProcessing, setApproveProcessing] = useState(false);

    const rejectForm = useForm({ reason: '' });
    const payForm = useForm({ payout_reference: '' });
    const reverseForm = useForm({ reason: '' });

    const confirmApprove = (): void => {
        if (!approving) {
            return;
        }

        router.post(
            `/admin/membership-exits/${approving.id}/approve`,
            {},
            {
                preserveScroll: true,
                onStart: () => setApproveProcessing(true),
                onFinish: () => {
                    setApproveProcessing(false);
                    setApproving(null);
                },
            },
        );
    };

    const submitReject: FormEventHandler = (e) => {
        e.preventDefault();

        if (!rejecting) {
            return;
        }

        rejectForm.post(`/admin/membership-exits/${rejecting.id}/reject`, {
            preserveScroll: true,
            onSuccess: () => {
                rejectForm.reset();
                setRejecting(null);
            },
        });
    };

    const submitPay: FormEventHandler = (e) => {
        e.preventDefault();

        if (!paying) {
            return;
        }

        payForm.post(`/admin/membership-exits/${paying.id}/payout`, {
            preserveScroll: true,
            onSuccess: () => {
                payForm.reset();
                setPaying(null);
            },
        });
    };

    const submitReverse: FormEventHandler = (e) => {
        e.preventDefault();

        if (!reversing) {
            return;
        }

        reverseForm.post(
            `/admin/membership-exits/${reversing.id}/reverse-payout`,
            {
                preserveScroll: true,
                onSuccess: () => {
                    reverseForm.reset();
                    setReversing(null);
                },
            },
        );
    };

    const activeFilter = filters.status ?? '';

    return (
        <>
            <Head title="Membership Exits" />

            <div className="space-y-6">
                <div className="flex flex-col gap-2">
                    <h1 className="flex items-center gap-2 text-2xl font-bold tracking-tight sm:text-3xl">
                        <DoorOpen className="size-7 text-primary" />
                        Membership exits
                    </h1>
                    <p className="max-w-3xl text-sm leading-relaxed text-muted-foreground">
                        Approving closes every open savings account, deducts the
                        exit fee, refunds share capital, and records the payout
                        as a liability. Mark the payout paid once the bank
                        transfer is made to post the cash journal.
                    </p>
                </div>

                <div className="grid grid-cols-1 gap-4 sm:grid-cols-4">
                    <Card>
                        <CardContent className="flex items-center justify-between pt-6">
                            <div>
                                <p className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                    Pending review
                                </p>
                                <p className="text-2xl font-bold">
                                    {summary.pending}
                                </p>
                            </div>
                            <Clock className="size-8 text-amber-600" />
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="flex items-center justify-between pt-6">
                            <div>
                                <p className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                    Awaiting payout
                                </p>
                                <p className="text-2xl font-bold">
                                    {summary.approved}
                                </p>
                            </div>
                            <CheckCircle2 className="size-8 text-sky-600" />
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="flex items-center justify-between pt-6">
                            <div>
                                <p className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                    Paid out
                                </p>
                                <p className="text-2xl font-bold">
                                    {summary.paid}
                                </p>
                            </div>
                            <Banknote className="size-8 text-emerald-600" />
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="flex items-center justify-between pt-6">
                            <div>
                                <p className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                    Rejected
                                </p>
                                <p className="text-2xl font-bold">
                                    {summary.rejected}
                                </p>
                            </div>
                            <XCircle className="size-8 text-red-600" />
                        </CardContent>
                    </Card>
                </div>

                <Card>
                    <CardHeader className="gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <CardTitle>Exit applications</CardTitle>
                            <CardDescription>
                                {requests.total} application
                                {requests.total === 1 ? '' : 's'} recorded
                            </CardDescription>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            {FILTERS.map((filter) => {
                                const isActive = activeFilter === filter.value;

                                return (
                                    <Link
                                        key={filter.label}
                                        href={`/admin/membership-exits${filter.value ? `?status=${filter.value}` : ''}`}
                                        className={`rounded-md border px-3 py-1.5 text-sm font-medium transition-colors focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:outline-none ${
                                            isActive
                                                ? 'border-primary bg-primary text-primary-foreground'
                                                : 'border-slate-300 bg-background text-slate-700 hover:bg-slate-50 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-800'
                                        }`}
                                    >
                                        {filter.label}
                                    </Link>
                                );
                            })}
                        </div>
                    </CardHeader>
                    <CardContent>
                        {requests.data.length === 0 ? (
                            <div className="flex flex-col items-center gap-2 py-12 text-center">
                                <FileText className="size-8 text-muted-foreground" />
                                <p className="font-semibold">No applications</p>
                                <p className="text-sm text-muted-foreground">
                                    Exit applications will appear here.
                                </p>
                            </div>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b-2 border-border text-left text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                            <th className="py-2 pr-4">
                                                Member
                                            </th>
                                            <th className="py-2 pr-4">
                                                Submitted
                                            </th>
                                            <th className="py-2 pr-4 text-right">
                                                Savings
                                            </th>
                                            <th className="py-2 pr-4 text-right">
                                                Fee
                                            </th>
                                            <th className="py-2 pr-4 text-right">
                                                Total payout
                                            </th>
                                            <th className="py-2 pr-4">
                                                Status
                                            </th>
                                            <th className="py-2 text-right">
                                                Actions
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {requests.data.map((exitRequest) => {
                                            const meta =
                                                STATUS_META[exitRequest.status];

                                            return (
                                                <tr
                                                    key={exitRequest.id}
                                                    className="border-b border-border/60 last:border-0 hover:bg-slate-50 dark:hover:bg-slate-800/50"
                                                >
                                                    <td className="py-3 pr-4">
                                                        <div className="font-medium">
                                                            {exitRequest.user
                                                                ?.name ??
                                                                'Unknown member'}
                                                        </div>
                                                        <div className="text-xs text-muted-foreground">
                                                            {
                                                                exitRequest.user
                                                                    ?.email
                                                            }
                                                        </div>
                                                    </td>
                                                    <td className="py-3 pr-4 text-muted-foreground">
                                                        {formatDate(
                                                            exitRequest.created_at,
                                                        )}
                                                    </td>
                                                    <td className="py-3 pr-4 text-right tabular-nums">
                                                        {formatCurrency(
                                                            exitRequest.total_savings,
                                                        )}
                                                    </td>
                                                    <td className="py-3 pr-4 text-right text-red-700 tabular-nums dark:text-red-400">
                                                        −
                                                        {formatCurrency(
                                                            exitRequest.fee_amount,
                                                        )}
                                                        <div className="text-xs text-muted-foreground">
                                                            {Number(
                                                                exitRequest.fee_percentage,
                                                            )}
                                                            %
                                                        </div>
                                                    </td>
                                                    <td className="py-3 pr-4 text-right font-semibold text-emerald-700 tabular-nums dark:text-emerald-400">
                                                        {formatCurrency(
                                                            totalPayout(
                                                                exitRequest,
                                                            ),
                                                        )}
                                                        {exitRequest.share_quantity >
                                                            0 && (
                                                            <div className="text-xs font-normal text-muted-foreground">
                                                                {formatCurrency(
                                                                    exitRequest.net_payout,
                                                                )}{' '}
                                                                savings +{' '}
                                                                {formatCurrency(
                                                                    exitRequest.share_refund,
                                                                )}{' '}
                                                                shares
                                                            </div>
                                                        )}
                                                        {exitRequest.payout_bank_name && (
                                                            <div className="text-xs font-normal text-muted-foreground">
                                                                {
                                                                    exitRequest.payout_bank_name
                                                                }{' '}
                                                                ·{' '}
                                                                {
                                                                    exitRequest.payout_account_number
                                                                }
                                                            </div>
                                                        )}
                                                    </td>
                                                    <td className="py-3 pr-4">
                                                        <span
                                                            className={`inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-semibold ${meta.className}`}
                                                        >
                                                            {meta.label}
                                                        </span>
                                                        {exitRequest.rejection_reason && (
                                                            <p className="mt-1 max-w-[16rem] text-xs text-red-700 dark:text-red-400">
                                                                {
                                                                    exitRequest.rejection_reason
                                                                }
                                                            </p>
                                                        )}
                                                        {exitRequest.status ===
                                                            'approved' &&
                                                            exitRequest.payout_attempts >
                                                                0 && (
                                                                <p className="mt-1 max-w-[16rem] text-xs font-medium text-amber-700 dark:text-amber-400">
                                                                    Payout
                                                                    reversed{' '}
                                                                    {exitRequest.payout_attempts ===
                                                                    1
                                                                        ? 'once'
                                                                        : `${exitRequest.payout_attempts} times`}{' '}
                                                                    — retry the
                                                                    transfer
                                                                </p>
                                                            )}
                                                    </td>
                                                    <td className="py-3 text-right">
                                                        {exitRequest.status ===
                                                        'pending' ? (
                                                            <div className="flex justify-end gap-2">
                                                                <Button
                                                                    size="sm"
                                                                    onClick={() =>
                                                                        setApproving(
                                                                            exitRequest,
                                                                        )
                                                                    }
                                                                >
                                                                    Approve
                                                                </Button>
                                                                <Button
                                                                    size="sm"
                                                                    variant="outline"
                                                                    onClick={() =>
                                                                        setRejecting(
                                                                            exitRequest,
                                                                        )
                                                                    }
                                                                >
                                                                    Reject
                                                                </Button>
                                                            </div>
                                                        ) : exitRequest.status ===
                                                          'approved' ? (
                                                            <Button
                                                                size="sm"
                                                                onClick={() =>
                                                                    setPaying(
                                                                        exitRequest,
                                                                    )
                                                                }
                                                            >
                                                                <Banknote className="mr-1 size-4" />
                                                                Mark paid
                                                            </Button>
                                                        ) : (
                                                            <div className="flex flex-col items-end gap-1.5">
                                                                <div className="text-xs text-muted-foreground">
                                                                    {exitRequest.status ===
                                                                    'paid'
                                                                        ? `Paid ${formatDate(exitRequest.paid_at)}`
                                                                        : `Reviewed ${formatDate(exitRequest.reviewed_at)}`}
                                                                    {exitRequest.payout_reference && (
                                                                        <div>
                                                                            Ref{' '}
                                                                            {
                                                                                exitRequest.payout_reference
                                                                            }
                                                                        </div>
                                                                    )}
                                                                </div>
                                                                {exitRequest.status ===
                                                                    'paid' &&
                                                                    totalPayout(
                                                                        exitRequest,
                                                                    ) > 0 && (
                                                                        <Button
                                                                            size="sm"
                                                                            variant="outline"
                                                                            className="border-red-300 text-red-700 hover:bg-red-50 dark:border-red-800 dark:text-red-300 dark:hover:bg-red-950/50"
                                                                            onClick={() =>
                                                                                setReversing(
                                                                                    exitRequest,
                                                                                )
                                                                            }
                                                                        >
                                                                            <Undo2 className="mr-1 size-4" />
                                                                            Reverse
                                                                            payout
                                                                        </Button>
                                                                    )}
                                                            </div>
                                                        )}
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>
                        )}

                        {requests.last_page > 1 && (
                            <div className="mt-6 flex flex-wrap items-center justify-between gap-2">
                                <p className="text-sm text-muted-foreground">
                                    Showing {requests.from ?? 0}–
                                    {requests.to ?? 0} of {requests.total}
                                </p>
                                <div className="flex flex-wrap gap-1">
                                    {requests.links.map((link, index) =>
                                        link.url ? (
                                            <Link
                                                key={`${link.label}-${index}`}
                                                href={link.url}
                                                preserveScroll
                                                className={`rounded-md border px-3 py-1.5 text-sm font-medium ${
                                                    link.active
                                                        ? 'border-primary bg-primary text-primary-foreground'
                                                        : 'border-slate-300 hover:bg-slate-50 dark:border-slate-600 dark:hover:bg-slate-800'
                                                }`}
                                                dangerouslySetInnerHTML={{
                                                    __html: link.label,
                                                }}
                                            />
                                        ) : (
                                            <span
                                                key={`${link.label}-${index}`}
                                                className="cursor-not-allowed rounded-md border border-slate-200 px-3 py-1.5 text-sm font-medium text-slate-400 dark:border-slate-700 dark:text-slate-500"
                                                dangerouslySetInnerHTML={{
                                                    __html: link.label,
                                                }}
                                            />
                                        ),
                                    )}
                                </div>
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>

            <Dialog
                open={approving !== null}
                onOpenChange={(open) => !open && setApproving(null)}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Approve membership exit?</DialogTitle>
                        <DialogDescription>
                            {approving && (
                                <>
                                    This closes{' '}
                                    <span className="font-semibold">
                                        {approving.user?.name}
                                    </span>
                                    &apos;s savings accounts, refunds share
                                    capital, and records a total payout of{' '}
                                    <span className="font-semibold text-emerald-700 dark:text-emerald-400">
                                        {formatCurrency(totalPayout(approving))}
                                    </span>{' '}
                                    ({formatCurrency(approving.net_payout)}{' '}
                                    savings after a{' '}
                                    {Number(approving.fee_percentage)}% fee
                                    {approving.share_quantity > 0 &&
                                        ` plus ${formatCurrency(approving.share_refund)} share refund`}
                                    ) as a payout payable. The cash journal
                                    posts only when the payout is marked paid,
                                    and the member is marked exited. This cannot
                                    be undone.
                                </>
                            )}
                        </DialogDescription>
                    </DialogHeader>
                    {approving?.payout_bank_name && (
                        <div className="rounded-lg border border-border bg-slate-50 px-4 py-3 text-sm dark:bg-slate-900">
                            <p className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                Payout account
                            </p>
                            <p className="mt-1 font-medium">
                                {approving.payout_account_name}
                            </p>
                            <p className="text-muted-foreground">
                                {approving.payout_bank_name} ·{' '}
                                {approving.payout_account_number}
                            </p>
                        </div>
                    )}
                    <DialogFooter className="gap-2">
                        <DialogClose asChild>
                            <Button type="button" variant="outline">
                                Cancel
                            </Button>
                        </DialogClose>
                        <Button
                            type="button"
                            onClick={confirmApprove}
                            disabled={approveProcessing}
                        >
                            Approve exit
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog
                open={paying !== null}
                onOpenChange={(open) => !open && setPaying(null)}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {paying && totalPayout(paying) > 0
                                ? 'Confirm payout?'
                                : 'Complete zero-value payout?'}
                        </DialogTitle>
                        <DialogDescription>
                            {paying && (
                                <>
                                    {totalPayout(paying) > 0 ? (
                                        <>
                                            This records that{' '}
                                            <span className="font-semibold">
                                                {paying.user?.name}
                                            </span>
                                            &apos;s payout of{' '}
                                            <span className="font-semibold text-emerald-700 dark:text-emerald-400">
                                                {formatCurrency(
                                                    totalPayout(paying),
                                                )}
                                            </span>{' '}
                                            has left the bank account and posts
                                            the cash journal.
                                        </>
                                    ) : (
                                        <>
                                            This records{' '}
                                            <span className="font-semibold">
                                                {paying.user?.name}
                                            </span>
                                            &apos;s zero-value exit payout as
                                            paid. No bank transfer or cash
                                            journal is required.
                                        </>
                                    )}
                                </>
                            )}
                        </DialogDescription>
                    </DialogHeader>
                    {paying?.payout_bank_name && (
                        <div className="rounded-lg border border-border bg-slate-50 px-4 py-3 text-sm dark:bg-slate-900">
                            <p className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                Payout account
                            </p>
                            <p className="mt-1 font-medium">
                                {paying.payout_account_name}
                            </p>
                            <p className="text-muted-foreground">
                                {paying.payout_bank_name} ·{' '}
                                {paying.payout_account_number}
                            </p>
                        </div>
                    )}
                    <form onSubmit={submitPay} className="space-y-4">
                        <div className="space-y-2">
                            <Label htmlFor="payout-reference">
                                Bank transfer reference
                            </Label>
                            <Input
                                id="payout-reference"
                                value={payForm.data.payout_reference}
                                onChange={(e) =>
                                    payForm.setData(
                                        'payout_reference',
                                        e.target.value,
                                    )
                                }
                                placeholder="Transfer narration or bank reference"
                            />
                            <InputError
                                message={payForm.errors.payout_reference}
                            />
                        </div>
                        <DialogFooter className="gap-2">
                            <DialogClose asChild>
                                <Button type="button" variant="outline">
                                    Cancel
                                </Button>
                            </DialogClose>
                            <Button type="submit" disabled={payForm.processing}>
                                {paying && totalPayout(paying) > 0
                                    ? 'Confirm payout'
                                    : 'Complete zero-value payout'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog
                open={rejecting !== null}
                onOpenChange={(open) => !open && setRejecting(null)}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Reject exit application?</DialogTitle>
                        <DialogDescription>
                            The member&apos;s savings stay untouched and their
                            membership continues. A reason is required.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitReject} className="space-y-4">
                        <div className="space-y-2">
                            <Label htmlFor="rejection-reason">Reason</Label>
                            <Textarea
                                id="rejection-reason"
                                value={rejectForm.data.reason}
                                onChange={(e) =>
                                    rejectForm.setData('reason', e.target.value)
                                }
                                placeholder="Explain why the exit application is rejected"
                                rows={3}
                            />
                            <InputError message={rejectForm.errors.reason} />
                        </div>
                        <DialogFooter className="gap-2">
                            <DialogClose asChild>
                                <Button type="button" variant="outline">
                                    Cancel
                                </Button>
                            </DialogClose>
                            <Button
                                type="submit"
                                variant="destructive"
                                disabled={rejectForm.processing}
                            >
                                Reject application
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog
                open={reversing !== null}
                onOpenChange={(open) => !open && setReversing(null)}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Reverse this payout?</DialogTitle>
                        <DialogDescription>
                            {reversing && (
                                <>
                                    Use this when the bank transfer failed or
                                    was recalled. It posts a correcting entry
                                    that brings{' '}
                                    <span className="font-semibold">
                                        {formatCurrency(totalPayout(reversing))}
                                    </span>{' '}
                                    back into the bank account and restores{' '}
                                    <span className="font-semibold">
                                        {reversing.user?.name}
                                    </span>
                                    &apos;s payout payable. The exit returns to
                                    awaiting payout so the transfer can be
                                    retried.
                                </>
                            )}
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitReverse} className="space-y-4">
                        <div className="space-y-2">
                            <Label htmlFor="reversal-reason">Reason</Label>
                            <Textarea
                                id="reversal-reason"
                                value={reverseForm.data.reason}
                                onChange={(e) =>
                                    reverseForm.setData(
                                        'reason',
                                        e.target.value,
                                    )
                                }
                                placeholder="Why did the transfer fail?"
                                rows={3}
                            />
                            <InputError message={reverseForm.errors.reason} />
                        </div>
                        <DialogFooter className="gap-2">
                            <DialogClose asChild>
                                <Button type="button" variant="outline">
                                    Cancel
                                </Button>
                            </DialogClose>
                            <Button
                                type="submit"
                                variant="destructive"
                                disabled={reverseForm.processing}
                            >
                                Reverse payout
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}

MembershipExitsIndex.layout = (page: any) => (
    <AdminLayout title="Membership Exits">{page}</AdminLayout>
);
