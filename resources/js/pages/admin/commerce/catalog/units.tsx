import React, { useMemo } from 'react';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head } from '@inertiajs/react';
import { DataTable } from '@/Components/ui/data-table';
import { ColumnDef } from '@tanstack/react-table';
import { Button } from '@/Components/ui/button';
import { Plus } from 'lucide-react';

interface UnitOfMeasure {
    id: string;
    name: string;
    abbreviation: string;
    is_active: boolean;
}

interface Props {
    units: UnitOfMeasure[];
}

export default function Units({ units }: Props) {
    const columns = useMemo<ColumnDef<UnitOfMeasure>[]>(
        () => [
            {
                accessorKey: 'name',
                header: 'Unit Name',
                cell: ({ row }) => <div className="font-medium">{row.original.name}</div>,
            },
            {
                accessorKey: 'abbreviation',
                header: 'Abbreviation',
                cell: ({ row }) => <div className="font-mono bg-gray-100 inline-block px-2 py-1 rounded text-sm">{row.original.abbreviation}</div>,
            },
            {
                accessorKey: 'is_active',
                header: 'Status',
                cell: ({ row }) => (
                    <span className={`px-2 py-1 text-xs rounded-full ${row.original.is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800'}`}>
                        {row.original.is_active ? 'Active' : 'Inactive'}
                    </span>
                ),
            },
        ],
        []
    );

    return (
        <>
            <Head title="Units of Measure" />
            <div className="flex h-full flex-col gap-6">
                <header className="flex justify-between items-center">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight text-gray-900">Units of Measure</h1>
                        <p className="mt-2 text-sm text-gray-600">
                            Manage measurement units (e.g., Kg, Liters, Cartons) for inventory stock.
                        </p>
                    </div>
                    <Button className="bg-emerald-600 hover:bg-emerald-700">
                        <Plus className="mr-2 h-4 w-4" /> New Unit
                    </Button>
                </header>

                <div className="rounded-lg border border-gray-200 bg-white p-6 shadow-sm flex-1">
                    <DataTable columns={columns} data={units} />
                </div>
            </div>
        </>
    );
}


Units.layout = (page: any) => (
    <AdminLayout title="Units of Measure">
        {page}
    </AdminLayout>
);
