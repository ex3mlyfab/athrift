import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Boxes,
    ClipboardList,
    PackageMinus,
    PackagePlus,
    TrendingDown,
} from 'lucide-react';
import { useState } from 'react';
import AdminLayout from '@/layouts/AdminLayout';

interface ProductRow {
    id: string;
    name: string;
    sku: string | null;
    total_stock: number | null;
    category: { name: string } | null;
    unit_of_measure: { symbol: string | null } | null;
}

interface Paginator {
    data: ProductRow[];
    links: { url: string | null; label: string; active: boolean }[];
    current_page: number;
    last_page: number;
    total: number;
}

interface AdjustmentRow {
    id: string;
    product: string | null;
    sku: string | null;
    quantity: number;
    reason: string | null;
    notes: string | null;
    actor: string | null;
    created_at: string | null;
}

interface Props {
    products: Paginator;
    adjustments: AdjustmentRow[];
    can: { adjust: boolean };
}

const REASONS = [
    { value: 'damage', label: 'Damage' },
    { value: 'theft', label: 'Theft / loss' },
    { value: 'expiry', label: 'Expiry' },
    { value: 'count_correction', label: 'Stock recount' },
    { value: 'transfer', label: 'Store transfer' },
    { value: 'write_off', label: 'Write-off' },
    { value: 'other', label: 'Other' },
];

function stockTone(stock: number): { label: string; className: string } {
    if (stock <= 0) {
        return { label: 'Out of stock', className: 'bg-red-100 text-red-700' };
    }

    if (stock <= 5) {
        return { label: 'Low stock', className: 'bg-amber-100 text-amber-800' };
    }

    return { label: 'In stock', className: 'bg-emerald-100 text-emerald-700' };
}

function AdjustForm({
    product,
    onClose,
}: {
    product: ProductRow;
    onClose: () => void;
}) {
    const { errors } = usePage().props as unknown as {
        errors: Record<string, string>;
    };
    const [quantity, setQuantity] = useState('1');
    const [reason, setReason] = useState('damage');
    const [note, setNote] = useState('');
    const [unitCost, setUnitCost] = useState('');
    const [processing, setProcessing] = useState(false);

    const signed = Number.parseInt(quantity || '0', 10) || 0;

    const submit = (event: React.FormEvent) => {
        event.preventDefault();

        if (signed === 0) {
            return;
        }

        setProcessing(true);
        router.post(
            '/admin/commerce/inventory/adjust',
            {
                product_id: product.id,
                quantity: signed,
                reason,
                note: note !== '' ? note : null,
                unit_cost:
                    signed > 0 && unitCost !== ''
                        ? Number.parseFloat(unitCost)
                        : null,
            },
            {
                preserveScroll: true,
                onSuccess: () => onClose(),
                onFinish: () => setProcessing(false),
            },
        );
    };

    return (
        <form
            onSubmit={submit}
            className="mt-3 space-y-3 rounded-lg border border-indigo-200 bg-indigo-50/40 p-4"
        >
            <div className="grid gap-3 sm:grid-cols-2">
                <label className="text-xs font-semibold text-slate-600">
                    Signed quantity
                    <input
                        type="number"
                        value={quantity}
                        onChange={(event) => setQuantity(event.target.value)}
                        className="mt-1 h-9 w-full rounded-lg border border-slate-300 bg-white px-2 text-sm text-slate-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/30 focus:outline-none"
                    />
                    <span className="mt-1 block font-normal text-slate-400">
                        Positive adds stock, negative removes it.
                    </span>
                </label>
                <label className="text-xs font-semibold text-slate-600">
                    Reason
                    <select
                        value={reason}
                        onChange={(event) => setReason(event.target.value)}
                        className="mt-1 h-9 w-full rounded-lg border border-slate-300 bg-white px-2 text-sm text-slate-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/30 focus:outline-none"
                    >
                        {REASONS.map((option) => (
                            <option key={option.value} value={option.value}>
                                {option.label}
                            </option>
                        ))}
                    </select>
                </label>
            </div>

            {signed > 0 && (
                <label className="block text-xs font-semibold text-slate-600">
                    Unit cost (optional)
                    <input
                        type="number"
                        min={0}
                        step="0.01"
                        value={unitCost}
                        onChange={(event) => setUnitCost(event.target.value)}
                        placeholder="Defaults to the latest known cost"
                        className="mt-1 h-9 w-full rounded-lg border border-slate-300 bg-white px-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/30 focus:outline-none"
                    />
                </label>
            )}

            <label className="block text-xs font-semibold text-slate-600">
                Note
                <input
                    type="text"
                    value={note}
                    onChange={(event) => setNote(event.target.value)}
                    maxLength={500}
                    placeholder="Optional context for the audit trail"
                    className="mt-1 h-9 w-full rounded-lg border border-slate-300 bg-white px-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/30 focus:outline-none"
                />
            </label>

            {errors.stock && (
                <p className="text-sm font-semibold text-red-700">
                    {errors.stock}
                </p>
            )}

            <div className="flex items-center justify-end gap-2">
                <button
                    type="button"
                    onClick={onClose}
                    className="inline-flex h-9 items-center justify-center rounded-lg border border-slate-300 bg-white px-3 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 focus-visible:ring-2 focus-visible:ring-slate-400 focus-visible:ring-offset-2 focus-visible:outline-none"
                >
                    Cancel
                </button>
                <button
                    type="submit"
                    disabled={processing || signed === 0}
                    className="inline-flex h-9 items-center justify-center gap-1.5 rounded-lg bg-indigo-600 px-3 text-xs font-semibold text-white transition hover:bg-indigo-700 focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 focus-visible:outline-none active:scale-[0.98] disabled:pointer-events-none disabled:opacity-60"
                >
                    Post adjustment
                </button>
            </div>
        </form>
    );
}

