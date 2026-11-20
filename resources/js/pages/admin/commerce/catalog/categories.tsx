import { Head } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { Plus } from 'lucide-react';
import React, { useMemo } from 'react';
import { Button } from '@/components/ui/button';
import { DataTable } from '@/components/ui/data-table';
import AdminLayout from '@/layouts/AdminLayout';

interface Category {
    id: string;
    name: string;
    description: string | null;
    is_active: boolean;
    parent?: { name: string };
}

interface Props {
    categories: Category[];
}

export default function Categories({ categories }: Props) {
    const columns = useMemo<ColumnDef<Category>[]>(
        () => [
            {
                accessorKey: 'name',
                header: 'Category Name',
                cell: ({ row }) => (
                    <div className="font-medium">{row.original.name}</div>
                ),
            },
            {
                id: 'parent',
                header: 'Parent Category',
                cell: ({ row }) =>
                    row.original.parent?.name || (
                        <span className="text-gray-400 italic">
                            None (Top-Level)
                        </span>
                    ),
            },
            {
                accessorKey: 'description',
                header: 'Description',
                cell: ({ row }) => (
                    <span className="text-sm text-gray-600">
                        {row.original.description || '-'}
                    </span>
                ),
            },
            {
                accessorKey: 'is_active',
                header: 'Status',
                cell: ({ row }) => (
                    <span
                        className={`rounded-full px-2 py-1 text-xs ${row.original.is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800'}`}
                    >
                        {row.original.is_active ? 'Active' : 'Inactive'}
                    </span>
                ),
            },
        ],
        [],
    );

    return (
        <>
            <Head title="Categories" />
            <div className="flex h-full flex-col gap-6">
                <header className="flex items-center justify-between">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight text-gray-900">
                            Categories
                        </h1>
                        <p className="mt-2 text-sm text-gray-600">
                            Organize products logically using hierarchical
                            categories.
                        </p>
                    </div>
                    <Button className="bg-emerald-600 hover:bg-emerald-700">
                        <Plus className="mr-2 h-4 w-4" /> New Category
                    </Button>
                </header>

                <div className="flex-1 rounded-lg border border-gray-200 bg-white p-6 shadow-sm">
                    <DataTable columns={columns} data={categories} />
                </div>
            </div>
        </>
    );
}

Categories.layout = (page: any) => (
    <AdminLayout title="Product Categories">{page}</AdminLayout>
);
