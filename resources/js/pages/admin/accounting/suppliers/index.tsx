import { Head, Link } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { Plus, Users, UserCheck, UserX } from 'lucide-react';
import React, { useMemo } from 'react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { DataTable } from '@/components/ui/data-table';
import AdminLayout from '@/layouts/AdminLayout';

interface Supplier {
    id: string;
    name: string;
    contact_person: string | null;
    phone: string | null;
    status: string;
}

interface Snapshots {
    total: number;
    active: number;
    inactive: number;
}

interface Props {
    suppliers: Supplier[];
    snapshots: Snapshots;
}

export default function SuppliersIndex({ suppliers, snapshots }: Props) {
    const columns = useMemo<ColumnDef<Supplier>[]>(
        () => [
            {
                accessorKey: 'name',
                header: 'Name',
                cell: ({ row }) => (
                    <span className="font-medium">{row.original.name}</span>
                ),
            },
            {
                accessorKey: 'contact_person',
                header: 'Contact Person',
                cell: ({ row }) => row.original.contact_person || '-',
            },
            {
                accessorKey: 'phone',
                header: 'Phone',
                cell: ({ row }) => row.original.phone || '-',
            },
            {
                accessorKey: 'status',
                header: 'Status',
                cell: ({ row }) => {
                    const status = row.original.status;
                    const isActive = status === 'active';

                    return (
                        <span
                            className={`rounded px-2 py-1 text-xs font-semibold ${isActive ? 'bg-primary-container/20 text-primary-container' : 'bg-secondary-container text-secondary'}`}
                        >
                            {status}
                        </span>
                    );
                },
            },
            {
                id: 'actions',
                header: 'Actions',
                cell: ({ row }) => (
                    <Link
                        href={`/admin/accounting/suppliers/${row.original.id}`}
                        className="text-tertiary text-sm font-medium hover:underline"
                    >
                        View
                    </Link>
                ),
            },
        ],
        [],
    );

    return (
        <>
            <Head title="Suppliers — Accounting" />
            <div className="dashboard-body">
                <div className="mb-6 flex items-center justify-between">
                    <h3 className="dashboard-placeholder__title m-0">
                        Suppliers
                    </h3>
                    <Link href="/admin/accounting/suppliers/create">
                        <Button>
                            <Plus className="mr-2 h-4 w-4" /> Add Supplier
                        </Button>
                    </Link>
                </div>

                <div className="mb-6 grid gap-4 md:grid-cols-3">
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                            <CardTitle className="text-sm font-medium">
                                Total Suppliers
                            </CardTitle>
                            <Users className="h-4 w-4 text-blue-600" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {snapshots?.total || 0}
                            </div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                            <CardTitle className="text-sm font-medium">
                                Active
                            </CardTitle>
                            <UserCheck className="h-4 w-4 text-emerald-600" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {snapshots?.active || 0}
                            </div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                            <CardTitle className="text-sm font-medium">
                                Inactive
                            </CardTitle>
                            <UserX className="h-4 w-4 text-red-600" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {snapshots?.inactive || 0}
                            </div>
                        </CardContent>
                    </Card>
                </div>

                <div className="rounded-xl border border-gray-100 bg-white p-6 shadow-sm">
                    <DataTable columns={columns} data={suppliers} />
                </div>
            </div>
        </>
    );
}

SuppliersIndex.layout = (page: any) => (
    <AdminLayout title="Suppliers">{page}</AdminLayout>
);