export default function Inventory({ products, adjustments, can }: Props) {
    const [openProduct, setOpenProduct] = useState<string | null>(null);

    const rows = products.data;
    const lowStock = rows.filter(
        (product) =>
            (product.total_stock ?? 0) > 0 && (product.total_stock ?? 0) <= 5,
    ).length;
    const outOfStock = rows.filter(
        (product) => (product.total_stock ?? 0) <= 0,
    ).length;

    return (
        <>
            <Head title="Inventory Stock Levels" />

            <div className="space-y-6">
                <header className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <p className="text-xs font-semibold tracking-wide text-indigo-600 uppercase">
                            Commerce
                        </p>
                        <h1 className="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">
                            Inventory
                        </h1>
                        <p className="mt-2 max-w-2xl text-sm leading-relaxed text-slate-600">
                            Stock on hand across active batches. Every manual
                            correction is posted to the ledger as an inventory
                            gain or shrinkage.
                        </p>
                    </div>
                    <Link
                        href="/admin/commerce/grn"
                        className="inline-flex h-10 items-center gap-2 rounded-lg border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 focus-visible:outline-none"
                    >
                        <ClipboardList className="h-4 w-4" /> Manage GRNs
                    </Link>
                </header>

                <div className="grid gap-4 sm:grid-cols-3">
                    <div className="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                        <p className="flex items-center gap-2 text-xs font-semibold tracking-wide text-slate-500 uppercase">
                            <Boxes className="h-4 w-4 text-indigo-600" />{' '}
                            Tracked products
                        </p>
                        <p className="mt-2 text-2xl font-bold text-slate-900">
                            {products.total}
                        </p>
                    </div>
                    <div className="rounded-xl border border-amber-200 bg-amber-50 p-4 shadow-sm">
                        <p className="flex items-center gap-2 text-xs font-semibold tracking-wide text-amber-700 uppercase">
                            <TrendingDown className="h-4 w-4" /> Low stock
                            (page)
                        </p>
                        <p className="mt-2 text-2xl font-bold text-amber-800">
                            {lowStock}
                        </p>
                    </div>
                    <div className="rounded-xl border border-red-200 bg-red-50 p-4 shadow-sm">
                        <p className="flex items-center gap-2 text-xs font-semibold tracking-wide text-red-700 uppercase">
                            <PackageMinus className="h-4 w-4" /> Out of stock
                            (page)
                        </p>
                        <p className="mt-2 text-2xl font-bold text-red-800">
                            {outOfStock}
                        </p>
                    </div>
                </div>

                <div className="overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm">
                    <table className="w-full min-w-[820px] text-left text-sm">
                        <thead className="border-b-2 border-slate-200 bg-slate-50 text-xs font-semibold tracking-wide text-slate-500 uppercase">
                            <tr>
                                <th className="px-4 py-3">SKU</th>
                                <th className="px-4 py-3">Product</th>
                                <th className="px-4 py-3">Category</th>
                                <th className="px-4 py-3 text-right">
                                    On hand
                                </th>
                                <th className="px-4 py-3">Status</th>
                                {can.adjust && (
                                    <th className="px-4 py-3 text-right">
                                        Actions
                                    </th>
                                )}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {rows.map((product) => {
                                const stock = product.total_stock ?? 0;
                                const tone = stockTone(stock);
                                const isOpen = openProduct === product.id;

                                return (
                                    <tr
                                        key={product.id}
                                        className="align-top transition hover:bg-slate-50"
                                    >
                                        <td className="px-4 py-3 font-medium text-slate-500">
                                            {product.sku ?? '—'}
                                        </td>
                                        <td className="px-4 py-3">
                                            <p className="font-semibold text-slate-900">
                                                {product.name}
                                            </p>
                                            {isOpen && (
                                                <AdjustForm
                                                    product={product}
                                                    onClose={() =>
                                                        setOpenProduct(null)
                                                    }
                                                />
                                            )}
                                        </td>
                                        <td className="px-4 py-3 text-slate-600">
                                            {product.category?.name ?? '—'}
                                        </td>
                                        <td className="px-4 py-3 text-right font-semibold text-slate-900">
                                            {stock}{' '}
                                            {product.unit_of_measure?.symbol ??
                                                ''}
                                        </td>
                                        <td className="px-4 py-3">
                                            <span
                                                className={`inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ${tone.className}`}
                                            >
                                                {tone.label}
                                            </span>
                                        </td>
                                        {can.adjust && (
                                            <td className="px-4 py-3 text-right">
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        setOpenProduct(
                                                            isOpen
                                                                ? null
                                                                : product.id,
                                                        )
                                                    }
                                                    className="inline-flex h-9 items-center justify-center gap-1.5 rounded-lg border border-indigo-300 bg-white px-3 text-xs font-semibold text-indigo-700 transition hover:bg-indigo-50 focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 focus-visible:outline-none active:scale-[0.98]"
                                                >
                                                    <PackagePlus className="h-3.5 w-3.5" />{' '}
                                                    Adjust
                                                </button>
                                            </td>
                                        )}
                                    </tr>
                                );
                            })}
                            {rows.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={can.adjust ? 6 : 5}
                                        className="px-4 py-12 text-center"
                                    >
                                        <Boxes className="mx-auto h-8 w-8 text-slate-300" />
                                        <p className="mt-2 font-semibold text-slate-700">
                                            No tracked products
                                        </p>
                                        <p className="mt-1 text-sm text-slate-500">
                                            Add products to inventory to see
                                            stock levels here.
                                        </p>
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>

                {products.last_page > 1 && (
                    <nav className="flex flex-wrap items-center justify-between gap-3 text-sm">
                        <p className="text-slate-500">
                            Page {products.current_page} of {products.last_page}{' '}
                            · {products.total} products
                        </p>
                        <div className="flex flex-wrap gap-1">
                            {products.links.map((link, index) =>
                                link.url ? (
                                    <Link
                                        key={index}
                                        href={link.url}
                                        className={`rounded-lg border px-3 py-1.5 font-medium ${
                                            link.active
                                                ? 'border-indigo-600 bg-indigo-600 text-white'
                                                : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50'
                                        }`}
                                        dangerouslySetInnerHTML={{
                                            __html: link.label,
                                        }}
                                    />
                                ) : (
                                    <span
                                        key={index}
                                        className="rounded-lg border border-slate-200 px-3 py-1.5 text-slate-400"
                                        dangerouslySetInnerHTML={{
                                            __html: link.label,
                                        }}
                                    />
                                ),
                            )}
                        </div>
                    </nav>
                )}

                <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                    <h2 className="text-base font-semibold text-slate-900">
                        Recent adjustments
                    </h2>
                    <ul className="mt-4 divide-y divide-slate-100">
                        {adjustments.map((row) => (
                            <li
                                key={row.id}
                                className="flex flex-wrap items-center justify-between gap-2 py-3 text-sm"
                            >
                                <div>
                                    <p className="font-semibold text-slate-900">
                                        {row.product ?? 'Product'}{' '}
                                        <span className="text-xs font-normal text-slate-500">
                                            {row.sku}
                                        </span>
                                    </p>
                                    <p className="text-xs text-slate-500">
                                        <span className="capitalize">
                                            {row.reason?.replaceAll('_', ' ')}
                                        </span>
                                        {row.notes ? ` · ${row.notes}` : ''}
                                        {row.actor ? ` · ${row.actor}` : ''}
                                    </p>
                                </div>
                                <div className="text-right">
                                    <p
                                        className={`font-bold ${row.quantity > 0 ? 'text-emerald-700' : 'text-red-700'}`}
                                    >
                                        {row.quantity > 0 ? '+' : ''}
                                        {row.quantity}
                                    </p>
                                    <p className="text-xs text-slate-400">
                                        {row.created_at
                                            ? new Date(
                                                  row.created_at,
                                              ).toLocaleString('en-NG')
                                            : ''}
                                    </p>
                                </div>
                            </li>
                        ))}
                        {adjustments.length === 0 && (
                            <li className="py-6 text-sm text-slate-500">
                                No manual adjustments recorded yet.
                            </li>
                        )}
                    </ul>
                </section>
            </div>
        </>
    );
}

Inventory.layout = (page: React.ReactNode) => (
    <AdminLayout title="Inventory & Stock">{page}</AdminLayout>
);
