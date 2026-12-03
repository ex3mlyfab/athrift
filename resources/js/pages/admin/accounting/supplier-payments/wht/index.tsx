import { Head, Link, router } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { Plus, WalletCards } from 'lucide-react';
import { useMemo } from 'react';
import {
    create,
    index,
} from '@/actions/App/Http/Controllers/Admin/Accounting/SupplierWhtController';
import { Button } from '@/components/ui/button';
import { DataTable } from '@/components/ui/data-table';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import AdminLayout from '@/layouts/AdminLayout';

interface OutstandingItem {
    id: string;
    payment_voucher_id: string;
    voucher_number: string;
    supplier_id: string;
    supplier_name: string;
    document_number: string;
    withheld: string;
    remitted: string;
    remaining: string;
}

interface Remittance {
    id: string;
    remittance_number: string;
    supplier: { id: string; name: string } | null;
    account: { id: string; code: string; name: string } | null;
    amount: string;
    currency: string;
    reference: string;
    remitted_at: string;
    remitter: { id: string; name: string } | null;
    journal_entry_id: string;
    created_at: string;
}

interface Props {
    remittances: {
        data: Remittance[];
        prev_page_url: string | null;
        next_page_url: string | null;
        current_page: number;
        last_page: number;
    };
    outstanding: OutstandingItem[];
    suppliers: { id: string; name: string }[];
    filters: { supplier_id: string };
    canRemit: boolean;
}

const currency = (amount: string) =>
    new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: 'NGN',
    }).format(Number(amount));
const total = (
    items: OutstandingItem[],
    field: 'withheld' | 'remitted' | 'remaining',
) => items.reduce((sum, item) => sum + Number(item[field]), 0);

