import React from 'react';
import { Head, Link } from '@inertiajs/react';
import AdminLayout from '@/layouts/AdminLayout';
import { Card, CardContent, CardHeader, CardTitle, CardDescription } from '@/components/ui/card';
import { BookOpen, TrendingUp, Scale } from 'lucide-react';

export default function ReportingIndex() {
    return (
        <>
            <Head title="Financial Reports" />

            <div className="max-w-6xl mx-auto space-y-6">
                <div>
                    <h1 className="text-2xl font-bold text-gray-900 tracking-tight">Financial Reports</h1>
                    <p className="text-gray-500 mt-1">Generate and view essential accounting statements for the cooperative.</p>
                </div>

                <div className="grid md:grid-cols-3 gap-6">
                    <Card className="hover:border-blue-500 transition-colors cursor-pointer group hover:bg-gray-50">
                        <Link href="/admin/reports/trial-balance" className="block w-full h-full">
                            <CardHeader>
                                <Scale className="h-8 w-8 text-blue-500 mb-2 group-hover:scale-110 transition-transform" />
                                <CardTitle>Trial Balance</CardTitle>
                                <CardDescription>View a summary of all general ledger accounts and their current balances.</CardDescription>
                            </CardHeader>
                        </Link>
                    </Card>

                    <Card className="hover:border-emerald-500 transition-colors cursor-pointer group hover:bg-gray-50">
                        <Link href="/admin/reports/income-statement" className="block w-full h-full">
                            <CardHeader>
                                <TrendingUp className="h-8 w-8 text-emerald-500 mb-2 group-hover:scale-110 transition-transform" />
                                <CardTitle>Income Statement</CardTitle>
                                <CardDescription>Analyze revenues, expenses, and net income over a specific period.</CardDescription>
                            </CardHeader>
                        </Link>
                    </Card>

                    <Card className="hover:border-purple-500 transition-colors cursor-pointer group hover:bg-gray-50">
                        <Link href="/admin/reports/balance-sheet" className="block w-full h-full">
                            <CardHeader>
                                <BookOpen className="h-8 w-8 text-purple-500 mb-2 group-hover:scale-110 transition-transform" />
                                <CardTitle>Balance Sheet</CardTitle>
                                <CardDescription>A snapshot of assets, liabilities, and equity at a specific point in time.</CardDescription>
                            </CardHeader>
                        </Link>
                    </Card>
                </div>
            </div>
        </>
    );
}

ReportingIndex.layout = (page: any) => (
    <AdminLayout title="Financial Reports">
        {page}
    </AdminLayout>
);
// Preserved props from previous layout object:
ReportingIndex.layoutProps = { breadcrumbs: [
        { title: 'Accounting Dashboard', href: '/admin/accounting' },
        { title: 'Reports', href: '/admin/reports' },
    ], };
