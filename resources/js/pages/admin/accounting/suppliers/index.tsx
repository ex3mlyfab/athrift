import React, { useMemo } from 'react';
import AdminLayout from '@/layouts/AdminLayout';
import { Head, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { DataTable } from '@/components/ui/data-table';
import { ColumnDef } from '@tanstack/react-table';
import { Plus } from 'lucide-react';

interface Supplier {
    id: string;
    name: string;
    contact_person: string | null;
    phone: string | null;
    status: string;
}

export default function SuppliersIndex({ suppliers }: { suppliers: Supplier[] }) {
    const columns = useMemo<ColumnDef<Supplier>[]>(() => [
        {
            accessorKey: 'name',
            header: 'Name',
            cell: ({ row }) => <span className="font-medium">{row.original.name}</span>,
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
                    <span className={`px-2 py-1 rounded text-xs font-semibold ${isActive ? 'bg-primary-container/20 text-primary-container' : 'bg-secondary-container text-secondary'}`}>
                        {status}
                    </span>
                );
            }
        },
        {
            id: 'actions',
            header: 'Actions',
            cell: ({ row }) => (
                <Link href={`/admin/accounting/suppliers/${row.original.id}`} className="text-tertiary hover:underline text-sm font-medium">
                    View
                </Link>
            )
        }
    ], []);

    return (
        <>
            <Head title="Suppliers — Accounting" />
            <div className="dashboard-body">
                <div className="flex justify-between items-center mb-6">
                    <h3 className="dashboard-placeholder__title m-0">Suppliers</h3>
                    <Link href="/admin/accounting/suppliers/create">
                        <Button>
                            <Plus className="mr-2 h-4 w-4" /> Add Supplier
                        </Button>
                    </Link>
                </div>
                
                <div className="bg-white p-6 rounded-xl shadow-sm border border-gray-100">
                    <DataTable columns={columns} data={suppliers} />
                </div>
            </div>
        </>
    );
}

SuppliersIndex.layout = (page: any) => (
    <AdminLayout title="Suppliers">
        {page}
    </AdminLayout>
);
