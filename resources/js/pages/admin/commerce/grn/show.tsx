import { Head, Link } from '@inertiajs/react';
import React from 'react';
import { index } from '@/actions/App/Http/Controllers/Commerce/GoodsReceivedNoteController';
import AdminLayout from '@/layouts/AdminLayout';

export default function GRNShow({ grn }: any) {
    return (
        <>
            <Head title={`GRN ${grn.grn_number}`} />

            <div className="flex h-full flex-col">
                <header className="mb-8 flex items-center justify-between">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight text-gray-900">
                            GRN {grn.grn_number}
                        </h1>
                        <p className="mt-2 text-sm text-gray-600">
                            Supplier: {grn.supplier?.name} | Date:{' '}
                            {new Date(grn.received_date).toLocaleDateString()}
                        </p>
                    </div>
                    <div>
                        <span
                            className={`mr-4 rounded-full px-3 py-1 text-sm font-semibold ${
                                grn.status === 'confirmed'
                                    ? 'bg-green-100 text-green-800'
                                    : 'bg-yellow-100 text-yellow-800'
                            }`}
                        >
                            {grn.status.toUpperCase()}
                        </span>
                    </div>
                </header>

                <div className="rounded-lg border border-gray-200 bg-white p-6 shadow-sm">
                    <h2 className="mb-4 border-b pb-2 text-lg font-bold">
                        Items Received
                    </h2>
                    <ul className="mb-6 space-y-2">
                        {grn.items.map((item: any) => (
                            <li
                                key={item.id}
                                className="flex justify-between text-sm"
                            >
                                <span>
                                    {item.product?.name} (x{item.quantity})
                                </span>
                                <span className="font-medium text-gray-700">
                                    ₦{item.unit_cost}
                                </span>
                            </li>
                        ))}
                    </ul>
                    <Link
                        href={index.url()}
                        className="text-blue-600 hover:underline"
                    >
                        &larr; Back to GRNs
                    </Link>
                </div>
            </div>
        </>
    );
}

GRNShow.layout = (page: any) => (
    <AdminLayout title="Goods Received Note">{page}</AdminLayout>
);
