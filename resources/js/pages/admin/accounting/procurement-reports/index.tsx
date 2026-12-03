import { Head } from '@inertiajs/react';
import { BarChart3, CalendarRange, FileSearch, Scale } from 'lucide-react';
import React, { useState } from 'react';
import { show } from '@/actions/App/Http/Controllers/Admin/Accounting/ProcurementReportController';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AdminLayout from '@/layouts/AdminLayout';

interface Supplier {
    id: string;
    code: string;
    name: string;
}

interface Props {
    suppliers: Supplier[];
    defaults: {
        as_of: string;
        from: string;
        to: string;
    };
}

const REPORTS = [
    {
        value: 'ap-aging',
        label: 'AP aging',
        description: 'Outstanding supplier bills grouped by days past due.',
        icon: CalendarRange,
    },
    {
        value: 'reconciliation',
        label: 'Supplier reconciliation',
        description:
            'Compare AP, advances, and withholding tax with their control accounts.',
        icon: Scale,
    },
    {
        value: 'commitments',
        label: 'Open commitments',
        description: 'Approved purchase-order value still awaiting receipt.',
        icon: FileSearch,
    },
    {
        value: 'match-exceptions',
        label: 'Match exceptions',
        description: 'Disputed invoices, variances, and approved overrides.',
        icon: BarChart3,
    },
    {
        value: 'spend',
        label: 'Supplier spend',
        description:
            'Posted supplier invoices grouped by supplier for a period.',
        icon: BarChart3,
    },
    {
        value: 'variance',
        label: 'Invoice variance',
        description:
            'Posted invoice differences between bills and received value.',
        icon: Scale,
    },
    {
        value: 'statement',
        label: 'Supplier statement',
        description:
            'Posted AP movements, settlements, and running balance for one supplier.',
        icon: FileSearch,
    },
] as const;

type ReportType = (typeof REPORTS)[number]['value'];

export default function ProcurementReportsIndex({
    suppliers,
    defaults,
}: Props) {
    const [report, setReport] = useState<ReportType>('ap-aging');
    const selected =
        REPORTS.find((item) => item.value === report) ?? REPORTS[0];
    const isSnapshot = ['ap-aging', 'reconciliation', 'commitments'].includes(
        report,
    );
    const SelectedIcon = selected.icon;

    return (
        <>
            <Head title="Procurement Reports" />
            <div className="dashboard-body space-y-6">
                <div>
                    <p className="text-xs font-bold tracking-[0.16em] text-indigo-700 uppercase dark:text-indigo-400">
                        Procurement finance
                    </p>
                    <h1 className="mt-2 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl dark:text-slate-100">
                        Reports & reconciliations
                    </h1>
                    <p className="mt-2 max-w-2xl text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                        Trace supplier obligations from posted accounting
                        evidence. Snapshot reports use a cutoff date; activity
                        reports use a period.
                    </p>
                </div>

                <div className="grid gap-6 lg:grid-cols-[1.15fr_0.85fr]">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-lg">
                                Build a report
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <form
                                action={show.url()}
                                method="get"
                                className="space-y-5"
                            >
                                <div className="space-y-2">
                                    <Label htmlFor="report">Report</Label>
                                    <select
                                        id="report"
                                        name="report"
                                        value={report}
                                        onChange={(event) =>
                                            setReport(
                                                event.target
                                                    .value as ReportType,
                                            )
                                        }
                                        className="h-10 w-full rounded-md border border-slate-300 bg-white px-3 text-sm font-medium text-slate-900 focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:outline-none dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100"
                                    >
                                        {REPORTS.map((item) => (
                                            <option
                                                key={item.value}
                                                value={item.value}
                                            >
                                                {item.label}
                                            </option>
                                        ))}
                                    </select>
                                </div>

                                {isSnapshot ? (
                                    <div className="space-y-2">
                                        <Label htmlFor="as_of">As of</Label>
                                        <Input
                                            id="as_of"
                                            name="as_of"
                                            type="date"
                                            defaultValue={defaults.as_of}
                                            required
                                        />
                                    </div>
                                ) : (
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <div className="space-y-2">
                                            <Label htmlFor="from">From</Label>
                                            <Input
                                                id="from"
                                                name="from"
                                                type="date"
                                                defaultValue={defaults.from}
                                                required
                                            />
                                        </div>
                                        <div className="space-y-2">
                                            <Label htmlFor="to">To</Label>
                                            <Input
                                                id="to"
                                                name="to"
                                                type="date"
                                                defaultValue={defaults.to}
                                                required
                                            />
                                        </div>
                                    </div>
                                )}

                                <div className="space-y-2">
                                    <Label htmlFor="supplier_id">
                                        Supplier
                                    </Label>
                                    <select
                                        id="supplier_id"
                                        name="supplier_id"
                                        required={report === 'statement'}
                                        className="h-10 w-full rounded-md border border-slate-300 bg-white px-3 text-sm font-medium text-slate-900 focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:outline-none dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100"
                                    >
                                        <option value="">
                                            {report === 'statement'
                                                ? 'Select a supplier'
                                                : 'All suppliers'}
                                        </option>
                                        {suppliers.map((supplier) => (
                                            <option
                                                key={supplier.id}
                                                value={supplier.id}
                                            >
                                                {supplier.code} —{' '}
                                                {supplier.name}
                                            </option>
                                        ))}
                                    </select>
                                </div>

                                <Button
                                    type="submit"
                                    className="h-11 w-full px-5 font-semibold sm:w-auto"
                                >
                                    Generate report
                                </Button>
                            </form>
                        </CardContent>
                    </Card>

                    <Card className="border-indigo-200 bg-indigo-50/60 dark:border-indigo-800 dark:bg-indigo-950/30">
                        <CardContent className="flex h-full flex-col justify-center p-6">
                            <SelectedIcon
                                className="h-8 w-8 text-indigo-700 dark:text-indigo-400"
                                aria-hidden="true"
                            />
                            <p className="mt-5 text-xs font-bold tracking-wide text-indigo-700 uppercase dark:text-indigo-400">
                                Selected report
                            </p>
                            <h2 className="mt-2 text-xl font-bold text-slate-900 dark:text-slate-100">
                                {selected.label}
                            </h2>
                            <p className="mt-3 text-sm leading-relaxed text-slate-700 dark:text-slate-300">
                                {selected.description}
                            </p>
                            <p className="mt-6 border-t border-indigo-200 pt-4 text-sm leading-relaxed text-slate-600 dark:border-indigo-800 dark:text-slate-300">
                                Drafts are excluded from financial totals.
                                Export access is controlled separately from
                                report viewing.
                            </p>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </>
    );
}

ProcurementReportsIndex.layout = (page: React.ReactNode) => (
    <AdminLayout title="Procurement Reports">{page}</AdminLayout>
);
