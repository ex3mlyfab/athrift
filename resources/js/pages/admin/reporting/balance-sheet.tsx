import React from 'react';
import { Head } from '@inertiajs/react';
import AdminLayout from '@/layouts/AdminLayout';

interface AccountItem {
    name: string;
    amount: string | number;
}

interface Props {
    assets: AccountItem[];
    liabilities: AccountItem[];
    equity: AccountItem[];
    total_assets: string | number;
    total_liabilities: string | number;
    total_equity: string | number;
    total_liabilities_and_equity: string | number;
}

export default function BalanceSheet({ 
    assets, liabilities, equity, total_assets, total_liabilities, total_equity, total_liabilities_and_equity 
}: Props) {
    const formatCurrency = (amount: number | string) => {
        return new Intl.NumberFormat('en-NG', { style: 'currency', currency: 'NGN' }).format(Number(amount));
    };

    return (
        <>
            <Head title="Balance Sheet" />

            <div className="max-w-4xl mx-auto space-y-6">
                <div className="text-center mb-8">
                    <h1 className="text-2xl font-bold text-gray-900 tracking-tight uppercase">Balance Sheet</h1>
                    <p className="text-gray-500 mt-1">As of {new Date().toLocaleDateString()}</p>
                </div>

                <div className="grid md:grid-cols-2 gap-8">
                    
                    {/* Assets Column */}
                    <div className="bg-white rounded-xl shadow-sm border border-gray-200 p-8 flex flex-col h-full">
                        <h3 className="font-bold text-lg border-b-2 border-gray-900 pb-2 mb-4 uppercase">Assets</h3>
                        <div className="space-y-3 flex-1">
                            {assets.map((item, idx) => (
                                <div key={idx} className="flex justify-between text-gray-700">
                                    <span>{item.name}</span>
                                    <span className="font-mono">{formatCurrency(item.amount)}</span>
                                </div>
                            ))}
                            {assets.length === 0 && <div className="text-sm text-gray-400">No assets data.</div>}
                        </div>
                        <div className="flex justify-between font-bold text-gray-900 mt-8 pt-4 border-t-2 border-gray-900">
                            <span>Total Assets</span>
                            <span className="font-mono">{formatCurrency(total_assets)}</span>
                        </div>
                    </div>

                    {/* Liabilities & Equity Column */}
                    <div className="bg-white rounded-xl shadow-sm border border-gray-200 p-8 flex flex-col h-full space-y-8">
                        <div>
                            <h3 className="font-bold text-lg border-b-2 border-gray-900 pb-2 mb-4 uppercase">Liabilities</h3>
                            <div className="space-y-3">
                                {liabilities.map((item, idx) => (
                                    <div key={idx} className="flex justify-between text-gray-700">
                                        <span>{item.name}</span>
                                        <span className="font-mono">{formatCurrency(item.amount)}</span>
                                    </div>
                                ))}
                                {liabilities.length === 0 && <div className="text-sm text-gray-400">No liabilities data.</div>}
                            </div>
                            <div className="flex justify-between font-bold text-gray-900 mt-4 pt-2 border-t border-gray-100">
                                <span>Total Liabilities</span>
                                <span className="font-mono">{formatCurrency(total_liabilities)}</span>
                            </div>
                        </div>

                        <div className="flex-1">
                            <h3 className="font-bold text-lg border-b-2 border-gray-900 pb-2 mb-4 uppercase">Equity</h3>
                            <div className="space-y-3">
                                {equity.map((item, idx) => (
                                    <div key={idx} className="flex justify-between text-gray-700">
                                        <span>{item.name}</span>
                                        <span className="font-mono">{formatCurrency(item.amount)}</span>
                                    </div>
                                ))}
                                {equity.length === 0 && <div className="text-sm text-gray-400">No equity data.</div>}
                            </div>
                            <div className="flex justify-between font-bold text-gray-900 mt-4 pt-2 border-t border-gray-100">
                                <span>Total Equity</span>
                                <span className="font-mono">{formatCurrency(total_equity)}</span>
                            </div>
                        </div>

                        <div className="flex justify-between font-bold text-emerald-700 mt-8 pt-4 border-t-2 border-gray-900 bg-emerald-50 -mx-8 -mb-8 px-8 py-4 rounded-b-xl">
                            <span>Total Liab. & Equity</span>
                            <span className="font-mono">{formatCurrency(total_liabilities_and_equity)}</span>
                        </div>
                    </div>

                </div>
            </div>
        </>
    );
}

BalanceSheet.layout = (page: any) => (
    <AdminLayout title="Balance Sheet">
        {page}
    </AdminLayout>
);
// Preserved props from previous layout object:
BalanceSheet.layoutProps = { breadcrumbs: [
        { title: 'Accounting Dashboard', href: '/admin/accounting' },
        { title: 'Reports', href: '/admin/reports' },
        { title: 'Balance Sheet', href: '' },
    ], };
