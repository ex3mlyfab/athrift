import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    CircleDollarSign,
    Info,
    Landmark,
    Plus,
    Save,
    Trash2,
    WalletCards,
} from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import {
    create,
    index,
    store,
} from '@/actions/App/Http/Controllers/Admin/Accounting/SupplierPaymentController';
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

interface Supplier {
    id: string;
    name: string;
    default_wht_rate: string;
}

interface Account {
    id: string;
    code: string;
    name: string;
}

interface Payable {
    id: string;
    document_type: string;
    document_number: string;
    document_date: string;
    due_date: string;
    outstanding: string;
}

interface Props {
    suppliers: Supplier[];
    accounts: Account[];
    payables: Payable[];
    selectedSupplierId: string;
    defaultWhtRate: string;
}

interface AllocationLine {
    key: string;
    supplier_payable_id: string;
    amount: string;
}

const SCALE = 10_000n;
const RATE_SCALE = 1_000_000n;
const currency = (amount: bigint) =>
    new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: 'NGN',
    }).format(Number(amount) / 100);

function decimalToScaled(value: string): bigint | null {
    const match = /^(\d+)(?:\.(\d{1,4}))?$/.exec(value.trim());

    if (!match) {
        return null;
    }

    return BigInt(match[1]) * SCALE + BigInt((match[2] ?? '').padEnd(4, '0'));
}

function formatScaled(value: bigint): string {
    const fraction = (value % SCALE).toString().padStart(4, '0');

    return `${value / SCALE}.${fraction}`;
}

function toKobo(value: bigint): bigint {
    return value / 100n + (value % 100n >= 50n ? 1n : 0n);
}

function summarize(lines: AllocationLine[], rate: string) {
    let gross = 0n;
    let withheld = 0n;
    let scaledTotal = 0n;
    const rateScaled = decimalToScaled(rate);
    const rateUnits = rateScaled === null ? 0n : rateScaled * 100n;

    for (const line of lines) {
        const scaled = decimalToScaled(line.amount);

        if (scaled === null || scaled <= 0n) {
            continue;
        }

        const kobo = toKobo(scaled);
        gross += kobo;
        scaledTotal += scaled;
        withheld +=
            rateUnits === 0n ? 0n : (kobo * rateUnits + 500_000n) / RATE_SCALE;
    }

    return { gross, withheld, net: gross - withheld, scaledTotal, rateUnits };
}

function blankLine(): AllocationLine {
    return { key: crypto.randomUUID(), supplier_payable_id: '', amount: '' };
}

