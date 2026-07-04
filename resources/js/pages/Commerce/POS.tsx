import React, { useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';

export default function POS() {
    const { products } = usePage().props;
    const [cart, setCart] = useState([]);

    const addToCart = (product) => {
        setCart(prev => {
            const existing = prev.find(i => i.id === product.id);
            if (existing) {
                return prev.map(i => i.id === product.id ? { ...i, qty: i.qty + 1 } : i);
            }
            return [...prev, { ...product, qty: 1 }];
        });
    };

    const checkout = () => {
        if (cart.length === 0) return alert('Cart is empty');
        const items = cart.map(i => ({ product_id: i.id, quantity: i.qty }));
        
        // Simulating checkout for member 1
        router.post('/commerce/pos/checkout', {
            member_id: 1, // Mocked for UI, ideally selected via a dropdown
            sale_type: 'CASH',
            payment_method: 'cash',
            items: items,
        }, {
            onSuccess: () => setCart([])
        });
    };

    return (
        <div className="min-h-screen bg-gray-50 p-8">
            <Head title="Point of Sale" />
            <h1 className="text-3xl font-bold mb-6 text-gray-800">Point of Sale</h1>

            <div className="flex gap-6">
                <div className="flex-1 grid grid-cols-3 gap-4">
                    {(products as any[]).map(product => (
                        <div key={product.id} className="bg-white p-4 rounded-lg shadow-sm border border-gray-100 cursor-pointer hover:border-blue-500" onClick={() => addToCart(product)}>
                            <div className="text-sm text-gray-500 mb-1">{product.sku}</div>
                            <h3 className="font-semibold text-lg">{product.name}</h3>
                            <div className="mt-2 text-blue-600 font-bold">₦{product.price}</div>
                            <div className="text-xs mt-2 bg-gray-100 px-2 py-1 rounded inline-block">Stock: {product.stock ?? 0}</div>
                        </div>
                    ))}
                </div>

                <div className="w-96 bg-white p-6 rounded-lg shadow-sm border border-gray-100">
                    <h2 className="text-xl font-bold mb-4 border-b pb-2">Current Cart</h2>
                    {cart.map((item: any) => (
                        <div key={item.id} className="flex justify-between items-center py-2 border-b">
                            <div>
                                <div className="font-medium">{item.name}</div>
                                <div className="text-sm text-gray-500">{item.qty} x ₦{item.price}</div>
                            </div>
                            <div className="font-bold">₦{item.qty * item.price}</div>
                        </div>
                    ))}

                    <div className="mt-6">
                        <div className="flex justify-between text-lg font-bold mb-4">
                            <span>Total</span>
                            <span>₦{cart.reduce((sum: number, i: any) => sum + (i.price * i.qty), 0)}</span>
                        </div>
                        <button onClick={checkout} className="w-full bg-blue-600 text-white py-3 rounded-lg font-bold hover:bg-blue-700">
                            Checkout
                        </button>
                    </div>
                </div>
            </div>
        </div>
    );
}
