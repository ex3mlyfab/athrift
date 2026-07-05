import AdminLayout from '@/Layouts/AdminLayout';
import { Head, usePage, router } from '@inertiajs/react';
import React, { useState } from 'react';

export default function Pos() {
    const { products } = usePage().props as any;
    const [cart, setCart] = useState<any[]>([]);

    const addToCart = (product: any) => {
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
        <>
            <Head title="Point of Sale" />
            <div className="flex h-full flex-col">
                <header className="mb-8">
                    <h1 className="text-3xl font-bold tracking-tight text-gray-900">Point of Sale (POS)</h1>
                    <p className="mt-2 text-sm text-gray-600">
                        Process cash and loan sales for cooperative members.
                    </p>
                </header>
                
                <div className="flex gap-6">
                    <div className="flex-1 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                        {(products as any[]).map(product => (
                            <div key={product.id} className="bg-white p-4 rounded-lg shadow-sm border border-gray-200 cursor-pointer hover:border-blue-500 transition-colors" onClick={() => addToCart(product)}>
                                <div className="text-sm text-gray-500 mb-1">{product.sku}</div>
                                <h3 className="font-semibold text-lg">{product.name}</h3>
                                <div className="mt-2 text-blue-600 font-bold">₦{product.price}</div>
                                <div className="text-xs mt-2 bg-gray-100 px-2 py-1 rounded inline-block">Stock: {product.stock ?? 0}</div>
                            </div>
                        ))}
                    </div>

                    <div className="w-96 bg-white p-6 rounded-lg shadow-sm border border-gray-200 h-fit sticky top-6">
                        <h2 className="text-xl font-bold mb-4 border-b pb-2">Current Cart</h2>
                        {cart.length === 0 ? (
                            <p className="text-gray-500 py-4 text-center">Your cart is empty.</p>
                        ) : (
                            cart.map((item: any) => (
                                <div key={item.id} className="flex justify-between items-center py-3 border-b border-gray-100">
                                    <div>
                                        <div className="font-medium text-gray-800">{item.name}</div>
                                        <div className="text-sm text-gray-500">{item.qty} x ₦{item.price}</div>
                                    </div>
                                    <div className="font-bold text-gray-800">₦{item.qty * item.price}</div>
                                </div>
                            ))
                        )}

                        <div className="mt-6 pt-4 border-t">
                            <div className="flex justify-between text-lg font-bold mb-4 text-gray-900">
                                <span>Total</span>
                                <span>₦{cart.reduce((sum: number, i: any) => sum + (i.price * i.qty), 0)}</span>
                            </div>
                            <button 
                                onClick={checkout} 
                                disabled={cart.length === 0}
                                className={`w-full py-3 rounded-lg font-bold text-white transition-colors ${cart.length === 0 ? 'bg-gray-400 cursor-not-allowed' : 'bg-blue-600 hover:bg-blue-700'}`}
                            >
                                Checkout
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </>
    );
}


Pos.layout = (page: any) => (
    <AdminLayout title="Point of Sale">
        {page}
    </AdminLayout>
);
