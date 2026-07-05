import React, { useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import AdminLayout from '@/layouts/AdminLayout';

export default function POS() {
    const { products, members } = usePage().props as any;
    const [cart, setCart] = useState<any[]>([]);
    
    // Customer State
    const [isWalkIn, setIsWalkIn] = useState(true);
    const [memberId, setMemberId] = useState('');
    const [customerName, setCustomerName] = useState('');
    const [customerPhone, setCustomerPhone] = useState('');
    
    // Payment State
    const [saleType, setSaleType] = useState('CASH');
    const [paymentMethod, setPaymentMethod] = useState('cash');

    const addToCart = (product: any) => {
        setCart(prev => {
            const existing = prev.find(i => i.id === product.id);
            if (existing) {
                return prev.map(i => i.id === product.id ? { ...i, qty: i.qty + 1 } : i);
            }
            return [...prev, { ...product, qty: 1 }];
        });
    };

    const removeFromCart = (productId: string) => {
        setCart(prev => prev.filter(i => i.id !== productId));
    };

    const updateQty = (productId: string, qty: number) => {
        if (qty <= 0) {
            removeFromCart(productId);
            return;
        }
        setCart(prev => prev.map(i => i.id === productId ? { ...i, qty } : i));
    };

    const checkout = () => {
        if (cart.length === 0) return alert('Cart is empty');
        if (!isWalkIn && !memberId) return alert('Please select a member');
        if (isWalkIn && saleType === 'LOAN') return alert('Loans can only be issued to registered members');

        const items = cart.map(i => ({ product_id: i.id, quantity: i.qty }));
        
        router.post('/commerce/pos/checkout', {
            is_walk_in: isWalkIn,
            member_id: !isWalkIn ? memberId : null,
            customer_name: isWalkIn ? customerName : null,
            customer_phone: isWalkIn ? customerPhone : null,
            sale_type: saleType,
            payment_method: saleType === 'CASH' ? paymentMethod : null,
            items: items,
        }, {
            onSuccess: () => {
                setCart([]);
                setCustomerName('');
                setCustomerPhone('');
            },
            preserveScroll: true
        });
    };

    const total = cart.reduce((sum: number, i: any) => sum + (i.price * i.qty), 0);

    return (
        <AdminLayout>
            <Head title="Point of Sale" />
            <div className="flex gap-6 h-[calc(100vh-8rem)]">
                {/* Product Grid */}
                <div className="flex-1 overflow-y-auto">
                    <h1 className="text-2xl font-bold mb-6 text-gray-800">Point of Sale</h1>
                    <div className="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4 pb-8">
                        {(products as any[]).map(product => (
                            <div key={product.id} className="bg-white p-4 rounded-xl shadow-sm border border-gray-100 cursor-pointer hover:border-blue-500 hover:shadow-md transition-all flex flex-col h-full" onClick={() => addToCart(product)}>
                                <div className="text-xs text-gray-400 mb-2 truncate">{product.sku}</div>
                                <h3 className="font-semibold text-gray-800 leading-tight flex-1">{product.name}</h3>
                                <div className="mt-4 flex items-center justify-between">
                                    <div className="text-blue-600 font-bold">₦{Number(product.price).toLocaleString()}</div>
                                    <div className="text-xs bg-gray-100 px-2 py-1 rounded-full text-gray-600">Stock: {product.stock ?? 0}</div>
                                </div>
                            </div>
                        ))}
                    </div>
                </div>

                {/* Sidebar Cart & Checkout */}
                <div className="w-[400px] bg-white rounded-xl shadow-sm border border-gray-200 flex flex-col overflow-hidden shrink-0">
                    {/* Customer Selection */}
                    <div className="p-4 border-b bg-gray-50">
                        <div className="flex bg-gray-200 p-1 rounded-lg mb-4">
                            <button
                                className={`flex-1 py-1.5 text-sm font-medium rounded-md transition-colors ${isWalkIn ? 'bg-white shadow-sm text-gray-900' : 'text-gray-500 hover:text-gray-700'}`}
                                onClick={() => { setIsWalkIn(true); setSaleType('CASH'); }}
                            >
                                Walk-in
                            </button>
                            <button
                                className={`flex-1 py-1.5 text-sm font-medium rounded-md transition-colors ${!isWalkIn ? 'bg-white shadow-sm text-gray-900' : 'text-gray-500 hover:text-gray-700'}`}
                                onClick={() => setIsWalkIn(false)}
                            >
                                Member
                            </button>
                        </div>

                        {isWalkIn ? (
                            <div className="space-y-3">
                                <div>
                                    <input type="text" placeholder="Customer Name (Optional)" className="w-full text-sm border-gray-300 rounded-lg focus:ring-blue-500 focus:border-blue-500" value={customerName} onChange={e => setCustomerName(e.target.value)} />
                                </div>
                                <div>
                                    <input type="text" placeholder="Phone Number (Optional)" className="w-full text-sm border-gray-300 rounded-lg focus:ring-blue-500 focus:border-blue-500" value={customerPhone} onChange={e => setCustomerPhone(e.target.value)} />
                                </div>
                            </div>
                        ) : (
                            <div className="space-y-3">
                                <select 
                                    className="w-full text-sm border-gray-300 rounded-lg focus:ring-blue-500 focus:border-blue-500"
                                    value={memberId}
                                    onChange={e => setMemberId(e.target.value)}
                                >
                                    <option value="">-- Select Member --</option>
                                    {members?.map((m: any) => (
                                        <option key={m.id} value={m.id}>{m.name}</option>
                                    ))}
                                </select>
                            </div>
                        )}
                    </div>

                    {/* Cart Items */}
                    <div className="flex-1 overflow-y-auto p-4 bg-gray-50">
                        {cart.length === 0 ? (
                            <div className="h-full flex items-center justify-center text-gray-400 text-sm">
                                Cart is empty
                            </div>
                        ) : (
                            <div className="space-y-3">
                                {cart.map((item: any) => (
                                    <div key={item.id} className="flex gap-3 bg-white p-3 rounded-lg border border-gray-100 shadow-sm">
                                        <div className="flex-1">
                                            <div className="font-medium text-sm text-gray-800 leading-tight mb-1">{item.name}</div>
                                            <div className="text-blue-600 font-semibold text-sm">₦{Number(item.price).toLocaleString()}</div>
                                        </div>
                                        <div className="flex flex-col items-end justify-between">
                                            <button onClick={() => removeFromCart(item.id)} className="text-gray-400 hover:text-red-500 transition-colors">
                                                <svg xmlns="http://www.w3.org/2000/svg" className="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                                                    <path fillRule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clipRule="evenodd" />
                                                </svg>
                                            </button>
                                            <div className="flex items-center gap-2 mt-2 bg-gray-100 rounded-md">
                                                <button onClick={() => updateQty(item.id, item.qty - 1)} className="px-2 py-1 text-gray-500 hover:text-gray-700 hover:bg-gray-200 rounded-l-md transition-colors">-</button>
                                                <span className="text-sm font-medium w-4 text-center">{item.qty}</span>
                                                <button onClick={() => updateQty(item.id, item.qty + 1)} className="px-2 py-1 text-gray-500 hover:text-gray-700 hover:bg-gray-200 rounded-r-md transition-colors">+</button>
                                            </div>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>

                    {/* Checkout Section */}
                    <div className="p-4 border-t bg-white">
                        <div className="space-y-4 mb-4">
                            <div>
                                <label className="block text-xs font-medium text-gray-700 mb-1">Sale Type</label>
                                <select 
                                    className="w-full text-sm border-gray-300 rounded-lg focus:ring-blue-500 focus:border-blue-500 disabled:opacity-50 disabled:bg-gray-100"
                                    value={saleType}
                                    onChange={e => setSaleType(e.target.value)}
                                >
                                    <option value="CASH">Cash</option>
                                    <option value="LOAN" disabled={isWalkIn}>Loan {isWalkIn && '(Members Only)'}</option>
                                </select>
                            </div>
                            
                            {saleType === 'CASH' && (
                                <div>
                                    <label className="block text-xs font-medium text-gray-700 mb-1">Payment Method</label>
                                    <select 
                                        className="w-full text-sm border-gray-300 rounded-lg focus:ring-blue-500 focus:border-blue-500"
                                        value={paymentMethod}
                                        onChange={e => setPaymentMethod(e.target.value)}
                                    >
                                        <option value="cash">Cash</option>
                                        <option value="transfer">Bank Transfer</option>
                                        <option value="wallet" disabled={isWalkIn}>Wallet {isWalkIn && '(Members Only)'}</option>
                                    </select>
                                </div>
                            )}
                        </div>

                        <div className="flex justify-between items-center mb-4 pt-4 border-t border-dashed">
                            <span className="text-gray-600 font-medium">Total</span>
                            <span className="text-2xl font-bold text-gray-900">₦{total.toLocaleString()}</span>
                        </div>
                        
                        <button 
                            onClick={checkout} 
                            disabled={cart.length === 0}
                            className="w-full bg-blue-600 text-white py-3.5 rounded-xl font-bold hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed transition-all shadow-sm active:scale-[0.98]"
                        >
                            Process Sale
                        </button>
                    </div>
                </div>
            </div>
        </AdminLayout>
    );
}
