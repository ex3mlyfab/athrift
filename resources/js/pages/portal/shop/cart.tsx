import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    Banknote,
    CreditCard,
    Landmark,
    Loader2,
    PiggyBank,
    ShoppingBag,
    Trash2,
    Truck,
    Wallet,
} from 'lucide-react';
import { useMemo, useState } from 'react';

interface CartProduct {
    id: string;
    name: string;
    price: number | string;
}

interface CartItem {
    product: CartProduct;
    quantity: number;
    unit_price: number;
    subtotal: number;
    stock: number | null;
}

interface SavingsAccountOption {
    id: string;
    plan: string | null;
    balance: number;
}

interface LoanProductOption {
    id: string;
    name: string;
    interest_rate: string;
    max_tenure_months: number;
    max_amount: string | null;
}

interface Props {
    items: CartItem[];
    subtotal: number;
    deliveryFee: number;
    cartCount: number;
    savingsAccounts: SavingsAccountOption[];
    loanProducts: LoanProductOption[];
}

const currency = new Intl.NumberFormat('en-NG', {
    style: 'currency',
    currency: 'NGN',
});

function newIdempotencyKey(): string {
    if (
        typeof crypto !== 'undefined' &&
        typeof crypto.randomUUID === 'function'
    ) {
        return crypto.randomUUID();
    }

    return `${Date.now()}-${Math.random().toString(16).slice(2)}`;
}

const paymentOptions = [
    {
        value: 'savings',
        label: 'Savings',
        description: 'Debit my savings account',
        icon: PiggyBank,
    },
    {
        value: 'transfer',
        label: 'Bank transfer',
        description: 'Confirm after payment',
        icon: Landmark,
    },
    {
        value: 'cash',
        label: 'Cash at pickup',
        description: 'Pay when you collect',
        icon: Banknote,
    },
    {
        value: 'loan',
        label: 'Item loan',
        description: 'Repay monthly',
        icon: Wallet,
    },
    {
        value: 'card',
        label: 'Card',
        description: 'Coming soon',
        icon: CreditCard,
    },
] as const;

