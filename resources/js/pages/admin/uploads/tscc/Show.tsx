import React from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import { approve as approveRoute, index } from '@/routes/admin/uploads/tscc';
import AdminLayout from '@/layouts/AdminLayout';

export default function Show({ upload, rows }: { upload: any, rows: any }) {
    const { post, processing } = useForm();

    const approve = () => {
        if (confirm('Are you sure you want to approve this upload? This will process all pending rows and update member contributions.')) {
            post(approveRoute({ tsccUpload: upload.id }).url);
        }
    };

    return (
        <div className="py-12">
            <Head title={`TSCC Upload Details - ${upload.month} ${upload.year}`} />
            <div className="max-w-7xl mx-auto sm:px-6 lg:px-8">
                <div className="bg-white shadow-sm sm:rounded-lg">
                    <div className="p-6 bg-white border-b border-gray-200">
                        <div className="flex justify-between items-center mb-6">
                            <div>
                                <h2 className="text-2xl font-semibold text-gray-800">
                                    TSCC Upload Details - {upload.month} {upload.year}
                                </h2>
                                <p className="text-sm text-gray-500 mt-1">
                                    Status: <span className="font-semibold">{upload.status}</span> | 
                                    Uploaded By: <span className="font-semibold">{upload.uploader?.name || 'N/A'}</span>
                                </p>
                            </div>
                            <div className="flex space-x-4">
                                <Link
                                    href={index().url}
                                    className="px-4 py-2 bg-gray-600 text-white rounded hover:bg-gray-700"
                                >
                                    Back to List
                                </Link>
                                {upload.status === 'pending' && (
                                    <button
                                        onClick={approve}
                                        disabled={processing}
                                        className="px-4 py-2 bg-green-600 text-white rounded hover:bg-green-700 disabled:opacity-50"
                                    >
                                        {processing ? 'Approving...' : 'Approve & Process'}
                                    </button>
                                )}
                            </div>
                        </div>

                        <div className="overflow-x-auto mt-6">
                            <table className="min-w-full divide-y divide-gray-200">
                                <thead className="bg-gray-50">
                                    <tr>
                                        <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">IPPIS No</th>
                                        <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Name</th>
                                        <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Amount</th>
                                        <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                        <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Error</th>
                                    </tr>
                                </thead>
                                <tbody className="bg-white divide-y divide-gray-200">
                                    {rows.data.map((row: any) => (
                                        <tr key={row.id}>
                                            <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-900">{row.ippis_no}</td>
                                            <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-900">{row.name}</td>
                                            <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-900">{row.amount}</td>
                                            <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                                <span className={`px-2 inline-flex text-xs leading-5 font-semibold rounded-full ${
                                                    row.status === 'processed' ? 'bg-green-100 text-green-800' :
                                                    row.status === 'failed' ? 'bg-red-100 text-red-800' :
                                                    'bg-yellow-100 text-yellow-800'
                                                }`}>
                                                    {row.status}
                                                </span>
                                            </td>
                                            <td className="px-6 py-4 text-sm text-red-600 truncate max-w-xs" title={row.error_message}>
                                                {row.error_message || '-'}
                                            </td>
                                        </tr>
                                    ))}
                                    {rows.data.length === 0 && (
                                        <tr>
                                            <td colSpan={5} className="px-6 py-4 text-center text-sm text-gray-500">No rows found in this upload.</td>
                                        </tr>
                                    )}
                                </tbody>
                            </table>
                        </div>
                        
                        {/* Pagination links if needed */}
                        {rows.links && rows.links.length > 3 && (
                             <div className="mt-4 flex justify-center">
                                {rows.links.map((link: any, index: number) => (
                                    <Link
                                        key={index}
                                        href={link.url || '#'}
                                        className={`px-3 py-1 mx-1 border rounded ${link.active ? 'bg-blue-600 text-white' : 'bg-white text-gray-700 hover:bg-gray-50'} ${!link.url ? 'opacity-50 cursor-not-allowed' : ''}`}
                                        dangerouslySetInnerHTML={{ __html: link.label }}
                                    />
                                ))}
                             </div>
                        )}
                    </div>
                </div>
            </div>
        </div>
    );
}

Show.layout = (page: any) => (
    <AdminLayout title="TSCC Upload Details">
        {page}
    </AdminLayout>
);
