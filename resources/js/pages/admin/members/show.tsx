import { Head, router, Link } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import React, { useState } from 'react';
import { DataTable } from '@/components/ui/data-table';
import AdminLayout from '@/layouts/AdminLayout';

export default function MemberShow({
    member,
    documents,
}: {
    member: any;
    documents: { identification: string | null; guarantors: string | null };
}) {
    const [activeTab, setActiveTab] = useState<'details' | 'savings' | 'loans'>(
        'details',
    );

    const submitAction = (status: string) => {
        router.post(
            `/admin/members/${member.id}/kyc`,
            {
                status,
            },
            {
                preserveScroll: true,
            },
        );
    };

    const savingsColumns: ColumnDef<any>[] = [
        {
            accessorKey: 'savings_plan.name',
            header: 'Plan',
            cell: ({ row }) => (
                <span className="font-medium text-[#0f172a]">
                    {row.original.savings_plan?.name || '-'}
                </span>
            ),
        },
        {
            accessorKey: 'balance',
            header: 'Balance',
            cell: ({ row }) => (
                <span className="font-mono text-emerald-700">
                    ₦{Number(row.original.balance).toLocaleString()}
                </span>
            ),
        },
        {
            accessorKey: 'target_amount',
            header: 'Target Amount',
            cell: ({ row }) => (
                <span className="font-mono text-gray-700">
                    {row.original.target_amount
                        ? `₦${Number(row.original.target_amount).toLocaleString()}`
                        : 'N/A'}
                </span>
            ),
        },
        {
            accessorKey: 'status',
            header: 'Status',
            cell: ({ row }) => {
                const status = row.original.status || 'active';

                return (
                    <span
                        className={`rounded-full px-2 py-1 text-xs font-semibold ${
                            status === 'active'
                                ? 'bg-emerald-100 text-emerald-800'
                                : status === 'completed'
                                  ? 'bg-blue-100 text-blue-800'
                                  : 'bg-gray-100 text-gray-800'
                        }`}
                    >
                        {status.toUpperCase()}
                    </span>
                );
            },
        },
        {
            accessorKey: 'maturity_date',
            header: 'Maturity Date',
            cell: ({ row }) => (
                <span className="text-gray-600">
                    {row.original.maturity_date
                        ? new Date(
                              row.original.maturity_date,
                          ).toLocaleDateString()
                        : '-'}
                </span>
            ),
        },
        {
            id: 'actions',
            cell: ({ row }) => (
                <Link
                    href={`/admin/savings/accounts/${row.original.id}`}
                    className="text-sm font-medium text-emerald-600 hover:text-emerald-900"
                >
                    View Details
                </Link>
            ),
        },
    ];

    const loansColumns: ColumnDef<any>[] = [
        {
            accessorKey: 'product.name',
            header: 'Product',
            cell: ({ row }) => (
                <span className="font-medium text-[#0f172a]">
                    {row.original.product?.name || '-'}
                </span>
            ),
        },
        {
            accessorKey: 'principal_amount',
            header: 'Principal',
            cell: ({ row }) => (
                <span className="font-mono text-gray-700">
                    ₦{Number(row.original.principal_amount).toLocaleString()}
                </span>
            ),
        },
        {
            accessorKey: 'balance',
            header: 'Balance',
            cell: ({ row }) => (
                <span className="font-mono font-semibold text-emerald-700">
                    ₦{Number(row.original.balance).toLocaleString()}
                </span>
            ),
        },
        {
            accessorKey: 'status',
            header: 'Status',
            cell: ({ row }) => {
                const status = row.original.status || 'pending';

                return (
                    <span
                        className={`rounded-full px-2 py-1 text-xs font-semibold ${
                            status === 'active'
                                ? 'bg-emerald-100 text-emerald-800'
                                : status === 'pending'
                                  ? 'bg-amber-100 text-amber-800'
                                  : status === 'completed'
                                    ? 'bg-blue-100 text-blue-800'
                                    : 'bg-red-100 text-red-800'
                        }`}
                    >
                        {status.toUpperCase()}
                    </span>
                );
            },
        },
        {
            accessorKey: 'applied_at',
            header: 'Applied Date',
            cell: ({ row }) => (
                <span className="text-gray-600">
                    {row.original.applied_at
                        ? new Date(row.original.applied_at).toLocaleDateString()
                        : '-'}
                </span>
            ),
        },
    ];

    return (
        <>
            <Head title={`Member - ${member.name}`} />

            <div className="mb-6 border-b border-gray-200">
                <nav className="-mb-px flex space-x-8" aria-label="Tabs">
                    <button
                        onClick={() => setActiveTab('details')}
                        className={`border-b-2 px-1 py-4 text-sm font-medium whitespace-nowrap transition-colors ${
                            activeTab === 'details'
                                ? 'border-emerald-500 text-emerald-600'
                                : 'border-transparent text-gray-500 hover:border-gray-300 hover:text-gray-700'
                        }`}
                    >
                        Personal Details
                    </button>
                    <button
                        onClick={() => setActiveTab('savings')}
                        className={`border-b-2 px-1 py-4 text-sm font-medium whitespace-nowrap transition-colors ${
                            activeTab === 'savings'
                                ? 'border-emerald-500 text-emerald-600'
                                : 'border-transparent text-gray-500 hover:border-gray-300 hover:text-gray-700'
                        }`}
                    >
                        Savings
                    </button>
                    <button
                        onClick={() => setActiveTab('loans')}
                        className={`border-b-2 px-1 py-4 text-sm font-medium whitespace-nowrap transition-colors ${
                            activeTab === 'loans'
                                ? 'border-emerald-500 text-emerald-600'
                                : 'border-transparent text-gray-500 hover:border-gray-300 hover:text-gray-700'
                        }`}
                    >
                        Loans
                    </button>
                </nav>
            </div>

            {activeTab === 'details' && (
                <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
                    <div className="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
                        <h3 className="mb-4 text-lg font-semibold text-[#0f172a]">
                            Personal Details
                        </h3>
                        <div className="space-y-4 text-sm text-gray-600">
                            <div className="flex justify-between border-b border-gray-100 pb-2">
                                <span className="font-medium text-gray-500">
                                    Name
                                </span>
                                <span className="font-medium text-[#0f172a]">
                                    {member.name}
                                </span>
                            </div>
                            <div className="flex justify-between border-b border-gray-100 pb-2">
                                <span className="font-medium text-gray-500">
                                    Email
                                </span>
                                <span className="text-[#0f172a]">
                                    {member.email}
                                </span>
                            </div>
                            <div className="flex justify-between border-b border-gray-100 pb-2">
                                <span className="font-medium text-gray-500">
                                    Phone
                                </span>
                                <span className="font-mono text-[#0f172a]">
                                    {member.phone || '-'}
                                </span>
                            </div>
                            <div className="flex justify-between border-b border-gray-100 pb-2">
                                <span className="font-medium text-gray-500">
                                    Date of Birth
                                </span>
                                <span className="text-[#0f172a]">
                                    {member.profile?.date_of_birth || '-'}
                                </span>
                            </div>
                            <div className="flex justify-between border-b border-gray-100 pb-2">
                                <span className="font-medium text-gray-500">
                                    Gender
                                </span>
                                <span className="text-[#0f172a] capitalize">
                                    {member.profile?.gender || '-'}
                                </span>
                            </div>
                            <div className="flex justify-between pb-2">
                                <span className="font-medium text-gray-500">
                                    Address
                                </span>
                                <span className="max-w-xs text-right text-[#0f172a]">
                                    {member.profile?.residential_address || '-'}
                                </span>
                            </div>
                        </div>
                    </div>

                    <div className="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
                        <h3 className="mb-4 text-lg font-semibold text-[#0f172a]">
                            KYC & Verification
                        </h3>

                        <div className="mb-6 flex items-center justify-between border-b border-gray-100 pb-4">
                            <p className="m-0 text-sm font-medium text-gray-500">
                                Current Status
                            </p>
                            <span
                                className={`rounded-full px-3 py-1 text-xs font-bold ${
                                    member.profile?.kyc_status === 'verified'
                                        ? 'bg-emerald-100 text-emerald-800'
                                        : member.profile?.kyc_status ===
                                            'submitted'
                                          ? 'bg-amber-100 text-amber-800'
                                          : member.profile?.kyc_status ===
                                              'rejected'
                                            ? 'bg-red-100 text-red-800'
                                            : 'bg-gray-100 text-gray-800'
                                }`}
                            >
                                {member.profile?.kyc_status?.toUpperCase() ||
                                    'PENDING'}
                            </span>
                        </div>

                        <div className="mb-6 space-y-4 text-sm text-gray-600">
                            <div className="flex justify-between border-b border-gray-100 pb-2">
                                <span className="font-medium text-gray-500">
                                    ID Type
                                </span>
                                <span className="text-[#0f172a]">
                                    {member.profile?.identification_type?.toUpperCase() ||
                                        '-'}
                                </span>
                            </div>
                            <div className="flex justify-between border-b border-gray-100 pb-2">
                                <span className="font-medium text-gray-500">
                                    ID Number
                                </span>
                                <span className="font-mono text-[#0f172a]">
                                    {member.profile?.identification_number ||
                                        '-'}
                                </span>
                            </div>
                            <div className="flex justify-between border-b border-gray-100 pb-2">
                                <span className="font-medium text-gray-500">
                                    ID Document
                                </span>
                                {documents.identification ? (
                                    <a
                                        href={documents.identification}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="font-medium text-emerald-600 hover:underline"
                                    >
                                        View Document
                                    </a>
                                ) : (
                                    <span>-</span>
                                )}
                            </div>
                            <div className="flex justify-between pb-2">
                                <span className="font-medium text-gray-500">
                                    Guarantors Form
                                </span>
                                {documents.guarantors ? (
                                    <a
                                        href={documents.guarantors}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="font-medium text-emerald-600 hover:underline"
                                    >
                                        View Document
                                    </a>
                                ) : (
                                    <span>-</span>
                                )}
                            </div>
                        </div>

                        {member.profile &&
                            member.profile.kyc_status !== 'verified' && (
                                <div className="flex gap-4">
                                    <button
                                        onClick={() => submitAction('verified')}
                                        className="flex-1 rounded-lg bg-emerald-600 px-4 py-2 font-medium text-white shadow-sm transition-colors hover:bg-emerald-700"
                                    >
                                        Approve KYC
                                    </button>
                                    <button
                                        onClick={() => submitAction('rejected')}
                                        className="flex-1 rounded-lg border border-red-200 bg-red-50 px-4 py-2 font-medium text-red-700 transition-colors hover:bg-red-100"
                                    >
                                        Reject KYC
                                    </button>
                                </div>
                            )}
                    </div>

                    <div className="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
                        <h3 className="mb-4 text-lg font-semibold text-[#0f172a]">
                            Next of Kin
                        </h3>
                        <div className="space-y-4 text-sm text-gray-600">
                            <div className="flex justify-between border-b border-gray-100 pb-2">
                                <span className="font-medium text-gray-500">
                                    Name
                                </span>
                                <span className="text-[#0f172a]">
                                    {member.profile?.next_of_kin_name || '-'}
                                </span>
                            </div>
                            <div className="flex justify-between pb-2">
                                <span className="font-medium text-gray-500">
                                    Phone
                                </span>
                                <span className="font-mono text-[#0f172a]">
                                    {member.profile?.next_of_kin_phone || '-'}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            )}

            {activeTab === 'savings' && (
                <div className="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
                    <h3 className="mb-4 text-lg font-semibold text-[#0f172a]">
                        Savings Accounts
                    </h3>
                    <DataTable
                        columns={savingsColumns}
                        data={member.savings_accounts || []}
                        searchKey="savings_plan.name"
                    />
                </div>
            )}

            {activeTab === 'loans' && (
                <div className="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
                    <h3 className="mb-4 text-lg font-semibold text-[#0f172a]">
                        Active & Past Loans
                    </h3>
                    <DataTable
                        columns={loansColumns}
                        data={member.loans || []}
                        searchKey="product.name"
                    />
                </div>
            )}
        </>
    );
}

MemberShow.layout = (page: any) => (
    <AdminLayout
        title={`Member Profile: ${page.props?.member?.name || 'Loading...'}`}
    >
        {page}
    </AdminLayout>
);
