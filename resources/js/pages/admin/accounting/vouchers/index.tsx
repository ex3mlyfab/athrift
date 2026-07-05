import React, { useMemo } from 'react';
import AdminLayout from '@/layouts/AdminLayout';
import { Head, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { DataTable } from '@/components/ui/data-table';
import { ColumnDef } from '@tanstack/react-table';
import { Plus } from 'lucide-react';
import { AccountingPeriodFilter } from '@/components/accounting-period-filter';

interface Voucher {
    id: string;
    voucher_number: string;
    supplier: { name: string } | null;
    grn: { grn_number: string } | null;
    description: string;
    amount: string;
    currency: string;
    status: string;
    created_at: string;
}

interface Props {
    vouchers: Voucher[];
}

export default function VouchersIndex({ vouchers }: Props) {
    const formatCurrency = (amount: string, currency: string) => {
        return new Intl.NumberFormat('en-NG', { style: 'currency', currency: currency || 'NGN' }).format(Number(amount));
    };

    const columns = useMemo<ColumnDef<Voucher>[]>(() => [
        {
            accessorKey: 'created_at',
            header: 'Date',
            cell: ({ row }) => new Date(row.original.created_at).toLocaleDateString(),
        },
        {
            accessorKey: 'voucher_number',
            header: 'Voucher No.',
            cell: ({ row }) => (
                <div>
                    <span className="font-mono text-sm">{row.original.voucher_number}</span>
                    {row.original.grn && (
                        <div className="text-xs text-secondary mt-1">
                            Link: {row.original.grn.grn_number}
                        </div>
                    )}
                </div>
            ),
        },
        {
            id: 'supplier',
            header: 'Supplier',
            cell: ({ row }) => <span className="font-medium">{row.original.supplier?.name || '-'}</span>,
        },
        {
            accessorKey: 'description',
            header: 'Description',
            cell: ({ row }) => <span className="truncate max-w-xs block" title={row.original.description}>{row.original.description}</span>,
        },
        {
            accessorKey: 'amount',
            header: 'Amount',
            cell: ({ row }) => (
                <div className="font-mono text-sm text-right">
                    {formatCurrency(row.original.amount, row.original.currency)}
                </div>
            ),
        },
        {
            accessorKey: 'status',
            header: 'Status',
            cell: ({ row }) => {
                const status = row.original.status;
                let colorClass = 'bg-gray-100 text-gray-800';
                if (status === 'draft') colorClass = 'bg-orange-100 text-orange-800';
                if (status === 'paid') colorClass = 'bg-emerald-100 text-emerald-800';
                
                return (
                    <span className={`px-2 py-1 text-xs font-semibold rounded-full ${colorClass}`}>
                        {status.toUpperCase()}
                    </span>
                );
            }
        },
        {
            id: 'actions',
            header: 'Actions',
            cell: ({ row }) => (
                <Link href={`/admin/accounting/vouchers/${row.original.id}`} className="text-tertiary hover:underline text-sm font-medium">
                    View
                </Link>
            )
        }
    ], []);

    return (
        <>
            <Head title="Vouchers — Accounting" />
            <div className="dashboard-body">
                <div className="flex justify-between items-center mb-6">
                    <div className="flex items-center gap-4">
                        <h3 className="dashboard-placeholder__title m-0">Payment Vouchers</h3>
                        <AccountingPeriodFilter currentPeriod={new URLSearchParams(window.location.search).get('period') || 'all'} />
                    </div>
                    
                    <Link href="/admin/accounting/vouchers/create">
                        <Button>
                            <Plus className="mr-2 h-4 w-4" /> Create Voucher
                        </Button>
                    </Link>
                </div>
                
                <div className="bg-white p-6 rounded-xl shadow-sm border border-gray-100">
                    <DataTable columns={columns} data={vouchers} />
                </div>
            </div>
        </>
    );
}

VouchersIndex.layout = (page: any) => (
    <AdminLayout title="Payment Vouchers">
        {page}
    </AdminLayout>
);
