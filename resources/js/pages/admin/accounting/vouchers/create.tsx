import { Head, Link, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    FileText,
    Info,
    Loader2,
    Save,
} from 'lucide-react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import {
    index,
    store,
} from '@/actions/App/Http/Controllers/Admin/Accounting/PaymentVoucherController';
import { create as createSupplierPayment } from '@/actions/App/Http/Controllers/Admin/Accounting/SupplierPaymentController';
import InputError from '@/components/input-error';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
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

interface Account {
    id: string;
    code: string;
    name: string;
}

interface Props {
    accounts: Account[];
    expensePurposes: Record<string, string>;
}

export default function CreateVoucher({ accounts, expensePurposes }: Props) {
    const [idempotencyKey] = useState(() => crypto.randomUUID());
    const { data, setData, post, processing, errors } = useForm({
        idempotency_key: idempotencyKey,
        expense_purpose: '',
        account_id: '',
        amount: '',
        paid_at: new Date().toISOString().slice(0, 10),
        description: '',
    });
    const errorsByField = errors as Record<string, string | undefined>;
    const serverError = errorsByField.error;
    const isSubmitDisabled =
        processing ||
        !data.expense_purpose ||
        !data.account_id ||
        !data.amount.trim() ||
        !data.paid_at ||
        !data.description.trim();

    const submit = (event: FormEvent) => {
        event.preventDefault();
        post(store.url());
    };

    return (
        <>
            <Head title="New Expense Voucher — Accounting" />

            <div className="dashboard-body mx-auto max-w-5xl space-y-6">
                <Link
                    href={index.url()}
                    className="inline-flex items-center gap-2 text-sm font-semibold text-indigo-700 hover:underline dark:text-indigo-400"
                >
                    <ArrowLeft className="size-4" /> Back to expense vouchers
                </Link>

                <div>
                    <p className="text-xs font-bold tracking-widest text-indigo-700 uppercase dark:text-indigo-400">
                        Cash disbursement
                    </p>
                    <h1 className="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl dark:text-slate-100">
                        New expense voucher
                    </h1>
                    <p className="mt-2 max-w-2xl text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                        Record a direct expense paid from a mapped bank or cash
                        account. The voucher is posted to the ledger when saved.
                    </p>
                </div>

                <Alert
                    role="note"
                    className="border-indigo-200 bg-indigo-50 text-indigo-950 dark:border-indigo-800 dark:bg-indigo-950/40 dark:text-indigo-100"
                >
                    <Info />
                    <AlertTitle>
                        Supplier payables have a separate workflow
                    </AlertTitle>
                    <AlertDescription className="text-indigo-900 dark:text-indigo-200">
                        Supplier payable settlements must use{' '}
                        <Link
                            href={createSupplierPayment.url()}
                            className="font-semibold underline underline-offset-4"
                        >
                            Supplier Payments
                        </Link>
                        . This form records direct expenses only.
                    </AlertDescription>
                </Alert>

                <form onSubmit={submit} aria-busy={processing}>
                    <input
                        type="hidden"
                        name="idempotency_key"
                        value={data.idempotency_key}
                        readOnly
                    />

                    {serverError && (
                        <Alert variant="destructive" className="mb-6">
                            <AlertTriangle />
                            <AlertTitle>Voucher not recorded</AlertTitle>
                            <AlertDescription>{serverError}</AlertDescription>
                        </Alert>
                    )}

                    <Card className="border-slate-200 dark:border-slate-700">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-lg">
                                <FileText className="size-5 text-indigo-600 dark:text-indigo-400" />
                                Expense details
                            </CardTitle>
                            <CardDescription className="text-slate-600 dark:text-slate-300">
                                Choose the expense category and the account the
                                money was paid from.
                            </CardDescription>
                        </CardHeader>

                        <CardContent className="grid gap-5 md:grid-cols-2">
                            <div className="space-y-2">
                                <Label htmlFor="expense_purpose">
                                    Expense purpose *
                                </Label>
                                <Select
                                    value={data.expense_purpose || undefined}
                                    onValueChange={(value) =>
                                        setData('expense_purpose', value)
                                    }
                                    disabled={processing}
                                >
                                    <SelectTrigger
                                        id="expense_purpose"
                                        className="w-full"
                                        aria-required="true"
                                        aria-invalid={Boolean(
                                            errors.expense_purpose,
                                        )}
                                        aria-describedby={
                                            errors.expense_purpose
                                                ? 'expense-purpose-error'
                                                : undefined
                                        }
                                    >
                                        <SelectValue placeholder="Select expense purpose" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {Object.entries(expensePurposes).map(
                                            ([value, label]) => (
                                                <SelectItem
                                                    key={value}
                                                    value={value}
                                                >
                                                    {label}
                                                </SelectItem>
                                            ),
                                        )}
                                    </SelectContent>
                                </Select>
                                <InputError
                                    id="expense-purpose-error"
                                    message={errors.expense_purpose}
                                />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="account_id">
                                    Payment account *
                                </Label>
                                <Select
                                    value={data.account_id || undefined}
                                    onValueChange={(value) =>
                                        setData('account_id', value)
                                    }
                                    disabled={processing}
                                >
                                    <SelectTrigger
                                        id="account_id"
                                        className="w-full"
                                        aria-required="true"
                                        aria-invalid={Boolean(
                                            errors.account_id,
                                        )}
                                        aria-describedby={
                                            errors.account_id
                                                ? 'account-id-error'
                                                : undefined
                                        }
                                    >
                                        <SelectValue placeholder="Select bank or cash account" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {accounts.map((account) => (
                                            <SelectItem
                                                key={account.id}
                                                value={account.id}
                                            >
                                                {account.code} · {account.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError
                                    id="account-id-error"
                                    message={errors.account_id}
                                />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="amount">Amount (NGN) *</Label>
                                <Input
                                    id="amount"
                                    name="amount"
                                    type="text"
                                    inputMode="decimal"
                                    pattern={'[0-9]+(?:\\.[0-9]{1,4})?'}
                                    autoComplete="off"
                                    value={data.amount}
                                    onChange={(event) =>
                                        setData('amount', event.target.value)
                                    }
                                    placeholder="0.0000"
                                    className="font-mono tabular-nums"
                                    disabled={processing}
                                    aria-invalid={Boolean(errors.amount)}
                                    aria-describedby={
                                        errors.amount
                                            ? 'amount-error'
                                            : 'amount-help'
                                    }
                                    required
                                />
                                <p
                                    id="amount-help"
                                    className="text-xs text-slate-600 dark:text-slate-300"
                                >
                                    Positive amount with up to four decimal
                                    places.
                                </p>
                                <InputError
                                    id="amount-error"
                                    message={errors.amount}
                                />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="paid_at">Payment date *</Label>
                                <Input
                                    id="paid_at"
                                    name="paid_at"
                                    type="date"
                                    value={data.paid_at}
                                    onChange={(event) =>
                                        setData('paid_at', event.target.value)
                                    }
                                    disabled={processing}
                                    aria-invalid={Boolean(errors.paid_at)}
                                    aria-describedby={
                                        errors.paid_at
                                            ? 'paid-at-error'
                                            : undefined
                                    }
                                    required
                                />
                                <InputError
                                    id="paid-at-error"
                                    message={errors.paid_at}
                                />
                            </div>

                            <div className="space-y-2 md:col-span-2">
                                <Label htmlFor="description">
                                    Description *
                                </Label>
                                <Textarea
                                    id="description"
                                    name="description"
                                    value={data.description}
                                    onChange={(event) =>
                                        setData(
                                            'description',
                                            event.target.value,
                                        )
                                    }
                                    rows={4}
                                    maxLength={5000}
                                    placeholder="What was purchased, and what was the expense for?"
                                    disabled={processing}
                                    aria-invalid={Boolean(errors.description)}
                                    aria-describedby={
                                        errors.description
                                            ? 'description-error'
                                            : undefined
                                    }
                                    required
                                />
                                <InputError
                                    id="description-error"
                                    message={errors.description}
                                />
                            </div>
                        </CardContent>
                    </Card>

                    <div className="mt-6 flex flex-wrap justify-end gap-3 border-t border-slate-200 pt-6 dark:border-slate-700">
                        <Button asChild variant="outline" size="lg">
                            <Link href={index.url()}>Cancel</Link>
                        </Button>
                        <Button
                            type="submit"
                            size="lg"
                            className="h-11 px-5 font-semibold"
                            disabled={isSubmitDisabled}
                        >
                            {processing ? (
                                <Loader2 className="size-4 animate-spin" />
                            ) : (
                                <Save className="size-4" />
                            )}
                            {processing
                                ? 'Recording…'
                                : 'Record expense voucher'}
                        </Button>
                    </div>
                </form>
            </div>
        </>
    );
}

CreateVoucher.layout = (page: ReactNode) => (
    <AdminLayout title="New Expense Voucher">{page}</AdminLayout>
);
