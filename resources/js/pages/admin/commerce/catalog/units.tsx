import { Head } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { Plus } from 'lucide-react';
import React, { useMemo } from 'react';
import { Button } from '@/components/ui/button';
import { DataTable } from '@/components/ui/data-table';
import AdminLayout from '@/layouts/AdminLayout';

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
                cell: ({ row }) => (
                    <div className="font-medium">{row.original.name}</div>
                ),
            },
            {
                accessorKey: 'abbreviation',
                header: 'Abbreviation',
                cell: ({ row }) => (
                    <div className="inline-block rounded bg-gray-100 px-2 py-1 font-mono text-sm">
                        {row.original.abbreviation}
                    </div>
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
            <Head title="Units of Measure" />
            <div className="flex h-full flex-col gap-6">
                <header className="flex items-center justify-between">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight text-gray-900">
                            Units of Measure
                        </h1>
                        <p className="mt-2 text-sm text-gray-600">
                            Manage measurement units (e.g., Kg, Liters, Cartons)
                            for inventory stock.
                        </p>
                    </div>
                    <Button className="bg-emerald-600 hover:bg-emerald-700">
                        <Plus className="mr-2 h-4 w-4" /> New Unit
                    </Button>
                </header>

                <div className="flex-1 rounded-lg border border-gray-200 bg-white p-6 shadow-sm">
                    <DataTable columns={columns} data={units} />
                </div>
            </div>
        </>
    );
}

Units.layout = (page: any) => (
    <AdminLayout title="Units of Measure">{page}</AdminLayout>
);
