import { Head, Link, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    Calculator,
    ClipboardList,
    Plus,
    Save,
    Send,
    Trash2,
} from 'lucide-react';
import { useMemo, useRef } from 'react';
import type { FormEvent } from 'react';
import {
    index,
    revisionStore,
    show,
    store,
    update,
} from '@/actions/App/Http/Controllers/Admin/Procurement/PurchaseOrderController';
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
import { Textarea } from '@/components/ui/textarea';
import AdminLayout from '@/layouts/AdminLayout';
import {
    decimalToScaled,
    formatAmount,
    formatKobo,
    formatRate,
} from './purchase-order-types';
import type {
    PurchaseOrderFormData,
    PurchaseOrderFormLine,
    PurchaseOrderFormProps,
} from './purchase-order-types';

const SELECT_CLASSNAME =
    'flex h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-sm outline-none transition focus-visible:border-indigo-500 focus-visible:ring-2 focus-visible:ring-indigo-500/30 disabled:cursor-not-allowed disabled:opacity-60';

interface PreviewLine {
    subtotal: bigint;
    tax: bigint;
    total: bigint;
}

function blankLine(taxRate: string): PurchaseOrderFormLine {
    return {
        id: null,
        product_id: '',
        description: '',
        uom: '',
        quantity: 1,
        unit_cost: '0.0000',
        tax_rate: taxRate,
    };
}

function calculatePreview(line: PurchaseOrderFormLine): PreviewLine | null {
    const cost = decimalToScaled(line.unit_cost);
    const rate = decimalToScaled(line.tax_rate);

    if (
        cost === null ||
        rate === null ||
        rate > 1_000_000n ||
        !Number.isSafeInteger(line.quantity) ||
        line.quantity < 1
    ) {
        return null;
    }

    const subtotal = (cost * BigInt(line.quantity) + 50n) / 100n;
    const tax =
        (subtotal / 1_000_000n) * rate +
        ((subtotal % 1_000_000n) * rate + 500_000n) / 1_000_000n;

    return { subtotal, tax, total: subtotal + tax };
}

