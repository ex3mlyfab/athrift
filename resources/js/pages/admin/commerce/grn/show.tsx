import React from 'react';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, Link } from '@inertiajs/react';
import { index } from '@/actions/App/Http/Controllers/Commerce/GoodsReceivedNoteController';

export default function GRNShow({ grn }: any) {
    return (
        <>
            <Head title={`GRN ${grn.grn_number}`} />
            
            <div className="flex h-full flex-col">
                <header className="mb-8 flex justify-between items-center">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight text-gray-900">GRN {grn.grn_number}</h1>
                        <p className="mt-2 text-sm text-gray-600">
                            Supplier: {grn.supplier?.name} | Date: {new Date(grn.received_date).toLocaleDateString()}
                        </p>
                    </div>
                    <div>
                        <span className={`px-3 py-1 mr-4 text-sm font-semibold rounded-full ${
                            grn.status === 'confirmed' ? 'bg-green-100 text-green-800' : 'bg-yellow-100 text-yellow-800'
                        }`}>
                            {grn.status.toUpperCase()}
                        </span>
                    </div>
                </header>
                
                <div className="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                    <h2 className="text-lg font-bold mb-4 border-b pb-2">Items Received</h2>
                    <ul className="space-y-2 mb-6">
                        {grn.items.map((item: any) => (
                            <li key={item.id} className="flex justify-between text-sm">
                                <span>{item.product?.name} (x{item.quantity})</span>
                                <span className="font-medium text-gray-700">₦{item.unit_cost}</span>
                            </li>
                        ))}
                    </ul>
                    <Link href={index.url()} className="text-blue-600 hover:underline">
                        &larr; Back to GRNs
                    </Link>
                </div>
            </div>
        </>
    );
}


GRNShow.layout = (page: any) => (
    <AdminLayout title={`GRN ${grn.grn_number}}`}>
        {page}
    </AdminLayout>
);
