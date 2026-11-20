import { Head, Link, useForm, router } from '@inertiajs/react';
import React, { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogFooter,
} from '@/components/ui/dialog';
import AdminLayout from '@/layouts/AdminLayout';
import { store, index, template, show } from '@/routes/admin/uploads/tscc';

export default function Index({ uploads }: { uploads: any }) {
    const [showModal, setShowModal] = useState(false);

    const { data, setData, post, processing, errors, reset } = useForm({
        month: '',
        year: new Date().getFullYear().toString(),
        file: null as File | null,
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post(store().url, {
            onSuccess: () => {
                setShowModal(false);
                reset();
            },
        });
    };

    const handleFilter = (e: React.FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        const formData = new FormData(e.currentTarget);
        const searchMonth = formData.get('search_month') as string;
        const searchYear = formData.get('search_year') as string;

        router.get(
            index().url,
            {
                month: searchMonth,
                year: searchYear,
            },
            { preserveState: true },
        );
    };

    return (
        <div className="py-12">
            <Head title="TSCC Uploads" />
            <div className="mx-auto max-w-7xl sm:px-6 lg:px-8">
                <div className="bg-white shadow-sm sm:rounded-lg">
                    <div className="border-b border-gray-200 bg-white p-6">
                        <div className="mb-6 flex items-center justify-between">
                            <h2 className="text-2xl font-semibold text-gray-800">
                                TSCC Uploads
                            </h2>
                            <div className="flex space-x-4">
                                <a
                                    href={template().url}
                                    className="rounded bg-gray-600 px-4 py-2 text-white hover:bg-gray-700"
                                >
                                    Download Template
                                </a>
                                <Button onClick={() => setShowModal(true)}>
                                    TSCC Upload
                                </Button>
                            </div>
                        </div>

                        <form
                            onSubmit={handleFilter}
                            className="mb-6 flex items-end space-x-4"
                        >
                            <div>
                                <label className="block text-sm font-medium text-gray-700">
                                    Month
                                </label>
                                <select
                                    name="search_month"
                                    className="focus:ring-opacity-50 mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200"
                                >
                                    <option value="">All</option>
                                    <option value="January">January</option>
                                    <option value="February">February</option>
                                    <option value="March">March</option>
                                    {/* ... other months */}
                                    <option value="December">December</option>
                                </select>
                            </div>
                            <div>
                                <label className="block text-sm font-medium text-gray-700">
                                    Year
                                </label>
                                <input
                                    type="number"
                                    name="search_year"
                                    className="focus:ring-opacity-50 mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200"
                                />
                            </div>
                            <button
                                type="submit"
                                className="rounded bg-indigo-600 px-4 py-2 text-white hover:bg-indigo-700"
                            >
                                Filter
                            </button>
                        </form>

                        <div className="overflow-x-auto">
                            <table className="min-w-full divide-y divide-gray-200">
                                <thead className="bg-gray-50">
                                    <tr>
                                        <th className="px-6 py-3 text-left text-xs font-medium tracking-wider text-gray-500 uppercase">
                                            Month / Year
                                        </th>
                                        <th className="px-6 py-3 text-left text-xs font-medium tracking-wider text-gray-500 uppercase">
                                            Uploader
                                        </th>
                                        <th className="px-6 py-3 text-left text-xs font-medium tracking-wider text-gray-500 uppercase">
                                            Approver
                                        </th>
                                        <th className="px-6 py-3 text-left text-xs font-medium tracking-wider text-gray-500 uppercase">
                                            Status
                                        </th>
                                        <th className="px-6 py-3 text-left text-xs font-medium tracking-wider text-gray-500 uppercase">
                                            Uploaded At
                                        </th>
                                        <th className="px-6 py-3 text-left text-xs font-medium tracking-wider text-gray-500 uppercase">
                                            Action
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-gray-200 bg-white">
                                    {uploads.data.map((upload: any) => (
                                        <tr key={upload.id}>
                                            <td className="px-6 py-4 text-sm whitespace-nowrap text-gray-900">
                                                {upload.month} {upload.year}
                                            </td>
                                            <td className="px-6 py-4 text-sm whitespace-nowrap text-gray-900">
                                                {upload.uploader?.name || 'N/A'}
                                            </td>
                                            <td className="px-6 py-4 text-sm whitespace-nowrap text-gray-900">
                                                {upload.approver?.name || 'N/A'}
                                            </td>
                                            <td className="px-6 py-4 text-sm whitespace-nowrap text-gray-900">
                                                <span
                                                    className={`inline-flex rounded-full px-2 text-xs leading-5 font-semibold ${
                                                        upload.status ===
                                                        'completed'
                                                            ? 'bg-green-100 text-green-800'
                                                            : upload.status ===
                                                                'processing'
                                                              ? 'bg-blue-100 text-blue-800'
                                                              : upload.status ===
                                                                  'approved'
                                                                ? 'bg-indigo-100 text-indigo-800'
                                                                : upload.status ===
                                                                    'failed'
                                                                  ? 'bg-red-100 text-red-800'
                                                                  : 'bg-yellow-100 text-yellow-800'
                                                    }`}
                                                >
                                                    {upload.status}
                                                </span>
                                            </td>
                                            <td className="px-6 py-4 text-sm whitespace-nowrap text-gray-900">
                                                {new Date(
                                                    upload.created_at,
                                                ).toLocaleString()}
                                            </td>
                                            <td className="px-6 py-4 text-sm font-medium whitespace-nowrap">
                                                <Link
                                                    href={
                                                        show({
                                                            tsccUpload:
                                                                upload.id,
                                                        }).url
                                                    }
                                                    className="text-indigo-600 hover:text-indigo-900"
                                                >
                                                    View Details
                                                </Link>
                                            </td>
                                        </tr>
                                    ))}
                                    {uploads.data.length === 0 && (
                                        <tr>
                                            <td
                                                colSpan={6}
                                                className="px-6 py-4 text-center text-sm text-gray-500"
                                            >
                                                No uploads found.
                                            </td>
                                        </tr>
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            {/* Upload Modal */}
            <Dialog open={showModal} onOpenChange={setShowModal}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Upload TSCC File</DialogTitle>
                    </DialogHeader>
                    <form onSubmit={submit} className="space-y-4">
                        <div>
                            <label className="block text-sm font-medium text-gray-700">
                                Month
                            </label>
                            <select
                                value={data.month}
                                onChange={(e) =>
                                    setData('month', e.target.value)
                                }
                                className="focus:ring-opacity-50 mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200"
                                required
                            >
                                <option value="">Select Month</option>
                                <option value="January">January</option>
                                <option value="February">February</option>
                                <option value="March">March</option>
                                <option value="April">April</option>
                                <option value="May">May</option>
                                <option value="June">June</option>
                                <option value="July">July</option>
                                <option value="August">August</option>
                                <option value="September">September</option>
                                <option value="October">October</option>
                                <option value="November">November</option>
                                <option value="December">December</option>
                            </select>
                            {errors.month && (
                                <p className="mt-1 text-xs text-red-500">
                                    {errors.month}
                                </p>
                            )}
                        </div>
                        <div>
                            <label className="block text-sm font-medium text-gray-700">
                                Year
                            </label>
                            <input
                                type="number"
                                value={data.year}
                                onChange={(e) =>
                                    setData('year', e.target.value)
                                }
                                className="focus:ring-opacity-50 mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200"
                                required
                            />
                            {errors.year && (
                                <p className="mt-1 text-xs text-red-500">
                                    {errors.year}
                                </p>
                            )}
                        </div>
                        <div>
                            <label className="block text-sm font-medium text-gray-700">
                                File (CSV/Excel)
                            </label>
                            <input
                                type="file"
                                onChange={(e) =>
                                    setData(
                                        'file',
                                        e.target.files
                                            ? e.target.files[0]
                                            : null,
                                    )
                                }
                                className="mt-1 block w-full"
                                required
                                accept=".csv, application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, application/vnd.ms-excel"
                            />
                            {errors.file && (
                                <p className="mt-1 text-xs text-red-500">
                                    {errors.file}
                                </p>
                            )}
                        </div>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setShowModal(false)}
                            >
                                Cancel
                            </Button>
                            <Button type="submit" disabled={processing}>
                                {processing ? 'Uploading...' : 'Upload'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </div>
    );
}

Index.layout = (page: any) => (
    <AdminLayout title="TSCC Uploads">{page}</AdminLayout>
);