export function PurchaseOrderForm({
    mode,
    suppliers,
    stores,
    products,
    defaultVatRate,
    order,
    progress,
}: PurchaseOrderFormProps) {
    const initialSupplier = suppliers.find(
        (supplier) => supplier.id === order?.supplier_id,
    );
    const initialSupplierRate =
        initialSupplier?.default_vat_rate ?? defaultVatRate;
    const supplierRateRef = useRef(initialSupplierRate);
    const form = useForm<PurchaseOrderFormData>(() => ({
        supplier_id: order?.supplier_id ?? '',
        store_id: order?.store_id ?? '',
        order_date: order?.order_date ?? new Date().toISOString().slice(0, 10),
        expected_date: order?.expected_date ?? '',
        payment_terms_days: order?.payment_terms_days ?? 30,
        currency: order?.currency ?? 'NGN',
        notes: order?.notes ?? '',
        reason: '',
        lines: order?.items.map((item) => ({
            id: item.id,
            product_id: item.product_id,
            description: item.description,
            uom: item.uom ?? '',
            quantity: item.quantity,
            unit_cost: item.unit_cost,
            tax_rate: item.tax_rate,
        })) ?? [blankLine(defaultVatRate)],
    }));
    const { data, setData, post, put, processing, errors } = form;
    const fieldError = (key: string) =>
        (errors as Record<string, string | undefined>)[key];
    const selectedSupplier = suppliers.find(
        (supplier) => supplier.id === data.supplier_id,
    );
    const supplierRate = selectedSupplier?.default_vat_rate ?? defaultVatRate;
    const isRevision = mode === 'revision';
    const title = isRevision
        ? `Revise ${order?.po_number ?? 'purchase order'}`
        : mode === 'edit'
          ? `Edit ${order?.po_number ?? 'purchase order'}`
          : 'Create purchase order';
    const backUrl = order ? show.url(order.id) : index.url();
    const idPrefix = `po-${mode}-${order?.id ?? 'new'}`;

    const preview = useMemo(() => {
        const lines = data.lines.map(calculatePreview);
        const valid = lines.every((line) => line !== null);
        const subtotal = lines.reduce(
            (sum, line) => sum + (line?.subtotal ?? 0n),
            0n,
        );
        const tax = lines.reduce((sum, line) => sum + (line?.tax ?? 0n), 0n);

        return { lines, valid, subtotal, tax, total: subtotal + tax };
    }, [data.lines]);

    const changeSupplier = (supplierId: string) => {
        const supplier = suppliers.find((item) => item.id === supplierId);
        const nextRate = supplier?.default_vat_rate ?? defaultVatRate;
        const previousRate = supplierRateRef.current;

        setData({
            ...data,
            supplier_id: supplierId,
            payment_terms_days: supplier?.payment_terms_days ?? 30,
            lines: data.lines.map((line) => ({
                ...line,
                tax_rate:
                    line.tax_rate === '' || line.tax_rate === previousRate
                        ? nextRate
                        : line.tax_rate,
            })),
        });
        supplierRateRef.current = nextRate;
    };

    const updateLine = (
        lineIndex: number,
        changes: Partial<PurchaseOrderFormLine>,
    ) => {
        setData(
            'lines',
            data.lines.map((line, index) =>
                index === lineIndex ? { ...line, ...changes } : line,
            ),
        );
    };

    const selectProduct = (lineIndex: number, productId: string) => {
        const product = products.find((item) => item.id === productId);

        updateLine(lineIndex, {
            product_id: productId,
            description: product?.description || product?.name || '',
            uom:
                product?.unit_of_measure?.abbreviation ||
                product?.unit_of_measure?.name ||
                '',
            tax_rate:
                data.lines[lineIndex]?.tax_rate === '' ||
                data.lines[lineIndex]?.tax_rate === supplierRateRef.current
                    ? supplierRate
                    : data.lines[lineIndex]?.tax_rate,
        });
    };

    const addLine = () => {
        setData('lines', [...data.lines, blankLine(supplierRate)]);
    };

    const removeLine = (lineIndex: number) => {
        if (data.lines.length === 1) {
            return;
        }

        setData(
            'lines',
            data.lines.filter((_, index) => index !== lineIndex),
        );
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (mode === 'create') {
            post(store.url());

            return;
        }

        if (!order) {
            return;
        }

        if (mode === 'edit') {
            put(update.url(order.id));

            return;
        }

        post(revisionStore.url(order.id));
    };

    const renderLineFields = (
        line: PurchaseOrderFormLine,
        lineIndex: number,
        layout: 'mobile' | 'desktop',
    ) => {
        const compact = layout === 'desktop';
        const FieldWrapper = compact ? 'td' : 'div';
        const prefix = `${idPrefix}-${layout}-line-${lineIndex}`;
        const linePreview = preview.lines[lineIndex];

        return (
            <>
                <FieldWrapper
                    className={compact ? 'px-3 py-3 align-top' : 'space-y-2'}
                >
                    <Label
                        htmlFor={`${prefix}-product`}
                        className={compact ? 'sr-only' : ''}
                    >
                        Product *
                    </Label>
                    <select
                        id={`${prefix}-product`}
                        value={line.product_id}
                        onChange={(event) =>
                            selectProduct(lineIndex, event.target.value)
                        }
                        className={SELECT_CLASSNAME}
                        aria-invalid={Boolean(
                            fieldError(`lines.${lineIndex}.product_id`),
                        )}
                        required
                    >
                        <option value="">Select product</option>
                        {products.map((product) => (
                            <option key={product.id} value={product.id}>
                                {product.name}
                                {product.sku ? ` (${product.sku})` : ''}
                            </option>
                        ))}
                    </select>
                    <InputError
                        message={fieldError(`lines.${lineIndex}.product_id`)}
                    />
                </FieldWrapper>
                <FieldWrapper
                    className={compact ? 'px-3 py-3 align-top' : 'space-y-2'}
                >
                    <Label
                        htmlFor={`${prefix}-description`}
                        className={compact ? 'sr-only' : ''}
                    >
                        Description
                    </Label>
                    <Input
                        id={`${prefix}-description`}
                        value={line.description}
                        onChange={(event) =>
                            updateLine(lineIndex, {
                                description: event.target.value,
                            })
                        }
                        maxLength={500}
                        placeholder="Snapshot description"
                    />
                    <InputError
                        message={fieldError(`lines.${lineIndex}.description`)}
                    />
                </FieldWrapper>
                <FieldWrapper
                    className={compact ? 'px-3 py-3 align-top' : 'space-y-2'}
                >
                    <Label
                        htmlFor={`${prefix}-uom`}
                        className={compact ? 'sr-only' : ''}
                    >
                        UOM
                    </Label>
                    <Input
                        id={`${prefix}-uom`}
                        value={line.uom}
                        onChange={(event) =>
                            updateLine(lineIndex, { uom: event.target.value })
                        }
                        maxLength={100}
                        placeholder="Unit"
                    />
                    <InputError
                        message={fieldError(`lines.${lineIndex}.uom`)}
                    />
                </FieldWrapper>
                <FieldWrapper
                    className={compact ? 'px-3 py-3 align-top' : 'space-y-2'}
                >
                    <Label
                        htmlFor={`${prefix}-quantity`}
                        className={compact ? 'sr-only' : ''}
                    >
                        Quantity *
                    </Label>
                    <Input
                        id={`${prefix}-quantity`}
                        type="number"
                        min="1"
                        max="1000000"
                        step="1"
                        value={line.quantity}
                        onChange={(event) =>
                            updateLine(lineIndex, {
                                quantity: Number(event.target.value),
                            })
                        }
                        required
                    />
                    <InputError
                        message={fieldError(`lines.${lineIndex}.quantity`)}
                    />
                </FieldWrapper>
                <FieldWrapper
                    className={compact ? 'px-3 py-3 align-top' : 'space-y-2'}
                >
                    <Label
                        htmlFor={`${prefix}-cost`}
                        className={compact ? 'sr-only' : ''}
                    >
                        Unit cost (NGN) *
                    </Label>
                    <Input
                        id={`${prefix}-cost`}
                        inputMode="decimal"
                        pattern="\d{1,14}(?:\.\d{1,4})?"
                        maxLength={19}
                        value={line.unit_cost}
                        onChange={(event) =>
                            updateLine(lineIndex, {
                                unit_cost: event.target.value,
                            })
                        }
                        required
                    />
                    <InputError
                        message={fieldError(`lines.${lineIndex}.unit_cost`)}
                    />
                </FieldWrapper>
                <FieldWrapper
                    className={compact ? 'px-3 py-3 align-top' : 'space-y-2'}
                >
                    <Label
                        htmlFor={`${prefix}-tax`}
                        className={compact ? 'sr-only' : ''}
                    >
                        VAT rate (%)
                    </Label>
                    <Input
                        id={`${prefix}-tax`}
                        inputMode="decimal"
                        min="0"
                        max="100"
                        step="0.0001"
                        value={line.tax_rate}
                        onChange={(event) =>
                            updateLine(lineIndex, {
                                tax_rate: event.target.value,
                            })
                        }
                    />
                    <InputError
                        message={fieldError(`lines.${lineIndex}.tax_rate`)}
                    />
                </FieldWrapper>
                <FieldWrapper
                    className={compact ? 'px-3 py-3 align-top' : 'space-y-2'}
                >
                    <span
                        className={compact ? 'sr-only' : 'text-sm font-medium'}
                    >
                        Line total
                    </span>
                    <div className="flex h-10 items-center justify-end rounded-md bg-slate-50 px-3 text-sm font-bold tabular-nums dark:bg-slate-800">
                        {linePreview ? formatKobo(linePreview.total) : '—'}
                    </div>
                </FieldWrapper>
            </>
        );
    };

    return (
        <>
            <Head title={`${title} — Procurement`} />
            <div className="dashboard-body space-y-6">
                <div>
                    <Link
                        href={backUrl}
                        className="mb-4 inline-flex items-center gap-2 text-sm font-semibold text-indigo-700 hover:underline dark:text-indigo-300"
                    >
                        <ArrowLeft className="size-4" /> Back to purchase order
                    </Link>
                    <h1 className="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl dark:text-slate-100">
                        {title}
                    </h1>
                    <p className="mt-2 max-w-3xl text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                        {isRevision
                            ? 'Propose audited changes without altering the approved document. A different administrator must approve the revision.'
                            : 'Set the commercial commitment and line details. Saving a draft does not create stock, payables, or ledger entries.'}
                    </p>
                </div>

                {fieldError('error') && (
                    <Alert variant="destructive">
                        <AlertTriangle />
                        <AlertTitle>Purchase order not saved</AlertTitle>
                        <AlertDescription>
                            {fieldError('error')}
                        </AlertDescription>
                    </Alert>
                )}

                {isRevision && progress && (
                    <Alert>
                        <ClipboardList />
                        <AlertTitle>Receipt protection is active</AlertTitle>
                        <AlertDescription>
                            {progress.received_quantity.toLocaleString('en-NG')}{' '}
                            of{' '}
                            {progress.ordered_quantity.toLocaleString('en-NG')}{' '}
                            units are confirmed received. Lines linked to any
                            GRN cannot be removed, rebased, or reduced below the
                            linked quantity.
                        </AlertDescription>
                    </Alert>
                )}

                <form
                    onSubmit={submit}
                    className="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_320px]"
                >
                    <div className="space-y-6">
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-lg">
                                    Commercial terms
                                </CardTitle>
                                <CardDescription>
                                    Supplier defaults populate payment terms and
                                    VAT; every value is snapshotted on save.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-5 md:grid-cols-2">
                                <div className="space-y-2 md:col-span-2">
                                    <Label htmlFor={`${idPrefix}-supplier`}>
                                        Supplier *
                                    </Label>
                                    <select
                                        id={`${idPrefix}-supplier`}
                                        value={data.supplier_id}
                                        onChange={(event) =>
                                            changeSupplier(event.target.value)
                                        }
                                        className={SELECT_CLASSNAME}
                                        aria-invalid={Boolean(
                                            fieldError('supplier_id'),
                                        )}
                                        required
                                    >
                                        <option value="">
                                            Select active supplier
                                        </option>
                                        {suppliers.map((supplier) => (
                                            <option
                                                key={supplier.id}
                                                value={supplier.id}
                                            >
                                                {supplier.code} —{' '}
                                                {supplier.name}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError
                                        message={fieldError('supplier_id')}
                                    />
                                    {selectedSupplier && (
                                        <p className="text-xs leading-relaxed text-slate-600 dark:text-slate-300">
                                            Credit limit:{' '}
                                            {formatAmount(
                                                selectedSupplier.credit_limit,
                                            ) === '—'
                                                ? 'Unlimited'
                                                : formatAmount(
                                                      selectedSupplier.credit_limit,
                                                  )}{' '}
                                            · Default VAT:{' '}
                                            {formatRate(
                                                selectedSupplier.default_vat_rate,
                                            )}
                                        </p>
                                    )}
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor={`${idPrefix}-store`}>
                                        Destination store *
                                    </Label>
                                    <select
                                        id={`${idPrefix}-store`}
                                        value={data.store_id}
                                        onChange={(event) =>
                                            setData(
                                                'store_id',
                                                event.target.value,
                                            )
                                        }
                                        className={SELECT_CLASSNAME}
                                        aria-invalid={Boolean(
                                            fieldError('store_id'),
                                        )}
                                        required
                                    >
                                        <option value="">
                                            Select active store
                                        </option>
                                        {stores.map((store) => (
                                            <option
                                                key={store.id}
                                                value={store.id}
                                            >
                                                {store.name}
                                                {store.location
                                                    ? ` — ${store.location}`
                                                    : ''}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError
                                        message={fieldError('store_id')}
                                    />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor={`${idPrefix}-terms`}>
                                        Payment terms (days) *
                                    </Label>
                                    <Input
                                        id={`${idPrefix}-terms`}
                                        type="number"
                                        min="0"
                                        max="3650"
                                        step="1"
                                        value={data.payment_terms_days}
                                        onChange={(event) =>
                                            setData(
                                                'payment_terms_days',
                                                Number(event.target.value),
                                            )
                                        }
                                        required
                                    />
                                    <InputError
                                        message={fieldError(
                                            'payment_terms_days',
                                        )}
                                    />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor={`${idPrefix}-order-date`}>
                                        Order date *
                                    </Label>
                                    <Input
                                        id={`${idPrefix}-order-date`}
                                        type="date"
                                        value={data.order_date}
                                        onChange={(event) =>
                                            setData(
                                                'order_date',
                                                event.target.value,
                                            )
                                        }
                                        required
                                    />
                                    <InputError
                                        message={fieldError('order_date')}
                                    />
                                </div>
                                <div className="space-y-2">
                                    <Label
                                        htmlFor={`${idPrefix}-expected-date`}
                                    >
                                        Expected date
                                    </Label>
                                    <Input
                                        id={`${idPrefix}-expected-date`}
                                        type="date"
                                        min={data.order_date}
                                        value={data.expected_date}
                                        onChange={(event) =>
                                            setData(
                                                'expected_date',
                                                event.target.value,
                                            )
                                        }
                                    />
                                    <InputError
                                        message={fieldError('expected_date')}
                                    />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor={`${idPrefix}-currency`}>
                                        Currency
                                    </Label>
                                    <Input
                                        id={`${idPrefix}-currency`}
                                        value="NGN"
                                        readOnly
                                        className="bg-slate-50 font-semibold dark:bg-slate-800"
                                    />
                                    <InputError
                                        message={fieldError('currency')}
                                    />
                                </div>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader className="flex-row items-center justify-between gap-4">
                                <div className="space-y-1.5">
                                    <CardTitle className="text-lg">
                                        Order lines
                                    </CardTitle>
                                    <CardDescription>
                                        Unit cost is the supplier purchase
                                        price, not the catalog selling price.
                                    </CardDescription>
                                </div>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={addLine}
                                    disabled={data.lines.length >= 100}
                                >
                                    <Plus className="size-4" /> Add line
                                </Button>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                {fieldError('lines') && (
                                    <InputError message={fieldError('lines')} />
                                )}
                                <div className="space-y-4 md:hidden">
                                    {data.lines.map((line, lineIndex) => (
                                        <div
                                            key={line.id ?? `new-${lineIndex}`}
                                            className="rounded-lg border border-slate-200 p-4 dark:border-slate-700"
                                        >
                                            <div className="mb-4 flex items-center justify-between">
                                                <span className="text-xs font-bold tracking-wide text-slate-600 uppercase dark:text-slate-300">
                                                    Line {lineIndex + 1}
                                                </span>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    onClick={() =>
                                                        removeLine(lineIndex)
                                                    }
                                                    disabled={
                                                        data.lines.length === 1
                                                    }
                                                    aria-label={`Remove line ${lineIndex + 1}`}
                                                    className="text-red-700 hover:bg-red-50 hover:text-red-800 dark:text-red-300 dark:hover:bg-red-950"
                                                >
                                                    <Trash2 className="size-4" />
                                                </Button>
                                            </div>
                                            <div className="grid gap-4 sm:grid-cols-2">
                                                {renderLineFields(
                                                    line,
                                                    lineIndex,
                                                    'mobile',
                                                )}
                                            </div>
                                        </div>
                                    ))}
                                </div>
                                <div className="hidden overflow-x-auto rounded-lg border border-slate-200 md:block dark:border-slate-700">
                                    <table className="w-full min-w-[1080px] text-left text-sm">
                                        <thead className="border-b-2 border-slate-200 bg-slate-50 dark:border-slate-700 dark:bg-slate-800/60">
                                            <tr>
                                                {[
                                                    'Product',
                                                    'Description',
                                                    'UOM',
                                                    'Qty',
                                                    'Unit cost',
                                                    'VAT %',
                                                    'Line total',
                                                ].map((heading) => (
                                                    <th
                                                        key={heading}
                                                        className="px-3 py-3 text-xs font-bold tracking-wide text-slate-600 uppercase dark:text-slate-300"
                                                    >
                                                        {heading}
                                                    </th>
                                                ))}
                                                <th className="w-12 px-3 py-3">
                                                    <span className="sr-only">
                                                        Actions
                                                    </span>
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {data.lines.map(
                                                (line, lineIndex) => (
                                                    <tr
                                                        key={
                                                            line.id ??
                                                            `new-${lineIndex}`
                                                        }
                                                        className="border-b border-slate-200 last:border-0 dark:border-slate-700"
                                                    >
                                                        {renderLineFields(
                                                            line,
                                                            lineIndex,
                                                            'desktop',
                                                        )}
                                                        <td className="px-3 py-3 align-top">
                                                            <Button
                                                                type="button"
                                                                variant="ghost"
                                                                size="icon"
                                                                onClick={() =>
                                                                    removeLine(
                                                                        lineIndex,
                                                                    )
                                                                }
                                                                disabled={
                                                                    data.lines
                                                                        .length ===
                                                                    1
                                                                }
                                                                aria-label={`Remove line ${lineIndex + 1}`}
                                                                className="text-red-700 hover:bg-red-50 hover:text-red-800 dark:text-red-300 dark:hover:bg-red-950"
                                                            >
                                                                <Trash2 className="size-4" />
                                                            </Button>
                                                        </td>
                                                    </tr>
                                                ),
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle className="text-lg">Notes</CardTitle>
                                <CardDescription>
                                    Optional delivery or commercial context
                                    stored with the document.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <Textarea
                                    id={`${idPrefix}-notes`}
                                    value={data.notes}
                                    onChange={(event) =>
                                        setData('notes', event.target.value)
                                    }
                                    maxLength={5000}
                                    rows={4}
                                    placeholder="Add delivery instructions, quotation references, or internal context…"
                                />
                                <InputError message={fieldError('notes')} />
                            </CardContent>
                        </Card>
                    </div>

                    <Card className="xl:sticky xl:top-6">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-lg">
                                <Calculator className="size-5 text-indigo-600 dark:text-indigo-400" />{' '}
                                Order summary
                            </CardTitle>
                            <CardDescription>
                                Exact client preview
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-5">
                            <div className="rounded-lg border border-indigo-200 bg-indigo-50 p-4 dark:border-indigo-800 dark:bg-indigo-950/50">
                                <p className="text-xs font-bold tracking-wide text-indigo-700 uppercase dark:text-indigo-300">
                                    Preview total
                                </p>
                                <p className="mt-2 text-2xl font-bold text-indigo-800 tabular-nums dark:text-indigo-200">
                                    {preview.valid
                                        ? formatKobo(preview.total)
                                        : '—'}
                                </p>
                            </div>
                            <dl className="space-y-3 text-sm">
                                <div className="flex justify-between gap-4">
                                    <dt className="text-slate-600 dark:text-slate-300">
                                        Subtotal
                                    </dt>
                                    <dd className="font-semibold tabular-nums">
                                        {preview.valid
                                            ? formatKobo(preview.subtotal)
                                            : '—'}
                                    </dd>
                                </div>
                                <div className="flex justify-between gap-4">
                                    <dt className="text-slate-600 dark:text-slate-300">
                                        VAT
                                    </dt>
                                    <dd className="font-semibold tabular-nums">
                                        {preview.valid
                                            ? formatKobo(preview.tax)
                                            : '—'}
                                    </dd>
                                </div>
                                <div className="flex justify-between gap-4 border-t border-slate-200 pt-3 dark:border-slate-700">
                                    <dt className="font-semibold">Currency</dt>
                                    <dd className="font-bold">NGN</dd>
                                </div>
                            </dl>
                            <Alert>
                                <Calculator />
                                <AlertTitle>
                                    Server totals are authoritative
                                </AlertTitle>
                                <AlertDescription>
                                    The preview is never submitted as a total.
                                    The server recalculates every line in
                                    integer kobo with half-up rounding.
                                </AlertDescription>
                            </Alert>
                            {isRevision && (
                                <div className="space-y-2">
                                    <Label htmlFor={`${idPrefix}-reason`}>
                                        Revision reason *
                                    </Label>
                                    <Textarea
                                        id={`${idPrefix}-reason`}
                                        value={data.reason}
                                        onChange={(event) =>
                                            setData(
                                                'reason',
                                                event.target.value,
                                            )
                                        }
                                        maxLength={2000}
                                        rows={4}
                                        placeholder="Explain why the approved purchase order must change…"
                                        required
                                    />
                                    <InputError
                                        message={fieldError('reason')}
                                    />
                                </div>
                            )}
                            <Button
                                type="submit"
                                size="lg"
                                className="w-full font-semibold"
                                disabled={processing}
                            >
                                {isRevision ? (
                                    <Send className="size-4" />
                                ) : (
                                    <Save className="size-4" />
                                )}
                                {processing
                                    ? 'Saving…'
                                    : isRevision
                                      ? 'Submit revision for approval'
                                      : mode === 'edit'
                                        ? 'Save draft changes'
                                        : 'Create draft purchase order'}
                            </Button>
                            <Link
                                href={backUrl}
                                className="block text-center text-sm font-semibold text-slate-700 hover:underline dark:text-slate-200"
                            >
                                Cancel
                            </Link>
                        </CardContent>
                    </Card>
                </form>
            </div>
        </>
    );
}

export function PurchaseOrderFormPage(props: PurchaseOrderFormProps) {
    return (
        <AdminLayout>
            <PurchaseOrderForm {...props} />
        </AdminLayout>
    );
}
