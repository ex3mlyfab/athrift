import React, { useState } from 'react';
import AdminLayout from '@/layouts/AdminLayout';
import { Head, router, Link } from '@inertiajs/react';
import { DataTable } from '@/Components/ui/data-table';
import { ColumnDef } from '@tanstack/react-table';

export default function MemberShow({ member }: { member: any }) {
    const [activeTab, setActiveTab] = useState<'details' | 'savings' | 'loans'>('details');

    const submitAction = (status: string) => {
        router.post(`/admin/members/${member.id}/kyc`, {
            status
        }, {
            preserveScroll: true
        });
    };

    const savingsColumns: ColumnDef<any>[] = [
        {
            accessorKey: 'savings_plan.name',
            header: 'Plan',
            cell: ({ row }) => <span className="font-medium text-[#0f172a]">{row.original.savings_plan?.name || '-'}</span>
        },
        {
            accessorKey: 'balance',
            header: 'Balance',
            cell: ({ row }) => <span className="font-mono text-emerald-700">₦{Number(row.original.balance).toLocaleString()}</span>
        },
        {
            accessorKey: 'target_amount',
            header: 'Target Amount',
            cell: ({ row }) => <span className="font-mono text-gray-700">{row.original.target_amount ? `₦${Number(row.original.target_amount).toLocaleString()}` : 'N/A'}</span>
        },
        {
            accessorKey: 'status',
            header: 'Status',
            cell: ({ row }) => {
                const status = row.original.status || 'active';
                return (
                    <span className={`px-2 py-1 text-xs font-semibold rounded-full ${
                        status === 'active' ? 'bg-emerald-100 text-emerald-800' :
                        status === 'completed' ? 'bg-blue-100 text-blue-800' :
                        'bg-gray-100 text-gray-800'
                    }`}>
                        {status.toUpperCase()}
                    </span>
                );
            }
        },
        {
            accessorKey: 'maturity_date',
            header: 'Maturity Date',
            cell: ({ row }) => <span className="text-gray-600">{row.original.maturity_date ? new Date(row.original.maturity_date).toLocaleDateString() : '-'}</span>
        },
        {
            id: 'actions',
            cell: ({ row }) => (
                <Link href={`/admin/savings/accounts/${row.original.id}`} className="text-emerald-600 hover:text-emerald-900 font-medium text-sm">
                    View Details
                </Link>
            )
        }
    ];

    const loansColumns: ColumnDef<any>[] = [
        {
            accessorKey: 'product.name',
            header: 'Product',
            cell: ({ row }) => <span className="font-medium text-[#0f172a]">{row.original.product?.name || '-'}</span>
        },
        {
            accessorKey: 'principal_amount',
            header: 'Principal',
            cell: ({ row }) => <span className="font-mono text-gray-700">₦{Number(row.original.principal_amount).toLocaleString()}</span>
        },
        {
            accessorKey: 'balance',
            header: 'Balance',
            cell: ({ row }) => <span className="font-mono text-emerald-700 font-semibold">₦{Number(row.original.balance).toLocaleString()}</span>
        },
        {
            accessorKey: 'status',
            header: 'Status',
            cell: ({ row }) => {
                const status = row.original.status || 'pending';
                return (
                    <span className={`px-2 py-1 text-xs font-semibold rounded-full ${
                        status === 'active' ? 'bg-emerald-100 text-emerald-800' :
                        status === 'pending' ? 'bg-amber-100 text-amber-800' :
                        status === 'completed' ? 'bg-blue-100 text-blue-800' :
                        'bg-red-100 text-red-800'
                    }`}>
                        {status.toUpperCase()}
                    </span>
                );
            }
        },
        {
            accessorKey: 'applied_at',
            header: 'Applied Date',
            cell: ({ row }) => <span className="text-gray-600">{row.original.applied_at ? new Date(row.original.applied_at).toLocaleDateString() : '-'}</span>
        }
    ];

    return (
        <>
            <Head title={`Member - ${member.name}`} />
            
            <div className="mb-6 border-b border-gray-200">
                <nav className="-mb-px flex space-x-8" aria-label="Tabs">
                    <button
                        onClick={() => setActiveTab('details')}
                        className={`whitespace-nowrap py-4 px-1 border-b-2 font-medium text-sm transition-colors ${
                            activeTab === 'details'
                                ? 'border-emerald-500 text-emerald-600'
                                : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'
                        }`}
                    >
                        Personal Details
                    </button>
                    <button
                        onClick={() => setActiveTab('savings')}
                        className={`whitespace-nowrap py-4 px-1 border-b-2 font-medium text-sm transition-colors ${
                            activeTab === 'savings'
                                ? 'border-emerald-500 text-emerald-600'
                                : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'
                        }`}
                    >
                        Savings
                    </button>
                    <button
                        onClick={() => setActiveTab('loans')}
                        className={`whitespace-nowrap py-4 px-1 border-b-2 font-medium text-sm transition-colors ${
                            activeTab === 'loans'
                                ? 'border-emerald-500 text-emerald-600'
                                : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'
                        }`}
                    >
                        Loans
                    </button>
                </nav>
            </div>

            {activeTab === 'details' && (
                <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div className="bg-white rounded-xl border border-gray-200 p-6 shadow-sm">
                        <h3 className="text-lg font-semibold text-[#0f172a] mb-4">Personal Details</h3>
                        <div className="space-y-4 text-sm text-gray-600">
                            <div className="flex justify-between border-b border-gray-100 pb-2">
                                <span className="font-medium text-gray-500">Name</span>
                                <span className="text-[#0f172a] font-medium">{member.name}</span>
                            </div>
                            <div className="flex justify-between border-b border-gray-100 pb-2">
                                <span className="font-medium text-gray-500">Email</span>
                                <span className="text-[#0f172a]">{member.email}</span>
                            </div>
                            <div className="flex justify-between border-b border-gray-100 pb-2">
                                <span className="font-medium text-gray-500">Phone</span>
                                <span className="text-[#0f172a] font-mono">{member.phone || '-'}</span>
                            </div>
                            <div className="flex justify-between border-b border-gray-100 pb-2">
                                <span className="font-medium text-gray-500">Date of Birth</span>
                                <span className="text-[#0f172a]">{member.profile?.date_of_birth || '-'}</span>
                            </div>
                            <div className="flex justify-between border-b border-gray-100 pb-2">
                                <span className="font-medium text-gray-500">Gender</span>
                                <span className="text-[#0f172a] capitalize">{member.profile?.gender || '-'}</span>
                            </div>
                            <div className="flex justify-between pb-2">
                                <span className="font-medium text-gray-500">Address</span>
                                <span className="text-[#0f172a] text-right max-w-xs">{member.profile?.residential_address || '-'}</span>
                            </div>
                        </div>
                    </div>

                    <div className="bg-white rounded-xl border border-gray-200 p-6 shadow-sm">
                        <h3 className="text-lg font-semibold text-[#0f172a] mb-4">KYC & Verification</h3>
                        
                        <div className="mb-6 flex items-center justify-between border-b border-gray-100 pb-4">
                            <p className="text-sm font-medium text-gray-500 m-0">Current Status</p>
                            <span className={`px-3 py-1 text-xs font-bold rounded-full ${
                                member.profile?.kyc_status === 'verified' ? 'bg-emerald-100 text-emerald-800' :
                                member.profile?.kyc_status === 'submitted' ? 'bg-amber-100 text-amber-800' :
                                member.profile?.kyc_status === 'rejected' ? 'bg-red-100 text-red-800' :
                                'bg-gray-100 text-gray-800'
                            }`}>
                                {member.profile?.kyc_status?.toUpperCase() || 'PENDING'}
                            </span>
                        </div>

                        <div className="space-y-4 text-sm text-gray-600 mb-6">
                            <div className="flex justify-between border-b border-gray-100 pb-2">
                                <span className="font-medium text-gray-500">ID Type</span>
                                <span className="text-[#0f172a]">{member.profile?.identification_type?.toUpperCase() || '-'}</span>
                            </div>
                            <div className="flex justify-between border-b border-gray-100 pb-2">
                                <span className="font-medium text-gray-500">ID Number</span>
                                <span className="text-[#0f172a] font-mono">{member.profile?.identification_number || '-'}</span>
                            </div>
                            <div className="flex justify-between pb-2">
                                <span className="font-medium text-gray-500">ID Document</span>
                                {member.profile?.identification_document_path ? (
                                    <a href={`/storage/${member.profile.identification_document_path}`} target="_blank" className="text-emerald-600 font-medium hover:underline">View Document</a>
                                ) : (
                                    <span>-</span>
                                )}
                            </div>
                        </div>

                        {member.profile && member.profile.kyc_status !== 'verified' && (
                            <div className="flex gap-4">
                                <button 
                                    onClick={() => submitAction('verified')}
                                    className="flex-1 bg-emerald-600 hover:bg-emerald-700 text-white py-2 px-4 rounded-lg font-medium transition-colors shadow-sm"
                                >
                                    Approve KYC
                                </button>
                                <button 
                                    onClick={() => submitAction('rejected')}
                                    className="flex-1 bg-red-50 border border-red-200 hover:bg-red-100 text-red-700 py-2 px-4 rounded-lg font-medium transition-colors"
                                >
                                    Reject KYC
                                </button>
                            </div>
                        )}
                    </div>
                    
                    <div className="bg-white rounded-xl border border-gray-200 p-6 shadow-sm">
                        <h3 className="text-lg font-semibold text-[#0f172a] mb-4">Next of Kin</h3>
                        <div className="space-y-4 text-sm text-gray-600">
                            <div className="flex justify-between border-b border-gray-100 pb-2">
                                <span className="font-medium text-gray-500">Name</span>
                                <span className="text-[#0f172a]">{member.profile?.next_of_kin_name || '-'}</span>
                            </div>
                            <div className="flex justify-between pb-2">
                                <span className="font-medium text-gray-500">Phone</span>
                                <span className="text-[#0f172a] font-mono">{member.profile?.next_of_kin_phone || '-'}</span>
                            </div>
                        </div>
                    </div>
                </div>
            )}

            {activeTab === 'savings' && (
                <div className="bg-white rounded-xl border border-gray-200 p-6 shadow-sm">
                    <h3 className="text-lg font-semibold text-[#0f172a] mb-4">Savings Accounts</h3>
                    <DataTable columns={savingsColumns} data={member.savings_accounts || []} searchKey="savings_plan.name" />
                </div>
            )}

            {activeTab === 'loans' && (
                <div className="bg-white rounded-xl border border-gray-200 p-6 shadow-sm">
                    <h3 className="text-lg font-semibold text-[#0f172a] mb-4">Active & Past Loans</h3>
                    <DataTable columns={loansColumns} data={member.loans || []} searchKey="product.name" />
                </div>
            )}
        </>
    );
}

MemberShow.layout = (page: any) => (
    <AdminLayout title={`Member Profile: ${page.props?.member?.name || 'Loading...'}`}>
        {page}
    </AdminLayout>
);
