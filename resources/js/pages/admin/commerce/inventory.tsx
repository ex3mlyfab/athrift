import AdminLayout from '@/Layouts/AdminLayout';
import { Head, usePage, Link } from '@inertiajs/react';
import React from 'react';
import { index } from '@/actions/App/Http/Controllers/Commerce/GoodsReceivedNoteController';

export default function Inventory() {
    const { products } = usePage().props as any;

    return (
        <>
            <Head title="Inventory Stock Levels" />
            
            <div className="flex h-full flex-col">
                <header className="mb-8 flex justify-between items-center">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight text-gray-900">Inventory Stock Levels</h1>
                        <p className="mt-2 text-sm text-gray-600">
                            Monitor stock levels and manage Goods Received Notes (GRNs).
                        </p>
                    </div>
                    <Link href={index.url()} className="bg-blue-600 text-white px-4 py-2 rounded-lg shadow hover:bg-blue-700 transition-colors">
                        Manage GRNs
                    </Link>
                </header>

                <div className="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
                    <table className="w-full text-left border-collapse">
                        <thead className="bg-gray-50 border-b border-gray-200">
                            <tr>
                                <th className="px-6 py-3 font-semibold text-gray-600 text-sm tracking-wider">SKU</th>
                                <th className="px-6 py-3 font-semibold text-gray-600 text-sm tracking-wider">Product Name</th>
                                <th className="px-6 py-3 font-semibold text-gray-600 text-sm tracking-wider">Category</th>
                                <th className="px-6 py-3 font-semibold text-gray-600 text-sm tracking-wider text-right">Current Stock</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-gray-100">
                            {products.data.map((product: any) => (
                                <tr key={product.id} className="hover:bg-gray-50 transition-colors">
                                    <td className="px-6 py-4 text-sm text-gray-500 font-medium">{product.sku}</td>
                                    <td className="px-6 py-4 font-semibold text-gray-800">{product.name}</td>
                                    <td className="px-6 py-4 text-gray-600 text-sm">{product.category?.name ?? '-'}</td>
                                    <td className="px-6 py-4 text-right">
                                        <span className={`px-3 py-1 rounded-full text-xs font-bold ${
                                            product.total_stock <= 5 ? 'bg-red-100 text-red-700' : 'bg-green-100 text-green-700'
                                        }`}>
                                            {product.total_stock ?? 0} {product.unit_of_measure?.symbol}
                                        </span>
                                    </td>
                                </tr>
                            ))}
                            {products.data.length === 0 && (
                                <tr>
                                    <td colSpan={4} className="px-6 py-8 text-center text-gray-500 bg-gray-50">
                                        No tracked products found. Add products to inventory to see them here.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
                
                <div className="mt-4 flex justify-between text-sm text-gray-500 items-center">
                    <div>Showing page <span className="font-medium text-gray-700">{products.current_page}</span> of <span className="font-medium text-gray-700">{products.last_page}</span></div>
                    {/* Add pagination links here if needed */}
                </div>
            </div>
        </>
    );
}


Inventory.layout = (page: any) => (
    <AdminLayout title="Inventory & Stock">
        {page}
    </AdminLayout>
);