export default function ShopCart({
    items,
    subtotal,
    deliveryFee,
    cartCount,
    savingsAccounts,
    loanProducts,
}: Props) {
    const [idempotencyKey, setIdempotencyKey] = useState(newIdempotencyKey());

    const { data, setData, post, processing, errors } = useForm({
        payment_method: savingsAccounts.length > 0 ? 'savings' : 'transfer',
        savings_account_id: savingsAccounts[0]?.id ?? '',
        loan_product_id: loanProducts[0]?.id ?? '',
        tenure_months: loanProducts[0]?.max_tenure_months
            ? String(Math.min(6, loanProducts[0].max_tenure_months))
            : '6',
        fulfilment_type: 'pickup',
        delivery_address: '',
        notes: '',
        idempotency_key: idempotencyKey,
    });
    const flashErrors = errors as unknown as Record<string, string>;

    const setQuantity = (productId: string, quantity: number) => {
        router.post(
            '/portal/shop/cart',
            { product_id: productId, quantity },
            { preserveScroll: true, preserveState: true },
        );
    };

    const removeItem = (productId: string) => {
        router.delete(`/portal/shop/cart/${productId}`, {
            preserveScroll: true,
        });
    };

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        post('/portal/shop/checkout', {
            onError: () => setIdempotencyKey(newIdempotencyKey()),
        });
    };

    const itemCount = useMemo(
        () => items.reduce((total, item) => total + item.quantity, 0),
        [items],
    );
    const selectedLoan = loanProducts.find(
        (product) => product.id === data.loan_product_id,
    );

    if (items.length === 0) {
        return (
            <>
                <Head title="Your cart" />
                <div className="mx-auto max-w-3xl px-4 py-16 text-center">
                    <ShoppingBag className="mx-auto size-14 text-slate-300" />
                    <h1 className="mt-4 text-2xl font-black text-slate-900">
                        Your cart is empty
                    </h1>
                    <p className="mt-2 text-sm text-slate-500">
                        Browse the cooperative shop and add something you need.
                    </p>
                    <Link
                        href="/portal/shop"
                        className="mt-6 inline-block rounded-xl bg-indigo-600 px-5 py-3 text-sm font-bold text-white hover:bg-indigo-700"
                    >
                        Go shopping
                    </Link>
                </div>
            </>
        );
    }

    return (
        <>
            <Head title="Checkout" />

            <div className="min-h-screen bg-slate-50 px-4 py-8 sm:px-8">
                <div className="mx-auto max-w-6xl">
                    <div className="mb-6 flex items-center justify-between">
                        <Link
                            href="/portal/shop"
                            className="flex items-center gap-2 text-sm font-semibold text-slate-600 hover:text-indigo-700"
                        >
                            <ArrowLeft className="size-4" /> Continue shopping
                        </Link>
                        <span className="rounded-full bg-white px-4 py-2 text-sm font-bold text-slate-700 ring-1 ring-slate-200">
                            {cartCount} item(s) in cart
                        </span>
                    </div>

                    <h1 className="text-3xl font-black tracking-tight text-slate-900">
                        Checkout
                    </h1>
                    <p className="mt-1 text-sm text-slate-500">
                        Prices and stock are verified against the store when you
                        place the order.
                    </p>

                    {(flashErrors.cart || flashErrors.checkout) && (
                        <div className="mt-5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-700">
                            {flashErrors.cart ?? flashErrors.checkout}
                        </div>
                    )}

                    <form
                        onSubmit={submit}
                        className="mt-6 grid gap-6 lg:grid-cols-[1.6fr_1fr]"
                    >
                        <div className="space-y-5">
                            <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                                <h2 className="text-sm font-black tracking-wide text-slate-500 uppercase">
                                    Items
                                </h2>
                                <ul className="mt-4 divide-y divide-slate-100">
                                    {items.map((item) => (
                                        <li
                                            key={item.product.id}
                                            className="flex flex-wrap items-center gap-4 py-4"
                                        >
                                            <div className="flex size-12 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600">
                                                <ShoppingBag className="size-5" />
                                            </div>
                                            <div className="min-w-0 flex-1">
                                                <p className="truncate text-sm font-bold text-slate-900">
                                                    {item.product.name}
                                                </p>
                                                <p className="text-xs text-slate-500">
                                                    {currency.format(
                                                        item.unit_price,
                                                    )}{' '}
                                                    each
                                                    {item.stock !== null &&
                                                        ` - ${item.stock} available`}
                                                </p>
                                            </div>
                                            <div className="flex items-center gap-2">
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        setQuantity(
                                                            item.product.id,
                                                            item.quantity - 1,
                                                        )
                                                    }
                                                    className="size-8 rounded-lg border border-slate-200 text-sm font-black text-slate-600 hover:border-indigo-300 hover:text-indigo-700"
                                                    aria-label="Decrease quantity"
                                                >
                                                    -
                                                </button>
                                                <span className="w-8 text-center text-sm font-bold text-slate-900">
                                                    {item.quantity}
                                                </span>
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        setQuantity(
                                                            item.product.id,
                                                            item.quantity + 1,
                                                        )
                                                    }
                                                    disabled={
                                                        item.stock !== null &&
                                                        item.quantity >=
                                                            item.stock
                                                    }
                                                    className="size-8 rounded-lg border border-slate-200 text-sm font-black text-slate-600 hover:border-indigo-300 hover:text-indigo-700 disabled:opacity-40"
                                                    aria-label="Increase quantity"
                                                >
                                                    +
                                                </button>
                                            </div>
                                            <span className="w-24 text-right text-sm font-black text-slate-900">
                                                {currency.format(item.subtotal)}
                                            </span>
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    removeItem(item.product.id)
                                                }
                                                className="rounded-lg p-2 text-slate-400 transition hover:bg-rose-50 hover:text-rose-600"
                                                aria-label="Remove item"
                                            >
                                                <Trash2 className="size-4" />
                                            </button>
                                        </li>
                                    ))}
                                </ul>
                            </section>

                            <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                                <h2 className="text-sm font-black tracking-wide text-slate-500 uppercase">
                                    Payment
                                </h2>
                                <div className="mt-4 grid gap-3 sm:grid-cols-2">
                                    {paymentOptions.map((option) => {
                                        const Icon = option.icon;
                                        const disabled =
                                            option.value === 'card' ||
                                            (option.value === 'loan' &&
                                                loanProducts.length === 0);

                                        return (
                                            <button
                                                type="button"
                                                key={option.value}
                                                disabled={disabled}
                                                onClick={() => {
                                                    const key =
                                                        newIdempotencyKey();
                                                    setData(
                                                        'payment_method',
                                                        option.value,
                                                    );
                                                    setIdempotencyKey(key);
                                                    setData(
                                                        'idempotency_key',
                                                        key,
                                                    );
                                                }}
                                                className={`flex items-start gap-3 rounded-xl border p-4 text-left transition ${
                                                    data.payment_method ===
                                                    option.value
                                                        ? 'border-indigo-500 bg-indigo-50 ring-2 ring-indigo-200'
                                                        : 'border-slate-200 bg-white hover:border-indigo-200'
                                                } ${disabled ? 'cursor-not-allowed opacity-40' : ''}`}
                                            >
                                                <Icon className="mt-0.5 size-5 text-indigo-600" />
                                                <span>
                                                    <span className="block text-sm font-bold text-slate-900">
                                                        {option.label}
                                                    </span>
                                                    <span className="block text-xs text-slate-500">
                                                        {option.description}
                                                    </span>
                                                </span>
                                            </button>
                                        );
                                    })}
                                </div>
                                {errors.payment_method && (
                                    <p className="mt-2 text-xs font-semibold text-rose-600">
                                        {errors.payment_method}
                                    </p>
                                )}

                                {data.payment_method === 'savings' && (
                                    <div className="mt-4">
                                        <label
                                            className="text-xs font-bold tracking-wide text-slate-500 uppercase"
                                            htmlFor="savings_account_id"
                                        >
                                            Pay from
                                        </label>
                                        <select
                                            id="savings_account_id"
                                            value={data.savings_account_id}
                                            onChange={(event) =>
                                                setData(
                                                    'savings_account_id',
                                                    event.target.value,
                                                )
                                            }
                                            className="mt-1 w-full rounded-xl border-slate-300 text-sm font-semibold focus:border-indigo-500 focus:ring-indigo-500"
                                        >
                                            {savingsAccounts.map((account) => (
                                                <option
                                                    key={account.id}
                                                    value={account.id}
                                                >
                                                    {account.plan ?? 'Savings'}{' '}
                                                    -{' '}
                                                    {currency.format(
                                                        account.balance,
                                                    )}
                                                </option>
                                            ))}
                                        </select>
                                        {savingsAccounts.length === 0 && (
                                            <p className="mt-2 text-xs font-semibold text-amber-700">
                                                You have no active savings
                                                account.
                                            </p>
                                        )}
                                    </div>
                                )}

                                {data.payment_method === 'loan' && (
                                    <div className="mt-4 grid gap-3 sm:grid-cols-2">
                                        <div>
                                            <label
                                                className="text-xs font-bold tracking-wide text-slate-500 uppercase"
                                                htmlFor="loan_product_id"
                                            >
                                                Loan product
                                            </label>
                                            <select
                                                id="loan_product_id"
                                                value={data.loan_product_id}
                                                onChange={(event) =>
                                                    setData(
                                                        'loan_product_id',
                                                        event.target.value,
                                                    )
                                                }
                                                className="mt-1 w-full rounded-xl border-slate-300 text-sm font-semibold focus:border-indigo-500 focus:ring-indigo-500"
                                            >
                                                {loanProducts.map((product) => (
                                                    <option
                                                        key={product.id}
                                                        value={product.id}
                                                    >
                                                        {product.name} (
                                                        {product.interest_rate}
                                                        %)
                                                    </option>
                                                ))}
                                            </select>
                                        </div>
                                        <div>
                                            <label
                                                className="text-xs font-bold tracking-wide text-slate-500 uppercase"
                                                htmlFor="tenure_months"
                                            >
                                                Tenure (months)
                                            </label>
                                            <input
                                                id="tenure_months"
                                                type="number"
                                                min={1}
                                                max={
                                                    selectedLoan?.max_tenure_months ??
                                                    12
                                                }
                                                value={data.tenure_months}
                                                onChange={(event) =>
                                                    setData(
                                                        'tenure_months',
                                                        event.target.value,
                                                    )
                                                }
                                                className="mt-1 w-full rounded-xl border-slate-300 text-sm font-semibold focus:border-indigo-500 focus:ring-indigo-500"
                                            />
                                        </div>
                                    </div>
                                )}

                                {data.payment_method === 'transfer' && (
                                    <p className="mt-4 rounded-xl bg-amber-50 px-4 py-3 text-xs font-semibold text-amber-800 ring-1 ring-amber-200">
                                        The order stays pending until staff
                                        confirm your transfer. Stock is
                                        allocated at confirmation.
                                    </p>
                                )}
                            </section>

                            <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                                <h2 className="text-sm font-black tracking-wide text-slate-500 uppercase">
                                    Fulfilment
                                </h2>
                                <div className="mt-4 flex gap-3">
                                    {(['pickup', 'delivery'] as const).map(
                                        (type) => (
                                            <button
                                                type="button"
                                                key={type}
                                                onClick={() =>
                                                    setData(
                                                        'fulfilment_type',
                                                        type,
                                                    )
                                                }
                                                className={`flex items-center gap-2 rounded-xl border px-4 py-3 text-sm font-bold capitalize transition ${
                                                    data.fulfilment_type ===
                                                    type
                                                        ? 'border-indigo-500 bg-indigo-50 text-indigo-700 ring-2 ring-indigo-200'
                                                        : 'border-slate-200 text-slate-600 hover:border-indigo-200'
                                                }`}
                                            >
                                                {type === 'delivery' ? (
                                                    <Truck className="size-4" />
                                                ) : (
                                                    <ShoppingBag className="size-4" />
                                                )}
                                                {type}
                                            </button>
                                        ),
                                    )}
                                </div>
                                {data.fulfilment_type === 'delivery' && (
                                    <div className="mt-4">
                                        <label
                                            className="text-xs font-bold tracking-wide text-slate-500 uppercase"
                                            htmlFor="delivery_address"
                                        >
                                            Delivery address
                                        </label>
                                        <textarea
                                            id="delivery_address"
                                            rows={3}
                                            value={data.delivery_address}
                                            onChange={(event) =>
                                                setData(
                                                    'delivery_address',
                                                    event.target.value,
                                                )
                                            }
                                            className="mt-1 w-full rounded-xl border-slate-300 text-sm focus:border-indigo-500 focus:ring-indigo-500"
                                            placeholder="House, street, city"
                                        />
                                        {errors.delivery_address && (
                                            <p className="mt-1 text-xs font-semibold text-rose-600">
                                                {errors.delivery_address}
                                            </p>
                                        )}
                                    </div>
                                )}
                                <div className="mt-4">
                                    <label
                                        className="text-xs font-bold tracking-wide text-slate-500 uppercase"
                                        htmlFor="notes"
                                    >
                                        Order note (optional)
                                    </label>
                                    <input
                                        id="notes"
                                        type="text"
                                        value={data.notes}
                                        onChange={(event) =>
                                            setData('notes', event.target.value)
                                        }
                                        className="mt-1 w-full rounded-xl border-slate-300 text-sm focus:border-indigo-500 focus:ring-indigo-500"
                                    />
                                </div>
                            </section>
                        </div>

                        <aside className="h-fit rounded-2xl border border-slate-200 bg-white p-5 shadow-sm lg:sticky lg:top-6">
                            <h2 className="text-sm font-black tracking-wide text-slate-500 uppercase">
                                Summary
                            </h2>
                            <dl className="mt-4 space-y-2 text-sm">
                                <div className="flex justify-between text-slate-600">
                                    <dt>Items ({itemCount})</dt>
                                    <dd className="font-semibold text-slate-900">
                                        {currency.format(subtotal)}
                                    </dd>
                                </div>
                                <div className="flex justify-between text-slate-600">
                                    <dt>Delivery</dt>
                                    <dd className="font-semibold text-slate-900">
                                        {data.fulfilment_type === 'delivery'
                                            ? currency.format(deliveryFee)
                                            : 'Pickup'}
                                    </dd>
                                </div>
                                <div className="flex justify-between border-t border-slate-100 pt-3 text-base">
                                    <dt className="font-bold text-slate-900">
                                        Total
                                    </dt>
                                    <dd className="font-black text-indigo-700">
                                        {currency.format(
                                            subtotal +
                                                (data.fulfilment_type ===
                                                'delivery'
                                                    ? deliveryFee
                                                    : 0),
                                        )}
                                    </dd>
                                </div>
                            </dl>

                            <button
                                type="submit"
                                disabled={
                                    processing ||
                                    (data.payment_method === 'savings' &&
                                        savingsAccounts.length === 0)
                                }
                                className="mt-5 flex w-full items-center justify-center gap-2 rounded-xl bg-indigo-600 px-5 py-3 text-sm font-bold text-white shadow-lg shadow-indigo-600/25 transition hover:bg-indigo-700 disabled:opacity-50"
                            >
                                {processing && (
                                    <Loader2 className="size-4 animate-spin" />
                                )}
                                Place order
                            </button>
                            <p className="mt-3 text-center text-[11px] text-slate-400">
                                You will see a receipt immediately after
                                checkout.
                            </p>
                        </aside>
                    </form>
                </div>
            </div>
        </>
    );
}
