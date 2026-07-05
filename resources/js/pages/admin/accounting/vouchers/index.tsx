import AdminLayout from '@/layouts/AdminLayout';
import { Head, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';

export default function VouchersIndex({ vouchers }: { vouchers: any[] }) {
    return (
        <>
            <Head title="Vouchers — Accounting" />
            <div className="dashboard-body">
                <div className="flex justify-between items-center mb-6">
                    <h3 className="dashboard-placeholder__title m-0">Payment Vouchers</h3>
                    <Button>Create Voucher</Button>
                </div>
                
                <div className="bg-white rounded shadow-sm overflow-hidden">
                    <table className="w-full text-left border-collapse">
                        <thead className="bg-surface-container text-secondary text-sm border-b">
                            <tr>
                                <th className="p-4">Voucher No.</th>
                                <th className="p-4">Supplier</th>
                                <th className="p-4">Description</th>
                                <th className="p-4">Amount</th>
                                <th className="p-4">Status</th>
                                <th className="p-4">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            {vouchers.length === 0 ? (
                                <tr>
                                    <td colSpan={6} className="p-6 text-center text-secondary">
                                        No vouchers found.
                                    </td>
                                </tr>
                            ) : (
                                vouchers.map((v) => (
                                    <tr key={v.id} className="border-b hover:bg-surface-container/50">
                                        <td className="p-4 font-mono text-sm">{v.voucher_number}</td>
                                        <td className="p-4 font-medium">{v.supplier?.name || '-'}</td>
                                        <td className="p-4 text-sm truncate max-w-xs">{v.description}</td>
                                        <td className="p-4 font-mono text-sm text-right">
                                            {new Intl.NumberFormat('en-NG', { style: 'currency', currency: v.currency }).format(v.amount)}
                                        </td>
                                        <td className="p-4 text-sm">
                                            <span className={`px-2 py-1 rounded text-xs font-semibold ${v.status === 'paid' ? 'bg-primary-container/20 text-primary-container' : 'bg-secondary-container text-secondary'}`}>
                                                {v.status}
                                            </span>
                                        </td>
                                        <td className="p-4 text-sm">
                                            <Link href="#" className="text-tertiary hover:underline">View</Link>
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>
            </div>
        </>
    );
}


VouchersIndex.layout = (page: any) => (
    <AdminLayout title="Payment Vouchers">
        {page}
    </AdminLayout>
);
