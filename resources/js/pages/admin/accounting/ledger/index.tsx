import AdminLayout from '@/layouts/AdminLayout';
import { Head } from '@inertiajs/react';

export default function LedgerIndex({ lines }: { lines: any[] }) {
    return (
        <>
            <Head title="General Ledger" />
            <div className="dashboard-body">
                <div className="flex justify-between items-center mb-6">
                    <h3 className="dashboard-placeholder__title m-0">General Ledger</h3>
                </div>
                
                <div className="bg-white rounded shadow-sm overflow-hidden">
                    <table className="w-full text-left border-collapse">
                        <thead className="bg-surface-container text-secondary text-sm border-b">
                            <tr>
                                <th className="p-4">Date</th>
                                <th className="p-4">Journal Ref</th>
                                <th className="p-4">Account</th>
                                <th className="p-4 text-right">Debit</th>
                                <th className="p-4 text-right">Credit</th>
                                <th className="p-4 text-right">Balance</th>
                            </tr>
                        </thead>
                        <tbody>
                            {lines.length === 0 ? (
                                <tr>
                                    <td colSpan={6} className="p-6 text-center text-secondary">
                                        No ledger lines found.
                                    </td>
                                </tr>
                            ) : (
                                lines.map((l) => (
                                    <tr key={l.id} className="border-b hover:bg-surface-container/50">
                                        <td className="p-4 font-mono text-sm">
                                            {new Date(l.recorded_at).toLocaleString()}
                                        </td>
                                        <td className="p-4 font-mono text-sm">{l.journal_entry?.reference}</td>
                                        <td className="p-4 text-sm">{l.account?.name} ({l.account?.code})</td>
                                        <td className="p-4 font-mono text-sm text-right">
                                            {l.type === 'debit' ? new Intl.NumberFormat('en-NG', { style: 'currency', currency: l.currency }).format(l.amount) : '-'}
                                        </td>
                                        <td className="p-4 font-mono text-sm text-right">
                                            {l.type === 'credit' ? new Intl.NumberFormat('en-NG', { style: 'currency', currency: l.currency }).format(l.amount) : '-'}
                                        </td>
                                        <td className="p-4 font-mono text-sm text-right">
                                            {new Intl.NumberFormat('en-NG', { style: 'currency', currency: l.currency }).format(l.balance_after)}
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


LedgerIndex.layout = (page: any) => (
    <AdminLayout title="General Ledger">
        {page}
    </AdminLayout>
);
