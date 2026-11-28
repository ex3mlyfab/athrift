import { Head } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import AdminLayout from '@/layouts/AdminLayout';

export default function AccountsIndex({ accounts }: { accounts: any[] }) {
    return (
        <>
            <Head title="Chart of Accounts" />
            <div className="dashboard-body">
                <div className="mb-6 flex items-center justify-between">
                    <h3 className="dashboard-placeholder__title m-0">
                        Chart of Accounts
                    </h3>
                    <Button>New Account</Button>
                </div>

                <div className="overflow-hidden rounded bg-white shadow-sm">
                    <table className="w-full border-collapse text-left">
                        <thead className="bg-surface-container border-b text-sm text-secondary">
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
                                    <td
                                        colSpan={4}
                                        className="p-6 text-center text-secondary"
                                    >
                                        No accounts found.
                                    </td>
                                </tr>
                            ) : (
                                accounts.map((a) => (
                                    <tr
                                        key={a.id}
                                        className="hover:bg-surface-container/50 border-b"
                                    >
                                        <td className="p-4 font-mono text-sm">
                                            {a.code}
                                        </td>
                                        <td className="p-4 font-medium">
                                            {a.name}
                                        </td>
                                        <td className="p-4 text-sm capitalize">
                                            {a.type}
                                        </td>
                                        <td className="p-4 text-sm">
                                            <span
                                                className={`rounded px-2 py-1 text-xs font-semibold ${a.is_active ? 'bg-primary-container/20 text-primary-container' : 'bg-secondary-container text-secondary'}`}
                                            >
                                                {a.is_active
                                                    ? 'Active'
                                                    : 'Inactive'}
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
    <AdminLayout title="Chart of Accounts">{page}</AdminLayout>
);
