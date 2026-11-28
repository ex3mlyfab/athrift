import { Head, Link } from '@inertiajs/react';
import { BookOpen, TrendingUp, Scale } from 'lucide-react';
import React from 'react';
import {
    Card,
    CardHeader,
    CardTitle,
    CardDescription,
} from '@/components/ui/card';
import AdminLayout from '@/layouts/AdminLayout';

export default function ReportingIndex() {
    return (
        <>
            <Head title="Financial Reports" />

            <div className="mx-auto max-w-6xl space-y-6">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight text-gray-900">
                        Financial Reports
                    </h1>
                    <p className="mt-1 text-gray-500">
                        Generate and view essential accounting statements for
                        the cooperative.
                    </p>
                </div>

                <div className="grid gap-6 md:grid-cols-3">
                    <Card className="group cursor-pointer transition-colors hover:border-blue-500 hover:bg-gray-50">
                        <Link
                            href="/admin/reports/trial-balance"
                            className="block h-full w-full"
                        >
                            <CardHeader>
                                <Scale className="mb-2 h-8 w-8 text-blue-500 transition-transform group-hover:scale-110" />
                                <CardTitle>Trial Balance</CardTitle>
                                <CardDescription>
                                    View a summary of all general ledger
                                    accounts and their current balances.
                                </CardDescription>
                            </CardHeader>
                        </Link>
                    </Card>

                    <Card className="group cursor-pointer transition-colors hover:border-emerald-500 hover:bg-gray-50">
                        <Link
                            href="/admin/reports/income-statement"
                            className="block h-full w-full"
                        >
                            <CardHeader>
                                <TrendingUp className="mb-2 h-8 w-8 text-emerald-500 transition-transform group-hover:scale-110" />
                                <CardTitle>Income Statement</CardTitle>
                                <CardDescription>
                                    Analyze revenues, expenses, and net income
                                    over a specific period.
                                </CardDescription>
                            </CardHeader>
                        </Link>
                    </Card>

                    <Card className="group cursor-pointer transition-colors hover:border-purple-500 hover:bg-gray-50">
                        <Link
                            href="/admin/reports/balance-sheet"
                            className="block h-full w-full"
                        >
                            <CardHeader>
                                <BookOpen className="mb-2 h-8 w-8 text-purple-500 transition-transform group-hover:scale-110" />
                                <CardTitle>Balance Sheet</CardTitle>
                                <CardDescription>
                                    A snapshot of assets, liabilities, and
                                    equity at a specific point in time.
                                </CardDescription>
                            </CardHeader>
                        </Link>
                    </Card>
                </div>
            </div>
        </>
    );
}

ReportingIndex.layout = (page: any) => (
    <AdminLayout title="Financial Reports">{page}</AdminLayout>
);
// Preserved props from previous layout object:
ReportingIndex.layoutProps = {
    breadcrumbs: [
        { title: 'Accounting Dashboard', href: '/admin/accounting' },
        { title: 'Reports', href: '/admin/reports' },
    ],
};
