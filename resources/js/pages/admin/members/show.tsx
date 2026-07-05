import AdminLayout from '@/layouts/AdminLayout';
import { Head, router } from '@inertiajs/react';

export default function MemberShow({ member }: { member: any }) {
    const submitAction = (status: string) => {
        router.post(`/admin/members/${member.id}/kyc`, {
            status
        }, {
            preserveScroll: true
        });
    };

    return (
        <>
            <Head title={`Member - ${member.name}`} />
            
            <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div className="bg-white rounded-xl border border-gray-200 p-6">
                    <h3 className="text-lg font-semibold text-gray-900 mb-4">Personal Details</h3>
                    <div className="space-y-4 text-sm text-gray-600">
                        <div className="flex justify-between border-b pb-2">
                            <span className="font-medium">Name</span>
                            <span className="text-gray-900">{member.name}</span>
                        </div>
                        <div className="flex justify-between border-b pb-2">
                            <span className="font-medium">Email</span>
                            <span className="text-gray-900">{member.email}</span>
                        </div>
                        <div className="flex justify-between border-b pb-2">
                            <span className="font-medium">Phone</span>
                            <span className="text-gray-900">{member.phone || '-'}</span>
                        </div>
                        <div className="flex justify-between border-b pb-2">
                            <span className="font-medium">Date of Birth</span>
                            <span className="text-gray-900">{member.profile?.date_of_birth || '-'}</span>
                        </div>
                        <div className="flex justify-between border-b pb-2">
                            <span className="font-medium">Gender</span>
                            <span className="text-gray-900">{member.profile?.gender || '-'}</span>
                        </div>
                        <div className="flex justify-between pb-2">
                            <span className="font-medium">Address</span>
                            <span className="text-gray-900 text-right max-w-xs">{member.profile?.residential_address || '-'}</span>
                        </div>
                    </div>
                </div>

                <div className="bg-white rounded-xl border border-gray-200 p-6">
                    <h3 className="text-lg font-semibold text-gray-900 mb-4">KYC & Verification</h3>
                    
                    <div className="mb-6 flex items-center justify-between border-b pb-4">
                        <p className="text-sm font-medium text-gray-900 m-0">Current Status</p>
                        <span className={`px-2 py-1 text-xs font-semibold rounded-md ${
                            member.profile?.kyc_status === 'verified' ? 'bg-emerald-100 text-emerald-800' :
                            member.profile?.kyc_status === 'submitted' ? 'bg-amber-100 text-amber-800' :
                            member.profile?.kyc_status === 'rejected' ? 'bg-red-100 text-red-800' :
                            'bg-gray-100 text-gray-800'
                        }`}>
                            {member.profile?.kyc_status?.toUpperCase() || 'PENDING'}
                        </span>
                    </div>

                    <div className="space-y-4 text-sm text-gray-600 mb-6">
                        <div className="flex justify-between border-b pb-2">
                            <span className="font-medium">ID Type</span>
                            <span className="text-gray-900">{member.profile?.identification_type?.toUpperCase() || '-'}</span>
                        </div>
                        <div className="flex justify-between border-b pb-2">
                            <span className="font-medium">ID Number</span>
                            <span className="text-gray-900">{member.profile?.identification_number || '-'}</span>
                        </div>
                        <div className="flex justify-between pb-2">
                            <span className="font-medium">ID Document</span>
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
                                className="flex-1 bg-emerald-600 hover:bg-emerald-700 text-white py-2 px-4 rounded-lg font-medium transition-colors"
                            >
                                Approve KYC
                            </button>
                            <button 
                                onClick={() => submitAction('rejected')}
                                className="flex-1 bg-red-100 hover:bg-red-200 text-red-700 py-2 px-4 rounded-lg font-medium transition-colors"
                            >
                                Reject KYC
                            </button>
                        </div>
                    )}
                </div>
                
                <div className="bg-white rounded-xl border border-gray-200 p-6">
                    <h3 className="text-lg font-semibold text-gray-900 mb-4">Next of Kin</h3>
                    <div className="space-y-4 text-sm text-gray-600">
                        <div className="flex justify-between border-b pb-2">
                            <span className="font-medium">Name</span>
                            <span className="text-gray-900">{member.profile?.next_of_kin_name || '-'}</span>
                        </div>
                        <div className="flex justify-between pb-2">
                            <span className="font-medium">Phone</span>
                            <span className="text-gray-900">{member.profile?.next_of_kin_phone || '-'}</span>
                        </div>
                    </div>
                </div>
            </div>
        </>
    );
}


MemberShow.layout = (page: any) => (
    <AdminLayout title={`Member Profile: ${page.props.member?.name}`}>
        {page}
    </AdminLayout>
);
