import { Head, Link, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    Calculator,
    FileText,
    Info,
    Loader2,
    PackageCheck,
    Plus,
    Save,
    Trash2,
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import {
    grnLines,
    index,
    show,
    store,
    update,
} from '@/actions/App/Http/Controllers/Admin/Accounting/BillController';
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

type BillType = 'direct' | 'stock';

interface SupplierOption {
    id: string;
    name: string;
    payment_terms_days: number;
    default_vat_rate: string;
}

interface ProductOption {
    id: string;
    name: string;
    sku: string | null;
    uom: string | null;
}

interface GrnLineOption {
    id: string;
    grn_id: string;
    grn_number: string;
    received_date: string | null;
    purchase_order_id: string | null;
    product_id: string;
    product_name: string;
    sku: string | null;
    uom: string | null;
    unit_cost: string;
    tax_rate: string;
    tax_recoverable: boolean;
    accepted_quantity: number;
    allocated_quantity: number;
    remaining_quantity: number;
}

interface BillAllocation {
    goods_received_note_item_id: string;
    allocated_quantity: number;
}

interface BillItem {
    id: string;
    product_id: string | null;
    description: string;
    sku: string | null;
    uom: string | null;
    quantity: number;
    unit_cost: string;
    tax_rate: string;
    tax_recoverable: boolean;
    line_subtotal: string;
    nonrecoverable_tax_amount: string;
    freight_amount: string;
    allocations: BillAllocation[];
}

interface BillForForm {
    id: string;
    reference: string;
    supplier_id: string;
    supplier_invoice_number: string;
    bill_type: BillType;
    issue_date: string;
    payment_terms_days: number;
    purpose: string;
    notes: string | null;
    items: BillItem[];
}

interface FormAllocation {
    goods_received_note_item_id: string;
    allocated_quantity: number;
}

interface FormLine {
    key: string;
    product_id: string;
    description: string;
    sku: string;
    uom: string;
    quantity: number;
    unit_cost: string;
    tax_rate: string;
    tax_recoverable: boolean;
    additional_nonrecoverable_tax: string;
    freight: string;
    allocations: FormAllocation[];
}

interface FormData {
    idempotency_key: string;
    supplier_id: string;
    supplier_invoice_number: string;
    reference: string;
    bill_type: BillType;
    issue_date: string;
    payment_terms_days: number;
    purpose: string;
    notes: string;
    items: FormLine[];
}

interface Props {
    suppliers: SupplierOption[];
    products: ProductOption[];
    purposes: Record<string, string>;
    allowDirectBills: boolean;
    defaultVatRate: string;
    bill?: BillForForm;
}

interface LinePreview {
    subtotal: bigint;
    tax: bigint;
    nonrecoverableTax: bigint;
    freight: bigint;
    total: bigint;
}

function blankLine(taxRate: string): FormLine {
    return {
        key: crypto.randomUUID(),
        product_id: '',
        description: '',
        sku: '',
        uom: '',
        quantity: 1,
        unit_cost: '0.0000',
        tax_rate: taxRate,
        tax_recoverable: true,
        additional_nonrecoverable_tax: '0.0000',
        freight: '0.0000',
        allocations: [],
    };
}

function decimalToScaled(value: string): bigint | null {
    const match = /^(\d{1,14})(?:\.(\d{1,4}))?$/.exec(value.trim());

    if (!match) {
        return null;
    }

    return BigInt(match[1]) * 10_000n + BigInt((match[2] ?? '').padEnd(4, '0'));
}

function calculatePreview(line: FormLine): LinePreview | null {
    const cost = decimalToScaled(line.unit_cost);
    const rate = decimalToScaled(line.tax_rate);
    const additionalTax = decimalToScaled(line.additional_nonrecoverable_tax);
    const freight = decimalToScaled(line.freight);

    if (
        cost === null ||
        rate === null ||
        additionalTax === null ||
        freight === null ||
        rate > 1_000_000n ||
        !Number.isSafeInteger(line.quantity) ||
        line.quantity < 1
    ) {
        return null;
    }

    const subtotal = (cost * BigInt(line.quantity) + 50n) / 100n;
    const calculatedTax =
        (subtotal / 1_000_000n) * rate +
        ((subtotal % 1_000_000n) * rate + 500_000n) / 1_000_000n;
    const tax = line.tax_recoverable ? calculatedTax : 0n;
    const nonrecoverableTax =
        (line.tax_recoverable ? 0n : calculatedTax) +
        (additionalTax + 50n) / 100n;
    const freightKobo = (freight + 50n) / 100n;

    return {
        subtotal,
        tax,
        nonrecoverableTax,
        freight: freightKobo,
        total: subtotal + tax + nonrecoverableTax + freightKobo,
    };
}

function formatKobo(value: bigint): string {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: 'NGN',
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(Number(value) / 100);
}

function decimalFromKobo(value: bigint): string {
    return `${value / 100n}.${(value % 100n).toString().padStart(2, '0')}00`;
}

function additionalNonrecoverableTax(item: BillItem): string {
    const stored = decimalToScaled(item.nonrecoverable_tax_amount) ?? 0n;
    const subtotal = decimalToScaled(item.line_subtotal) ?? 0n;
    const rate = decimalToScaled(item.tax_rate) ?? 0n;
    const calculatedTax =
        (subtotal / 1_000_000n) * rate +
        ((subtotal % 1_000_000n) * rate + 500_000n) / 1_000_000n;
    const baseTax = item.tax_recoverable ? 0n : calculatedTax;
    const additionalKobo = (stored > baseTax ? stored - baseTax : 0n) / 100n;

    return decimalFromKobo(additionalKobo);
}

function addDays(value: string, days: number): string {
    if (!value) {
        return '';
    }

    const date = new Date(`${value}T00:00:00Z`);
    date.setUTCDate(date.getUTCDate() + days);

    return date.toISOString().slice(0, 10);
}

function formatDate(value: string | null): string {
    if (!value) {
        return '—';
    }

    return new Intl.DateTimeFormat('en-NG', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(new Date(`${value.slice(0, 10)}T00:00:00Z`));
}

export default function CreateBill({
    suppliers,
    products,
    purposes,
    allowDirectBills,
    defaultVatRate,
    bill,
}: Props) {
    const [idempotencyKey] = useState(() => crypto.randomUUID());
    const initialSupplier = suppliers.find(
        (supplier) => supplier.id === bill?.supplier_id,
    );
    const supplierRateRef = useRef(
        initialSupplier?.default_vat_rate ?? defaultVatRate,
    );
    const [grnOptions, setGrnOptions] = useState<GrnLineOption[]>([]);
    const [loadingGrn, setLoadingGrn] = useState(
        (bill?.bill_type ?? (allowDirectBills ? 'direct' : 'stock')) ===
            'stock' && Boolean(bill?.supplier_id),
    );
    const [grnError, setGrnError] = useState('');
    const form = useForm<FormData>(() => ({
        idempotency_key: idempotencyKey,
        supplier_id: bill?.supplier_id ?? '',
        supplier_invoice_number: bill?.supplier_invoice_number ?? '',
        reference: bill?.reference ?? '',
        bill_type: bill?.bill_type ?? (allowDirectBills ? 'direct' : 'stock'),
        issue_date: bill?.issue_date ?? new Date().toISOString().slice(0, 10),
        payment_terms_days:
            bill?.payment_terms_days ??
            initialSupplier?.payment_terms_days ??
            0,
        purpose: bill?.purpose ?? Object.keys(purposes)[0] ?? '',
        notes: bill?.notes ?? '',
        items: bill?.items.map((item) => ({
            key: crypto.randomUUID(),
            product_id: item.product_id ?? '',
            description: item.description,
            sku: item.sku ?? '',
            uom: item.uom ?? '',
            quantity: item.quantity,
            unit_cost: item.unit_cost,
            tax_rate: item.tax_rate,
            tax_recoverable: item.tax_recoverable,
            additional_nonrecoverable_tax: additionalNonrecoverableTax(item),
            freight: item.freight_amount,
            allocations: item.allocations.map((allocation) => ({
                goods_received_note_item_id:
                    allocation.goods_received_note_item_id,
                allocated_quantity: allocation.allocated_quantity,
            })),
        })) ?? [blankLine(defaultVatRate)],
    }));
    const { data, setData, post, put, processing, errors, transform } = form;
    const fieldError = (key: string) =>
        (errors as Record<string, string | undefined>)[key];
    const requestError = (errors as Record<string, string | undefined>).error;
    const selectedSupplier = suppliers.find(
        (supplier) => supplier.id === data.supplier_id,
    );
    const isEditing = Boolean(bill);
    const derivedDueDate = addDays(data.issue_date, data.payment_terms_days);

    useEffect(() => {
        if (data.bill_type !== 'stock' || !data.supplier_id) {
            return;
        }

        const controller = new AbortController();

        fetch(
            grnLines.url({
                query: { supplier_id: data.supplier_id },
            }),
            {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                signal: controller.signal,
            },
        )
            .then(async (response) => {
                if (!response.ok) {
                    throw new Error(
                        'Confirmed goods receipts could not be loaded.',
                    );
                }

                return (await response.json()) as { lines: GrnLineOption[] };
            })
            .then((payload) => setGrnOptions(payload.lines))
            .catch((error: unknown) => {
                if (
                    error instanceof DOMException &&
                    error.name === 'AbortError'
                ) {
                    return;
                }

                setGrnError(
                    error instanceof Error
                        ? error.message
                        : 'Confirmed goods receipts could not be loaded.',
                );
            })
            .finally(() => {
                if (!controller.signal.aborted) {
                    setLoadingGrn(false);
                }
            });

        return () => controller.abort();
    }, [data.bill_type, data.supplier_id]);

    const preview = useMemo(() => {
        const lines = data.items.map(calculatePreview);
        const totals = lines.reduce<LinePreview>(
            (sum, line) => ({
                subtotal: sum.subtotal + (line?.subtotal ?? 0n),
                tax: sum.tax + (line?.tax ?? 0n),
                nonrecoverableTax:
                    sum.nonrecoverableTax + (line?.nonrecoverableTax ?? 0n),
                freight: sum.freight + (line?.freight ?? 0n),
                total: sum.total + (line?.total ?? 0n),
            }),
            {
                subtotal: 0n,
                tax: 0n,
                nonrecoverableTax: 0n,
                freight: 0n,
                total: 0n,
            },
        );

        return {
            lines,
            totals,
            valid: lines.every((line) => line !== null),
        };
    }, [data.items]);

    const selectedQuantities = useMemo(() => {
        const quantities = new Map<string, number>();

        data.items.forEach((line) => {
            line.allocations.forEach((allocation) => {
                if (!allocation.goods_received_note_item_id) {
                    return;
                }

                quantities.set(
                    allocation.goods_received_note_item_id,
                    (quantities.get(allocation.goods_received_note_item_id) ??
                        0) + allocation.allocated_quantity,
                );
            });
        });

        return quantities;
    }, [data.items]);

    const remainingForAllocation = (
        line: FormLine,
        allocation: FormAllocation,
    ): number => {
        const option = grnOptions.find(
            (item) => item.id === allocation.goods_received_note_item_id,
        );

        if (!option) {
            return 0;
        }

        const selectedOnLine = line.allocations
            .filter((item) => item.goods_received_note_item_id === option.id)
            .reduce((sum, item) => sum + item.allocated_quantity, 0);
        const selectedOutsideLine =
            (selectedQuantities.get(option.id) ?? 0) - selectedOnLine;

        return option.remaining_quantity - selectedOutsideLine;
    };

    const allocationSummary = data.items.map((line) => {
        const allocated = line.allocations.reduce(
            (sum, allocation) => sum + allocation.allocated_quantity,
            0,
        );

        return {
            allocated,
            complete:
                line.allocations.length > 0 &&
                allocated === line.quantity &&
                line.allocations.every(
                    (allocation) =>
                        allocation.allocated_quantity <=
                        remainingForAllocation(line, allocation),
                ),
        };
    });

    const changeSupplier = (supplierId: string) => {
        const supplier = suppliers.find((item) => item.id === supplierId);
        const nextRate = supplier?.default_vat_rate ?? defaultVatRate;
        const previousRate = supplierRateRef.current;
        setGrnOptions([]);
        setGrnError('');
        setLoadingGrn(data.bill_type === 'stock' && Boolean(supplierId));

        setData({
            ...data,
            supplier_id: supplierId,
            payment_terms_days: supplier?.payment_terms_days ?? 0,
            items: data.items.map((line) => ({
                ...line,
                tax_rate:
                    line.tax_rate === '' || line.tax_rate === previousRate
                        ? nextRate
                        : line.tax_rate,
                allocations: [],
            })),
        });
        supplierRateRef.current = nextRate;
    };

    const changeBillType = (billType: BillType) => {
        setGrnOptions([]);
        setGrnError('');
        setLoadingGrn(billType === 'stock' && Boolean(data.supplier_id));
        setData({
            ...data,
            bill_type: billType,
            purpose:
                billType === 'stock'
                    ? 'inventory'
                    : data.purpose === 'inventory' || !data.purpose
                      ? (Object.keys(purposes)[0] ?? '')
                      : data.purpose,
            items: data.items.map((line) => ({
                ...line,
                allocations: billType === 'stock' ? line.allocations : [],
            })),
        });
    };

    const updateLine = (lineIndex: number, changes: Partial<FormLine>) => {
        setData(
            'items',
            data.items.map((line, index) =>
                index === lineIndex ? { ...line, ...changes } : line,
            ),
        );
    };

    const selectProduct = (lineIndex: number, productId: string) => {
        const product = products.find((item) => item.id === productId);

        updateLine(lineIndex, {
            product_id: productId,
            description: product?.name ?? '',
            sku: product?.sku ?? '',
            uom: product?.uom ?? '',
            allocations: [],
        });
    };

    const addLine = () => {
        setData('items', [
            ...data.items,
            blankLine(selectedSupplier?.default_vat_rate ?? defaultVatRate),
        ]);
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

    const availableGrnLines = (line: FormLine, allocationIndex: number) => {
        const selectedElsewhere = new Set(
            line.allocations
                .filter((_, index) => index !== allocationIndex)
                .map((allocation) => allocation.goods_received_note_item_id),
        );
        const reservedOutsideLine = new Map<string, number>();
        data.items
            .filter((item) => item.key !== line.key)
            .flatMap((item) => item.allocations)
            .forEach((allocation) => {
                reservedOutsideLine.set(
                    allocation.goods_received_note_item_id,
                    (reservedOutsideLine.get(
                        allocation.goods_received_note_item_id,
                    ) ?? 0) + allocation.allocated_quantity,
                );
            });

        return grnOptions.filter(
            (option) =>
                option.product_id === line.product_id &&
                !selectedElsewhere.has(option.id) &&
                option.remaining_quantity >
                    (reservedOutsideLine.get(option.id) ?? 0),
        );
    };

    const updateAllocation = (
        lineIndex: number,
        allocationIndex: number,
        changes: Partial<FormAllocation>,
    ) => {
        updateLine(lineIndex, {
            allocations: data.items[lineIndex].allocations.map(
                (allocation, index) =>
                    index === allocationIndex
                        ? { ...allocation, ...changes }
                        : allocation,
            ),
        });
    };

    const addAllocation = (lineIndex: number) => {
        const line = data.items[lineIndex];
        const option = availableGrnLines(line, line.allocations.length)[0];

        if (!option) {
            return;
        }

        const isFirst = line.allocations.length === 0;
        const remaining =
            option.remaining_quantity -
            data.items
                .filter((item) => item.key !== line.key)
                .flatMap((item) => item.allocations)
                .filter(
                    (allocation) =>
                        allocation.goods_received_note_item_id === option.id,
                )
                .reduce(
                    (sum, allocation) => sum + allocation.allocated_quantity,
                    0,
                );
        updateLine(lineIndex, {
            allocations: [
                ...line.allocations,
                {
                    goods_received_note_item_id: option.id,
                    allocated_quantity: Math.min(1, remaining),
                },
            ],
            unit_cost:
                isFirst && line.unit_cost === '0.0000'
                    ? option.unit_cost
                    : line.unit_cost,
            tax_rate:
                isFirst && line.tax_rate === '0.0000'
                    ? option.tax_rate
                    : line.tax_rate,
            tax_recoverable: isFirst
                ? option.tax_recoverable
                : line.tax_recoverable,
        });
    };

    const removeAllocation = (lineIndex: number, allocationIndex: number) => {
        updateLine(lineIndex, {
            allocations: data.items[lineIndex].allocations.filter(
                (_, index) => index !== allocationIndex,
            ),
        });
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        transform((current) => ({
            ...current,
            items: current.items.map((line) => {
                const payload = {
                    product_id: line.product_id || null,
                    description: line.description,
                    sku: line.sku || null,
                    uom: line.uom || null,
                    quantity: line.quantity,
                    unit_cost: line.unit_cost,
                    tax_rate: line.tax_rate,
                    tax_recoverable: line.tax_recoverable,
                    additional_nonrecoverable_tax:
                        line.additional_nonrecoverable_tax,
                    freight: line.freight,
                };

                return current.bill_type === 'stock'
                    ? { ...payload, allocations: line.allocations }
                    : payload;
            }),
        }));

        if (bill) {
            put(update.url(bill.id), { preserveScroll: true });

            return;
        }

        post(store.url());
    };

    return (
        <>
            <Head
                title={isEditing ? 'Edit supplier bill' : 'New supplier bill'}
            />
            <div className="space-y-6">
                <div>
                    <Link
                        href={bill ? show.url(bill.id) : index.url()}
                        className="mb-4 inline-flex items-center gap-2 text-sm font-semibold text-indigo-700 hover:underline dark:text-indigo-300"
                    >
                        <ArrowLeft className="size-4" />{' '}
                        {bill ? 'Back to bill' : 'Supplier bills'}
                    </Link>
                    <div className="flex flex-wrap items-end justify-between gap-4">
                        <div>
                            <p className="text-xs font-bold tracking-widest text-indigo-700 uppercase dark:text-indigo-300">
                                Accounts payable
                            </p>
                            <h1 className="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl dark:text-slate-100">
                                {isEditing
                                    ? `Edit ${bill?.reference}`
                                    : 'Enter supplier bill'}
                            </h1>
                            <p className="mt-2 max-w-2xl text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                                Capture the supplier document exactly, allocate
                                stock lines to confirmed receipts, then submit
                                it for independent approval.
                            </p>
                        </div>
                        {bill && (
                            <Link href={show.url(bill.id)}>
                                <Button variant="outline">View draft</Button>
                            </Link>
                        )}
                    </div>
                </div>

                <Alert className="border-indigo-200 bg-indigo-50 text-indigo-950 dark:border-indigo-800 dark:bg-indigo-950/40 dark:text-indigo-100">
                    <Info />
                    <AlertTitle>Draft only — no ledger impact</AlertTitle>
                    <AlertDescription>
                        Saving records the bill and receipt references.
                        Inventory, payables and journals are created only after
                        approval and posting.
                    </AlertDescription>
                </Alert>

                {requestError && (
                    <Alert variant="destructive">
                        <AlertTriangle />
                        <AlertTitle>Bill not saved</AlertTitle>
                        <AlertDescription>{requestError}</AlertDescription>
                    </Alert>
                )}

                <form onSubmit={submit} className="space-y-6">
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <FileText className="size-5 text-indigo-600 dark:text-indigo-400" />
                                Supplier document
                            </CardTitle>
                            <CardDescription>
                                The supplier invoice number is unique per
                                supplier. Payment terms determine the initial
                                due date.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
                            <div className="space-y-2">
                                <Label htmlFor="supplier_id">Supplier *</Label>
                                <Select
                                    value={data.supplier_id}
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
                                    message={fieldError('supplier_id')}
                                />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="supplier_invoice_number">
                                    Supplier invoice number *
                                </Label>
                                <Input
                                    id="supplier_invoice_number"
                                    value={data.supplier_invoice_number}
                                    onChange={(event) =>
                                        setData(
                                            'supplier_invoice_number',
                                            event.target.value,
                                        )
                                    }
                                    placeholder="INV-2026-001"
                                    required
                                />
                                <InputError
                                    message={fieldError(
                                        'supplier_invoice_number',
                                    )}
                                />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="reference">
                                    Internal reference
                                </Label>
                                <Input
                                    id="reference"
                                    value={data.reference}
                                    onChange={(event) =>
                                        setData('reference', event.target.value)
                                    }
                                    placeholder="Generated if blank"
                                />
                                <InputError message={fieldError('reference')} />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="bill_type">Bill type *</Label>
                                <Select
                                    value={data.bill_type}
                                    onValueChange={(value) =>
                                        changeBillType(value as BillType)
                                    }
                                >
                                    <SelectTrigger id="bill_type">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {allowDirectBills && (
                                            <SelectItem value="direct">
                                                Direct expense / service
                                            </SelectItem>
                                        )}
                                        <SelectItem value="stock">
                                            Stock — match to GRN
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError message={fieldError('bill_type')} />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="issue_date">Issue date *</Label>
                                <Input
                                    id="issue_date"
                                    type="date"
                                    value={data.issue_date}
                                    onChange={(event) =>
                                        setData(
                                            'issue_date',
                                            event.target.value,
                                        )
                                    }
                                    required
                                />
                                <InputError
                                    message={fieldError('issue_date')}
                                />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="payment_terms_days">
                                    Payment terms (days) *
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
                                    required
                                />
                                <InputError
                                    message={fieldError('payment_terms_days')}
                                />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="derived_due_date">
                                    Initial due date
                                </Label>
                                <Input
                                    id="derived_due_date"
                                    type="date"
                                    value={derivedDueDate}
                                    readOnly
                                    className="bg-muted font-semibold"
                                />
                                <p className="text-xs text-slate-600 dark:text-slate-300">
                                    Derived from issue date and payment terms.
                                </p>
                            </div>

                            {data.bill_type === 'direct' && (
                                <div className="space-y-2">
                                    <Label htmlFor="purpose">
                                        Expense purpose *
                                    </Label>
                                    <Select
                                        value={data.purpose}
                                        onValueChange={(value) =>
                                            setData('purpose', value)
                                        }
                                    >
                                        <SelectTrigger id="purpose">
                                            <SelectValue placeholder="Select purpose" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {Object.entries(purposes).map(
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
                                        message={fieldError('purpose')}
                                    />
                                </div>
                            )}

                            <div className="space-y-2 md:col-span-2 xl:col-span-3">
                                <Label htmlFor="notes">Notes</Label>
                                <Textarea
                                    id="notes"
                                    value={data.notes}
                                    onChange={(event) =>
                                        setData('notes', event.target.value)
                                    }
                                    rows={3}
                                    placeholder="Scope, delivery reference, or supplier correspondence…"
                                />
                                <InputError message={fieldError('notes')} />
                            </div>
                        </CardContent>
                    </Card>

                    <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_320px]">
                        <div className="space-y-5">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <h2 className="text-lg font-bold text-slate-900 dark:text-slate-100">
                                        Invoice lines
                                    </h2>
                                    <p className="text-sm text-slate-600 dark:text-slate-300">
                                        {data.bill_type === 'stock'
                                            ? 'Every invoiced unit must be allocated to a confirmed goods receipt.'
                                            : 'Record the net cost, VAT treatment and any non-recoverable tax or freight.'}
                                    </p>
                                </div>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={addLine}
                                >
                                    <Plus className="size-4" /> Add line
                                </Button>
                            </div>

                            {data.items.map((line, lineIndex) => {
                                const linePreview = preview.lines[lineIndex];
                                const prefix = `invoice-line-${lineIndex}`;
                                const lineAllocation =
                                    allocationSummary[lineIndex];

                                return (
                                    <Card key={line.key}>
                                        <CardHeader className="pb-4">
                                            <div className="flex items-center justify-between gap-3">
                                                <CardTitle className="text-base">
                                                    Line{' '}
                                                    {String(
                                                        lineIndex + 1,
                                                    ).padStart(2, '0')}
                                                </CardTitle>
                                                <div className="flex items-center gap-3">
                                                    <span className="text-sm font-bold text-slate-900 tabular-nums dark:text-slate-100">
                                                        {linePreview
                                                            ? formatKobo(
                                                                  linePreview.total,
                                                              )
                                                            : '—'}
                                                    </span>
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
                                                                .length === 1
                                                        }
                                                        aria-label={`Remove line ${lineIndex + 1}`}
                                                    >
                                                        <Trash2 className="size-4 text-red-600 dark:text-red-400" />
                                                    </Button>
                                                </div>
                                            </div>
                                        </CardHeader>
                                        <CardContent className="space-y-5">
                                            {data.bill_type === 'stock' && (
                                                <div className="grid gap-4 md:grid-cols-2">
                                                    <div className="space-y-2">
                                                        <Label
                                                            htmlFor={`${prefix}-product`}
                                                        >
                                                            Product *
                                                        </Label>
                                                        <Select
                                                            value={
                                                                line.product_id
                                                            }
                                                            onValueChange={(
                                                                value,
                                                            ) =>
                                                                selectProduct(
                                                                    lineIndex,
                                                                    value,
                                                                )
                                                            }
                                                        >
                                                            <SelectTrigger
                                                                id={`${prefix}-product`}
                                                            >
                                                                <SelectValue placeholder="Select product" />
                                                            </SelectTrigger>
                                                            <SelectContent>
                                                                {products.map(
                                                                    (
                                                                        product,
                                                                    ) => (
                                                                        <SelectItem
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
                                                                        </SelectItem>
                                                                    ),
                                                                )}
                                                            </SelectContent>
                                                        </Select>
                                                        <InputError
                                                            message={fieldError(
                                                                `items.${lineIndex}.product_id`,
                                                            )}
                                                        />
                                                    </div>
                                                    <div className="rounded-lg border border-slate-200 bg-muted px-4 py-3 text-sm dark:border-slate-700">
                                                        <p className="font-semibold text-slate-900 dark:text-slate-100">
                                                            {line.sku ||
                                                                'No SKU'}
                                                        </p>
                                                        <p className="mt-1 text-slate-600 dark:text-slate-300">
                                                            Unit of measure:{' '}
                                                            {line.uom ||
                                                                'Not set'}
                                                        </p>
                                                    </div>
                                                </div>
                                            )}

                                            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                                <div className="space-y-2 sm:col-span-2">
                                                    <Label
                                                        htmlFor={`${prefix}-description`}
                                                    >
                                                        Description *
                                                    </Label>
                                                    <Input
                                                        id={`${prefix}-description`}
                                                        value={line.description}
                                                        onChange={(event) =>
                                                            updateLine(
                                                                lineIndex,
                                                                {
                                                                    description:
                                                                        event
                                                                            .target
                                                                            .value,
                                                                },
                                                            )
                                                        }
                                                        required
                                                    />
                                                    <InputError
                                                        message={fieldError(
                                                            `items.${lineIndex}.description`,
                                                        )}
                                                    />
                                                </div>
                                                <div className="space-y-2">
                                                    <Label
                                                        htmlFor={`${prefix}-quantity`}
                                                    >
                                                        Quantity *
                                                    </Label>
                                                    <Input
                                                        id={`${prefix}-quantity`}
                                                        type="number"
                                                        min={1}
                                                        step={1}
                                                        value={line.quantity}
                                                        onChange={(event) =>
                                                            updateLine(
                                                                lineIndex,
                                                                {
                                                                    quantity:
                                                                        Number(
                                                                            event
                                                                                .target
                                                                                .value,
                                                                        ),
                                                                },
                                                            )
                                                        }
                                                        required
                                                    />
                                                    <InputError
                                                        message={fieldError(
                                                            `items.${lineIndex}.quantity`,
                                                        )}
                                                    />
                                                </div>
                                                <div className="space-y-2">
                                                    <Label
                                                        htmlFor={`${prefix}-unit-cost`}
                                                    >
                                                        Unit cost (NGN) *
                                                    </Label>
                                                    <Input
                                                        id={`${prefix}-unit-cost`}
                                                        inputMode="decimal"
                                                        value={line.unit_cost}
                                                        onChange={(event) =>
                                                            updateLine(
                                                                lineIndex,
                                                                {
                                                                    unit_cost:
                                                                        event
                                                                            .target
                                                                            .value,
                                                                },
                                                            )
                                                        }
                                                        required
                                                    />
                                                    <InputError
                                                        message={fieldError(
                                                            `items.${lineIndex}.unit_cost`,
                                                        )}
                                                    />
                                                </div>
                                                <div className="space-y-2">
                                                    <Label
                                                        htmlFor={`${prefix}-tax-rate`}
                                                    >
                                                        VAT rate (%) *
                                                    </Label>
                                                    <Input
                                                        id={`${prefix}-tax-rate`}
                                                        inputMode="decimal"
                                                        value={line.tax_rate}
                                                        onChange={(event) =>
                                                            updateLine(
                                                                lineIndex,
                                                                {
                                                                    tax_rate:
                                                                        event
                                                                            .target
                                                                            .value,
                                                                },
                                                            )
                                                        }
                                                        required
                                                    />
                                                    <InputError
                                                        message={fieldError(
                                                            `items.${lineIndex}.tax_rate`,
                                                        )}
                                                    />
                                                </div>
                                                <div className="space-y-2">
                                                    <Label
                                                        htmlFor={`${prefix}-tax-recoverable`}
                                                    >
                                                        VAT treatment *
                                                    </Label>
                                                    <Select
                                                        value={
                                                            line.tax_recoverable
                                                                ? 'recoverable'
                                                                : 'nonrecoverable'
                                                        }
                                                        onValueChange={(
                                                            value,
                                                        ) =>
                                                            updateLine(
                                                                lineIndex,
                                                                {
                                                                    tax_recoverable:
                                                                        value ===
                                                                        'recoverable',
                                                                },
                                                            )
                                                        }
                                                    >
                                                        <SelectTrigger
                                                            id={`${prefix}-tax-recoverable`}
                                                        >
                                                            <SelectValue />
                                                        </SelectTrigger>
                                                        <SelectContent>
                                                            <SelectItem value="recoverable">
                                                                Recoverable VAT
                                                            </SelectItem>
                                                            <SelectItem value="nonrecoverable">
                                                                Non-recoverable
                                                            </SelectItem>
                                                        </SelectContent>
                                                    </Select>
                                                    <InputError
                                                        message={fieldError(
                                                            `items.${lineIndex}.tax_recoverable`,
                                                        )}
                                                    />
                                                </div>
                                                <div className="space-y-2">
                                                    <Label
                                                        htmlFor={`${prefix}-additional-tax`}
                                                    >
                                                        Additional
                                                        non-recoverable tax
                                                    </Label>
                                                    <Input
                                                        id={`${prefix}-additional-tax`}
                                                        inputMode="decimal"
                                                        value={
                                                            line.additional_nonrecoverable_tax
                                                        }
                                                        onChange={(event) =>
                                                            updateLine(
                                                                lineIndex,
                                                                {
                                                                    additional_nonrecoverable_tax:
                                                                        event
                                                                            .target
                                                                            .value,
                                                                },
                                                            )
                                                        }
                                                    />
                                                    <InputError
                                                        message={fieldError(
                                                            `items.${lineIndex}.additional_nonrecoverable_tax`,
                                                        )}
                                                    />
                                                </div>
                                                <div className="space-y-2">
                                                    <Label
                                                        htmlFor={`${prefix}-freight`}
                                                    >
                                                        Freight (NGN)
                                                    </Label>
                                                    <Input
                                                        id={`${prefix}-freight`}
                                                        inputMode="decimal"
                                                        value={line.freight}
                                                        onChange={(event) =>
                                                            updateLine(
                                                                lineIndex,
                                                                {
                                                                    freight:
                                                                        event
                                                                            .target
                                                                            .value,
                                                                },
                                                            )
                                                        }
                                                    />
                                                    <InputError
                                                        message={fieldError(
                                                            `items.${lineIndex}.freight`,
                                                        )}
                                                    />
                                                </div>
                                            </div>

                                            {data.bill_type === 'stock' && (
                                                <div className="space-y-4 rounded-xl border border-indigo-200 bg-indigo-50/60 p-4 dark:border-indigo-800 dark:bg-indigo-950/30">
                                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                                        <div>
                                                            <h3 className="flex items-center gap-2 text-sm font-bold text-indigo-950 dark:text-indigo-100">
                                                                <PackageCheck className="size-4" />
                                                                Goods receipt
                                                                allocations
                                                            </h3>
                                                            <p className="mt-1 text-xs leading-relaxed text-indigo-900 dark:text-indigo-200">
                                                                Allocated{' '}
                                                                {
                                                                    lineAllocation.allocated
                                                                }{' '}
                                                                of{' '}
                                                                {line.quantity}{' '}
                                                                units. Split a
                                                                line across
                                                                multiple
                                                                receipts when
                                                                needed.
                                                            </p>
                                                        </div>
                                                        <span
                                                            className={`rounded-full border px-2.5 py-1 text-xs font-bold ${
                                                                lineAllocation.complete
                                                                    ? 'border-emerald-300 bg-emerald-50 text-emerald-800 dark:border-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300'
                                                                    : 'border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-700 dark:bg-amber-950/50 dark:text-amber-300'
                                                            }`}
                                                        >
                                                            {lineAllocation.complete
                                                                ? 'Fully allocated'
                                                                : 'Allocation needed'}
                                                        </span>
                                                    </div>

                                                    {!line.product_id && (
                                                        <p className="text-sm font-medium text-indigo-900 dark:text-indigo-200">
                                                            Select a product to
                                                            see its confirmed
                                                            receipt lines.
                                                        </p>
                                                    )}

                                                    {loadingGrn && (
                                                        <div className="flex items-center gap-2 text-sm font-medium text-indigo-900 dark:text-indigo-200">
                                                            <Loader2 className="size-4 animate-spin" />
                                                            Loading confirmed
                                                            receipts…
                                                        </div>
                                                    )}

                                                    {grnError && (
                                                        <Alert variant="destructive">
                                                            <AlertTriangle />
                                                            <AlertDescription>
                                                                {grnError}
                                                            </AlertDescription>
                                                        </Alert>
                                                    )}

                                                    {line.product_id &&
                                                        !loadingGrn &&
                                                        availableGrnLines(
                                                            line,
                                                            line.allocations
                                                                .length,
                                                        ).length === 0 && (
                                                            <p className="text-sm font-medium text-amber-800 dark:text-amber-300">
                                                                No remaining
                                                                confirmed
                                                                receipt quantity
                                                                is available for
                                                                this product.
                                                            </p>
                                                        )}

                                                    <div className="space-y-3">
                                                        {line.allocations.map(
                                                            (
                                                                allocation,
                                                                allocationIndex,
                                                            ) => {
                                                                const options =
                                                                    availableGrnLines(
                                                                        line,
                                                                        allocationIndex,
                                                                    );
                                                                const selectedOption =
                                                                    grnOptions.find(
                                                                        (
                                                                            option,
                                                                        ) =>
                                                                            option.id ===
                                                                            allocation.goods_received_note_item_id,
                                                                    ) ??
                                                                    options.find(
                                                                        (
                                                                            option,
                                                                        ) =>
                                                                            option.id ===
                                                                            allocation.goods_received_note_item_id,
                                                                    );
                                                                const remaining =
                                                                    remainingForAllocation(
                                                                        line,
                                                                        allocation,
                                                                    );

                                                                return (
                                                                    <div
                                                                        key={`${line.key}-allocation-${allocationIndex}`}
                                                                        className="grid gap-3 rounded-lg border border-indigo-200 bg-white p-3 sm:grid-cols-[minmax(0,1fr)_120px_auto] dark:border-indigo-800 dark:bg-slate-950"
                                                                    >
                                                                        <div className="space-y-1.5">
                                                                            <Label
                                                                                htmlFor={`${prefix}-allocation-${allocationIndex}`}
                                                                                className="text-xs"
                                                                            >
                                                                                Confirmed
                                                                                GRN
                                                                            </Label>
                                                                            <Select
                                                                                value={
                                                                                    allocation.goods_received_note_item_id
                                                                                }
                                                                                onValueChange={(
                                                                                    value,
                                                                                ) => {
                                                                                    const option =
                                                                                        grnOptions.find(
                                                                                            (
                                                                                                item,
                                                                                            ) =>
                                                                                                item.id ===
                                                                                                value,
                                                                                        );
                                                                                    updateAllocation(
                                                                                        lineIndex,
                                                                                        allocationIndex,
                                                                                        {
                                                                                            goods_received_note_item_id:
                                                                                                value,
                                                                                            allocated_quantity:
                                                                                                Math.min(
                                                                                                    allocation.allocated_quantity ||
                                                                                                        1,
                                                                                                    option?.remaining_quantity ??
                                                                                                        1,
                                                                                                ),
                                                                                        },
                                                                                    );
                                                                                }}
                                                                            >
                                                                                <SelectTrigger
                                                                                    id={`${prefix}-allocation-${allocationIndex}`}
                                                                                >
                                                                                    <SelectValue placeholder="Select receipt line" />
                                                                                </SelectTrigger>
                                                                                <SelectContent>
                                                                                    {[
                                                                                        ...(selectedOption &&
                                                                                        !options.some(
                                                                                            (
                                                                                                option,
                                                                                            ) =>
                                                                                                option.id ===
                                                                                                selectedOption.id,
                                                                                        )
                                                                                            ? [
                                                                                                  selectedOption,
                                                                                              ]
                                                                                            : []),
                                                                                        ...options,
                                                                                    ].map(
                                                                                        (
                                                                                            option,
                                                                                        ) => (
                                                                                            <SelectItem
                                                                                                key={
                                                                                                    option.id
                                                                                                }
                                                                                                value={
                                                                                                    option.id
                                                                                                }
                                                                                            >
                                                                                                {
                                                                                                    option.grn_number
                                                                                                }{' '}
                                                                                                ·{' '}
                                                                                                {
                                                                                                    option.product_name
                                                                                                }{' '}
                                                                                                ·{' '}
                                                                                                {
                                                                                                    option.remaining_quantity
                                                                                                }{' '}
                                                                                                left
                                                                                            </SelectItem>
                                                                                        ),
                                                                                    )}
                                                                                </SelectContent>
                                                                            </Select>
                                                                            <p className="text-xs text-slate-600 dark:text-slate-300">
                                                                                {selectedOption
                                                                                    ? `${formatDate(selectedOption.received_date)} · ${selectedOption.remaining_quantity} units remaining before this form`
                                                                                    : 'Choose a confirmed receipt line.'}
                                                                            </p>
                                                                        </div>
                                                                        <div className="space-y-1.5">
                                                                            <Label
                                                                                htmlFor={`${prefix}-allocation-quantity-${allocationIndex}`}
                                                                                className="text-xs"
                                                                            >
                                                                                Quantity
                                                                                *
                                                                            </Label>
                                                                            <Input
                                                                                id={`${prefix}-allocation-quantity-${allocationIndex}`}
                                                                                type="number"
                                                                                min={
                                                                                    1
                                                                                }
                                                                                step={
                                                                                    1
                                                                                }
                                                                                value={
                                                                                    allocation.allocated_quantity
                                                                                }
                                                                                onChange={(
                                                                                    event,
                                                                                ) =>
                                                                                    updateAllocation(
                                                                                        lineIndex,
                                                                                        allocationIndex,
                                                                                        {
                                                                                            allocated_quantity:
                                                                                                Number(
                                                                                                    event
                                                                                                        .target
                                                                                                        .value,
                                                                                                ),
                                                                                        },
                                                                                    )
                                                                                }
                                                                                className={
                                                                                    allocation.allocated_quantity >
                                                                                    remaining
                                                                                        ? 'border-red-500 focus-visible:ring-red-500'
                                                                                        : ''
                                                                                }
                                                                            />
                                                                            {allocation.allocated_quantity >
                                                                                remaining && (
                                                                                <p className="text-xs font-semibold text-red-700 dark:text-red-400">
                                                                                    Only{' '}
                                                                                    {
                                                                                        remaining
                                                                                    }{' '}
                                                                                    units
                                                                                    remain.
                                                                                </p>
                                                                            )}
                                                                        </div>
                                                                        <Button
                                                                            type="button"
                                                                            variant="ghost"
                                                                            size="icon"
                                                                            className="self-end"
                                                                            onClick={() =>
                                                                                removeAllocation(
                                                                                    lineIndex,
                                                                                    allocationIndex,
                                                                                )
                                                                            }
                                                                            aria-label="Remove receipt allocation"
                                                                        >
                                                                            <Trash2 className="size-4 text-red-600 dark:text-red-400" />
                                                                        </Button>
                                                                    </div>
                                                                );
                                                            },
                                                        )}
                                                    </div>

                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={() =>
                                                            addAllocation(
                                                                lineIndex,
                                                            )
                                                        }
                                                        disabled={
                                                            !line.product_id ||
                                                            loadingGrn ||
                                                            availableGrnLines(
                                                                line,
                                                                line.allocations
                                                                    .length,
                                                            ).length === 0
                                                        }
                                                    >
                                                        <Plus className="size-4" />{' '}
                                                        Add receipt allocation
                                                    </Button>
                                                    <InputError
                                                        message={fieldError(
                                                            `items.${lineIndex}.allocations`,
                                                        )}
                                                    />
                                                </div>
                                            )}
                                        </CardContent>
                                    </Card>
                                );
                            })}
                        </div>

                        <Card className="xl:sticky xl:top-6">
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Calculator className="size-5 text-indigo-600 dark:text-indigo-400" />
                                    Bill summary
                                </CardTitle>
                                <CardDescription>
                                    Exact kobo preview. The server recalculates
                                    all amounts before saving.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-5">
                                <dl className="space-y-3 text-sm">
                                    <div className="flex justify-between gap-4">
                                        <dt className="text-slate-600 dark:text-slate-300">
                                            Subtotal
                                        </dt>
                                        <dd className="font-semibold tabular-nums">
                                            {formatKobo(
                                                preview.totals.subtotal,
                                            )}
                                        </dd>
                                    </div>
                                    <div className="flex justify-between gap-4">
                                        <dt className="text-slate-600 dark:text-slate-300">
                                            Recoverable VAT
                                        </dt>
                                        <dd className="font-semibold text-emerald-700 tabular-nums dark:text-emerald-400">
                                            {formatKobo(preview.totals.tax)}
                                        </dd>
                                    </div>
                                    <div className="flex justify-between gap-4">
                                        <dt className="text-slate-600 dark:text-slate-300">
                                            Non-recoverable tax
                                        </dt>
                                        <dd className="font-semibold tabular-nums">
                                            {formatKobo(
                                                preview.totals
                                                    .nonrecoverableTax,
                                            )}
                                        </dd>
                                    </div>
                                    <div className="flex justify-between gap-4">
                                        <dt className="text-slate-600 dark:text-slate-300">
                                            Freight
                                        </dt>
                                        <dd className="font-semibold tabular-nums">
                                            {formatKobo(preview.totals.freight)}
                                        </dd>
                                    </div>
                                    <div className="flex items-end justify-between gap-4 border-t-2 border-slate-200 pt-4 dark:border-slate-700">
                                        <dt className="text-sm font-bold">
                                            Total
                                        </dt>
                                        <dd className="text-2xl font-bold text-indigo-700 tabular-nums dark:text-indigo-300">
                                            {formatKobo(preview.totals.total)}
                                        </dd>
                                    </div>
                                </dl>

                                {!preview.valid && (
                                    <Alert variant="destructive">
                                        <AlertTriangle />
                                        <AlertDescription>
                                            Check the highlighted line amounts.
                                            Use up to four decimal places and a
                                            VAT rate between 0 and 100.
                                        </AlertDescription>
                                    </Alert>
                                )}

                                {data.bill_type === 'stock' && (
                                    <Alert>
                                        <PackageCheck />
                                        <AlertTitle>
                                            Receipt matching
                                        </AlertTitle>
                                        <AlertDescription>
                                            {
                                                allocationSummary.filter(
                                                    (line) => line.complete,
                                                ).length
                                            }{' '}
                                            of {data.items.length} lines fully
                                            allocated. Price, VAT and freight
                                            variances are calculated on
                                            submission.
                                        </AlertDescription>
                                    </Alert>
                                )}

                                <div className="rounded-lg bg-muted p-3 text-xs leading-relaxed text-slate-600 dark:text-slate-300">
                                    Due {formatDate(derivedDueDate)} ·{' '}
                                    {data.payment_terms_days} day terms · NGN
                                </div>

                                <Button
                                    type="submit"
                                    className="w-full"
                                    size="lg"
                                    disabled={processing || !preview.valid}
                                >
                                    <Save className="size-4" />
                                    {processing
                                        ? 'Saving…'
                                        : isEditing
                                          ? 'Save draft changes'
                                          : 'Save supplier bill'}
                                </Button>
                                <p className="text-center text-xs text-slate-600 dark:text-slate-300">
                                    {isEditing
                                        ? 'Changes are audited and do not affect posted accounting.'
                                        : 'You can attach documents and submit for matching after saving.'}
                                </p>
                            </CardContent>
                        </Card>
                    </div>
                </form>
            </div>
        </>
    );
}

CreateBill.layout = (page: any) => (
    <AdminLayout title="Supplier Bill">{page}</AdminLayout>
);
