import { Head } from '@inertiajs/react';
import { useEffect } from 'react';

export default function PrintGuarantors({
    user,
    profile,
}: {
    user: any;
    profile: any;
}) {
    useEffect(() => {
        // Automatically trigger print dialog when the page loads
        window.print();
    }, []);

    const guarantors = profile?.guarantors || [];

    // Ensure we always have 3 rows for printing even if data is missing
    const printableGuarantors = [
        guarantors[0] || {
            name: '',
            department: '',
            position: '',
            telephone: '',
        },
        guarantors[1] || {
            name: '',
            department: '',
            position: '',
            telephone: '',
        },
        guarantors[2] || {
            name: '',
            department: '',
            position: '',
            telephone: '',
        },
    ];

    return (
        <>
            <Head title="Print Guarantors Form" />

            <div className="mx-auto min-h-screen max-w-4xl bg-white p-8 font-sans text-black print:px-4 print:py-8">
                <div className="mb-10 border-b-2 border-black pb-6 text-center">
                    <h1 className="mb-2 text-3xl font-bold uppercase">
                        A-Thrift Cooperative Society
                    </h1>
                    <h2 className="text-2xl font-semibold">Guarantors Form</h2>
                </div>

                <div className="mb-8 border border-gray-300 bg-gray-50 p-4 print:bg-transparent">
                    <h3 className="mb-4 border-b border-gray-300 pb-2 text-xl font-semibold">
                        Applicant Information
                    </h3>
                    <div className="grid grid-cols-2 gap-4">
                        <div>
                            <span className="font-semibold">Name:</span>{' '}
                            {user.first_name} {user.last_name}
                        </div>
                        <div>
                            <span className="font-semibold">Email:</span>{' '}
                            {user.email}
                        </div>
                        <div>
                            <span className="font-semibold">Department:</span>{' '}
                            {profile?.department || 'N/A'}
                        </div>
                        <div>
                            <span className="font-semibold">Position:</span>{' '}
                            {profile?.position || 'N/A'}
                        </div>
                        <div>
                            <span className="font-semibold">ID Number:</span>{' '}
                            {profile?.identification_number || 'N/A'}
                        </div>
                    </div>
                </div>

                <div className="mb-4">
                    <h3 className="mb-2 text-xl font-semibold">
                        Guarantors Declaration
                    </h3>
                    <p className="mb-6 text-sm">
                        We, the undersigned, hereby declare that we know the
                        applicant named above and we guarantee to be responsible
                        for any liabilities or obligations incurred by the
                        applicant to the Cooperative Society.
                    </p>
                </div>

                <div className="space-y-8">
                    {printableGuarantors.map(
                        (guarantor: any, index: number) => (
                            <div
                                key={index}
                                className="page-break-inside-avoid rounded-lg border-2 border-gray-400 p-6"
                            >
                                <h4 className="mb-4 text-lg font-bold">
                                    Guarantor {index + 1}
                                </h4>
                                <div className="grid grid-cols-2 gap-x-8 gap-y-6">
                                    <div className="border-b border-dotted border-gray-400 pb-1">
                                        <span className="block text-xs font-semibold text-gray-500 uppercase">
                                            Full Name
                                        </span>
                                        <div className="min-h-[1.5rem] text-lg">
                                            {guarantor.name}
                                        </div>
                                    </div>
                                    <div className="border-b border-dotted border-gray-400 pb-1">
                                        <span className="block text-xs font-semibold text-gray-500 uppercase">
                                            Telephone
                                        </span>
                                        <div className="min-h-[1.5rem] text-lg">
                                            {guarantor.telephone}
                                        </div>
                                    </div>
                                    <div className="border-b border-dotted border-gray-400 pb-1">
                                        <span className="block text-xs font-semibold text-gray-500 uppercase">
                                            Department
                                        </span>
                                        <div className="min-h-[1.5rem] text-lg">
                                            {guarantor.department}
                                        </div>
                                    </div>
                                    <div className="border-b border-dotted border-gray-400 pb-1">
                                        <span className="block text-xs font-semibold text-gray-500 uppercase">
                                            Position
                                        </span>
                                        <div className="min-h-[1.5rem] text-lg">
                                            {guarantor.position}
                                        </div>
                                    </div>

                                    {/* Signature Section */}
                                    <div className="col-span-2 mt-4 grid grid-cols-2 gap-8">
                                        <div className="relative border-b-2 border-black pt-12">
                                            <span className="absolute bottom-1 left-0 text-sm font-semibold">
                                                Signature:
                                            </span>
                                        </div>
                                        <div className="relative border-b-2 border-black pt-12">
                                            <span className="absolute bottom-1 left-0 text-sm font-semibold">
                                                Date:
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        ),
                    )}
                </div>

                <div className="mt-12 hidden text-center text-sm text-gray-500 print:block">
                    Printed on {new Date().toLocaleDateString()}
                </div>
            </div>

            {/* Add print-specific styles */}
            <style>{`
                @media print {
                    body {
                        background-color: white !important;
                    }
                    /* Hide inertia loading bar if present */
                    #nprogress {
                        display: none !important;
                    }
                    @page {
                        size: A4 portrait;
                        margin: 25mm 20mm;
                    }
                }
            `}</style>
        </>
    );
}

PrintGuarantors.layout = (page: any) => page;