export default function SupplierPaymentCreate({
    suppliers,
    accounts,
    payables,
    selectedSupplierId,
    defaultWhtRate,
}: Props) {
    const page = usePage();
    const serverError = (
        page.props.errors as Record<string, string | undefined> | undefined
    )?.error;
    const [lines, setLines] = useState<AllocationLine[]>([blankLine()]);
    const { data, setData, post, processing, errors, transform } = useForm({
        idempotency_key: crypto.randomUUID(),
        supplier_id: selectedSupplierId,
        account_id: '',
        payment_method: 'bank_transfer',
        payment_reference: '',
        payment_date: new Date().toISOString().split('T')[0],
        wht_rate: defaultWhtRate,
        description: '',
        allocations: lines,
    });
    const errorsByField = errors as Record<string, string | undefined>;
    const totals = summarize(lines, data.wht_rate);
    const selectedSupplier = suppliers.find(
        (supplier) => supplier.id === data.supplier_id,
    );

    const changeSupplier = (supplierId: string) => {
        router.get(create.url(), { supplier_id: supplierId });
    };

    const updateLine = (key: string, changes: Partial<AllocationLine>) => {
        const next = lines.map((line) =>
            line.key === key ? { ...line, ...changes } : line,
        );
        setLines(next);
        setData('allocations', next);
    };

    const selectPayable = (key: string, payableId: string) => {
        const payable = payables.find((item) => item.id === payableId);
        updateLine(key, {
            supplier_payable_id: payableId,
            amount: payable?.outstanding ?? '',
        });
    };

    const addLine = () => {
        const next = [...lines, blankLine()];
        setLines(next);
        setData('allocations', next);
    };

    const removeLine = (key: string) => {
        if (lines.length === 1) {
            return;
        }

        const next = lines.filter((line) => line.key !== key);
        setLines(next);
        setData('allocations', next);
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        transform((current) => ({
            ...current,
            amount: formatScaled(
                summarize(current.allocations, current.wht_rate).scaledTotal,
            ),
            allocations: current.allocations
                .filter((line) => line.supplier_payable_id && line.amount)
                .map((line) => ({
                    supplier_payable_id: line.supplier_payable_id,
                    amount: line.amount,
                })),
        }));
        post(store.url());
    };

    return (
        <>
            <Head title="Prepare Supplier Payment — Accounting" />
            <div className="dashboard-body space-y-6">
                <div>
                    <Link
                        href={index.url()}
                        className="inline-flex items-center gap-2 text-sm font-semibold text-indigo-700 hover:underline dark:text-indigo-400"
                    >
                        <ArrowLeft className="size-4" /> Back to supplier
                        payments
                    </Link>
                    <h1 className="mt-4 text-2xl font-bold tracking-tight sm:text-3xl">
                        Prepare supplier payment
                    </h1>
                    <p className="mt-1 max-w-2xl text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                        Allocate the gross amount to specific open bills.
                        Preparation snapshots withholding but moves no cash.
                    </p>
                </div>

                {serverError && (
                    <Alert variant="destructive">
                        <AlertTriangle className="size-4" />
                        <AlertTitle>Payment not prepared</AlertTitle>
                        <AlertDescription>{serverError}</AlertDescription>
                    </Alert>
                )}

                <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_360px]">
                    <form onSubmit={submit} className="space-y-6">
                        <Card className="border-slate-200 dark:border-slate-700">
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Landmark className="size-5 text-indigo-600 dark:text-indigo-400" />
                                    Payment details
                                </CardTitle>
                                <CardDescription>
                                    The supplier and paying account are locked
                                    before allocation capacity is checked.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-5 sm:grid-cols-2">
                                <div className="space-y-2 sm:col-span-2">
                                    <Label htmlFor="supplier_id">
                                        Supplier
                                    </Label>
                                    <Select
                                        value={data.supplier_id || undefined}
                                        onValueChange={changeSupplier}
                                    >
                                        <SelectTrigger id="supplier_id">
                                            <SelectValue placeholder="Select a supplier" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {suppliers.map((supplier) => (
                                                <SelectItem
                                                    key={supplier.id}
                                                    value={supplier.id}
                                                >
                                                    {supplier.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError
                                        message={errorsByField.supplier_id}
                                    />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="account_id">
                                        Paying account
                                    </Label>
                                    <Select
                                        value={data.account_id || undefined}
                                        onValueChange={(value) =>
                                            setData('account_id', value)
                                        }
                                    >
                                        <SelectTrigger id="account_id">
                                            <SelectValue placeholder="Select bank or cash" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {accounts.map((account) => (
                                                <SelectItem
                                                    key={account.id}
                                                    value={account.id}
                                                >
                                                    {account.code} —{' '}
                                                    {account.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError
                                        message={errorsByField.account_id}
                                    />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="payment_method">
                                        Payment method
                                    </Label>
                                    <Select
                                        value={data.payment_method}
                                        onValueChange={(value) =>
                                            setData('payment_method', value)
                                        }
                                    >
                                        <SelectTrigger id="payment_method">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="bank_transfer">
                                                Bank transfer
                                            </SelectItem>
                                            <SelectItem value="cash">
                                                Cash
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                    <InputError
                                        message={errorsByField.payment_method}
                                    />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="payment_reference">
                                        Payment reference
                                    </Label>
                                    <Input
                                        id="payment_reference"
                                        value={data.payment_reference}
                                        onChange={(event) =>
                                            setData(
                                                'payment_reference',
                                                event.target.value,
                                            )
                                        }
                                        placeholder="Optional until confirmation"
                                    />
                                    <InputError
                                        message={
                                            errorsByField.payment_reference
                                        }
                                    />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="payment_date">
                                        Payment date
                                    </Label>
                                    <Input
                                        id="payment_date"
                                        type="date"
                                        value={data.payment_date}
                                        onChange={(event) =>
                                            setData(
                                                'payment_date',
                                                event.target.value,
                                            )
                                        }
                                    />
                                    <InputError
                                        message={errorsByField.payment_date}
                                    />
                                </div>
                                <div className="space-y-2 sm:col-span-2">
                                    <Label htmlFor="description">
                                        Description
                                    </Label>
                                    <Textarea
                                        id="description"
                                        value={data.description}
                                        onChange={(event) =>
                                            setData(
                                                'description',
                                                event.target.value,
                                            )
                                        }
                                        rows={3}
                                        placeholder="Purpose of this supplier settlement"
                                    />
                                    <InputError
                                        message={errorsByField.description}
                                    />
                                </div>
                            </CardContent>
                        </Card>

                        <Card className="border-slate-200 dark:border-slate-700">
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <CircleDollarSign className="size-5 text-indigo-600 dark:text-indigo-400" />
                                    Payable allocations
                                </CardTitle>
                                <CardDescription>
                                    Each bill may appear once. Allocation
                                    amounts must equal the gross payment
                                    exactly.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                {!data.supplier_id ? (
                                    <Alert>
                                        <Info className="size-4" />
                                        <AlertDescription>
                                            Select a supplier to load open
                                            payables.
                                        </AlertDescription>
                                    </Alert>
                                ) : payables.length === 0 ? (
                                    <Alert>
                                        <Info className="size-4" />
                                        <AlertDescription>
                                            This supplier has no open payables
                                            available for payment.
                                        </AlertDescription>
                                    </Alert>
                                ) : (
                                    lines.map((line, lineIndex) => {
                                        const selectedElsewhere = new Set(
                                            lines
                                                .filter(
                                                    (item) =>
                                                        item.key !== line.key,
                                                )
                                                .map(
                                                    (item) =>
                                                        item.supplier_payable_id,
                                                ),
                                        );
                                        const available = payables.filter(
                                            (payable) =>
                                                payable.id ===
                                                    line.supplier_payable_id ||
                                                !selectedElsewhere.has(
                                                    payable.id,
                                                ),
                                        );

                                        return (
                                            <div
                                                key={line.key}
                                                className="grid gap-4 rounded-lg border border-slate-200 p-4 sm:grid-cols-[minmax(0,1fr)_180px_auto] sm:items-end dark:border-slate-700"
                                            >
                                                <div className="space-y-2">
                                                    <Label
                                                        htmlFor={`payable-${lineIndex}`}
                                                    >
                                                        Supplier bill
                                                    </Label>
                                                    <Select
                                                        value={
                                                            line.supplier_payable_id ||
                                                            undefined
                                                        }
                                                        onValueChange={(
                                                            value,
                                                        ) =>
                                                            selectPayable(
                                                                line.key,
                                                                value,
                                                            )
                                                        }
                                                    >
                                                        <SelectTrigger
                                                            id={`payable-${lineIndex}`}
                                                        >
                                                            <SelectValue placeholder="Select an open bill" />
                                                        </SelectTrigger>
                                                        <SelectContent>
                                                            {available.map(
                                                                (payable) => (
                                                                    <SelectItem
                                                                        key={
                                                                            payable.id
                                                                        }
                                                                        value={
                                                                            payable.id
                                                                        }
                                                                    >
                                                                        {
                                                                            payable.document_number
                                                                        }{' '}
                                                                        —{' '}
                                                                        {currency(
                                                                            toKobo(
                                                                                decimalToScaled(
                                                                                    payable.outstanding,
                                                                                ) ??
                                                                                    0n,
                                                                            ),
                                                                        )}{' '}
                                                                        outstanding
                                                                    </SelectItem>
                                                                ),
                                                            )}
                                                        </SelectContent>
                                                    </Select>
                                                    <InputError
                                                        message={
                                                            errorsByField[
                                                                `allocations.${lineIndex}.supplier_payable_id`
                                                            ]
                                                        }
                                                    />
                                                </div>
                                                <div className="space-y-2">
                                                    <Label
                                                        htmlFor={`amount-${lineIndex}`}
                                                    >
                                                        Gross allocation
                                                    </Label>
                                                    <Input
                                                        id={`amount-${lineIndex}`}
                                                        inputMode="decimal"
                                                        value={line.amount}
                                                        onChange={(event) =>
                                                            updateLine(
                                                                line.key,
                                                                {
                                                                    amount: event
                                                                        .target
                                                                        .value,
                                                                },
                                                            )
                                                        }
                                                        placeholder="0.00"
                                                    />
                                                    <InputError
                                                        message={
                                                            errorsByField[
                                                                `allocations.${lineIndex}.amount`
                                                            ]
                                                        }
                                                    />
                                                </div>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    disabled={
                                                        lines.length === 1
                                                    }
                                                    onClick={() =>
                                                        removeLine(line.key)
                                                    }
                                                    aria-label="Remove allocation"
                                                >
                                                    <Trash2 className="size-4 text-red-600 dark:text-red-400" />
                                                </Button>
                                            </div>
                                        );
                                    })
                                )}
                                {payables.length > 0 && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={addLine}
                                    >
                                        <Plus className="size-4" /> Add another
                                        bill
                                    </Button>
                                )}
                                <InputError
                                    message={errorsByField.allocations}
                                />
                            </CardContent>
                        </Card>

                        <div className="flex flex-wrap justify-end gap-3">
                            <Button asChild variant="outline" size="lg">
                                <Link href={index.url()}>Cancel</Link>
                            </Button>
                            <Button
                                type="submit"
                                size="lg"
                                className="h-11 px-5 font-semibold"
                                disabled={
                                    processing ||
                                    !data.supplier_id ||
                                    payables.length === 0 ||
                                    totals.gross <= 0n
                                }
                            >
                                <Save className="size-4" />
                                {processing ? 'Preparing…' : 'Prepare payment'}
                            </Button>
                        </div>
                    </form>

                    <aside className="space-y-6 xl:sticky xl:top-6">
                        <Card className="border-indigo-200 bg-indigo-50 dark:border-indigo-800 dark:bg-indigo-950/40">
                            <CardHeader>
                                <CardTitle>
                                    Gross to net reconciliation
                                </CardTitle>
                                <CardDescription className="text-indigo-800 dark:text-indigo-200">
                                    Exact amounts are calculated per allocation
                                    in integer kobo.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-5">
                                <div>
                                    <p className="text-xs font-semibold tracking-wide text-indigo-700 uppercase dark:text-indigo-300">
                                        Gross AP settlement
                                    </p>
                                    <p className="mt-1 font-mono text-3xl font-bold tracking-tight text-indigo-950 tabular-nums dark:text-white">
                                        {currency(totals.gross)}
                                    </p>
                                </div>
                                <div className="space-y-3 border-t border-indigo-200 pt-4 text-sm dark:border-indigo-800">
                                    <div className="flex items-center justify-between gap-4">
                                        <span className="flex items-center gap-2 text-amber-800 dark:text-amber-300">
                                            <WalletCards className="size-4" />{' '}
                                            Withholding tax
                                        </span>
                                        <span className="font-mono font-semibold tabular-nums">
                                            − {currency(totals.withheld)}
                                        </span>
                                    </div>
                                    <div className="flex items-center justify-between gap-4">
                                        <span className="flex items-center gap-2 text-emerald-800 dark:text-emerald-300">
                                            <Landmark className="size-4" /> Net
                                            cash
                                        </span>
                                        <span className="font-mono font-bold tabular-nums">
                                            {currency(totals.net)}
                                        </span>
                                    </div>
                                </div>
                                <div className="space-y-2 border-t border-indigo-200 pt-4 dark:border-indigo-800">
                                    <Label htmlFor="wht_rate">
                                        Withholding rate
                                    </Label>
                                    <Input
                                        id="wht_rate"
                                        inputMode="decimal"
                                        value={data.wht_rate}
                                        onChange={(event) =>
                                            setData(
                                                'wht_rate',
                                                event.target.value,
                                            )
                                        }
                                        placeholder="0.0500"
                                    />
                                    <p className="text-xs leading-relaxed text-indigo-800 dark:text-indigo-200">
                                        Fractional rate: 0.0500 means 5%.
                                        Defaults from{' '}
                                        {selectedSupplier?.name ??
                                            'the supplier'}
                                        .
                                    </p>
                                    <InputError
                                        message={errorsByField.wht_rate}
                                    />
                                </div>
                            </CardContent>
                        </Card>

                        <Alert className="border-amber-200 bg-amber-50 dark:border-amber-800 dark:bg-amber-950/50">
                            <AlertTriangle className="size-4 text-amber-700 dark:text-amber-400" />
                            <AlertTitle>Approval moves no cash</AlertTitle>
                            <AlertDescription>
                                A different administrator must approve, and a
                                third must confirm. Only confirmation posts the
                                journal and settles bills.
                            </AlertDescription>
                        </Alert>
                    </aside>
                </div>
            </div>
        </>
    );
}

SupplierPaymentCreate.layout = (page: React.ReactNode) => (
    <AdminLayout title="Prepare Supplier Payment">{page}</AdminLayout>
);
