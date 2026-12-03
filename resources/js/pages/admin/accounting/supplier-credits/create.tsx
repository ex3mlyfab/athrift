import { Head, Link, useForm, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    FileText,
    Info,
    PackageCheck,
    Plus,
    Save,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import {
    index,
    store,
} from '@/actions/App/Http/Controllers/Admin/Accounting/SupplierCreditController';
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

type CreditType = 'price_credit' | 'return';

interface SourceLine {
    id: string;
    description: string;
    quantity: number;
    quantity_on_hand?: number;
    unit_amount: number;
    total: number;
}

interface SourceDocument {
    id: string;
    supplier_id: string;
    supplier_name: string;
    reference?: string;
    supplier_invoice_number?: string;
    grn_number?: string;
    status: string;
    total: number;
    items: SourceLine[];
}

interface Props {
    suppliers: { id: string; name: string }[];
    invoices: SourceDocument[];
    grns: SourceDocument[];
    today: string;
}

interface FormLine {
    key: string;
    invoice_item_id: string;
    goods_received_note_item_id: string;
    description: string;
    quantity: number;
    unit_amount: string;
}

function blankLine(): FormLine {
    return {
        key: crypto.randomUUID(),
        invoice_item_id: '',
        goods_received_note_item_id: '',
        description: '',
        quantity: 1,
        unit_amount: '',
    };
}

function decimalToScaled(value: string): bigint | null {
    const match = /^(\d+)(?:\.(\d{1,4}))?$/.exec(value);

    if (!match) {
        return null;
    }

    const fraction = (match[2] ?? '').padEnd(4, '0');

    return BigInt(match[1]) * 10_000n + BigInt(fraction || '0');
}

const currency = (amount: number) =>
    new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: 'NGN',
    }).format(amount);

