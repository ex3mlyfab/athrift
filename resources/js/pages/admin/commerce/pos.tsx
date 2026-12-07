import { Head, usePage, router } from '@inertiajs/react';
import React, { useState } from 'react';
import { checkout as checkoutRoute } from '@/actions/App/Http/Controllers/Commerce/POSController';
import AdminLayout from '@/layouts/AdminLayout';

function newIdempotencyKey(): string {
    if (
        typeof crypto !== 'undefined' &&
        typeof crypto.randomUUID === 'function'
    ) {
        return crypto.randomUUID();
    }

    return `${Date.now()}-${Math.random().toString(16).slice(2)}`;
}

export default function POS() {
    const {
        products = [],
        members = [],
        loanProducts = [],
    } = usePage<{
        products?: any[];
        members?: any[];
        loanProducts?: any[];
    }>().props;
    const [cart, setCart] = useState<any[]>([]);

    // Customer State
    const [isWalkIn, setIsWalkIn] = useState(true);
    const [memberId, setMemberId] = useState('');
    const [customerName, setCustomerName] = useState('');
    const [customerPhone, setCustomerPhone] = useState('');

    // Payment State
    const [saleType, setSaleType] = useState('CASH');
    const [paymentMethod, setPaymentMethod] = useState('cash');
    const [loanProductId, setLoanProductId] = useState('');
    const [tenureMonths, setTenureMonths] = useState('');
    const [idempotencyKey, setIdempotencyKey] = useState(newIdempotencyKey());

    const addToCart = (product: any) => {
        setCart((prev) => {
            const existing = prev.find((i) => i.id === product.id);

            if (existing) {
                return prev.map((i) =>
                    i.id === product.id ? { ...i, qty: i.qty + 1 } : i,
                );
            }

            return [...prev, { ...product, qty: 1 }];
        });
    };

    const removeFromCart = (productId: string) => {
        setCart((prev) => prev.filter((i) => i.id !== productId));
    };

    const updateQty = (productId: string, qty: number) => {
        if (qty <= 0) {
            removeFromCart(productId);

            return;
        }

        setCart((prev) =>
            prev.map((i) => (i.id === productId ? { ...i, qty } : i)),
        );
    };

    const checkout = () => {
        if (cart.length === 0) {
            return alert('Cart is empty');
        }

        if (!isWalkIn && !memberId) {
            return alert('Please select a member');
        }

        if (isWalkIn && (saleType === 'LOAN' || saleType === 'CREDIT')) {
            return alert(
                'Loan and credit sales can only be issued to registered members',
            );
        }

        if (saleType === 'LOAN' && (!loanProductId || !tenureMonths)) {
            return alert('Select a loan product and repayment tenure');
        }

        const items = cart.map((i) => ({ product_id: i.id, quantity: i.qty }));

        router.post(
            checkoutRoute.url(),
            {
                is_walk_in: isWalkIn,
                member_id: !isWalkIn ? memberId : null,
                customer_name: isWalkIn ? customerName : null,
                customer_phone: isWalkIn ? customerPhone : null,
                sale_type: saleType,
                payment_method: saleType === 'CASH' ? paymentMethod : null,
                loan_product_id: saleType === 'LOAN' ? loanProductId : null,
                tenure_months:
                    saleType === 'LOAN' ? Number(tenureMonths) : null,
                idempotency_key: idempotencyKey,
                items: items,
            },
            {
                onSuccess: () => {
                    setCart([]);
                    setIdempotencyKey(newIdempotencyKey());
                    setCustomerName('');
                    setCustomerPhone('');
                    setLoanProductId('');
                    setTenureMonths('');
                },
                preserveScroll: true,
            },
        );
    };

    const total = cart.reduce(
        (sum: number, i: any) => sum + i.price * i.qty,
        0,
    );

    return (
        <>
            <Head title="Point of Sale" />
            <div className="flex h-[calc(100vh-8rem)] gap-6">
                {/* Product Grid */}
                <div className="flex-1 overflow-y-auto">
                    <h1 className="mb-6 text-2xl font-bold text-gray-800">
                        Point of Sale
                    </h1>
                    <div className="grid grid-cols-2 gap-4 pb-8 md:grid-cols-3 lg:grid-cols-4">
                        {products.map((product) => (
                            <div
                                key={product.id}
                                className="flex h-full cursor-pointer flex-col rounded-xl border border-gray-100 bg-white p-4 shadow-sm transition-all hover:border-blue-500 hover:shadow-md"
                                onClick={() => addToCart(product)}
                            >
                                <div className="mb-2 truncate text-xs text-gray-400">
                                    {product.sku}
                                </div>
                                <h3 className="flex-1 leading-tight font-semibold text-gray-800">
                                    {product.name}
                                </h3>
                                <div className="mt-4 flex items-center justify-between">
                                    <div className="font-bold text-blue-600">
                                        ₦
                                        {Number(product.price).toLocaleString()}
                                    </div>
                                    <div className="rounded-full bg-gray-100 px-2 py-1 text-xs text-gray-600">
                                        Stock: {product.stock ?? 0}
                                    </div>
                                </div>
                            </div>
                        ))}
                        {products.length === 0 && (
                            <div
                                role="status"
                                className="col-span-full rounded-xl border border-dashed border-gray-300 bg-white p-8 text-center text-sm text-gray-600"
                            >
                                No active products are available.
                            </div>
                        )}
                    </div>
                </div>

                {/* Sidebar Cart & Checkout */}
                <div className="flex w-[400px] shrink-0 flex-col overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                    {/* Customer Selection */}
                    <div className="border-b bg-gray-50 p-4">
                        <div className="mb-4 flex rounded-lg bg-gray-200 p-1">
                            <button
                                className={`flex-1 rounded-md py-1.5 text-sm font-medium transition-colors ${isWalkIn ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500 hover:text-gray-700'}`}
                                onClick={() => {
                                    setIsWalkIn(true);
                                    setSaleType('CASH');
                                }}
                            >
                                Walk-in
                            </button>
                            <button
                                className={`flex-1 rounded-md py-1.5 text-sm font-medium transition-colors ${!isWalkIn ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500 hover:text-gray-700'}`}
                                onClick={() => setIsWalkIn(false)}
                            >
                                Member
                            </button>
                        </div>

                        {isWalkIn ? (
                            <div className="space-y-3">
                                <div>
                                    <input
                                        type="text"
                                        placeholder="Customer Name (Optional)"
                                        className="w-full rounded-lg border-gray-300 text-sm focus:border-blue-500 focus:ring-blue-500"
                                        value={customerName}
                                        onChange={(e) =>
                                            setCustomerName(e.target.value)
                                        }
                                    />
                                </div>
                                <div>
                                    <input
                                        type="text"
                                        placeholder="Phone Number (Optional)"
                                        className="w-full rounded-lg border-gray-300 text-sm focus:border-blue-500 focus:ring-blue-500"
                                        value={customerPhone}
                                        onChange={(e) =>
                                            setCustomerPhone(e.target.value)
                                        }
                                    />
                                </div>
                            </div>
                        ) : (
                            <div className="space-y-3">
                                <select
                                    className="w-full rounded-lg border-gray-300 text-sm focus:border-blue-500 focus:ring-blue-500"
                                    value={memberId}
                                    onChange={(e) =>
                                        setMemberId(e.target.value)
                                    }
                                >
                                    <option value="">
                                        -- Select Member --
                                    </option>
                                    {members.map((m: any) => (
                                        <option key={m.id} value={m.id}>
                                            {m.name}
                                        </option>
                                    ))}
                                </select>
                            </div>
                        )}
                    </div>

                    {/* Cart Items */}
                    <div className="flex-1 overflow-y-auto bg-gray-50 p-4">
                        {cart.length === 0 ? (
                            <div className="flex h-full items-center justify-center text-sm text-gray-400">
                                Cart is empty
                            </div>
                        ) : (
                            <div className="space-y-3">
                                {cart.map((item: any) => (
                                    <div
                                        key={item.id}
                                        className="flex gap-3 rounded-lg border border-gray-100 bg-white p-3 shadow-sm"
                                    >
                                        <div className="flex-1">
                                            <div className="mb-1 text-sm leading-tight font-medium text-gray-800">
                                                {item.name}
                                            </div>
                                            <div className="text-sm font-semibold text-blue-600">
                                                ₦
                                                {Number(
                                                    item.price,
                                                ).toLocaleString()}
                                            </div>
                                        </div>
                                        <div className="flex flex-col items-end justify-between">
                                            <button
                                                onClick={() =>
                                                    removeFromCart(item.id)
                                                }
                                                className="text-gray-400 transition-colors hover:text-red-500"
                                            >
                                                <svg
                                                    xmlns="http://www.w3.org/2000/svg"
                                                    className="h-4 w-4"
                                                    viewBox="0 0 20 20"
                                                    fill="currentColor"
                                                >
                                                    <path
                                                        fillRule="evenodd"
                                                        d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z"
                                                        clipRule="evenodd"
                                                    />
                                                </svg>
                                            </button>
                                            <div className="mt-2 flex items-center gap-2 rounded-md bg-gray-100">
                                                <button
                                                    onClick={() =>
                                                        updateQty(
                                                            item.id,
                                                            item.qty - 1,
                                                        )
                                                    }
                                                    className="rounded-l-md px-2 py-1 text-gray-500 transition-colors hover:bg-gray-200 hover:text-gray-700"
                                                >
                                                    -
                                                </button>
                                                <span className="w-4 text-center text-sm font-medium">
                                                    {item.qty}
                                                </span>
                                                <button
                                                    onClick={() =>
                                                        updateQty(
                                                            item.id,
                                                            item.qty + 1,
                                                        )
                                                    }
                                                    className="rounded-r-md px-2 py-1 text-gray-500 transition-colors hover:bg-gray-200 hover:text-gray-700"
                                                >
                                                    +
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>

                    {/* Checkout Section */}
                    <div className="border-t bg-white p-4">
                        <div className="mb-4 space-y-4">
                            <div>
                                <label className="mb-1 block text-xs font-medium text-gray-700">
                                    Sale Type
                                </label>
                                <select
                                    className="w-full rounded-lg border-gray-300 text-sm focus:border-blue-500 focus:ring-blue-500 disabled:bg-gray-100 disabled:opacity-50"
                                    value={saleType}
                                    onChange={(e) =>
                                        setSaleType(e.target.value)
                                    }
                                >
                                    <option value="CASH">Cash</option>
                                    <option value="LOAN" disabled={isWalkIn}>
                                        Loan {isWalkIn && '(Members Only)'}
                                    </option>
                                    <option value="CREDIT" disabled={isWalkIn}>
                                        Credit {isWalkIn && '(Members Only)'}
                                    </option>
                                </select>
                            </div>

                            {saleType === 'CREDIT' && (
                                <div className="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800">
                                    Charged to the member receivable and
                                    collected later.
                                </div>
                            )}

                            {saleType === 'CASH' && (
                                <div>
                                    <label className="mb-1 block text-xs font-medium text-gray-700">
                                        Payment Method
                                    </label>
                                    <select
                                        className="w-full rounded-lg border-gray-300 text-sm focus:border-blue-500 focus:ring-blue-500"
                                        value={paymentMethod}
                                        onChange={(e) =>
                                            setPaymentMethod(e.target.value)
                                        }
                                    >
                                        <option value="cash">Cash</option>
                                        <option value="transfer">
                                            Bank Transfer
                                        </option>
                                        <option value="card">Card</option>
                                    </select>
                                </div>
                            )}

                            {saleType === 'LOAN' && (
                                <div className="space-y-3">
                                    <div>
                                        <label className="mb-1 block text-xs font-medium text-gray-700">
                                            Loan Product
                                        </label>
                                        <select
                                            className="w-full rounded-lg border-gray-300 text-sm focus:border-blue-500 focus:ring-blue-500"
                                            value={loanProductId}
                                            onChange={(e) =>
                                                setLoanProductId(e.target.value)
                                            }
                                        >
                                            <option value="">
                                                -- Select Loan Product --
                                            </option>
                                            {loanProducts.map((product) => (
                                                <option
                                                    key={product.id}
                                                    value={product.id}
                                                >
                                                    {product.name} (
                                                    {product.interest_rate}%
                                                    one-time)
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                    <div>
                                        <label className="mb-1 block text-xs font-medium text-gray-700">
                                            Tenure (months)
                                        </label>
                                        <input
                                            type="number"
                                            min={1}
                                            className="w-full rounded-lg border-gray-300 text-sm focus:border-blue-500 focus:ring-blue-500"
                                            value={tenureMonths}
                                            onChange={(e) =>
                                                setTenureMonths(e.target.value)
                                            }
                                            placeholder="e.g. 6"
                                        />
                                    </div>
                                </div>
                            )}
                        </div>

                        <div className="mb-4 flex items-center justify-between border-t border-dashed pt-4">
                            <span className="font-medium text-gray-600">
                                Total
                            </span>
                            <span className="text-2xl font-bold text-gray-900">
                                ₦{total.toLocaleString()}
                            </span>
                        </div>

                        <button
                            onClick={checkout}
                            disabled={cart.length === 0}
                            className="w-full rounded-xl bg-blue-600 py-3.5 font-bold text-white shadow-sm transition-all hover:bg-blue-700 active:scale-[0.98] disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            Process Sale
                        </button>
                    </div>
                </div>
            </div>
        </>
    );
}

POS.layout = (page: React.ReactNode) => <AdminLayout>{page}</AdminLayout>;
