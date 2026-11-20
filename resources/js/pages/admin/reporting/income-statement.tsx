import { Head } from '@inertiajs/react';
import React from 'react';
import AdminLayout from '@/layouts/AdminLayout';

interface AccountItem {
    name: string;
    amount: string | number;
}

interface Period {
    start: string;
    end: string;
}

interface Props {
    period: Period;
    revenues: AccountItem[];
    expenses: AccountItem[];
    total_revenue: string | number;
    total_expense: string | number;
    net_income: string | number;
    comparative?: {
        period: Period;
        total_revenue: string | number;
        total_expense: string | number;
        net_income: string | number;
    };
}

export default function IncomeStatement({
    period,
    revenues,
    expenses,
    total_revenue,
    total_expense,
    net_income,
    comparative,
}: Props) {
    const formatCurrency = (amount: number | string) => {
        return new Intl.NumberFormat('en-NG', {
            style: 'currency',
            currency: 'NGN',
        }).format(Number(amount));
    };

    return (
        <>
            <Head title="Income Statement" />

            <div className="mx-auto max-w-4xl space-y-6">
                <div className="mb-8 text-center">
                    <h1 className="text-2xl font-bold tracking-tight text-gray-900 uppercase">
                        Income Statement
                    </h1>
                    <p className="mt-1 text-gray-500">
                        For the period {period.start} to {period.end}
                    </p>
                    <a
                        href={`/admin/reports/income-statement/export?start_date=${period.start}&end_date=${period.end}`}
                        className="mt-3 inline-block rounded-lg bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-800"
                    >
                        Export CSV
                    </a>
                </div>

                <div className="space-y-8 rounded-xl border border-gray-200 bg-white p-8 shadow-sm">
                    {/* Revenues Section */}
                    <div>
                        <h3 className="mb-4 border-b pb-2 text-lg font-bold">
                            Revenues
                        </h3>
                        <div className="space-y-3">
                            {revenues.map((item, idx) => (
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
                            {revenues.length === 0 && (
                                <div className="text-sm text-gray-400">
                                    No revenue data.
                                </div>
                            )}
                        </div>
                        <div className="mt-4 flex justify-between border-t border-gray-100 pt-2 font-bold text-gray-900">
                            <span>Total Revenues</span>
                            <span className="font-mono">
                                {formatCurrency(total_revenue)}
                            </span>
                        </div>
                    </div>

                    {/* Expenses Section */}
                    <div>
                        <h3 className="mb-4 border-b pb-2 text-lg font-bold">
                            Expenses
                        </h3>
                        <div className="space-y-3">
                            {expenses.map((item, idx) => (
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
                            {expenses.length === 0 && (
                                <div className="text-sm text-gray-400">
                                    No expense data.
                                </div>
                            )}
                        </div>
                        <div className="mt-4 flex justify-between border-t border-gray-100 pt-2 font-bold text-gray-900">
                            <span>Total Expenses</span>
                            <span className="font-mono">
                                {formatCurrency(total_expense)}
                            </span>
                        </div>
                    </div>

                    {/* Net Income Section */}
                    <div className="-mx-8 flex items-center justify-between rounded-b-xl border-t-2 border-gray-900 bg-gray-50 px-8 py-4 pt-6">
                        <span className="text-xl font-bold tracking-wider uppercase">
                            Net Income
                        </span>
                        <span
                            className={`font-mono text-xl font-bold ${Number(net_income) >= 0 ? 'text-emerald-600' : 'text-red-600'}`}
                        >
                            {formatCurrency(net_income)}
                        </span>
                    </div>

                    {comparative && (
                        <div className="pt-4 text-sm text-gray-600">
                            <p className="mb-2 font-semibold text-gray-800">
                                Comparative period {comparative.period.start} to{' '}
                                {comparative.period.end}
                            </p>
                            <div className="grid grid-cols-3 gap-4">
                                <div>
                                    <p className="text-xs text-gray-500 uppercase">
                                        Revenue
                                    </p>
                                    <p className="font-mono">
                                        {formatCurrency(
                                            comparative.total_revenue,
                                        )}
                                    </p>
                                </div>
                                <div>
                                    <p className="text-xs text-gray-500 uppercase">
                                        Expenses
                                    </p>
                                    <p className="font-mono">
                                        {formatCurrency(
                                            comparative.total_expense,
                                        )}
                                    </p>
                                </div>
                                <div>
                                    <p className="text-xs text-gray-500 uppercase">
                                        Net Income
                                    </p>
                                    <p className="font-mono">
                                        {formatCurrency(comparative.net_income)}
                                    </p>
                                </div>
                            </div>
                        </div>
                    )}
                </div>
            </div>
        </>
    );
}

IncomeStatement.layout = (page: any) => (
    <AdminLayout title="Income Statement">{page}</AdminLayout>
);
// Preserved props from previous layout object:
IncomeStatement.layoutProps = {
    breadcrumbs: [
        { title: 'Accounting Dashboard', href: '/admin/accounting' },
        { title: 'Reports', href: '/admin/reports' },
        { title: 'Income Statement', href: '' },
    ],
};
