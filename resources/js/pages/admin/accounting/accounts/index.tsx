import AdminLayout from '@/layouts/AdminLayout';
import { Head } from '@inertiajs/react';
import { Button } from '@/components/ui/button';

export default function AccountsIndex({ accounts }: { accounts: any[] }) {
    return (
        <>
            <Head title="Chart of Accounts" />
            <div className="dashboard-body">
                <div className="flex justify-between items-center mb-6">
                    <h3 className="dashboard-placeholder__title m-0">Chart of Accounts</h3>
                    <Button>New Account</Button>
                </div>
                
                <div className="bg-white rounded shadow-sm overflow-hidden">
                    <table className="w-full text-left border-collapse">
                        <thead className="bg-surface-container text-secondary text-sm border-b">
                            <tr>
                                <th className="p-4">Code</th>
                                <th className="p-4">Account Name</th>
                                <th className="p-4">Type</th>
                                <th className="p-4">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            {accounts.length === 0 ? (
                                <tr>
                                    <td colSpan={4} className="p-6 text-center text-secondary">
                                        No accounts found.
                                    </td>
                                </tr>
                            ) : (
                                accounts.map((a) => (
                                    <tr key={a.id} className="border-b hover:bg-surface-container/50">
                                        <td className="p-4 font-mono text-sm">{a.code}</td>
                                        <td className="p-4 font-medium">{a.name}</td>
                                        <td className="p-4 text-sm capitalize">{a.type}</td>
                                        <td className="p-4 text-sm">
                                            <span className={`px-2 py-1 rounded text-xs font-semibold ${a.is_active ? 'bg-primary-container/20 text-primary-container' : 'bg-secondary-container text-secondary'}`}>
                                                {a.is_active ? 'Active' : 'Inactive'}
                                            </span>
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


AccountsIndex.layout = (page: any) => (
    <AdminLayout title="Chart of Accounts">
        {page}
    </AdminLayout>
);
