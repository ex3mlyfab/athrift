import { Head, Link } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { Plus, Users, UserCheck, UserX } from 'lucide-react';
import React, { useMemo } from 'react';
import {
    create,
    show,
} from '@/actions/App/Http/Controllers/Admin/Accounting/SupplierController';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { DataTable } from '@/components/ui/data-table';
import AdminLayout from '@/layouts/AdminLayout';

interface Supplier {
    id: string;
    code: string;
    name: string;
    legal_name: string | null;
    contact_person: string | null;
    phone: string | null;
    status: string;
    payment_terms_days: number;
    credit_limit: string | null;
}

interface Summary {
    original_kobo: number;
    recognized_kobo: number;
    settled_kobo: number;
    outstanding_kobo: number;
}

interface Props {
    suppliers: {
        data: Supplier[];
        prev_page_url: string | null;
        next_page_url: string | null;
        current_page: number;
        last_page: number;
    };
    summaries: Record<string, Summary>;
    canManage: boolean;
    snapshots: { total: number; active: number; inactive: number };
}

const currency = (kobo: number) =>
    new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: 'NGN',
    }).format(kobo / 100);

export default function SuppliersIndex({
    suppliers,
    summaries,
    canManage,
    snapshots,
}: Props) {
    const columns = useMemo<ColumnDef<Supplier>[]>(
        () => [
            {
                accessorKey: 'code',
                header: 'Code',
                cell: ({ row }) => (
                    <span className="font-mono text-xs font-semibold">
                        {row.original.code}
                    </span>
                ),
            },
            {
                accessorKey: 'name',
                header: 'Supplier',
                cell: ({ row }) => (
                    <div>
                        <div className="font-semibold text-slate-900 dark:text-slate-100">
                            {row.original.name}
                        </div>
                        <div className="text-xs text-slate-500 dark:text-slate-400">
                            {row.original.legal_name ||
                                row.original.contact_person ||
                                '—'}
                        </div>
                    </div>
                ),
            },
            {
                accessorKey: 'phone',
                header: 'Phone',
                cell: ({ row }) => row.original.phone || '—',
            },
            {
                accessorKey: 'status',
                header: 'Status',
                cell: ({ row }) => {
                    const active = row.original.status === 'active';
                    const blocked = row.original.status === 'blocked';

                    return (
                        <span
                            className={`rounded-full border px-2.5 py-1 text-xs font-semibold ${active ? 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-400' : blocked ? 'border-red-200 bg-red-50 text-red-700 dark:border-red-800 dark:bg-red-950/60 dark:text-red-400' : 'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-800 dark:bg-amber-950/60 dark:text-amber-400'}`}
                        >
                            {row.original.status}
                        </span>
                    );
                },
            },
            {
                accessorKey: 'payment_terms_days',
                header: 'Terms',
                cell: ({ row }) => `${row.original.payment_terms_days} days`,
            },
            {
                id: 'outstanding',
                header: 'Outstanding AP',
                cell: ({ row }) => (
                    <span className="font-mono font-semibold tabular-nums">
                        {currency(
                            summaries[row.original.id]?.outstanding_kobo ?? 0,
                        )}
                    </span>
                ),
            },
            {
                id: 'actions',
                header: 'Actions',
                cell: ({ row }) => (
                    <Link
                        href={show.url(row.original.id)}
                        className="font-semibold text-indigo-700 hover:underline dark:text-indigo-400"
                    >
                        View
                    </Link>
                ),
            },
        ],
        [summaries],
    );

    return (
        <>
            <Head title="Suppliers — Accounting" />
            <div className="dashboard-body space-y-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl dark:text-slate-100">
                            Suppliers
                        </h1>
                        <p className="mt-1 text-sm text-slate-600 dark:text-slate-300">
                            Commercial terms, protected bank details, and
                            payable exposure.
                        </p>
                    </div>
                    {canManage && (
                        <Link href={create.url()}>
                            <Button className="h-11 px-5 font-semibold">
                                <Plus className="mr-2 h-4 w-4" /> Add Supplier
                            </Button>
                        </Link>
                    )}
                </div>

                <div className="grid gap-4 md:grid-cols-3">
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between">
                            <CardTitle className="text-sm font-semibold">
                                Total Suppliers
                            </CardTitle>
                            <Users className="h-5 w-5 text-indigo-600 dark:text-indigo-400" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-3xl font-bold tabular-nums">
                                {snapshots.total}
                            </div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between">
                            <CardTitle className="text-sm font-semibold">
                                Active
                            </CardTitle>
                            <UserCheck className="h-5 w-5 text-emerald-600 dark:text-emerald-400" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-3xl font-bold text-emerald-700 tabular-nums dark:text-emerald-400">
                                {snapshots.active}
                            </div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between">
                            <CardTitle className="text-sm font-semibold">
                                Inactive / Blocked
                            </CardTitle>
                            <UserX className="h-5 w-5 text-amber-600 dark:text-amber-400" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-3xl font-bold text-amber-700 tabular-nums dark:text-amber-400">
                                {snapshots.inactive}
                            </div>
                        </CardContent>
                    </Card>
                </div>

                <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6 dark:border-slate-700 dark:bg-slate-900">
                    <DataTable columns={columns} data={suppliers.data} />
                    <div className="mt-5 flex items-center justify-between border-t border-slate-200 pt-4 text-sm dark:border-slate-700">
                        <span className="text-slate-600 dark:text-slate-300">
                            Page {suppliers.current_page} of{' '}
                            {suppliers.last_page}
                        </span>
                        <div className="flex gap-2">
                            {suppliers.prev_page_url && (
                                <Link
                                    href={suppliers.prev_page_url}
                                    className="rounded-md border border-slate-300 px-3 py-2 font-semibold hover:bg-slate-50 dark:border-slate-600 dark:hover:bg-slate-800"
                                >
                                    Previous
                                </Link>
                            )}
                            {suppliers.next_page_url && (
                                <Link
                                    href={suppliers.next_page_url}
                                    className="rounded-md border border-slate-300 px-3 py-2 font-semibold hover:bg-slate-50 dark:border-slate-600 dark:hover:bg-slate-800"
                                >
                                    Next
                                </Link>
                            )}
                        </div>
                    </div>
                </div>
            </div>
        </>
    );
}

SuppliersIndex.layout = (page: React.ReactNode) => (
    <AdminLayout title="Suppliers">{page}</AdminLayout>
);
