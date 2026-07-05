import { Head } from '@inertiajs/react';
import { useEffect } from 'react';

export default function PrintGuarantors({ user, profile }: { user: any, profile: any }) {
    useEffect(() => {
        // Automatically trigger print dialog when the page loads
        window.print();
    }, []);

    const guarantors = profile?.guarantors || [];
    
    // Ensure we always have 3 rows for printing even if data is missing
    const printableGuarantors = [
        guarantors[0] || { name: '', department: '', position: '', telephone: '' },
        guarantors[1] || { name: '', department: '', position: '', telephone: '' },
        guarantors[2] || { name: '', department: '', position: '', telephone: '' },
    ];

    return (
        <>
            <Head title="Print Guarantors Form" />
            
            <div className="max-w-4xl mx-auto p-8 bg-white text-black min-h-screen font-sans print:py-8 print:px-4">
                <div className="text-center mb-10 border-b-2 border-black pb-6">
                    <h1 className="text-3xl font-bold uppercase mb-2">A-Thrift Cooperative Society</h1>
                    <h2 className="text-2xl font-semibold">Guarantors Form</h2>
                </div>

                <div className="mb-8 p-4 bg-gray-50 border border-gray-300 print:bg-transparent">
                    <h3 className="text-xl font-semibold mb-4 border-b border-gray-300 pb-2">Applicant Information</h3>
                    <div className="grid grid-cols-2 gap-4">
                        <div><span className="font-semibold">Name:</span> {user.first_name} {user.last_name}</div>
                        <div><span className="font-semibold">Email:</span> {user.email}</div>
                        <div><span className="font-semibold">Department:</span> {profile?.department || 'N/A'}</div>
                        <div><span className="font-semibold">Position:</span> {profile?.position || 'N/A'}</div>
                        <div><span className="font-semibold">ID Number:</span> {profile?.identification_number || 'N/A'}</div>
                    </div>
                </div>

                <div className="mb-4">
                    <h3 className="text-xl font-semibold mb-2">Guarantors Declaration</h3>
                    <p className="text-sm mb-6">
                        We, the undersigned, hereby declare that we know the applicant named above and we guarantee to be responsible for any liabilities or obligations incurred by the applicant to the Cooperative Society.
                    </p>
                </div>

                <div className="space-y-8">
                    {printableGuarantors.map((guarantor: any, index: number) => (
                        <div key={index} className="border-2 border-gray-400 p-6 rounded-lg page-break-inside-avoid">
                            <h4 className="font-bold text-lg mb-4">Guarantor {index + 1}</h4>
                            <div className="grid grid-cols-2 gap-y-6 gap-x-8">
                                <div className="border-b border-dotted border-gray-400 pb-1">
                                    <span className="font-semibold block text-xs text-gray-500 uppercase">Full Name</span>
                                    <div className="text-lg min-h-[1.5rem]">{guarantor.name}</div>
                                </div>
                                <div className="border-b border-dotted border-gray-400 pb-1">
                                    <span className="font-semibold block text-xs text-gray-500 uppercase">Telephone</span>
                                    <div className="text-lg min-h-[1.5rem]">{guarantor.telephone}</div>
                                </div>
                                <div className="border-b border-dotted border-gray-400 pb-1">
                                    <span className="font-semibold block text-xs text-gray-500 uppercase">Department</span>
                                    <div className="text-lg min-h-[1.5rem]">{guarantor.department}</div>
                                </div>
                                <div className="border-b border-dotted border-gray-400 pb-1">
                                    <span className="font-semibold block text-xs text-gray-500 uppercase">Position</span>
                                    <div className="text-lg min-h-[1.5rem]">{guarantor.position}</div>
                                </div>
                                
                                {/* Signature Section */}
                                <div className="col-span-2 mt-4 grid grid-cols-2 gap-8">
                                    <div className="border-b-2 border-black pt-12 relative">
                                        <span className="absolute bottom-1 left-0 text-sm font-semibold">Signature:</span>
                                    </div>
                                    <div className="border-b-2 border-black pt-12 relative">
                                        <span className="absolute bottom-1 left-0 text-sm font-semibold">Date:</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    ))}
                </div>

                <div className="mt-12 text-center text-sm text-gray-500 print:block hidden">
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
