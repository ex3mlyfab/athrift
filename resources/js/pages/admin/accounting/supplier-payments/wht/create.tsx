import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    CheckCircle2,
    FileCheck2,
    Landmark,
    Save,
    WalletCards,
} from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import {
    create,
    index,
    store,
} from '@/actions/App/Http/Controllers/Admin/Accounting/SupplierWhtController';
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
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import AdminLayout from '@/layouts/AdminLayout';

interface OutstandingItem {
    id: string;
    voucher_number: string;
    supplier_name: string;
    document_number: string;
    withheld: string;
    remitted: string;
    remaining: string;
}

interface Props {
    suppliers: { id: string; name: string }[];
    accounts: { id: string; code: string; name: string }[];
    outstanding: OutstandingItem[];
    selectedSupplierId: string;
}

const currency = (amount: number) =>
    new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: 'NGN',
    }).format(amount);

function decimal(value: string): number {
    const parsed = Number(value);

    return Number.isFinite(parsed) ? parsed : 0;
}

export default function SupplierWhtCreate({
    suppliers,
    accounts,
    outstanding,
    selectedSupplierId,
}: Props) {
    const page = usePage();
    const serverError = (
        page.props.errors as Record<string, string | undefined> | undefined
    )?.error;
    const [selected, setSelected] = useState<Record<string, boolean>>({});
    const { data, setData, post, processing, errors, transform } = useForm({
        idempotency_key: crypto.randomUUID(),
        supplier_id: selectedSupplierId,
        account_id: '',
        reference: '',
        remitted_at: new Date().toISOString().split('T')[0],
        items: outstanding.map((item) => ({
            supplier_payment_allocation_id: item.id,
            amount: item.remaining,
        })),
    });
    const selectedItems = data.items.filter(
        (item) =>
            selected[item.supplier_payment_allocation_id] &&
            decimal(item.amount) > 0,
    );
    const total = selectedItems.reduce(
        (sum, item) => sum + decimal(item.amount),
        0,
    );
    const hasExcess = selectedItems.some((item) => {
        const source = outstanding.find(
            (sourceItem) =>
                sourceItem.id === item.supplier_payment_allocation_id,
        );

        return !source || decimal(item.amount) > decimal(source.remaining);
    });

    const changeSupplier = (supplierId: string) => {
        router.get(create.url(), { supplier_id: supplierId });
    };

    const setAmount = (allocationId: string, amount: string) => {
        setData(
            'items',
            data.items.map((item) =>
                item.supplier_payment_allocation_id === allocationId
                    ? { ...item, amount }
                    : item,
            ),
        );
    };

    const toggleItem = (allocationId: string, checked: boolean) => {
        setSelected((current) => ({ ...current, [allocationId]: checked }));
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        transform((current) => ({
            ...current,
            items: current.items.filter(
                (item) => selected[item.supplier_payment_allocation_id],
            ),
        }));
        post(store.url());
    };

    return (
        <>
            <Head title="New Supplier WHT Remittance — Accounting" />
            <div className="dashboard-body space-y-6">
                <div>
                    <Link
                        href={index.url()}
                        className="inline-flex items-center gap-2 text-sm font-semibold text-indigo-700 hover:underline dark:text-indigo-400"
                    >
                        <ArrowLeft className="size-4" /> Back to supplier WHT
                    </Link>
                    <h1 className="mt-4 text-2xl font-bold tracking-tight sm:text-3xl">
                        Record WHT remittance
                    </h1>
                    <p className="mt-1 max-w-2xl text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                        Select confirmed payment allocations and remit up to
                        their remaining withholding balance.
                    </p>
                </div>

                {serverError && (
                    <Alert variant="destructive">
                        <AlertTriangle className="size-4" />
                        <AlertTitle>Remittance not recorded</AlertTitle>
                        <AlertDescription>{serverError}</AlertDescription>
                    </Alert>
                )}

                <form
                    onSubmit={submit}
                    className="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_360px]"
                >
                    <div className="space-y-6">
                        <Card className="border-slate-200 dark:border-slate-700">
                            <CardHeader>
                                <CardTitle>Remittance details</CardTitle>
                                <CardDescription>
                                    The remittance journal debits WHT payable
                                    and credits the selected bank or cash
                                    account.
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
                                    <InputError message={errors.supplier_id} />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="account_id">
                                        Paid from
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
                                    <InputError message={errors.account_id} />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="remitted_at">
                                        Remittance date
                                    </Label>
                                    <Input
                                        id="remitted_at"
                                        type="date"
                                        value={data.remitted_at}
                                        onChange={(event) =>
                                            setData(
                                                'remitted_at',
                                                event.target.value,
                                            )
                                        }
                                    />
                                    <InputError message={errors.remitted_at} />
                                </div>
                                <div className="space-y-2 sm:col-span-2">
                                    <Label htmlFor="reference">
                                        Remittance reference
                                    </Label>
                                    <Input
                                        id="reference"
                                        value={data.reference}
                                        onChange={(event) =>
                                            setData(
                                                'reference',
                                                event.target.value,
                                            )
                                        }
                                        placeholder="Tax authority receipt or bank reference"
                                    />
                                    <InputError message={errors.reference} />
                                </div>
                            </CardContent>
                        </Card>

                        <Card className="border-slate-200 dark:border-slate-700">
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <WalletCards className="size-5 text-indigo-600 dark:text-indigo-400" />
                                    Withholding allocations
                                </CardTitle>
                                <CardDescription>
                                    Partial remittance is allowed. Each selected
                                    amount must be positive and cannot exceed
                                    the available balance.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                {!data.supplier_id ? (
                                    <Alert>
                                        <FileCheck2 className="size-4" />
                                        <AlertDescription>
                                            Select a supplier to load
                                            withholding allocations.
                                        </AlertDescription>
                                    </Alert>
                                ) : outstanding.length === 0 ? (
                                    <Alert>
                                        <CheckCircle2 className="size-4" />
                                        <AlertDescription>
                                            This supplier has no withholding
                                            available for remittance.
                                        </AlertDescription>
                                    </Alert>
                                ) : (
                                    data.items.map((item) => {
                                        const source = outstanding.find(
                                            (sourceItem) =>
                                                sourceItem.id ===
                                                item.supplier_payment_allocation_id,
                                        );

                                        if (!source) {
                                            return null;
                                        }

                                        return (
                                            <div
                                                key={
                                                    item.supplier_payment_allocation_id
                                                }
                                                className={`grid gap-4 rounded-lg border p-4 sm:grid-cols-[auto_minmax(0,1fr)_180px] sm:items-center ${
                                                    selected[
                                                        item
                                                            .supplier_payment_allocation_id
                                                    ]
                                                        ? 'border-indigo-300 bg-indigo-50 dark:border-indigo-700 dark:bg-indigo-950/40'
                                                        : 'border-slate-200 dark:border-slate-700'
                                                }`}
                                            >
                                                <Checkbox
                                                    checked={
                                                        selected[
                                                            item
                                                                .supplier_payment_allocation_id
                                                        ] ?? false
                                                    }
                                                    onCheckedChange={(
                                                        checked,
                                                    ) =>
                                                        toggleItem(
                                                            item.supplier_payment_allocation_id,
                                                            checked === true,
                                                        )
                                                    }
                                                    aria-label={`Select ${source.document_number}`}
                                                />
                                                <div>
                                                    <p className="font-mono text-sm font-semibold">
                                                        {source.voucher_number}
                                                    </p>
                                                    <p className="mt-1 text-xs text-slate-600 dark:text-slate-300">
                                                        {source.document_number}{' '}
                                                        · {source.supplier_name}
                                                    </p>
                                                    <p className="mt-1 text-xs text-slate-600 dark:text-slate-300">
                                                        {currency(
                                                            decimal(
                                                                source.withheld,
                                                            ),
                                                        )}{' '}
                                                        withheld ·{' '}
                                                        {currency(
                                                            decimal(
                                                                source.remitted,
                                                            ),
                                                        )}{' '}
                                                        remitted
                                                    </p>
                                                </div>
                                                <div className="space-y-2">
                                                    <Label
                                                        htmlFor={`wht-${source.id}`}
                                                    >
                                                        Amount to remit
                                                    </Label>
                                                    <Input
                                                        id={`wht-${source.id}`}
                                                        inputMode="decimal"
                                                        value={item.amount}
                                                        onChange={(event) =>
                                                            setAmount(
                                                                source.id,
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        disabled={
                                                            !selected[source.id]
                                                        }
                                                    />
                                                    <p className="text-xs text-slate-600 dark:text-slate-300">
                                                        Max{' '}
                                                        {currency(
                                                            decimal(
                                                                source.remaining,
                                                            ),
                                                        )}
                                                    </p>
                                                </div>
                                            </div>
                                        );
                                    })
                                )}
                                <InputError message={errors.items} />
                            </CardContent>
                        </Card>
                    </div>

                    <aside className="space-y-6 xl:sticky xl:top-6">
                        <Card className="border-indigo-200 bg-indigo-50 dark:border-indigo-800 dark:bg-indigo-950/40">
                            <CardHeader>
                                <CardTitle>Remittance total</CardTitle>
                                <CardDescription className="text-indigo-800 dark:text-indigo-200">
                                    Exact amounts are posted in integer kobo.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-5">
                                <p className="font-mono text-3xl font-bold tracking-tight text-indigo-950 tabular-nums dark:text-white">
                                    {currency(total)}
                                </p>
                                <div className="space-y-3 border-t border-indigo-200 pt-4 text-sm dark:border-indigo-800">
                                    <div className="flex items-center justify-between gap-3">
                                        <span>Selected allocations</span>
                                        <strong>{selectedItems.length}</strong>
                                    </div>
                                    <div className="flex items-center justify-between gap-3">
                                        <span className="flex items-center gap-2">
                                            <Landmark className="size-4" />{' '}
                                            Debit WHT payable
                                        </span>
                                        <strong className="font-mono">
                                            {currency(total)}
                                        </strong>
                                    </div>
                                    <div className="flex items-center justify-between gap-3">
                                        <span className="flex items-center gap-2">
                                            <WalletCards className="size-4" />{' '}
                                            Credit bank / cash
                                        </span>
                                        <strong className="font-mono">
                                            {currency(total)}
                                        </strong>
                                    </div>
                                </div>
                                {hasExcess && (
                                    <p className="text-sm font-semibold text-red-700 dark:text-red-400">
                                        A selected amount exceeds its available
                                        withholding balance.
                                    </p>
                                )}
                                <Button
                                    type="submit"
                                    size="lg"
                                    className="h-11 w-full px-5 font-semibold"
                                    disabled={
                                        processing ||
                                        !data.supplier_id ||
                                        !data.account_id ||
                                        !data.reference ||
                                        selectedItems.length === 0 ||
                                        hasExcess
                                    }
                                >
                                    <Save className="size-4" />
                                    {processing
                                        ? 'Recording…'
                                        : 'Record remittance'}
                                </Button>
                            </CardContent>
                        </Card>
                        <Alert className="border-amber-200 bg-amber-50 dark:border-amber-800 dark:bg-amber-950/50">
                            <AlertTriangle className="size-4 text-amber-700 dark:text-amber-400" />
                            <AlertTitle>Reversal control</AlertTitle>
                            <AlertDescription>
                                Once any related WHT is remitted, the original
                                supplier payment can no longer be reversed.
                            </AlertDescription>
                        </Alert>
                    </aside>
                </form>
            </div>
        </>
    );
}

SupplierWhtCreate.layout = (page: React.ReactNode) => (
    <AdminLayout title="New Supplier WHT Remittance">{page}</AdminLayout>
);
