import React from 'react';
import { Head } from '@inertiajs/react';
import AdminLayout from '@/layouts/AdminLayout';

interface AccountItem {
    name: string;
    amount: string | number;
}

interface Props {
    revenues: AccountItem[];
    expenses: AccountItem[];
    total_revenue: string | number;
    total_expense: string | number;
    net_income: string | number;
}

export default function IncomeStatement({ revenues, expenses, total_revenue, total_expense, net_income }: Props) {
    const formatCurrency = (amount: number | string) => {
        return new Intl.NumberFormat('en-NG', { style: 'currency', currency: 'NGN' }).format(Number(amount));
    };

    return (
        <>
            <Head title="Income Statement" />

            <div className="max-w-4xl mx-auto space-y-6">
                <div className="text-center mb-8">
                    <h1 className="text-2xl font-bold text-gray-900 tracking-tight uppercase">Income Statement</h1>
                    <p className="text-gray-500 mt-1">For the Period Ended {new Date().toLocaleDateString()}</p>
                </div>

                <div className="bg-white rounded-xl shadow-sm border border-gray-200 p-8 space-y-8">
                    
                    {/* Revenues Section */}
                    <div>
                        <h3 className="font-bold text-lg border-b pb-2 mb-4">Revenues</h3>
                        <div className="space-y-3">
                            {revenues.map((item, idx) => (
                                <div key={idx} className="flex justify-between text-gray-700">
                                    <span>{item.name}</span>
                                    <span className="font-mono">{formatCurrency(item.amount)}</span>
                                </div>
                            ))}
                            {revenues.length === 0 && <div className="text-sm text-gray-400">No revenue data.</div>}
                        </div>
                        <div className="flex justify-between font-bold text-gray-900 mt-4 pt-2 border-t border-gray-100">
                            <span>Total Revenues</span>
                            <span className="font-mono">{formatCurrency(total_revenue)}</span>
                        </div>
                    </div>

                    {/* Expenses Section */}
                    <div>
                        <h3 className="font-bold text-lg border-b pb-2 mb-4">Expenses</h3>
                        <div className="space-y-3">
                            {expenses.map((item, idx) => (
                                <div key={idx} className="flex justify-between text-gray-700">
                                    <span>{item.name}</span>
                                    <span className="font-mono">{formatCurrency(item.amount)}</span>
                                </div>
                            ))}
                            {expenses.length === 0 && <div className="text-sm text-gray-400">No expense data.</div>}
                        </div>
                        <div className="flex justify-between font-bold text-gray-900 mt-4 pt-2 border-t border-gray-100">
                            <span>Total Expenses</span>
                            <span className="font-mono">{formatCurrency(total_expense)}</span>
                        </div>
                    </div>

                    {/* Net Income Section */}
                    <div className="pt-6 border-t-2 border-gray-900 flex justify-between items-center bg-gray-50 -mx-8 px-8 py-4 rounded-b-xl">
                        <span className="font-bold text-xl uppercase tracking-wider">Net Income</span>
                        <span className={`font-bold font-mono text-xl ${Number(net_income) >= 0 ? 'text-emerald-600' : 'text-red-600'}`}>
                            {formatCurrency(net_income)}
                        </span>
                    </div>

                </div>
            </div>
        </>
    );
}

IncomeStatement.layout = (page: any) => (
    <AdminLayout title="Income Statement">
        {page}
    </AdminLayout>
);
// Preserved props from previous layout object:
IncomeStatement.layoutProps = { breadcrumbs: [
        { title: 'Accounting Dashboard', href: '/admin/accounting' },
        { title: 'Reports', href: '/admin/reports' },
        { title: 'Income Statement', href: '' },
    ], };