export default function SupplierWhtIndex({
    remittances,
    outstanding,
    suppliers,
    filters,
    canRemit,
}: Props) {
    const columns = useMemo<ColumnDef<Remittance>[]>(
        () => [
            {
                accessorKey: 'remittance_number',
                header: 'Remittance',
                cell: ({ row }) => (
                    <div>
                        <p className="font-mono text-xs font-semibold text-indigo-700 dark:text-indigo-400">
                            {row.original.remittance_number}
                        </p>
                        <p className="mt-1 text-xs text-slate-600 dark:text-slate-300">
                            {row.original.reference}
                        </p>
                    </div>
                ),
            },
            {
                accessorKey: 'supplier.name',
                header: 'Supplier',
                cell: ({ row }) => row.original.supplier?.name ?? '—',
            },
            {
                accessorKey: 'remitted_at',
                header: 'Date',
                cell: ({ row }) =>
                    new Date(row.original.remitted_at).toLocaleDateString(),
            },
            {
                accessorKey: 'amount',
                header: 'Remitted',
                cell: ({ row }) => (
                    <span className="font-mono font-semibold text-emerald-700 tabular-nums dark:text-emerald-400">
                        {currency(row.original.amount)}
                    </span>
                ),
            },
            {
                accessorKey: 'account.name',
                header: 'Paid from',
                cell: ({ row }) =>
                    row.original.account
                        ? `${row.original.account.code} — ${row.original.account.name}`
                        : '—',
            },
            {
                accessorKey: 'remitter.name',
                header: 'Recorded by',
                cell: ({ row }) => row.original.remitter?.name ?? '—',
            },
            {
                id: 'journal',
                header: 'Journal',
                cell: ({ row }) => (
                    <span className="font-mono text-xs">
                        {row.original.journal_entry_id}
                    </span>
                ),
            },
        ],
        [],
    );

    const applyFilter = (supplierId: string) => {
        router.get(index.url(), supplierId ? { supplier_id: supplierId } : {}, {
            preserveState: true,
            replace: true,
        });
    };

    return (
        <>
            <Head title="Supplier WHT — Accounting" />
            <div className="dashboard-body space-y-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                            Supplier withholding tax
                        </h1>
                        <p className="mt-1 max-w-2xl text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                            Remit withheld tax by payment allocation. Remittance
                            credits cash and reduces the supplier WHT liability.
                        </p>
                    </div>
                    {canRemit && (
                        <Button
                            asChild
                            size="lg"
                            className="h-11 px-5 font-semibold"
                        >
                            <Link href={create.url()}>
                                <Plus className="size-4" /> New remittance
                            </Link>
                        </Button>
                    )}
                </div>

                <section className="grid gap-4 sm:grid-cols-3">
                    <Metric
                        label="Withheld"
                        value={currency(
                            total(outstanding, 'withheld').toFixed(4),
                        )}
                        icon={WalletCards}
                        tone="indigo"
                    />
                    <Metric
                        label="Already remitted"
                        value={currency(
                            total(outstanding, 'remitted').toFixed(4),
                        )}
                        icon={WalletCards}
                        tone="emerald"
                    />
                    <Metric
                        label="Available to remit"
                        value={currency(
                            total(outstanding, 'remaining').toFixed(4),
                        )}
                        icon={WalletCards}
                        tone="amber"
                    />
                </section>

                <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-900">
                    <div className="flex flex-wrap items-end justify-between gap-4">
                        <div className="space-y-2">
                            <Label htmlFor="supplier-filter">
                                Filter by supplier
                            </Label>
                            <Select
                                value={filters.supplier_id || 'all'}
                                onValueChange={applyFilter}
                            >
                                <SelectTrigger
                                    id="supplier-filter"
                                    className="min-w-64"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        All suppliers
                                    </SelectItem>
                                    {suppliers.map((supplier) => (
                                        <SelectItem
                                            key={supplier.id}
                                            value={supplier.id}
                                        >
                                            {supplier.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <p className="text-sm text-slate-600 dark:text-slate-300">
                            {outstanding.length} allocation
                            {outstanding.length === 1 ? '' : 's'} with WHT
                            remaining
                        </p>
                    </div>
                </div>

                <div className="rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900">
                    <div className="border-b border-slate-200 p-5 dark:border-slate-700">
                        <h2 className="text-lg font-semibold">
                            Outstanding withholding
                        </h2>
                        <p className="mt-1 text-sm text-slate-600 dark:text-slate-300">
                            Only confirmed, unreversed payments with unremitted
                            WHT appear here.
                        </p>
                    </div>
                    {outstanding.length === 0 ? (
                        <div className="p-12 text-center">
                            <WalletCards className="mx-auto mb-4 size-10 text-indigo-600 dark:text-indigo-400" />
                            <h3 className="text-lg font-semibold">
                                No withholding is awaiting remittance
                            </h3>
                            <p className="mt-2 text-sm text-slate-600 dark:text-slate-300">
                                Remittance evidence will appear after supplier
                                payments are confirmed.
                            </p>
                        </div>
                    ) : (
                        <div className="overflow-x-auto p-5">
                            <table className="w-full min-w-3xl text-left text-sm">
                                <thead className="border-b-2 border-slate-200 text-xs tracking-wide text-slate-600 uppercase dark:border-slate-700 dark:text-slate-300">
                                    <tr>
                                        <th className="pb-3 font-semibold">
                                            Payment / bill
                                        </th>
                                        <th className="px-4 pb-3 font-semibold">
                                            Supplier
                                        </th>
                                        <th className="px-4 pb-3 text-right font-semibold">
                                            Withheld
                                        </th>
                                        <th className="px-4 pb-3 text-right font-semibold">
                                            Remitted
                                        </th>
                                        <th className="pb-3 text-right font-semibold">
                                            Available
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {outstanding.map((item) => (
                                        <tr
                                            key={item.id}
                                            className="border-b border-slate-200 last:border-0 hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800/50"
                                        >
                                            <td className="py-4">
                                                <p className="font-mono text-xs font-semibold text-indigo-700 dark:text-indigo-400">
                                                    {item.voucher_number}
                                                </p>
                                                <p className="mt-1 text-xs text-slate-600 dark:text-slate-300">
                                                    {item.document_number}
                                                </p>
                                            </td>
                                            <td className="px-4 py-4">
                                                {item.supplier_name}
                                            </td>
                                            <td className="px-4 py-4 text-right font-mono tabular-nums">
                                                {currency(item.withheld)}
                                            </td>
                                            <td className="px-4 py-4 text-right font-mono tabular-nums">
                                                {currency(item.remitted)}
                                            </td>
                                            <td className="py-4 text-right font-mono font-semibold text-amber-700 tabular-nums dark:text-amber-400">
                                                {currency(item.remaining)}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </div>

                <div className="rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900">
                    <div className="border-b border-slate-200 p-5 dark:border-slate-700">
                        <h2 className="text-lg font-semibold">
                            Remittance register
                        </h2>
                    </div>
                    <div className="p-5 sm:p-6">
                        <DataTable columns={columns} data={remittances.data} />
                        <div className="mt-5 flex items-center justify-between border-t border-slate-200 pt-4 text-sm dark:border-slate-700">
                            <span className="text-slate-600 dark:text-slate-300">
                                Page {remittances.current_page} of{' '}
                                {remittances.last_page}
                            </span>
                            <div className="flex gap-2">
                                {remittances.prev_page_url && (
                                    <Button asChild variant="outline">
                                        <Link href={remittances.prev_page_url}>
                                            Previous
                                        </Link>
                                    </Button>
                                )}
                                {remittances.next_page_url && (
                                    <Button asChild variant="outline">
                                        <Link href={remittances.next_page_url}>
                                            Next
                                        </Link>
                                    </Button>
                                )}
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </>
    );
}

function Metric({
    label,
    value,
    icon: Icon,
    tone,
}: {
    label: string;
    value: string;
    icon: typeof WalletCards;
    tone: 'indigo' | 'emerald' | 'amber';
}) {
    const colors = {
        indigo: 'text-indigo-700 bg-indigo-50 dark:text-indigo-300 dark:bg-indigo-950/60',
        emerald:
            'text-emerald-700 bg-emerald-50 dark:text-emerald-400 dark:bg-emerald-950/60',
        amber: 'text-amber-700 bg-amber-50 dark:text-amber-400 dark:bg-amber-950/60',
    };

    return (
        <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-900">
            <div className="flex items-center gap-3">
                <span
                    className={`flex size-10 items-center justify-center rounded-lg ${colors[tone]}`}
                >
                    <Icon className="size-5" />
                </span>
                <div>
                    <p className="text-xs font-semibold tracking-wide text-slate-600 uppercase dark:text-slate-300">
                        {label}
                    </p>
                    <p className="mt-1 font-mono text-xl font-bold tabular-nums">
                        {value}
                    </p>
                </div>
            </div>
        </div>
    );
}

SupplierWhtIndex.layout = (page: React.ReactNode) => (
    <AdminLayout title="Supplier WHT">{page}</AdminLayout>
);
