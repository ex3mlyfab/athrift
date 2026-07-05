import React from 'react';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, Link } from '@inertiajs/react';
import { create, show } from '@/actions/App/Http/Controllers/Commerce/GoodsReceivedNoteController';

export default function GRNIndex({ grns }: any) {
    return (
        <>
            <Head title="Goods Received Notes" />
            
            <div className="flex h-full flex-col">
                <header className="mb-8 flex justify-between items-center">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight text-gray-900">Goods Received Notes (GRN)</h1>
                        <p className="mt-2 text-sm text-gray-600">
                            Manage incoming goods from suppliers.
                        </p>
                    </div>
                    <Link href={create.url()} className="bg-emerald-600 text-white px-4 py-2 rounded-lg shadow hover:bg-emerald-700 transition-colors">
                        Create New GRN
                    </Link>
                </header>

                <div className="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
                    <table className="w-full text-left border-collapse">
                        <thead className="bg-gray-50 border-b border-gray-200">
                            <tr>
                                <th className="px-6 py-3 font-semibold text-gray-600 text-sm">GRN Number</th>
                                <th className="px-6 py-3 font-semibold text-gray-600 text-sm">Date</th>
                                <th className="px-6 py-3 font-semibold text-gray-600 text-sm">Supplier</th>
                                <th className="px-6 py-3 font-semibold text-gray-600 text-sm">Status</th>
                                <th className="px-6 py-3 font-semibold text-gray-600 text-sm text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-gray-100">
                            {grns.data.map((grn: any) => (
                                <tr key={grn.id} className="hover:bg-gray-50">
                                    <td className="px-6 py-4 font-medium">{grn.grn_number}</td>
                                    <td className="px-6 py-4 text-sm text-gray-600">{new Date(grn.received_date).toLocaleDateString()}</td>
                                    <td className="px-6 py-4 text-sm text-gray-600">{grn.supplier?.name}</td>
                                    <td className="px-6 py-4">
                                        <span className={`px-2 py-1 text-xs rounded-full ${
                                            grn.status === 'confirmed' ? 'bg-green-100 text-green-800' : 'bg-yellow-100 text-yellow-800'
                                        }`}>
                                            {grn.status.charAt(0).toUpperCase() + grn.status.slice(1)}
                                        </span>
                                    </td>
                                    <td className="px-6 py-4 text-right">
                                        <Link href={show.url(grn.id)} className="text-blue-600 hover:underline">
                                            View
                                        </Link>
                                    </td>
                                </tr>
                            ))}
                            {grns.data.length === 0 && (
                                <tr>
                                    <td colSpan={5} className="px-6 py-8 text-center text-gray-500">
                                        No Goods Received Notes found.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
            </div>
        </>
    );
}


GRNIndex.layout = (page: any) => (
    <AdminLayout title="Goods Received Notes">
        {page}
    </AdminLayout>
);
