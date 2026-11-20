import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Check, Package, ShoppingCart } from 'lucide-react';
import { useState } from 'react';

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

interface Props {
    product: ShopProduct;
    cartCount: number;
}

const currency = new Intl.NumberFormat('en-NG', {
    style: 'currency',
    currency: 'NGN',
});

export default function ShopProduct({ product, cartCount }: Props) {
    const maxQuantity =
        product.stock === null ? 99 : Math.min(product.stock, 99);
    const [quantity, setQuantity] = useState(1);
    const [added, setAdded] = useState(false);

    const addToCart = () => {
        router.post(
            '/portal/shop/cart',
            { product_id: product.id, quantity },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setAdded(true);
                    window.setTimeout(() => setAdded(false), 2500);
                },
            },
        );
    };

    return (
        <>
            <Head title={product.name} />

            <div className="min-h-screen bg-slate-50 px-4 py-8 sm:px-8">
                <div className="mx-auto max-w-5xl">
                    <div className="mb-6 flex items-center justify-between">
                        <Link
                            href="/portal/shop"
                            className="flex items-center gap-2 text-sm font-semibold text-slate-600 hover:text-indigo-700"
                        >
                            <ArrowLeft className="size-4" /> Back to shop
                        </Link>
                        <Link
                            href="/portal/shop/cart"
                            className="relative flex items-center gap-2 rounded-full bg-indigo-600 px-4 py-2 text-sm font-bold text-white hover:bg-indigo-700"
                        >
                            <ShoppingCart className="size-4" /> Cart
                            {cartCount > 0 && (
                                <span className="absolute -top-1 -right-1 flex size-5 items-center justify-center rounded-full bg-rose-500 text-[10px] font-black text-white ring-2 ring-white">
                                    {cartCount}
                                </span>
                            )}
                        </Link>
                    </div>

                    <div className="grid gap-8 overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm lg:grid-cols-2">
                        <div className="flex min-h-72 items-center justify-center bg-gradient-to-br from-indigo-100 via-violet-100 to-fuchsia-100">
                            <Package className="size-24 text-indigo-400" />
                        </div>

                        <div className="flex flex-col gap-4 p-8">
                            {product.category && (
                                <span className="w-fit rounded-full bg-indigo-50 px-3 py-1 text-xs font-bold tracking-wide text-indigo-700 uppercase">
                                    {product.category}
                                </span>
                            )}
                            <h1 className="text-3xl font-black tracking-tight text-slate-900">
                                {product.name}
                            </h1>
                            <p className="text-sm leading-relaxed text-slate-600">
                                {product.description ??
                                    'Quality product from the cooperative store.'}
                            </p>

                            <div className="flex flex-wrap items-center gap-2 text-xs font-semibold">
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
                                        ? 'Always available'
                                        : product.stock > 0
                                          ? `${product.stock} in stock`
                                          : 'Out of stock'}
                                </span>
                                {product.sku && (
                                    <span className="text-slate-400">
                                        SKU {product.sku}
                                    </span>
                                )}
                                {product.loan_eligible && (
                                    <span className="rounded-full bg-amber-100 px-2 py-0.5 font-bold text-amber-800">
                                        Can be bought on loan
                                    </span>
                                )}
                            </div>

                            <p className="text-3xl font-black text-slate-900">
                                {currency.format(product.price)}
                            </p>

                            <div className="mt-2 flex items-center gap-3">
                                <label
                                    className="text-sm font-semibold text-slate-700"
                                    htmlFor="quantity"
                                >
                                    Quantity
                                </label>
                                <input
                                    id="quantity"
                                    type="number"
                                    min={1}
                                    max={Math.max(maxQuantity, 1)}
                                    value={quantity}
                                    onChange={(event) =>
                                        setQuantity(
                                            Math.max(
                                                1,
                                                Math.min(
                                                    Number(
                                                        event.target.value,
                                                    ) || 1,
                                                    Math.max(maxQuantity, 1),
                                                ),
                                            ),
                                        )
                                    }
                                    className="w-20 rounded-lg border-slate-300 text-sm font-semibold text-slate-900 focus:border-indigo-500 focus:ring-indigo-500"
                                />
                            </div>

                            <button
                                type="button"
                                onClick={addToCart}
                                className="mt-2 flex items-center justify-center gap-2 rounded-xl bg-indigo-600 px-6 py-3 text-sm font-bold text-white shadow-lg shadow-indigo-600/25 transition hover:bg-indigo-700"
                            >
                                {added ? (
                                    <Check className="size-4" />
                                ) : (
                                    <ShoppingCart className="size-4" />
                                )}
                                {added
                                    ? 'Added to cart'
                                    : `Add to cart - ${currency.format(product.price * quantity)}`}
                            </button>

                            <p className="text-xs text-slate-400">
                                Pay with savings, transfer, or an approved item
                                loan at checkout.
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </>
    );
}
