import { Head, Link, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    CheckCircle2,
    ClipboardCheck,
    Info,
    LockKeyhole,
    PackagePlus,
    Plus,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import {
    index,
    store,
    update,
} from '@/actions/App/Http/Controllers/Commerce/GoodsReceivedNoteController';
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
import type {
    GoodsReceipt,
    GoodsReceiptFormData,
    GoodsReceiptFormLine,
    GoodsReceiptFormOptions,
} from './goods-receipt-types';

interface Props extends GoodsReceiptFormOptions {
    mode: 'create' | 'edit';
    grn?: GoodsReceipt;
    canReceiveNonPo: boolean;
}

const selectClass =
    'mt-1 flex h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-sm outline-none focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/30 disabled:cursor-not-allowed disabled:bg-muted disabled:text-muted-foreground';

function blankLine(): GoodsReceiptFormLine {
    return {
        purchase_order_item_id: null,
        product_id: '',
        accepted_quantity: 1,
        rejected_quantity: 0,
        rejection_reason: '',
        unit_cost: '',
        tax_rate: '',
        tax_recoverable: true,
        expiry_date: '',
    };
}

function initialData(
    mode: Props['mode'],
    grn?: GoodsReceipt,
): GoodsReceiptFormData {
    if (mode === 'edit' && grn) {
        return {
            purchase_order_id: grn.purchase_order_id,
            supplier_id: grn.supplier_id,
            store_id: grn.store_id,
            received_date: grn.received_date.slice(0, 10),
            payment_terms_days: grn.payment_terms_days,
            notes: grn.notes ?? '',
            freight_amount: grn.freight_amount,
            additional_nonrecoverable_tax_amount:
                grn.additional_nonrecoverable_tax_amount,
            items: grn.items.map((item) => ({
                purchase_order_item_id: item.purchase_order_item_id,
                product_id: item.product_id,
                accepted_quantity: item.accepted_quantity,
                rejected_quantity: item.rejected_quantity,
                rejection_reason: item.rejection_reason ?? '',
                unit_cost: item.unit_cost,
                tax_rate: item.tax_rate,
                tax_recoverable: item.tax_recoverable,
                expiry_date: item.expiry_date?.slice(0, 10) ?? '',
            })),
        };
    }

    return {
        purchase_order_id: null,
        supplier_id: '',
        store_id: '',
        received_date: new Date().toISOString().slice(0, 10),
        payment_terms_days: 0,
        notes: '',
        freight_amount: '0.0000',
        additional_nonrecoverable_tax_amount: '0.0000',
        items: [blankLine()],
    };
}

function FieldError({ message }: { message?: string }) {
    if (!message) {
        return null;
    }

    return (
        <p className="mt-1 text-xs font-medium text-red-700 dark:text-red-300">
            {message}
        </p>
    );
}

export function GoodsReceiptForm({
    mode,
    grn,
    purchaseOrders,
    suppliers,
    stores,
    products,
    canReceiveNonPo,
}: Props) {
    const { data, setData, post, patch, processing, errors } =
        useForm<GoodsReceiptFormData>(() => initialData(mode, grn));
    const [selectedOrderId, setSelectedOrderId] = useState(
        data.purchase_order_id ?? '',
    );
    const selectedOrder = purchaseOrders.find(
        (order) => order.id === selectedOrderId,
    );
    const supplier = suppliers.find((item) => item.id === data.supplier_id);
    const fieldError = (key: string): string | undefined =>
        Reflect.get(errors, key) as string | undefined;

    const updateItem = <K extends keyof GoodsReceiptFormLine>(
        lineIndex: number,
        field: K,
        value: GoodsReceiptFormLine[K],
    ) => {
        const items = data.items.map((item, itemIndex) =>
            itemIndex === lineIndex ? { ...item, [field]: value } : item,
        );
        setData('items', items);
    };

    const choosePurchaseOrder = (orderId: string) => {
        setSelectedOrderId(orderId);

        if (!orderId) {
            setData((current) => ({
                ...current,
                purchase_order_id: null,
                supplier_id: '',
                store_id: '',
                payment_terms_days: 0,
                items: [blankLine()],
            }));

            return;
        }

        const order = purchaseOrders.find((item) => item.id === orderId);

        if (!order) {
            return;
        }

        const lines = order.items
            .filter((item) => item.remaining_quantity > 0)
            .map((item) => ({
                purchase_order_item_id: item.id,
                product_id: item.product_id,
                accepted_quantity: item.remaining_quantity,
                rejected_quantity: 0,
                rejection_reason: '',
                unit_cost: item.unit_cost,
                tax_rate: item.tax_rate,
                tax_recoverable: true,
                expiry_date: '',
            }));

        setData((current) => ({
            ...current,
            purchase_order_id: order.id,
            supplier_id: order.supplier_id,
            store_id: order.store_id,
            payment_terms_days: order.payment_terms_days,
            items: lines.length > 0 ? lines : [blankLine()],
        }));
    };

    const chooseSupplier = (supplierId: string) => {
        const nextSupplier = suppliers.find((item) => item.id === supplierId);
        setData((current) => ({
            ...current,
            supplier_id: supplierId,
            payment_terms_days: nextSupplier?.payment_terms_days ?? 0,
            items: current.items.map((item) => ({
                ...item,
                tax_rate: item.tax_rate || nextSupplier?.default_vat_rate || '',
            })),
        }));
    };

    const addLine = () => {
        setData('items', [...data.items, blankLine()]);
    };

    const removeLine = (lineIndex: number) => {
        setData(
            'items',
            data.items.filter((_, itemIndex) => itemIndex !== lineIndex),
        );
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (mode === 'edit' && grn) {
            patch(update.url(grn.id));

            return;
        }

        post(store.url());
    };

    return (
        <AdminLayout>
            <Head
                title={
                    mode === 'edit'
                        ? `Edit ${grn?.grn_number ?? 'GRN'}`
                        : 'Record goods receipt'
                }
            />
            <div className="dashboard-body space-y-6">
                <div>
                    <Link
                        href={index.url()}
                        className="mb-4 inline-flex items-center gap-2 text-sm font-semibold text-indigo-700 hover:underline dark:text-indigo-300"
                    >
                        <ArrowLeft className="size-4" /> Goods received notes
                    </Link>
                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <p className="text-xs font-bold tracking-wide text-indigo-700 uppercase dark:text-indigo-300">
                                {mode === 'edit'
                                    ? grn?.grn_number
                                    : 'Procurement · Receiving'}
                            </p>
                            <h1 className="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl dark:text-slate-100">
                                {mode === 'edit'
                                    ? 'Edit goods receipt'
                                    : 'Record goods receipt'}
                            </h1>
                            <p className="mt-2 max-w-2xl text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                                Capture what physically arrived, separate
                                accepted and rejected units, then hand the draft
                                to another administrator for confirmation.
                            </p>
                        </div>
                    </div>
                </div>

                {(fieldError('error') || fieldError('items')) && (
                    <Alert variant="destructive">
                        <AlertTriangle />
                        <AlertTitle>Receipt not saved</AlertTitle>
                        <AlertDescription>
                            {fieldError('error') ?? fieldError('items')}
                        </AlertDescription>
                    </Alert>
                )}

                {!canReceiveNonPo && purchaseOrders.length === 0 && (
                    <Alert className="border-amber-300 bg-amber-50 text-amber-950 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100">
                        <LockKeyhole />
                        <AlertTitle>No receiving source available</AlertTitle>
                        <AlertDescription>
                            There are no receivable purchase orders, and your
                            role does not permit receiving without one.
                        </AlertDescription>
                    </Alert>
                )}

                <form onSubmit={submit} className="space-y-6">
                    <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_320px]">
                        <div className="space-y-6">
                            <Card>
                                <CardHeader>
                                    <CardTitle className="flex items-center gap-2">
                                        <ClipboardCheck className="size-5 text-indigo-600 dark:text-indigo-400" />
                                        Receipt source
                                    </CardTitle>
                                    <CardDescription>
                                        Approved PO terms are authoritative and
                                        cannot be overridden here.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="grid gap-5 sm:grid-cols-2">
                                    <div className="sm:col-span-2">
                                        <Label htmlFor="purchase_order_id">
                                            Purchase order
                                        </Label>
                                        <select
                                            id="purchase_order_id"
                                            value={selectedOrderId}
                                            onChange={(event) =>
                                                choosePurchaseOrder(
                                                    event.target.value,
                                                )
                                            }
                                            className={selectClass}
                                        >
                                            <option value="">
                                                {canReceiveNonPo
                                                    ? 'Receive without a purchase order'
                                                    : 'Select an approved purchase order'}
                                            </option>
                                            {purchaseOrders.map((order) => (
                                                <option
                                                    key={order.id}
                                                    value={order.id}
                                                >
                                                    {order.po_number} ·{' '}
                                                    {order.supplier_name}
                                                </option>
                                            ))}
                                        </select>
                                        <FieldError
                                            message={fieldError(
                                                'purchase_order_id',
                                            )}
                                        />
                                    </div>
                                    <div>
                                        <Label htmlFor="supplier_id">
                                            Supplier
                                        </Label>
                                        <select
                                            id="supplier_id"
                                            value={data.supplier_id}
                                            onChange={(event) =>
                                                chooseSupplier(
                                                    event.target.value,
                                                )
                                            }
                                            disabled={Boolean(selectedOrder)}
                                            className={selectClass}
                                            required
                                        >
                                            <option value="">
                                                Select supplier
                                            </option>
                                            {suppliers.map((item) => (
                                                <option
                                                    key={item.id}
                                                    value={item.id}
                                                >
                                                    {item.name}
                                                </option>
                                            ))}
                                        </select>
                                        <FieldError
                                            message={fieldError('supplier_id')}
                                        />
                                    </div>
                                    <div>
                                        <Label htmlFor="store_id">
                                            Destination store
                                        </Label>
                                        <select
                                            id="store_id"
                                            value={data.store_id}
                                            onChange={(event) =>
                                                setData(
                                                    'store_id',
                                                    event.target.value,
                                                )
                                            }
                                            disabled={Boolean(selectedOrder)}
                                            className={selectClass}
                                            required
                                        >
                                            <option value="">
                                                Select store
                                            </option>
                                            {stores.map((item) => (
                                                <option
                                                    key={item.id}
                                                    value={item.id}
                                                >
                                                    {item.name}
                                                </option>
                                            ))}
                                        </select>
                                        <FieldError
                                            message={fieldError('store_id')}
                                        />
                                    </div>
                                    <div>
                                        <Label htmlFor="received_date">
                                            Date received
                                        </Label>
                                        <Input
                                            id="received_date"
                                            type="date"
                                            value={data.received_date}
                                            onChange={(event) =>
                                                setData(
                                                    'received_date',
                                                    event.target.value,
                                                )
                                            }
                                            className="mt-1"
                                            required
                                        />
                                        <FieldError
                                            message={fieldError(
                                                'received_date',
                                            )}
                                        />
                                    </div>
                                    <div>
                                        <Label htmlFor="payment_terms_days">
                                            Payment terms (days)
                                        </Label>
                                        <Input
                                            id="payment_terms_days"
                                            type="number"
                                            min={0}
                                            max={3650}
                                            value={data.payment_terms_days}
                                            onChange={(event) =>
                                                setData(
                                                    'payment_terms_days',
                                                    Number(event.target.value),
                                                )
                                            }
                                            disabled={Boolean(selectedOrder)}
                                            className="mt-1"
                                        />
                                        <FieldError
                                            message={fieldError(
                                                'payment_terms_days',
                                            )}
                                        />
                                    </div>
                                    <div className="sm:col-span-2">
                                        <Label htmlFor="notes">
                                            Delivery notes
                                        </Label>
                                        <Textarea
                                            id="notes"
                                            value={data.notes}
                                            onChange={(event) =>
                                                setData(
                                                    'notes',
                                                    event.target.value,
                                                )
                                            }
                                            className="mt-1"
                                            placeholder="Delivery reference, carrier, condition, or inspection notes"
                                            maxLength={5000}
                                        />
                                        <FieldError
                                            message={fieldError('notes')}
                                        />
                                    </div>
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader>
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div>
                                            <CardTitle className="flex items-center gap-2">
                                                <PackagePlus className="size-5 text-indigo-600 dark:text-indigo-400" />
                                                Items received
                                            </CardTitle>
                                            <CardDescription>
                                                Rejected units require a reason
                                                and never enter inventory or the
                                                supplier payable.
                                            </CardDescription>
                                        </div>
                                        {!selectedOrder && (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={addLine}
                                            >
                                                <Plus className="size-4" /> Add
                                                line
                                            </Button>
                                        )}
                                    </div>
                                </CardHeader>
                                <CardContent className="space-y-4">
                                    {selectedOrder &&
                                        selectedOrder.items.length === 0 && (
                                            <Alert className="border-amber-300 bg-amber-50 text-amber-950 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100">
                                                <AlertTriangle />
                                                <AlertDescription>
                                                    This purchase order has no
                                                    remaining receivable
                                                    quantity.
                                                </AlertDescription>
                                            </Alert>
                                        )}
                                    {data.items.map((item, lineIndex) => {
                                        const orderItem =
                                            selectedOrder?.items.find(
                                                (line) =>
                                                    line.id ===
                                                    item.purchase_order_item_id,
                                            );
                                        const productName = orderItem
                                            ? orderItem.product_name
                                            : products.find(
                                                  (product) =>
                                                      product.id ===
                                                      item.product_id,
                                              )?.name;

                                        return (
                                            <div
                                                key={
                                                    item.purchase_order_item_id ??
                                                    lineIndex
                                                }
                                                className="rounded-lg border border-slate-200 bg-slate-50/60 p-4 dark:border-slate-700 dark:bg-slate-900/40"
                                            >
                                                <div className="mb-4 flex items-start justify-between gap-3">
                                                    <div>
                                                        <p className="text-xs font-bold tracking-wide text-slate-600 uppercase dark:text-slate-300">
                                                            Line {lineIndex + 1}
                                                        </p>
                                                        <p className="mt-1 text-sm font-semibold text-slate-900 dark:text-slate-100">
                                                            {productName ??
                                                                'Choose a product'}
                                                        </p>
                                                        {orderItem && (
                                                            <p className="mt-1 text-xs text-slate-600 dark:text-slate-300">
                                                                {
                                                                    orderItem.remaining_quantity
                                                                }{' '}
                                                                remaining of{' '}
                                                                {
                                                                    orderItem.quantity
                                                                }{' '}
                                                                ordered
                                                            </p>
                                                        )}
                                                    </div>
                                                    {!selectedOrder && (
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
                                                                data.items
                                                                    .length ===
                                                                1
                                                            }
                                                            aria-label={`Remove line ${lineIndex + 1}`}
                                                        >
                                                            <Trash2 className="size-4 text-red-600 dark:text-red-300" />
                                                        </Button>
                                                    )}
                                                </div>
                                                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                                    <div className="sm:col-span-2">
                                                        <Label
                                                            htmlFor={`product-${lineIndex}`}
                                                        >
                                                            Product
                                                        </Label>
                                                        {selectedOrder ? (
                                                            <Input
                                                                id={`product-${lineIndex}`}
                                                                value={
                                                                    productName ??
                                                                    ''
                                                                }
                                                                readOnly
                                                                className="mt-1 bg-muted"
                                                            />
                                                        ) : (
                                                            <select
                                                                id={`product-${lineIndex}`}
                                                                value={
                                                                    item.product_id
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    updateItem(
                                                                        lineIndex,
                                                                        'product_id',
                                                                        event
                                                                            .target
                                                                            .value,
                                                                    )
                                                                }
                                                                className={
                                                                    selectClass
                                                                }
                                                                required
                                                            >
                                                                <option value="">
                                                                    Select
                                                                    product
                                                                </option>
                                                                {products.map(
                                                                    (
                                                                        product,
                                                                    ) => (
                                                                        <option
                                                                            key={
                                                                                product.id
                                                                            }
                                                                            value={
                                                                                product.id
                                                                            }
                                                                        >
                                                                            {
                                                                                product.name
                                                                            }
                                                                        </option>
                                                                    ),
                                                                )}
                                                            </select>
                                                        )}
                                                        <FieldError
                                                            message={fieldError(
                                                                `items.${lineIndex}.product_id`,
                                                            )}
                                                        />
                                                    </div>
                                                    <div>
                                                        <Label
                                                            htmlFor={`accepted-${lineIndex}`}
                                                        >
                                                            Accepted
                                                        </Label>
                                                        <Input
                                                            id={`accepted-${lineIndex}`}
                                                            type="number"
                                                            min={0}
                                                            max={
                                                                orderItem?.remaining_quantity ??
                                                                1_000_000
                                                            }
                                                            value={
                                                                item.accepted_quantity
                                                            }
                                                            onChange={(event) =>
                                                                updateItem(
                                                                    lineIndex,
                                                                    'accepted_quantity',
                                                                    Number(
                                                                        event
                                                                            .target
                                                                            .value,
                                                                    ),
                                                                )
                                                            }
                                                            className="mt-1"
                                                            required
                                                        />
                                                        <FieldError
                                                            message={fieldError(
                                                                `items.${lineIndex}.accepted_quantity`,
                                                            )}
                                                        />
                                                    </div>
                                                    <div>
                                                        <Label
                                                            htmlFor={`rejected-${lineIndex}`}
                                                        >
                                                            Rejected
                                                        </Label>
                                                        <Input
                                                            id={`rejected-${lineIndex}`}
                                                            type="number"
                                                            min={0}
                                                            value={
                                                                item.rejected_quantity
                                                            }
                                                            onChange={(event) =>
                                                                updateItem(
                                                                    lineIndex,
                                                                    'rejected_quantity',
                                                                    Number(
                                                                        event
                                                                            .target
                                                                            .value,
                                                                    ),
                                                                )
                                                            }
                                                            className="mt-1"
                                                        />
                                                        <FieldError
                                                            message={fieldError(
                                                                `items.${lineIndex}.rejected_quantity`,
                                                            )}
                                                        />
                                                    </div>
                                                    <div>
                                                        <Label
                                                            htmlFor={`cost-${lineIndex}`}
                                                        >
                                                            Unit cost (₦)
                                                        </Label>
                                                        <Input
                                                            id={`cost-${lineIndex}`}
                                                            inputMode="decimal"
                                                            value={
                                                                item.unit_cost
                                                            }
                                                            onChange={(event) =>
                                                                updateItem(
                                                                    lineIndex,
                                                                    'unit_cost',
                                                                    event.target
                                                                        .value,
                                                                )
                                                            }
                                                            readOnly={Boolean(
                                                                selectedOrder,
                                                            )}
                                                            className="mt-1"
                                                            placeholder="0.0000"
                                                            required
                                                        />
                                                        <FieldError
                                                            message={fieldError(
                                                                `items.${lineIndex}.unit_cost`,
                                                            )}
                                                        />
                                                    </div>
                                                    <div>
                                                        <Label
                                                            htmlFor={`vat-${lineIndex}`}
                                                        >
                                                            VAT rate (%)
                                                        </Label>
                                                        <Input
                                                            id={`vat-${lineIndex}`}
                                                            inputMode="decimal"
                                                            value={
                                                                item.tax_rate
                                                            }
                                                            onChange={(event) =>
                                                                updateItem(
                                                                    lineIndex,
                                                                    'tax_rate',
                                                                    event.target
                                                                        .value,
                                                                )
                                                            }
                                                            readOnly={Boolean(
                                                                selectedOrder,
                                                            )}
                                                            className="mt-1"
                                                            placeholder={
                                                                supplier?.default_vat_rate ??
                                                                '0.0000'
                                                            }
                                                        />
                                                        <FieldError
                                                            message={fieldError(
                                                                `items.${lineIndex}.tax_rate`,
                                                            )}
                                                        />
                                                    </div>
                                                    <div>
                                                        <Label
                                                            htmlFor={`expiry-${lineIndex}`}
                                                        >
                                                            Expiry date
                                                        </Label>
                                                        <Input
                                                            id={`expiry-${lineIndex}`}
                                                            type="date"
                                                            value={
                                                                item.expiry_date
                                                            }
                                                            onChange={(event) =>
                                                                updateItem(
                                                                    lineIndex,
                                                                    'expiry_date',
                                                                    event.target
                                                                        .value,
                                                                )
                                                            }
                                                            className="mt-1"
                                                        />
                                                        <FieldError
                                                            message={fieldError(
                                                                `items.${lineIndex}.expiry_date`,
                                                            )}
                                                        />
                                                    </div>
                                                    <label className="flex items-center gap-2 self-end rounded-md border border-input bg-background px-3 py-2 text-sm font-medium">
                                                        <input
                                                            type="checkbox"
                                                            checked={
                                                                item.tax_recoverable
                                                            }
                                                            disabled={Boolean(
                                                                selectedOrder,
                                                            )}
                                                            onChange={(event) =>
                                                                updateItem(
                                                                    lineIndex,
                                                                    'tax_recoverable',
                                                                    event.target
                                                                        .checked,
                                                                )
                                                            }
                                                            className="size-4 accent-indigo-600"
                                                        />
                                                        Recoverable VAT
                                                    </label>
                                                    {item.rejected_quantity >
                                                        0 && (
                                                        <div className="sm:col-span-2 lg:col-span-4">
                                                            <Label
                                                                htmlFor={`rejection-${lineIndex}`}
                                                            >
                                                                Rejection reason
                                                            </Label>
                                                            <Textarea
                                                                id={`rejection-${lineIndex}`}
                                                                value={
                                                                    item.rejection_reason
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    updateItem(
                                                                        lineIndex,
                                                                        'rejection_reason',
                                                                        event
                                                                            .target
                                                                            .value,
                                                                    )
                                                                }
                                                                className="mt-1"
                                                                placeholder="Explain why these units failed inspection"
                                                                required
                                                            />
                                                            <FieldError
                                                                message={fieldError(
                                                                    `items.${lineIndex}.rejection_reason`,
                                                                )}
                                                            />
                                                        </div>
                                                    )}
                                                </div>
                                            </div>
                                        );
                                    })}
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader>
                                    <CardTitle>Landed-cost additions</CardTitle>
                                    <CardDescription>
                                        Allocated proportionally across accepted
                                        goods using exact kobo rounding.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="grid gap-5 sm:grid-cols-2">
                                    <div>
                                        <Label htmlFor="freight_amount">
                                            Freight (₦)
                                        </Label>
                                        <Input
                                            id="freight_amount"
                                            inputMode="decimal"
                                            value={data.freight_amount}
                                            onChange={(event) =>
                                                setData(
                                                    'freight_amount',
                                                    event.target.value,
                                                )
                                            }
                                            className="mt-1"
                                        />
                                        <FieldError
                                            message={fieldError(
                                                'freight_amount',
                                            )}
                                        />
                                    </div>
                                    <div>
                                        <Label htmlFor="additional_tax">
                                            Additional nonrecoverable tax (₦)
                                        </Label>
                                        <Input
                                            id="additional_tax"
                                            inputMode="decimal"
                                            value={
                                                data.additional_nonrecoverable_tax_amount
                                            }
                                            onChange={(event) =>
                                                setData(
                                                    'additional_nonrecoverable_tax_amount',
                                                    event.target.value,
                                                )
                                            }
                                            className="mt-1"
                                        />
                                        <FieldError
                                            message={fieldError(
                                                'additional_nonrecoverable_tax_amount',
                                            )}
                                        />
                                    </div>
                                </CardContent>
                            </Card>
                        </div>

                        <aside className="space-y-4 xl:sticky xl:top-6">
                            <Card className="border-indigo-200 bg-indigo-50/60 dark:border-indigo-800 dark:bg-indigo-950/30">
                                <CardHeader>
                                    <CardTitle className="text-base">
                                        Before you save
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="space-y-4 text-sm leading-relaxed text-slate-700 dark:text-slate-200">
                                    <div className="flex gap-3">
                                        <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-emerald-600 dark:text-emerald-400" />
                                        <p>
                                            Saving creates a draft only. No
                                            stock, payable, or journal entry is
                                            posted.
                                        </p>
                                    </div>
                                    <div className="flex gap-3">
                                        <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-emerald-600 dark:text-emerald-400" />
                                        <p>
                                            A different administrator must
                                            confirm the receipt, including when
                                            both are super admins.
                                        </p>
                                    </div>
                                    <div className="flex gap-3">
                                        <Info className="mt-0.5 size-4 shrink-0 text-indigo-600 dark:text-indigo-400" />
                                        <p>
                                            The server calculates VAT, landed
                                            cost, totals, batch valuation, and
                                            payment due date.
                                        </p>
                                    </div>
                                </CardContent>
                            </Card>
                            {selectedOrder && (
                                <Card>
                                    <CardHeader>
                                        <CardTitle className="text-base">
                                            {selectedOrder.po_number}
                                        </CardTitle>
                                        <CardDescription>
                                            {selectedOrder.supplier_name} ·{' '}
                                            {selectedOrder.store_name}
                                        </CardDescription>
                                    </CardHeader>
                                    <CardContent className="text-sm text-slate-600 dark:text-slate-300">
                                        PO unit costs, VAT rates, supplier,
                                        store, and payment terms are locked to
                                        the approved order.
                                    </CardContent>
                                </Card>
                            )}
                            <Button
                                type="submit"
                                size="lg"
                                className="w-full font-semibold"
                                disabled={processing}
                            >
                                {processing
                                    ? 'Saving draft…'
                                    : mode === 'edit'
                                      ? 'Save receipt changes'
                                      : 'Save receipt draft'}
                            </Button>
                        </aside>
                    </div>
                </form>
            </div>
        </AdminLayout>
    );
}
