import { Head, Link, router } from '@inertiajs/react';
import { Package, Search, ShoppingCart, Sparkles } from 'lucide-react';

interface ShopProduct {
    id: string;
    name: string;
    description: string | null;
    sku: string | null;
    price: number;
    category: string | null;
    stock: number | null;
    loan_eligible: boolean;
    is_inventory_tracked: boolean;
}

interface Category {
    id: string;
    name: string;
}

interface Props {
    products: ShopProduct[];
    categories: Category[];
    filters: { q: string; category: string; max_price: string };
    cartCount: number;
}

const currency = new Intl.NumberFormat('en-NG', {
    style: 'currency',
    currency: 'NGN',
});

export default function ShopIndex({
    products,
    categories,
    filters,
    cartCount,
}: Props) {
    const addToCart = (product: ShopProduct) => {
        router.post(
            '/portal/shop/cart',
            { product_id: product.id, quantity: 1 },
            { preserveScroll: true },
        );
    };

    return (
        <>
            <Head title="Cooperative Shop" />

            <div className="min-h-screen bg-slate-50">
                <div className="bg-gradient-to-br from-indigo-700 via-violet-700 to-fuchsia-600 px-4 pt-10 pb-16 text-white sm:px-8">
                    <div className="mx-auto flex max-w-6xl flex-col gap-6">
                        <div className="flex flex-wrap items-center justify-between gap-4">
                            <div>
                                <p className="flex items-center gap-2 text-xs font-bold tracking-[0.2em] text-indigo-200 uppercase">
                                    <Sparkles className="size-4" /> Member
                                    marketplace
                                </p>
                                <h1 className="mt-2 text-3xl font-black tracking-tight sm:text-4xl">
                                    Shop with your cooperative
                                </h1>
                                <p className="mt-2 max-w-xl text-sm text-indigo-100">
                                    Pay from savings, use an approved loan, or
                                    reserve for pickup. Prices and stock are
                                    always live.
                                </p>
                            </div>

                            <div className="flex items-center gap-3">
                                <Link
                                    href="/portal/orders"
                                    className="rounded-full bg-white/15 px-4 py-2 text-sm font-semibold text-white ring-1 ring-white/30 backdrop-blur transition hover:bg-white/25"
                                >
                                    My orders
                                </Link>
                                <Link
                                    href="/portal/shop/cart"
                                    className="relative flex items-center gap-2 rounded-full bg-white px-4 py-2 text-sm font-bold text-indigo-700 shadow-lg shadow-indigo-900/20 transition hover:bg-indigo-50"
                                >
                                    <ShoppingCart className="size-4" />
                                    Cart
                                    {cartCount > 0 && (
                                        <span className="absolute -top-1 -right-1 flex size-6 items-center justify-center rounded-full bg-rose-500 text-xs font-black text-white ring-2 ring-white">
                                            {cartCount}
                                        </span>
                                    )}
                                </Link>
                            </div>
                        </div>

                        <form
                            method="get"
                            action="/portal/shop"
                            className="flex flex-col gap-3 rounded-2xl bg-white/10 p-3 ring-1 ring-white/25 backdrop-blur sm:flex-row"
                        >
                            <div className="relative flex-1">
                                <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-indigo-100" />
                                <input
                                    type="search"
                                    name="q"
                                    defaultValue={filters.q}
                                    placeholder="Search products or SKU"
                                    className="w-full rounded-xl border-0 bg-white/95 py-2.5 pr-3 pl-10 text-sm text-slate-900 placeholder:text-slate-400 focus:ring-2 focus:ring-white"
                                />
                            </div>
                            <select
                                name="category"
                                defaultValue={filters.category}
                                className="rounded-xl border-0 bg-white/95 py-2.5 pr-8 pl-3 text-sm font-medium text-slate-900 focus:ring-2 focus:ring-white"
                            >
                                <option value="">All categories</option>
                                {categories.map((category) => (
                                    <option
                                        key={category.id}
                                        value={category.id}
                                    >
                                        {category.name}
                                    </option>
                                ))}
                            </select>
                            <input
                                type="number"
                                name="max_price"
                                min="0"
                                step="100"
                                defaultValue={filters.max_price}
                                placeholder="Max price"
                                className="w-full rounded-xl border-0 bg-white/95 px-3 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 focus:ring-2 focus:ring-white sm:w-40"
                            />
                            <button
                                type="submit"
                                className="rounded-xl bg-slate-900 px-5 py-2.5 text-sm font-bold text-white transition hover:bg-slate-800"
                            >
                                Filter
                            </button>
                        </form>
                    </div>
                </div>

                <div className="mx-auto -mt-10 max-w-6xl px-4 pb-16 sm:px-8">
                    {products.length === 0 ? (
                        <div className="rounded-2xl border border-dashed border-slate-300 bg-white p-12 text-center shadow-sm">
                            <Package className="mx-auto size-10 text-slate-300" />
                            <p className="mt-3 text-base font-semibold text-slate-700">
                                No products match your filters
                            </p>
                            <p className="mt-1 text-sm text-slate-500">
                                Try a broader search or clear the filters.
                            </p>
                            <Link
                                href="/portal/shop"
                                className="mt-5 inline-block rounded-lg bg-indigo-600 px-4 py-2 text-sm font-bold text-white hover:bg-indigo-700"
                            >
                                Clear filters
                            </Link>
                        </div>
                    ) : (
                        <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                            {products.map((product) => (
                                <article
                                    key={product.id}
                                    className="group flex flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm transition hover:-translate-y-0.5 hover:border-indigo-300 hover:shadow-lg"
                                >
                                    <div className="flex h-32 items-center justify-center bg-gradient-to-br from-indigo-100 via-violet-100 to-fuchsia-100">
                                        <Package className="size-12 text-indigo-400 transition group-hover:scale-110" />
                                    </div>
                                    <div className="flex flex-1 flex-col gap-2 p-5">
                                        <div className="flex items-start justify-between gap-2">
                                            <h2 className="text-base leading-tight font-bold text-slate-900">
                                                {product.name}
                                            </h2>
                                            {product.category && (
                                                <span className="shrink-0 rounded-full bg-indigo-50 px-2 py-0.5 text-[10px] font-bold tracking-wide text-indigo-700 uppercase">
                                                    {product.category}
                                                </span>
                                            )}
                                        </div>
                                        <p className="line-clamp-2 text-sm text-slate-500">
                                            {product.description ??
                                                'Quality product from the cooperative store.'}
                                        </p>
                                        <div className="mt-1 flex items-center gap-2 text-xs font-semibold">
                                            <span
                                                className={
                                                    product.stock === null
                                                        ? 'text-emerald-600'
                                                        : product.stock > 0
                                                          ? 'text-emerald-600'
                                                          : 'text-rose-600'
                                                }
                                            >
                                                {product.stock === null
                                                    ? 'Available'
                                                    : product.stock > 0
                                                      ? `${product.stock} in stock`
                                                      : 'Out of stock'}
                                            </span>
                                            {product.loan_eligible && (
                                                <span className="rounded-full bg-amber-100 px-2 py-0.5 font-bold text-amber-800">
                                                    Loan eligible
                                                </span>
                                            )}
                                        </div>
                                        <div className="mt-auto flex items-center justify-between gap-3 pt-3">
                                            <span className="text-lg font-black text-slate-900">
                                                {currency.format(product.price)}
                                            </span>
                                            <div className="flex gap-2">
                                                <Link
                                                    href={`/portal/shop/${product.id}`}
                                                    className="rounded-lg border border-slate-200 px-3 py-2 text-xs font-bold text-slate-700 transition hover:border-indigo-300 hover:text-indigo-700"
                                                >
                                                    View
                                                </Link>
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        addToCart(product)
                                                    }
                                                    className="rounded-lg bg-indigo-600 px-3 py-2 text-xs font-bold text-white transition hover:bg-indigo-700"
                                                >
                                                    Add
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </article>
                            ))}
                        </div>
                    )}
                </div>
            </div>
        </>
    );
}
