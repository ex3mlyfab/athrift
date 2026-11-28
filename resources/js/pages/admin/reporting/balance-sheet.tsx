import { Head } from '@inertiajs/react';
import React from 'react';
import AdminLayout from '@/layouts/AdminLayout';

interface AccountItem {
    name: string;
    amount: string | number;
}

interface Props {
    as_of?: string;
    balanced?: boolean;
    assets: AccountItem[];
    liabilities: AccountItem[];
    equity: AccountItem[];
    total_assets: string | number;
    total_liabilities: string | number;
    total_equity: string | number;
    total_liabilities_and_equity: string | number;
}

export default function BalanceSheet({
    as_of,
    balanced,
    assets,
    liabilities,
    equity,
    total_assets,
    total_liabilities,
    total_equity,
    total_liabilities_and_equity,
}: Props) {
    const formatCurrency = (amount: number | string) => {
        return new Intl.NumberFormat('en-NG', {
            style: 'currency',
            currency: 'NGN',
        }).format(Number(amount));
    };

    return (
        <>
            <Head title="Balance Sheet" />

            <div className="mx-auto max-w-4xl space-y-6">
                <div className="mb-8 text-center">
                    <h1 className="text-2xl font-bold tracking-tight text-gray-900 uppercase">
                        Balance Sheet
                    </h1>
                    <p className="mt-1 text-gray-500">
                        As of {as_of ?? new Date().toLocaleDateString()}
                    </p>
                    {balanced === false && (
                        <p className="mt-2 text-sm font-semibold text-red-600">
                            Assets do not equal liabilities plus equity.
                        </p>
                    )}
                    {as_of && (
                        <a
                            href={`/admin/reports/balance-sheet/export?end_date=${as_of}`}
                            className="mt-3 inline-block rounded-lg bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-800"
                        >
                            Export CSV
                        </a>
                    )}
                </div>

                <div className="grid gap-8 md:grid-cols-2">
                    {/* Assets Column */}
                    <div className="flex h-full flex-col rounded-xl border border-gray-200 bg-white p-8 shadow-sm">
                        <h3 className="mb-4 border-b-2 border-gray-900 pb-2 text-lg font-bold uppercase">
                            Assets
                        </h3>
                        <div className="flex-1 space-y-3">
                            {assets.map((item, idx) => (
                                <div
                                    key={idx}
                                    className="flex justify-between text-gray-700"
                                >
                                    <span>{item.name}</span>
                                    <span className="font-mono">
                                        {formatCurrency(item.amount)}
                                    </span>
                                </div>
                            ))}
                            {assets.length === 0 && (
                                <div className="text-sm text-gray-400">
                                    No assets data.
                                </div>
                            )}
                        </div>
                        <div className="mt-8 flex justify-between border-t-2 border-gray-900 pt-4 font-bold text-gray-900">
                            <span>Total Assets</span>
                            <span className="font-mono">
                                {formatCurrency(total_assets)}
                            </span>
                        </div>
                    </div>

                    {/* Liabilities & Equity Column */}
                    <div className="flex h-full flex-col space-y-8 rounded-xl border border-gray-200 bg-white p-8 shadow-sm">
                        <div>
                            <h3 className="mb-4 border-b-2 border-gray-900 pb-2 text-lg font-bold uppercase">
                                Liabilities
                            </h3>
                            <div className="space-y-3">
                                {liabilities.map((item, idx) => (
                                    <div
                                        key={idx}
                                        className="flex justify-between text-gray-700"
                                    >
                                        <span>{item.name}</span>
                                        <span className="font-mono">
                                            {formatCurrency(item.amount)}
                                        </span>
                                    </div>
                                ))}
                                {liabilities.length === 0 && (
                                    <div className="text-sm text-gray-400">
                                        No liabilities data.
                                    </div>
                                )}
                            </div>
                            <div className="mt-4 flex justify-between border-t border-gray-100 pt-2 font-bold text-gray-900">
                                <span>Total Liabilities</span>
                                <span className="font-mono">
                                    {formatCurrency(total_liabilities)}
                                </span>
                            </div>
                        </div>

                        <div className="flex-1">
                            <h3 className="mb-4 border-b-2 border-gray-900 pb-2 text-lg font-bold uppercase">
                                Equity
                            </h3>
                            <div className="space-y-3">
                                {equity.map((item, idx) => (
                                    <div
                                        key={idx}
                                        className="flex justify-between text-gray-700"
                                    >
                                        <span>{item.name}</span>
                                        <span className="font-mono">
                                            {formatCurrency(item.amount)}
                                        </span>
                                    </div>
                                ))}
                                {equity.length === 0 && (
                                    <div className="text-sm text-gray-400">
                                        No equity data.
                                    </div>
                                )}
                            </div>
                            <div className="mt-4 flex justify-between border-t border-gray-100 pt-2 font-bold text-gray-900">
                                <span>Total Equity</span>
                                <span className="font-mono">
                                    {formatCurrency(total_equity)}
                                </span>
                            </div>
                        </div>

                        <div className="-mx-8 mt-8 -mb-8 flex justify-between rounded-b-xl border-t-2 border-gray-900 bg-emerald-50 px-8 py-4 pt-4 font-bold text-emerald-700">
                            <span>Total Liab. & Equity</span>
                            <span className="font-mono">
                                {formatCurrency(total_liabilities_and_equity)}
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </>
    );
}

BalanceSheet.layout = (page: any) => (
    <AdminLayout title="Balance Sheet">{page}</AdminLayout>
);
// Preserved props from previous layout object:
BalanceSheet.layoutProps = {
    breadcrumbs: [
        { title: 'Accounting Dashboard', href: '/admin/accounting' },
        { title: 'Reports', href: '/admin/reports' },
        { title: 'Balance Sheet', href: '' },
    ],
};
