import { Head, Link, useForm } from '@inertiajs/react';
import React from 'react';
import AdminLayout from '@/layouts/AdminLayout';
import { approve as approveRoute, index } from '@/routes/admin/uploads/tscc';

export default function Show({ upload, rows }: { upload: any; rows: any }) {
    const { post, processing } = useForm();

    const approve = () => {
        if (
            confirm(
                'Are you sure you want to approve this upload? This will process all pending rows and update member contributions.',
            )
        ) {
            post(approveRoute({ tsccUpload: upload.id }).url);
        }
    };

    return (
        <div className="py-12">
            <Head
                title={`TSCC Upload Details - ${upload.month} ${upload.year}`}
            />
            <div className="mx-auto max-w-7xl sm:px-6 lg:px-8">
                <div className="bg-white shadow-sm sm:rounded-lg">
                    <div className="border-b border-gray-200 bg-white p-6">
                        <div className="mb-6 flex items-center justify-between">
                            <div>
                                <h2 className="text-2xl font-semibold text-gray-800">
                                    TSCC Upload Details - {upload.month}{' '}
                                    {upload.year}
                                </h2>
                                <p className="mt-1 text-sm text-gray-500">
                                    Status:{' '}
                                    <span className="font-semibold">
                                        {upload.status}
                                    </span>{' '}
                                    | Uploaded By:{' '}
                                    <span className="font-semibold">
                                        {upload.uploader?.name || 'N/A'}
                                    </span>
                                </p>
                            </div>
                            <div className="flex space-x-4">
                                <Link
                                    href={index().url}
                                    className="rounded bg-gray-600 px-4 py-2 text-white hover:bg-gray-700"
                                >
                                    Back to List
                                </Link>
                                {upload.status === 'pending' && (
                                    <button
                                        onClick={approve}
                                        disabled={processing}
                                        className="rounded bg-green-600 px-4 py-2 text-white hover:bg-green-700 disabled:opacity-50"
                                    >
                                        {processing
                                            ? 'Approving...'
                                            : 'Approve & Process'}
                                    </button>
                                )}
                            </div>
                        </div>

                        <div className="mt-6 overflow-x-auto">
                            <table className="min-w-full divide-y divide-gray-200">
                                <thead className="bg-gray-50">
                                    <tr>
                                        <th className="px-6 py-3 text-left text-xs font-medium tracking-wider text-gray-500 uppercase">
                                            IPPIS No
                                        </th>
                                        <th className="px-6 py-3 text-left text-xs font-medium tracking-wider text-gray-500 uppercase">
                                            Name
                                        </th>
                                        <th className="px-6 py-3 text-left text-xs font-medium tracking-wider text-gray-500 uppercase">
                                            Amount
                                        </th>
                                        <th className="px-6 py-3 text-left text-xs font-medium tracking-wider text-gray-500 uppercase">
                                            Status
                                        </th>
                                        <th className="px-6 py-3 text-left text-xs font-medium tracking-wider text-gray-500 uppercase">
                                            Error
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-gray-200 bg-white">
                                    {rows.data.map((row: any) => (
                                        <tr key={row.id}>
                                            <td className="px-6 py-4 text-sm whitespace-nowrap text-gray-900">
                                                {row.ippis_no}
                                            </td>
                                            <td className="px-6 py-4 text-sm whitespace-nowrap text-gray-900">
                                                {row.name}
                                            </td>
                                            <td className="px-6 py-4 text-sm whitespace-nowrap text-gray-900">
                                                {row.amount}
                                            </td>
                                            <td className="px-6 py-4 text-sm whitespace-nowrap text-gray-900">
                                                <span
                                                    className={`inline-flex rounded-full px-2 text-xs leading-5 font-semibold ${
                                                        row.status ===
                                                        'processed'
                                                            ? 'bg-green-100 text-green-800'
                                                            : row.status ===
                                                                'failed'
                                                              ? 'bg-red-100 text-red-800'
                                                              : 'bg-yellow-100 text-yellow-800'
                                                    }`}
                                                >
                                                    {row.status}
                                                </span>
                                            </td>
                                            <td
                                                className="max-w-xs truncate px-6 py-4 text-sm text-red-600"
                                                title={row.error_message}
                                            >
                                                {row.error_message || '-'}
                                            </td>
                                        </tr>
                                    ))}
                                    {rows.data.length === 0 && (
                                        <tr>
                                            <td
                                                colSpan={5}
                                                className="px-6 py-4 text-center text-sm text-gray-500"
                                            >
                                                No rows found in this upload.
                                            </td>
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
                                        className={`mx-1 rounded border px-3 py-1 ${link.active ? 'bg-blue-600 text-white' : 'bg-white text-gray-700 hover:bg-gray-50'} ${!link.url ? 'cursor-not-allowed opacity-50' : ''}`}
                                        dangerouslySetInnerHTML={{
                                            __html: link.label,
                                        }}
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
    <AdminLayout title="TSCC Upload Details">{page}</AdminLayout>
);
