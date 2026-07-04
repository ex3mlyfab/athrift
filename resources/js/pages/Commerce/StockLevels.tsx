import React from 'react';
import { Head, usePage } from '@inertiajs/react';

export default function StockLevels() {
    const { products } = usePage().props as any;

    return (
        <div className="min-h-screen bg-gray-50 p-8">
            <Head title="Inventory Stock Levels" />
            
            <div className="flex justify-between items-center mb-6">
                <h1 className="text-3xl font-bold text-gray-800">Inventory Stock Levels</h1>
                <a href="/commerce/grn" className="bg-blue-600 text-white px-4 py-2 rounded shadow hover:bg-blue-700">Manage GRNs</a>
            </div>

            <div className="bg-white rounded-lg shadow-sm border border-gray-100 overflow-hidden">
                <table className="w-full text-left">
                    <thead className="bg-gray-50 border-b">
                        <tr>
                            <th className="px-6 py-3 font-semibold text-gray-600">SKU</th>
                            <th className="px-6 py-3 font-semibold text-gray-600">Product Name</th>
                            <th className="px-6 py-3 font-semibold text-gray-600">Category</th>
                            <th className="px-6 py-3 font-semibold text-gray-600 text-right">Current Stock</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-gray-100">
                        {products.data.map((product: any) => (
                            <tr key={product.id} className="hover:bg-gray-50">
                                <td className="px-6 py-4 text-sm text-gray-500">{product.sku}</td>
                                <td className="px-6 py-4 font-medium">{product.name}</td>
                                <td className="px-6 py-4 text-gray-600">{product.category?.name ?? '-'}</td>
                                <td className="px-6 py-4 text-right">
                                    <span className={`px-3 py-1 rounded-full text-sm font-bold ${
                                        product.total_stock <= 5 ? 'bg-red-100 text-red-700' : 'bg-green-100 text-green-700'
                                    }`}>
                                        {product.total_stock ?? 0} {product.unit_of_measure?.symbol}
                                    </span>
                                </td>
                            </tr>
                        ))}
                        {products.data.length === 0 && (
                            <tr>
                                <td colSpan={4} className="px-6 py-8 text-center text-gray-500">No tracked products found.</td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>
            
            {/* Simple pagination mock for UI demo */}
            <div className="mt-4 flex justify-between text-sm text-gray-500">
                <div>Showing page {products.current_page} of {products.last_page}</div>
            </div>
        </div>
    );
}
