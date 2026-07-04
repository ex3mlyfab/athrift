import AdminLayout from '@/layouts/AdminLayout';
import { Head, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';

export default function SuppliersIndex({ suppliers }: { suppliers: any[] }) {
    return (
        <AdminLayout title="Suppliers">
            <Head title="Suppliers — Accounting" />
            <div className="dashboard-body">
                <div className="flex justify-between items-center mb-6">
                    <h3 className="dashboard-placeholder__title m-0">Suppliers</h3>
                    <Button>Add Supplier</Button>
                </div>
                
                <div className="bg-white rounded shadow-sm overflow-hidden">
                    <table className="w-full text-left border-collapse">
                        <thead className="bg-surface-container text-secondary text-sm border-b">
                            <tr>
                                <th className="p-4">Name</th>
                                <th className="p-4">Contact Person</th>
                                <th className="p-4">Phone</th>
                                <th className="p-4">Status</th>
                                <th className="p-4">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            {suppliers.length === 0 ? (
                                <tr>
                                    <td colSpan={5} className="p-6 text-center text-secondary">
                                        No suppliers found.
                                    </td>
                                </tr>
                            ) : (
                                suppliers.map((s) => (
                                    <tr key={s.id} className="border-b hover:bg-surface-container/50">
                                        <td className="p-4 font-medium">{s.name}</td>
                                        <td className="p-4 text-sm">{s.contact_person || '-'}</td>
                                        <td className="p-4 text-sm">{s.phone || '-'}</td>
                                        <td className="p-4 text-sm">
                                            <span className={`px-2 py-1 rounded text-xs font-semibold ${s.status === 'active' ? 'bg-primary-container/20 text-primary-container' : 'bg-secondary-container text-secondary'}`}>
                                                {s.status}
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
        </AdminLayout>
    );
}