export default function SupplierCreditCreate({
    suppliers,
    invoices,
    grns,
    today,
}: Props) {
    const page = usePage();
    const serverError = (
        page.props.errors as Record<string, string | undefined>
    ).error;
    const [creditType, setCreditType] = useState<CreditType>('price_credit');
    const { data, setData, post, processing, errors, transform } = useForm({
        idempotency_key: crypto.randomUUID(),
        supplier_id: '',
        supplier_credit_number: '',
        type: 'price_credit' as CreditType,
        source_id: '',
        credit_date: today,
        reason: '',
        items: [blankLine()],
    });
    const errorsByField = errors as Record<string, string | undefined>;
    const documents = creditType === 'price_credit' ? invoices : grns;
    const supplierDocuments = documents.filter(
        (document) => document.supplier_id === data.supplier_id,
    );
    const selectedSource = supplierDocuments.find(
        (document) => document.id === data.source_id,
    );

    const changeType = (type: CreditType) => {
        setCreditType(type);
        setData({
            ...data,
            type,
            source_id: '',
            items: [blankLine()],
        });
    };

    const changeSupplier = (supplierId: string) => {
        setData({
            ...data,
            supplier_id: supplierId,
            source_id: '',
            items: [blankLine()],
        });
    };

    const changeSource = (sourceId: string) => {
        setData({ ...data, source_id: sourceId, items: [blankLine()] });
    };

    const updateLine = (lineIndex: number, changes: Partial<FormLine>) => {
        setData(
            'items',
            data.items.map((line, index) =>
                index === lineIndex ? { ...line, ...changes } : line,
            ),
        );
    };

    const selectLine = (lineIndex: number, sourceLineId: string) => {
        const option = selectedSource?.items.find(
            (item) => item.id === sourceLineId,
        );

        updateLine(lineIndex, {
            invoice_item_id: creditType === 'price_credit' ? sourceLineId : '',
            goods_received_note_item_id:
                creditType === 'return' ? sourceLineId : '',
            description: option?.description ?? '',
            quantity: 1,
            unit_amount:
                creditType === 'price_credit'
                    ? (option?.unit_amount ?? 0).toFixed(4)
                    : '',
        });
    };

    const availableLines = (lineIndex: number) => {
        const selectedElsewhere = new Set(
            data.items.flatMap((line, index) =>
                index === lineIndex
                    ? []
                    : [
                          creditType === 'price_credit'
                              ? line.invoice_item_id
                              : line.goods_received_note_item_id,
                      ],
            ),
        );

        return (selectedSource?.items ?? []).filter(
            (option) =>
                !selectedElsewhere.has(option.id) &&
                (creditType === 'price_credit' ||
                    (option.quantity_on_hand ?? 0) > 0),
        );
    };

    const addLine = () => {
        setData('items', [...data.items, blankLine()]);
    };

    const removeLine = (lineIndex: number) => {
        if (data.items.length === 1) {
            return;
        }

        setData(
            'items',
            data.items.filter((_, index) => index !== lineIndex),
        );
    };

    const totalKobo = data.items.reduce((total, line) => {
        if (creditType === 'price_credit') {
            const unitKobo = decimalToScaled(line.unit_amount);

            return unitKobo === null
                ? total
                : total + unitKobo * BigInt(line.quantity || 0);
        }

        const sourceLine = selectedSource?.items.find(
            (item) => item.id === line.goods_received_note_item_id,
        );

        if (!sourceLine || sourceLine.quantity <= 0) {
            return total;
        }

        const sourceKobo = BigInt(Math.round(sourceLine.total * 100));
        const creditedKobo =
            (sourceKobo * BigInt(line.quantity || 0) +
                BigInt(Math.floor(sourceLine.quantity / 2))) /
            BigInt(sourceLine.quantity);

        return total + creditedKobo;
    }, 0n);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        transform((current) => ({
            ...current,
            items: current.items.map((line) => ({
                quantity: line.quantity,
                description: line.description,
                ...(current.type === 'price_credit'
                    ? {
                          invoice_item_id: line.invoice_item_id,
                          unit_amount: line.unit_amount,
                      }
                    : {
                          goods_received_note_item_id:
                              line.goods_received_note_item_id,
                      }),
            })),
        }));
        post(store.url());
    };

    const sourceLabel = selectedSource
        ? creditType === 'price_credit'
            ? `${selectedSource.reference ?? 'Invoice'} · ${selectedSource.supplier_invoice_number ?? ''}`
            : (selectedSource.grn_number ?? 'Goods receipt')
        : '';

    return (
        <>
            <Head title="New Supplier Credit" />
            <div className="dashboard-body space-y-6">
                <Link
                    href={index.url()}
                    className="inline-flex items-center gap-2 text-sm font-semibold text-indigo-700 hover:underline dark:text-indigo-400"
                >
                    <ArrowLeft className="h-4 w-4" /> Supplier credits
                </Link>
                <div>
                    <p className="text-xs font-bold tracking-widest text-indigo-700 uppercase dark:text-indigo-400">
                        Accounts payable
                    </p>
                    <h1 className="mt-1 text-2xl font-bold tracking-tight sm:text-3xl">
                        New supplier credit
                    </h1>
                    <p className="mt-2 max-w-2xl text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                        Link the adjustment to its original invoice or goods
                        receipt. Approval rechecks quantities, source value and
                        current stock before posting.
                    </p>
                </div>

                <Alert className="border-indigo-200 bg-indigo-50 text-indigo-950 dark:border-indigo-800 dark:bg-indigo-950/40 dark:text-indigo-100">
                    <Info />
                    <AlertTitle>Draft only — no ledger impact</AlertTitle>
                    <AlertDescription>
                        Saving reserves source capacity without moving stock or
                        money. A different administrator must approve and post
                        the credit.
                    </AlertDescription>
                </Alert>

                {serverError && (
                    <Alert variant="destructive">
                        <AlertTriangle />
                        <AlertTitle>Credit not saved</AlertTitle>
                        <AlertDescription>{serverError}</AlertDescription>
                    </Alert>
                )}

                <form onSubmit={submit} className="space-y-6">
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <FileText className="h-5 w-5 text-indigo-600 dark:text-indigo-400" />
                                Credit document
                            </CardTitle>
                            <CardDescription>
                                Supplier bank details are not included in credit
                                documents or accounting snapshots.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
                            <div className="space-y-2">
                                <Label htmlFor="supplier_id">Supplier *</Label>
                                <Select
                                    value={data.supplier_id || undefined}
                                    onValueChange={changeSupplier}
                                >
                                    <SelectTrigger id="supplier_id">
                                        <SelectValue placeholder="Select supplier" />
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
                                <Label htmlFor="credit_type">
                                    Credit basis *
                                </Label>
                                <Select
                                    value={data.type}
                                    onValueChange={(value) =>
                                        changeType(value as CreditType)
                                    }
                                >
                                    <SelectTrigger id="credit_type">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="price_credit">
                                            Price credit — no stock movement
                                        </SelectItem>
                                        <SelectItem value="return">
                                            Physical supplier return
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="supplier_credit_number">
                                    Supplier credit number *
                                </Label>
                                <Input
                                    id="supplier_credit_number"
                                    required
                                    maxLength={255}
                                    value={data.supplier_credit_number}
                                    onChange={(event) =>
                                        setData(
                                            'supplier_credit_number',
                                            event.target.value,
                                        )
                                    }
                                    placeholder="SCN-2026-001"
                                />
                                <InputError
                                    message={
                                        errorsByField.supplier_credit_number
                                    }
                                />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="source_id">
                                    {creditType === 'price_credit'
                                        ? 'Posted invoice'
                                        : 'Confirmed goods receipt'}{' '}
                                    *
                                </Label>
                                <Select
                                    value={data.source_id || undefined}
                                    onValueChange={changeSource}
                                    disabled={!data.supplier_id}
                                >
                                    <SelectTrigger id="source_id">
                                        <SelectValue
                                            placeholder={
                                                data.supplier_id
                                                    ? 'Select source document'
                                                    : 'Select supplier first'
                                            }
                                        />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {supplierDocuments.length === 0 ? (
                                            <SelectItem value="none" disabled>
                                                No eligible source documents
                                            </SelectItem>
                                        ) : (
                                            supplierDocuments.map(
                                                (document) => (
                                                    <SelectItem
                                                        key={document.id}
                                                        value={document.id}
                                                    >
                                                        {document.reference ??
                                                            document.grn_number}{' '}
                                                        ·{' '}
                                                        {currency(
                                                            document.total,
                                                        )}
                                                    </SelectItem>
                                                ),
                                            )
                                        )}
                                    </SelectContent>
                                </Select>
                                <InputError message={errorsByField.source_id} />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="credit_date">
                                    Credit date *
                                </Label>
                                <Input
                                    id="credit_date"
                                    type="date"
                                    required
                                    value={data.credit_date}
                                    onChange={(event) =>
                                        setData(
                                            'credit_date',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={errorsByField.credit_date}
                                />
                            </div>
                            <div className="space-y-2 md:col-span-2">
                                <Label htmlFor="reason">Reason *</Label>
                                <Textarea
                                    id="reason"
                                    required
                                    rows={3}
                                    maxLength={5000}
                                    value={data.reason}
                                    onChange={(event) =>
                                        setData('reason', event.target.value)
                                    }
                                    placeholder="Explain the commercial reason for this credit."
                                />
                                <InputError message={errorsByField.reason} />
                            </div>
                        </CardContent>
                    </Card>

                    {selectedSource && (
                        <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-5 py-4 text-sm dark:border-emerald-800 dark:bg-emerald-950/40">
                            <div className="flex items-center gap-3">
                                {creditType === 'return' ? (
                                    <PackageCheck className="h-5 w-5 text-emerald-700 dark:text-emerald-400" />
                                ) : (
                                    <FileText className="h-5 w-5 text-emerald-700 dark:text-emerald-400" />
                                )}
                                <div>
                                    <p className="font-semibold text-emerald-900 dark:text-emerald-200">
                                        {sourceLabel}
                                    </p>
                                    <p className="mt-0.5 text-emerald-800 dark:text-emerald-300">
                                        {selectedSource.supplier_name} · Source
                                        value {currency(selectedSource.total)}
                                    </p>
                                </div>
                            </div>
                            <span className="font-semibold text-emerald-800 dark:text-emerald-300">
                                {titleStatus(selectedSource.status)}
                            </span>
                        </div>
                    )}

                    <Card>
                        <CardHeader className="flex flex-row flex-wrap items-start justify-between gap-4">
                            <div>
                                <CardTitle>Credited lines</CardTitle>
                                <CardDescription>
                                    {creditType === 'price_credit'
                                        ? 'Enter the agreed unit credit. VAT and purchase variance are derived on approval.'
                                        : 'Return value is derived from the original receipt. Stock is removed from its original batch on approval.'}
                                </CardDescription>
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={addLine}
                                disabled={!selectedSource}
                            >
                                <Plus className="mr-2 h-4 w-4" /> Add line
                            </Button>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {data.items.map((line, lineIndex) => {
                                const selectedLineId =
                                    creditType === 'price_credit'
                                        ? line.invoice_item_id
                                        : line.goods_received_note_item_id;
                                const sourceLine = selectedSource?.items.find(
                                    (item) => item.id === selectedLineId,
                                );

                                return (
                                    <div
                                        key={line.key}
                                        className="grid gap-4 rounded-lg border border-slate-200 p-4 md:grid-cols-2 xl:grid-cols-12 dark:border-slate-700"
                                    >
                                        <div className="space-y-2 xl:col-span-5">
                                            <Label
                                                htmlFor={`source-line-${lineIndex}`}
                                            >
                                                Source line *
                                            </Label>
                                            <Select
                                                value={
                                                    selectedLineId || undefined
                                                }
                                                onValueChange={(value) =>
                                                    selectLine(lineIndex, value)
                                                }
                                                disabled={!selectedSource}
                                            >
                                                <SelectTrigger
                                                    id={`source-line-${lineIndex}`}
                                                >
                                                    <SelectValue placeholder="Select source line" />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    {availableLines(
                                                        lineIndex,
                                                    ).map((option) => (
                                                        <SelectItem
                                                            key={option.id}
                                                            value={option.id}
                                                        >
                                                            {option.description}{' '}
                                                            · {option.quantity}{' '}
                                                            units
                                                            {creditType ===
                                                            'return'
                                                                ? ` · ${option.quantity_on_hand ?? 0} on hand`
                                                                : ''}
                                                        </SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>
                                            <InputError
                                                message={
                                                    errorsByField[
                                                        `items.${lineIndex}.${creditType === 'price_credit' ? 'invoice_item_id' : 'goods_received_note_item_id'}`
                                                    ]
                                                }
                                            />
                                        </div>
                                        <div className="space-y-2 xl:col-span-2">
                                            <Label
                                                htmlFor={`quantity-${lineIndex}`}
                                            >
                                                Quantity *
                                            </Label>
                                            <Input
                                                id={`quantity-${lineIndex}`}
                                                type="number"
                                                required
                                                min={1}
                                                max={
                                                    creditType === 'return'
                                                        ? (sourceLine?.quantity_on_hand ??
                                                          sourceLine?.quantity ??
                                                          1)
                                                        : (sourceLine?.quantity ??
                                                          1)
                                                }
                                                value={line.quantity}
                                                onChange={(event) =>
                                                    updateLine(lineIndex, {
                                                        quantity: Number(
                                                            event.target.value,
                                                        ),
                                                    })
                                                }
                                            />
                                            <InputError
                                                message={
                                                    errorsByField[
                                                        `items.${lineIndex}.quantity`
                                                    ]
                                                }
                                            />
                                        </div>
                                        <div className="space-y-2 xl:col-span-3">
                                            <Label
                                                htmlFor={`unit-amount-${lineIndex}`}
                                            >
                                                Unit credit (NGN)
                                                {creditType === 'price_credit'
                                                    ? ' *'
                                                    : ''}
                                            </Label>
                                            <Input
                                                id={`unit-amount-${lineIndex}`}
                                                inputMode="decimal"
                                                required={
                                                    creditType ===
                                                    'price_credit'
                                                }
                                                readOnly={
                                                    creditType === 'return'
                                                }
                                                step="0.0001"
                                                value={
                                                    creditType === 'return'
                                                        ? (
                                                              sourceLine?.unit_amount ??
                                                              0
                                                          ).toFixed(4)
                                                        : line.unit_amount
                                                }
                                                onChange={(event) =>
                                                    updateLine(lineIndex, {
                                                        unit_amount:
                                                            event.target.value,
                                                    })
                                                }
                                                placeholder="0.0000"
                                            />
                                            <InputError
                                                message={
                                                    errorsByField[
                                                        `items.${lineIndex}.unit_amount`
                                                    ]
                                                }
                                            />
                                        </div>
                                        <div className="flex items-end xl:col-span-2">
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                className="w-full text-red-700 hover:bg-red-50 hover:text-red-800 dark:text-red-400 dark:hover:bg-red-950/40"
                                                onClick={() =>
                                                    removeLine(lineIndex)
                                                }
                                                disabled={
                                                    data.items.length === 1
                                                }
                                            >
                                                <Trash2 className="mr-2 h-4 w-4" />
                                                Remove
                                            </Button>
                                        </div>
                                        <div className="space-y-2 md:col-span-2 xl:col-span-12">
                                            <Label
                                                htmlFor={`description-${lineIndex}`}
                                            >
                                                Line description
                                            </Label>
                                            <Input
                                                id={`description-${lineIndex}`}
                                                maxLength={1000}
                                                value={line.description}
                                                onChange={(event) =>
                                                    updateLine(lineIndex, {
                                                        description:
                                                            event.target.value,
                                                    })
                                                }
                                            />
                                        </div>
                                        {creditType === 'return' &&
                                            sourceLine && (
                                                <p className="text-xs font-medium text-amber-700 md:col-span-2 xl:col-span-12 dark:text-amber-400">
                                                    Batch allocation uses the
                                                    original goods-receipt line.
                                                    The current estimate
                                                    excludes prior returns;
                                                    approval enforces the
                                                    cumulative cap.
                                                </p>
                                            )}
                                    </div>
                                );
                            })}
                        </CardContent>
                    </Card>

                    <div className="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-900">
                        <div>
                            <p className="text-xs font-semibold tracking-wide text-slate-600 uppercase dark:text-slate-300">
                                {creditType === 'return'
                                    ? 'Indicative credit value'
                                    : 'Line value before VAT allocation'}
                            </p>
                            <p className="mt-1 text-2xl font-bold tabular-nums">
                                {currency(Number(totalKobo) / 100)}
                            </p>
                        </div>
                        <Button
                            type="submit"
                            size="lg"
                            disabled={
                                processing ||
                                !data.supplier_id ||
                                !data.source_id ||
                                data.items.some(
                                    (line) =>
                                        !(creditType === 'price_credit'
                                            ? line.invoice_item_id
                                            : line.goods_received_note_item_id),
                                )
                            }
                            className="h-11 px-5 font-semibold"
                        >
                            <Save className="mr-2 h-4 w-4" />
                            {processing ? 'Saving…' : 'Save draft credit'}
                        </Button>
                    </div>
                </form>
            </div>
        </>
    );
}

function titleStatus(value: string) {
    return value
        .replaceAll('_', ' ')
        .replace(/\b\w/g, (letter) => letter.toUpperCase());
}

SupplierCreditCreate.layout = (page: React.ReactNode) => (
    <AdminLayout title="New Supplier Credit">{page}</AdminLayout>
);
