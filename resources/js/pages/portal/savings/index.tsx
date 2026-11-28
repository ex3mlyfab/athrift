import { Head, useForm, Link } from '@inertiajs/react';
import { PiggyBank, Plus, ArrowUpRight } from 'lucide-react';
import React, { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardFooter } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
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

interface SavingsPlan {
    id: string;
    name: string;
    type: string;
    interest_rate: string;
    minimum_balance: string;
}

interface Account {
    id: string;
    balance: string;
    status: string;
    target_amount: string | null;
    maturity_date: string | null;
    savings_plan: SavingsPlan;
    recurring_debits?: any[];
}

interface Declaration {
    id: string;
    account: string;
    amount: number;
    channel: string | null;
    reference: string | null;
    external_reference: string | null;
    declared_at: string | null;
}

interface Props {
    accounts: Account[];
    plans: SavingsPlan[];
    declarations: Declaration[];
    channels: string[];
}

const CHANNEL_LABELS: Record<string, string> = {
    bank_transfer: 'Bank transfer',
    cash_deposit: 'Cash deposit',
    pos: 'POS deposit',
};

function newIdempotencyKey(): string {
    if (
        typeof crypto !== 'undefined' &&
        typeof crypto.randomUUID === 'function'
    ) {
        return crypto.randomUUID();
    }

    return `${Date.now()}-${Math.random().toString(16).slice(2)}`;
}

