import React from 'react';
import { Head } from '@inertiajs/react';
import AdminLayout from '@/layouts/AdminLayout';

interface AccountRow {
    code: string;
    name: string;
    type: string;
    debit: string | number;
    credit: string | number;
}

interface Props {
    accounts: AccountRow[];
    totals: {
        debit: string | number;
        credit: string | number;
    };
}

export default function TrialBalance({ accounts, totals }: Props) {
    const formatCurrency = (amount: number | string) => {
        return new Intl.NumberFormat('en-NG', { style: 'currency', currency: 'NGN' }).format(Number(amount));
    };

    return (
        <>
            <Head title="Trial Balance" />

            <div className="max-w-5xl mx-auto space-y-6">
                <div>
                    <h1 className="text-2xl font-bold text-gray-900 tracking-tight">Trial Balance</h1>
                    <p className="text-gray-500 mt-1">A summary of all general ledger accounts and their current balances.</p>
                </div>

                <div className="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm text-left text-gray-500">
                            <thead className="text-xs text-gray-700 uppercase bg-gray-50 border-b">
                                <tr>
                                    <th className="px-6 py-4 w-24">Code</th>
                                    <th className="px-6 py-4">Account Name</th>
                                    <th className="px-6 py-4 w-32">Type</th>
                                    <th className="px-6 py-4 text-right">Debit Balance</th>
                                    <th className="px-6 py-4 text-right">Credit Balance</th>
                                </tr>
                            </thead>
                            <tbody>
                                {accounts.map(acc => (
                                    <tr key={acc.code} className="border-b hover:bg-gray-50/50">
                                        <td className="px-6 py-4 font-mono">{acc.code}</td>
                                        <td className="px-6 py-4 font-medium text-gray-900">{acc.name}</td>
                                        <td className="px-6 py-4 capitalize">{acc.type}</td>
                                        <td className="px-6 py-4 text-right font-mono">
                                            {Number(acc.debit) > 0 ? formatCurrency(acc.debit) : '-'}
                                        </td>
                                        <td className="px-6 py-4 text-right font-mono">
                                            {Number(acc.credit) > 0 ? formatCurrency(acc.credit) : '-'}
                                        </td>
                                    </tr>
                                ))}
                                {accounts.length === 0 && (
                                    <tr>
                                        <td colSpan={5} className="px-6 py-8 text-center text-gray-500">No account balances found.</td>
                                    </tr>
                                )}
                            </tbody>
                            <tfoot className="bg-gray-50 font-bold text-gray-900">
                                <tr>
                                    <td colSpan={3} className="px-6 py-4 text-right">Totals</td>
                                    <td className="px-6 py-4 text-right font-mono border-t-2 border-double border-gray-900">{formatCurrency(totals.debit)}</td>
                                    <td className="px-6 py-4 text-right font-mono border-t-2 border-double border-gray-900">{formatCurrency(totals.credit)}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>
        </>
    );
}

TrialBalance.layout = (page: any) => (
    <AdminLayout title="Trial Balance">
        {page}
    </AdminLayout>
);
// Preserved props from previous layout object:
TrialBalance.layoutProps = { breadcrumbs: [
        { title: 'Accounting Dashboard', href: '/admin/accounting' },
        { title: 'Reports', href: '/admin/reports' },
        { title: 'Trial Balance', href: '' },
    ], };
