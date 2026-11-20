import { Head } from '@inertiajs/react';
import React from 'react';
import AdminLayout from '@/layouts/AdminLayout';

interface AccountRow {
    code: string;
    name: string;
    type: string;
    opening: string | number;
    debit: string | number;
    credit: string | number;
    closing: string | number;
}

interface Props {
    period: {
        start: string;
        end: string;
    };
    accounts: AccountRow[];
    totals: {
        opening: string | number;
        debit: string | number;
        credit: string | number;
        closing: string | number;
    };
}

export default function TrialBalance({ period, accounts, totals }: Props) {
    const formatCurrency = (amount: number | string) => {
        return new Intl.NumberFormat('en-NG', {
            style: 'currency',
            currency: 'NGN',
        }).format(Number(amount));
    };

    return (
        <>
            <Head title="Trial Balance" />

            <div className="mx-auto max-w-6xl space-y-6">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight text-gray-900">
                            Trial Balance
                        </h1>
                        <p className="mt-1 text-gray-500">
                            Posted entries from {period.start} to {period.end}.
                        </p>
                    </div>
                    <a
                        href={`/admin/reports/trial-balance/export?start_date=${period.start}&end_date=${period.end}`}
                        className="rounded-lg bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-800"
                    >
                        Export CSV
                    </a>
                </div>

                <div className="overflow-hidden rounded-xl border border-gray-100 bg-white shadow-sm">
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm text-gray-500">
                            <thead className="border-b bg-gray-50 text-xs text-gray-700 uppercase">
                                <tr>
                                    <th className="w-24 px-6 py-4">Code</th>
                                    <th className="px-6 py-4">Account Name</th>
                                    <th className="w-32 px-6 py-4">Type</th>
                                    <th className="px-6 py-4 text-right">
                                        Opening
                                    </th>
                                    <th className="px-6 py-4 text-right">
                                        Period Debit
                                    </th>
                                    <th className="px-6 py-4 text-right">
                                        Period Credit
                                    </th>
                                    <th className="px-6 py-4 text-right">
                                        Closing
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {accounts.map((acc) => (
                                    <tr
                                        key={acc.code}
                                        className="border-b hover:bg-gray-50/50"
                                    >
                                        <td className="px-6 py-4 font-mono">
                                            {acc.code}
                                        </td>
                                        <td className="px-6 py-4 font-medium text-gray-900">
                                            {acc.name}
                                        </td>
                                        <td className="px-6 py-4 capitalize">
                                            {acc.type}
                                        </td>
                                        <td className="px-6 py-4 text-right font-mono">
                                            {formatCurrency(acc.opening)}
                                        </td>
                                        <td className="px-6 py-4 text-right font-mono">
                                            {Number(acc.debit) > 0
                                                ? formatCurrency(acc.debit)
                                                : '-'}
                                        </td>
                                        <td className="px-6 py-4 text-right font-mono">
                                            {Number(acc.credit) > 0
                                                ? formatCurrency(acc.credit)
                                                : '-'}
                                        </td>
                                        <td className="px-6 py-4 text-right font-mono font-semibold text-gray-900">
                                            {formatCurrency(acc.closing)}
                                        </td>
                                    </tr>
                                ))}
                                {accounts.length === 0 && (
                                    <tr>
                                        <td
                                            colSpan={7}
                                            className="px-6 py-8 text-center text-gray-500"
                                        >
                                            No posted movements in this period.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                            <tfoot className="bg-gray-50 font-bold text-gray-900">
                                <tr>
                                    <td
                                        colSpan={3}
                                        className="px-6 py-4 text-right"
                                    >
                                        Totals
                                    </td>
                                    <td className="border-t-2 border-double border-gray-900 px-6 py-4 text-right font-mono">
                                        {formatCurrency(totals.opening)}
                                    </td>
                                    <td className="border-t-2 border-double border-gray-900 px-6 py-4 text-right font-mono">
                                        {formatCurrency(totals.debit)}
                                    </td>
                                    <td className="border-t-2 border-double border-gray-900 px-6 py-4 text-right font-mono">
                                        {formatCurrency(totals.credit)}
                                    </td>
                                    <td className="border-t-2 border-double border-gray-900 px-6 py-4 text-right font-mono">
                                        {formatCurrency(totals.closing)}
                                    </td>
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
    <AdminLayout title="Trial Balance">{page}</AdminLayout>
);
// Preserved props from previous layout object:
TrialBalance.layoutProps = {
    breadcrumbs: [
        { title: 'Accounting Dashboard', href: '/admin/accounting' },
        { title: 'Reports', href: '/admin/reports' },
        { title: 'Trial Balance', href: '' },
    ],
};