export default function PortalSavingsIndex({
    accounts,
    plans,
    declarations,
    channels,
}: Props) {
    const {
        data: createData,
        setData: setCreateData,
        post: postCreate,
        processing: createProcessing,
        errors: createErrors,
        reset: resetCreate,
    } = useForm({
        savings_plan_id: '',
        target_amount: '',
        maturity_date: '',
        recurring_amount: '',
        recurring_frequency: '',
    });

    const [depositAccountId, setDepositAccountId] = useState<string>('');
    const {
        data: depositData,
        setData: setDepositData,
        post: postDeposit,
        processing: depositProcessing,
        errors: depositErrors,
    } = useForm({
        amount: '',
        channel: 'bank_transfer',
        external_reference: '',
        idempotency_key: newIdempotencyKey(),
    });

    const [commitmentAccountId, setCommitmentAccountId] = useState<string>('');
    const {
        data: commitmentData,
        setData: setCommitmentData,
        post: postCommitment,
        processing: commitmentProcessing,
        errors: commitmentErrors,
        reset: resetCommitment,
    } = useForm({
        amount: '',
    });

    const formatCurrency = (amount: number | string) => {
        return new Intl.NumberFormat('en-NG', {
            style: 'currency',
            currency: 'NGN',
        }).format(Number(amount));
    };

    const submitCreate = (e: React.FormEvent) => {
        e.preventDefault();
        postCreate('/portal/savings/accounts', {
            onSuccess: () => resetCreate(),
        });
    };

    const submitDeposit = (e: React.FormEvent) => {
        e.preventDefault();
        postDeposit(`/portal/savings/${depositAccountId}/deposit`, {
            onSuccess: () => {
                setDepositData('amount', '');
                setDepositData('external_reference', '');
                setDepositData('idempotency_key', newIdempotencyKey());
                setDepositAccountId('');
            },
        });
    };

    const submitCommitment = (e: React.FormEvent) => {
        e.preventDefault();
        postCommitment(`/portal/savings/${commitmentAccountId}/commitment`, {
            onSuccess: () => {
                resetCommitment();
                setCommitmentAccountId('');
            },
        });
    };

    return (
        <>
            <Head title="My Savings" />

            <div className="flex h-full flex-1 flex-col gap-6 overflow-x-auto p-4 md:p-8">
                <div className="flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight text-foreground md:text-3xl">
                            My Savings
                        </h1>
                        <p className="mt-1 text-muted-foreground">
                            Manage your savings plans and contributions
                        </p>
                    </div>

                    <Dialog>
                        <DialogTrigger asChild>
                            <Button className="shadow-sm transition-shadow hover:shadow">
                                <Plus className="mr-2 h-4 w-4" /> Open New Plan
                            </Button>
                        </DialogTrigger>
                        <DialogContent className="sm:max-w-[425px]">
                            <DialogHeader>
                                <DialogTitle>Open Savings Plan</DialogTitle>
                            </DialogHeader>
                            <form onSubmit={submitCreate} className="space-y-4">
                                <div className="space-y-2">
                                    <Label>Select Plan</Label>
                                    <Select
                                        value={createData.savings_plan_id}
                                        onValueChange={(v) =>
                                            setCreateData('savings_plan_id', v)
                                        }
                                    >
                                        <SelectTrigger>
                                            <SelectValue placeholder="Choose a plan" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {plans.map((p) => (
                                                <SelectItem
                                                    key={p.id}
                                                    value={p.id}
                                                >
                                                    {p.name} ({p.interest_rate}%
                                                    p.a.)
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError
                                        message={createErrors.savings_plan_id}
                                    />
                                </div>

                                <div className="space-y-2">
                                    <Label>Target Amount (Optional)</Label>
                                    <Input
                                        type="number"
                                        value={createData.target_amount}
                                        onChange={(e) =>
                                            setCreateData(
                                                'target_amount',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </div>

                                <div className="space-y-2">
                                    <Label>Maturity Date (Optional)</Label>
                                    <Input
                                        type="date"
                                        value={createData.maturity_date}
                                        onChange={(e) =>
                                            setCreateData(
                                                'maturity_date',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </div>

                                <div className="mt-4 border-t pt-4">
                                    <h4 className="mb-2 text-sm font-medium text-foreground">
                                        Automate Savings (Optional)
                                    </h4>
                                    <div className="grid grid-cols-2 gap-4">
                                        <div className="space-y-2">
                                            <Label>Amount</Label>
                                            <Input
                                                type="number"
                                                value={
                                                    createData.recurring_amount
                                                }
                                                onChange={(e) =>
                                                    setCreateData(
                                                        'recurring_amount',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </div>
                                        <div className="space-y-2">
                                            <Label>Frequency</Label>
                                            <Select
                                                value={
                                                    createData.recurring_frequency
                                                }
                                                onValueChange={(v) =>
                                                    setCreateData(
                                                        'recurring_frequency',
                                                        v,
                                                    )
                                                }
                                            >
                                                <SelectTrigger>
                                                    <SelectValue placeholder="Frequency" />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    <SelectItem value="daily">
                                                        Daily
                                                    </SelectItem>
                                                    <SelectItem value="weekly">
                                                        Weekly
                                                    </SelectItem>
                                                    <SelectItem value="monthly">
                                                        Monthly
                                                    </SelectItem>
                                                </SelectContent>
                                            </Select>
                                        </div>
                                    </div>
                                </div>

                                <Button
                                    type="submit"
                                    className="mt-4 w-full"
                                    disabled={createProcessing}
                                >
                                    Create Account
                                </Button>
                            </form>
                        </DialogContent>
                    </Dialog>
                </div>

                {declarations.length > 0 && (
                    <div className="rounded-2xl border border-amber-200 bg-amber-50/70 p-5">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="text-base font-semibold text-amber-900">
                                Pending deposit declarations
                            </h2>
                            <span className="rounded-full border border-amber-300 bg-white px-2.5 py-0.5 text-xs font-semibold text-amber-700">
                                {declarations.length} awaiting finance
                            </span>
                        </div>
                        <ul className="mt-3 divide-y divide-amber-200/70">
                            {declarations.map((declaration) => (
                                <li
                                    key={declaration.id}
                                    className="flex flex-wrap items-center justify-between gap-2 py-2.5 text-sm"
                                >
                                    <div>
                                        <p className="font-semibold text-slate-900">
                                            {formatCurrency(declaration.amount)}{' '}
                                            · {declaration.account}
                                        </p>
                                        <p className="text-xs text-slate-600">
                                            {CHANNEL_LABELS[
                                                declaration.channel ?? ''
                                            ] ??
                                                declaration.channel ??
                                                'Deposit'}
                                            {declaration.external_reference
                                                ? ` · Ref ${declaration.external_reference}`
                                                : ''}
                                            {declaration.declared_at
                                                ? ` · ${new Date(declaration.declared_at).toLocaleString()}`
                                                : ''}
                                        </p>
                                    </div>
                                    <span className="rounded-full border border-amber-300 bg-white px-2.5 py-0.5 text-xs font-semibold text-amber-700">
                                        Awaiting confirmation
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </div>
                )}

                {accounts.length === 0 ? (
                    <div className="mt-4 rounded-2xl border border-border bg-card p-12 text-center shadow-sm transition-all hover:shadow-md dark:bg-card/50">
                        <div className="mx-auto mb-6 flex h-20 w-20 items-center justify-center rounded-full bg-muted">
                            <PiggyBank className="h-10 w-10 text-muted-foreground" />
                        </div>
                        <h3 className="text-xl font-semibold text-foreground">
                            No active savings plans
                        </h3>
                        <p className="mx-auto mt-2 max-w-sm text-muted-foreground">
                            Open a savings plan to start growing your wealth and
                            earning interest on your deposits.
                        </p>
                    </div>
                ) : (
                    <div className="mt-4 grid gap-6 md:grid-cols-2 lg:grid-cols-3">
                        {accounts.map((account) => (
                            <Card
                                key={account.id}
                                className="group overflow-hidden border-border/60 transition-all duration-300 hover:border-border hover:shadow-lg"
                            >
                                <div className="relative bg-gradient-to-br from-emerald-500 to-teal-600 p-6 text-white dark:from-emerald-600 dark:to-teal-800">
                                    <div className="absolute top-0 right-0 p-4 opacity-10 transition-opacity group-hover:opacity-20">
                                        <PiggyBank className="h-24 w-24 translate-x-4 -translate-y-4 transform" />
                                    </div>
                                    <div className="relative z-10">
                                        <div className="mb-4 flex items-start justify-between">
                                            <div>
                                                <p className="text-sm font-medium tracking-wide text-emerald-50 uppercase dark:text-emerald-100/80">
                                                    {account.savings_plan.name}
                                                </p>
                                                <h3
                                                    className="mt-1 max-w-full truncate text-2xl font-bold tracking-tight md:text-3xl"
                                                    title={formatCurrency(
                                                        account.balance,
                                                    )}
                                                >
                                                    {formatCurrency(
                                                        account.balance,
                                                    )}
                                                </h3>
                                            </div>
                                        </div>
                                        <div className="flex flex-wrap gap-3 rounded-lg bg-black/10 p-2.5 text-xs font-medium text-emerald-100/90 backdrop-blur-sm">
                                            {account.target_amount && (
                                                <div>
                                                    Target:{' '}
                                                    {formatCurrency(
                                                        account.target_amount,
                                                    )}
                                                </div>
                                            )}
                                            {account.maturity_date && (
                                                <div>
                                                    Maturity:{' '}
                                                    {new Date(
                                                        account.maturity_date,
                                                    ).toLocaleDateString()}
                                                </div>
                                            )}
                                            {account.recurring_debits?.[0] &&
                                                account.recurring_debits[0]
                                                    .amount > 0 && (
                                                    <div>
                                                        Commitment:{' '}
                                                        {formatCurrency(
                                                            account
                                                                .recurring_debits[0]
                                                                .amount,
                                                        )}
                                                        /mo
                                                    </div>
                                                )}
                                            {!account.target_amount &&
                                                !account.maturity_date && (
                                                    <div>Flexible Savings</div>
                                                )}
                                        </div>
                                    </div>
                                </div>
                                <CardFooter className="flex-wrap justify-end gap-2 border-t border-border/50 bg-card p-4">
                                    <Link
                                        href={`/portal/savings/${account.id}`}
                                        className="inline-flex h-9 items-center justify-center rounded-md border border-input bg-background px-3 text-sm font-medium whitespace-nowrap ring-offset-background transition-colors hover:bg-accent hover:text-accent-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none disabled:pointer-events-none disabled:opacity-50"
                                    >
                                        View Details
                                    </Link>
                                    <Dialog
                                        open={
                                            commitmentAccountId === account.id
                                        }
                                        onOpenChange={(open) =>
                                            !open && setCommitmentAccountId('')
                                        }
                                    >
                                        <DialogTrigger asChild>
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                onClick={() => {
                                                    setCommitmentAccountId(
                                                        account.id,
                                                    );
                                                    setCommitmentData(
                                                        'amount',
                                                        account
                                                            .recurring_debits?.[0]
                                                            ?.amount || '',
                                                    );
                                                }}
                                                className="transition-colors hover:bg-primary/5 hover:text-primary"
                                            >
                                                Update Commitment
                                            </Button>
                                        </DialogTrigger>
                                        <DialogContent>
                                            <DialogHeader>
                                                <DialogTitle>
                                                    Update Monthly Commitment
                                                    for{' '}
                                                    {account.savings_plan.name}
                                                </DialogTitle>
                                            </DialogHeader>
                                            <form
                                                onSubmit={submitCommitment}
                                                className="mt-2 space-y-4"
                                            >
                                                <div className="space-y-2">
                                                    <Label>
                                                        New Monthly Amount
                                                    </Label>
                                                    <Input
                                                        type="number"
                                                        step="0.01"
                                                        value={
                                                            commitmentData.amount
                                                        }
                                                        onChange={(e) =>
                                                            setCommitmentData(
                                                                'amount',
                                                                e.target.value,
                                                            )
                                                        }
                                                        placeholder="e.g. 5000"
                                                    />
                                                    <InputError
                                                        message={
                                                            commitmentErrors.amount
                                                        }
                                                    />
                                                </div>
                                                <Button
                                                    type="submit"
                                                    className="w-full"
                                                    disabled={
                                                        commitmentProcessing
                                                    }
                                                >
                                                    Save Commitment
                                                </Button>
                                            </form>
                                        </DialogContent>
                                    </Dialog>

                                    <Dialog
                                        open={depositAccountId === account.id}
                                        onOpenChange={(open) =>
                                            !open && setDepositAccountId('')
                                        }
                                    >
                                        <DialogTrigger asChild>
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                onClick={() =>
                                                    setDepositAccountId(
                                                        account.id,
                                                    )
                                                }
                                                className="transition-colors hover:bg-primary/5 hover:text-primary"
                                            >
                                                <ArrowUpRight className="mr-2 h-4 w-4" />{' '}
                                                Quick Deposit
                                            </Button>
                                        </DialogTrigger>
                                        <a
                                            href={`/portal/savings/${account.id}/statement`}
                                            target="_blank"
                                            className="inline-flex h-9 items-center justify-center rounded-md border border-input bg-background px-3 text-sm font-medium whitespace-nowrap ring-offset-background transition-colors hover:bg-accent hover:text-accent-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none disabled:pointer-events-none disabled:opacity-50"
                                        >
                                            Statement
                                        </a>
                                        <DialogContent>
                                            <DialogHeader>
                                                <DialogTitle>
                                                    Deposit to{' '}
                                                    {account.savings_plan.name}
                                                </DialogTitle>
                                            </DialogHeader>
                                            <form
                                                onSubmit={submitDeposit}
                                                className="mt-2 space-y-4"
                                            >
                                                <div className="space-y-2">
                                                    <Label>
                                                        Amount to Deposit
                                                    </Label>
                                                    <Input
                                                        type="number"
                                                        step="0.01"
                                                        value={
                                                            depositData.amount
                                                        }
                                                        onChange={(e) =>
                                                            setDepositData(
                                                                'amount',
                                                                e.target.value,
                                                            )
                                                        }
                                                        placeholder="e.g. 5000"
                                                    />
                                                    <InputError
                                                        message={
                                                            depositErrors.amount
                                                        }
                                                    />
                                                </div>
                                                <div className="space-y-2">
                                                    <Label>Channel</Label>
                                                    <Select
                                                        value={
                                                            depositData.channel
                                                        }
                                                        onValueChange={(v) =>
                                                            setDepositData(
                                                                'channel',
                                                                v,
                                                            )
                                                        }
                                                    >
                                                        <SelectTrigger>
                                                            <SelectValue />
                                                        </SelectTrigger>
                                                        <SelectContent>
                                                            {channels.map(
                                                                (channel) => (
                                                                    <SelectItem
                                                                        key={
                                                                            channel
                                                                        }
                                                                        value={
                                                                            channel
                                                                        }
                                                                    >
                                                                        {CHANNEL_LABELS[
                                                                            channel
                                                                        ] ??
                                                                            channel}
                                                                    </SelectItem>
                                                                ),
                                                            )}
                                                        </SelectContent>
                                                    </Select>
                                                    <InputError
                                                        message={
                                                            depositErrors.channel
                                                        }
                                                    />
                                                </div>
                                                <div className="space-y-2">
                                                    <Label>
                                                        Payment reference
                                                        (optional)
                                                    </Label>
                                                    <Input
                                                        value={
                                                            depositData.external_reference
                                                        }
                                                        onChange={(e) =>
                                                            setDepositData(
                                                                'external_reference',
                                                                e.target.value,
                                                            )
                                                        }
                                                        placeholder="e.g. bank transfer reference"
                                                    />
                                                    <InputError
                                                        message={
                                                            depositErrors.external_reference
                                                        }
                                                    />
                                                </div>
                                                <p className="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">
                                                    Deposits are credited after
                                                    finance confirms the money
                                                    arrived.
                                                </p>
                                                <Button
                                                    type="submit"
                                                    className="w-full"
                                                    disabled={depositProcessing}
                                                >
                                                    Declare deposit
                                                </Button>
                                            </form>
                                        </DialogContent>
                                    </Dialog>
                                </CardFooter>
                            </Card>
                        ))}
                    </div>
                )}
            </div>
        </>
    );
}

PortalSavingsIndex.layout = {
    breadcrumbs: [
        {
            title: 'My Savings',
            href: '/portal/savings',
        },
    ],
};
