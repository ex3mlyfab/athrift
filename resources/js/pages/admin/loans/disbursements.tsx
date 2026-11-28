import { Head, router, usePage } from '@inertiajs/react';
import * as Dialog from '@radix-ui/react-dialog';
import type { SortingState } from '@tanstack/react-table';
import {
    flexRender,
    getCoreRowModel,
    useReactTable,
} from '@tanstack/react-table';
import {
    ArrowUpDown,
    Banknote,
    CheckCircle,
    Clock,
    Download,
    HandCoins,
    Pencil,
    Search,
} from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AdminLayout from '@/layouts/AdminLayout';

interface DisbursementUser {
    id: string;
    first_name: string;
    last_name: string;
    email: string;
}

interface Disbursement {
    id: string;
    loan_id: string;
    reference: string;
    status: 'prepared' | 'completed';
    gross_amount: string;
    flat_interest: string;
    processing_fee: string;
    net_amount: string;
    bank_name: string | null;
    account_name: string | null;
    account_number: string | null;
    prepared_at: string | null;
    completed_at: string | null;
    loan?: {
        id: string;
        user?: DisbursementUser;
    };
    prepared_by?: DisbursementUser | null;
    completed_by?: DisbursementUser | null;
}

interface PaginatedDisbursements {
    data: Disbursement[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
    links: { url: string | null; label: string; active: boolean }[];
}

interface Props {
    disbursements: PaginatedDisbursements;
    filters: {
        search?: string;
        status?: string;
        from?: string;
        to?: string;
        sortField?: string;
        sortDirection?: string;
    };
    summary: {
        prepared_count: number;
        prepared_value: string;
        completed_this_month_count: number;
        lifetime_net_paid: string;
    };
    can: { export: boolean };
}

const SORTABLE = [
    'reference',
    'gross_amount',
    'flat_interest',
    'processing_fee',
    'net_amount',
    'status',
    'prepared_at',
    'completed_at',
];

export default function LoanDisbursementsIndex({
    disbursements,
    filters,
    summary,
    can,
}: Props) {
    const [sorting, setSorting] = useState<SortingState>(
        filters.sortField
            ? [
                  {
                      id: filters.sortField,
                      desc: filters.sortDirection === 'desc',
                  },
              ]
            : [],
    );
    const [search, setSearch] = useState(filters.search ?? '');
    const [status, setStatus] = useState(filters.status ?? '');
    const [from, setFrom] = useState(filters.from ?? '');
    const [to, setTo] = useState(filters.to ?? '');

    const [editing, setEditing] = useState<Disbursement | null>(null);
    const [bankName, setBankName] = useState('');
    const [accountName, setAccountName] = useState('');
    const [accountNumber, setAccountNumber] = useState('');
    const [saving, setSaving] = useState(false);

    const { errors } = usePage<{ errors: Record<string, string> }>().props;

    const formatCurrency = (amount: number | string) =>
        new Intl.NumberFormat('en-NG', {
            style: 'currency',
            currency: 'NGN',
        }).format(Number(amount));

    const formatDate = (value: string | null) =>
        value ? new Date(value).toLocaleDateString('en-NG') : '—';

    const applyFilters = (overrides: Record<string, unknown> = {}) => {
        router.get(
            '/admin/loans/disbursements',
            {
                search,
                status,
                from,
                to,
                ...filters,
                ...overrides,
                page: 1,
            },
            { preserveState: true },
        );
    };

    const handleSort = (field: string) => {
        if (!SORTABLE.includes(field)) {
            return;
        }

        const isDesc =
            sorting.length && sorting[0].id === field
                ? !sorting[0].desc
                : false;
        setSorting([{ id: field, desc: isDesc }]);
        applyFilters({
            sortField: field,
            sortDirection: isDesc ? 'desc' : 'asc',
        });
    };

    const handleExport = () => {
        const params = new URLSearchParams();

        (['search', 'status', 'from', 'to'] as const).forEach((key) => {
            const value = { search, status, from, to }[key];

            if (value) {
                params.set(key, value);
            }
        });

        if (filters.sortField) {
            params.set('sortField', filters.sortField);
            params.set('sortDirection', filters.sortDirection ?? 'desc');
        }

        window.location.href = `/admin/loans/disbursements/export?${params.toString()}`;
    };

    const openEdit = (row: Disbursement) => {
        setEditing(row);
        setBankName(row.bank_name ?? '');
        setAccountName(row.account_name ?? '');
        setAccountNumber(row.account_number ?? '');
    };

    const submitBankDetails = (e: React.FormEvent) => {
        e.preventDefault();

        if (!editing) {
            return;
        }

        setSaving(true);
        router.patch(
            `/admin/loans/disbursements/${editing.id}/bank-details`,
            {
                bank_name: bankName,
                account_name: accountName,
                account_number: accountNumber,
            },
            {
                preserveScroll: true,
                onSuccess: () => setEditing(null),
                onFinish: () => setSaving(false),
            },
        );
    };

    const handleDisburse = (row: Disbursement) => {
        if (
            confirm(
                'Mark this disbursement as paid and disburse the loan? This posts accounting journals.',
            )
        ) {
            router.post(`/admin/loans/${row.loan_id}/disburse`);
        }
    };

    const columns = [
        {
            accessorKey: 'reference',
            header: 'Reference',
            cell: ({ row }: any) => (
                <div>
                    <div className="font-medium text-gray-900">
                        {row.original.reference}
                    </div>
                    <div className="text-xs text-gray-500">
                        Loan {row.original.loan_id}
                    </div>
                </div>
            ),
        },
        {
            id: 'member',
            header: 'Member',
            cell: ({ row }: any) => (
                <div>
                    <div className="font-medium text-gray-900">
                        {row.original.loan?.user
                            ? `${row.original.loan.user.first_name} ${row.original.loan.user.last_name}`
                            : '—'}
                    </div>
                    <div className="text-xs text-gray-500">
                        {row.original.loan?.user?.email}
                    </div>
                </div>
            ),
        },
        {
            id: 'bank',
            header: 'Payout Account',
            cell: ({ row }: any) => (
                <div>
                    <div>{row.original.bank_name || '—'}</div>
                    <div className="text-xs text-gray-500">
                        {row.original.account_name} ·{' '}
                        {row.original.account_number}
                    </div>
                </div>
            ),
        },
        {
            accessorKey: 'gross_amount',
            header: 'Gross',
            cell: ({ row }: any) =>
                formatCurrency(row.original.gross_amount),
        },
        {
            accessorKey: 'flat_interest',
            header: 'Interest',
            cell: ({ row }: any) =>
                formatCurrency(row.original.flat_interest),
        },
        {
            accessorKey: 'processing_fee',
            header: 'Fee',
            cell: ({ row }: any) =>
                formatCurrency(row.original.processing_fee),
        },
        {
            accessorKey: 'net_amount',
            header: 'Net Payout',
            cell: ({ row }: any) => (
                <span className="font-semibold text-gray-900">
                    {formatCurrency(row.original.net_amount)}
                </span>
            ),
        },
        {
            accessorKey: 'status',
            header: 'Status',
            cell: ({ row }: any) => (
                <span
                    className={`rounded px-2 py-1 text-xs font-semibold uppercase ${
                        row.original.status === 'completed'
                            ? 'bg-emerald-100 text-emerald-800'
                            : 'bg-amber-100 text-amber-800'
                    }`}
                >
                    {row.original.status}
                </span>
            ),
        },
        {
            id: 'dates',
            header: 'Dates',
            cell: ({ row }: any) => (
                <div className="text-xs text-gray-500">
                    <div>Prepared: {formatDate(row.original.prepared_at)}</div>
                    <div>
                        Completed: {formatDate(row.original.completed_at)}
                    </div>
                </div>
            ),
        },
        {
            id: 'actions',
            header: 'Actions',
            cell: ({ row }: any) => (
                <div className="flex gap-2">
                    {row.original.status === 'prepared' && (
                        <>
                            <Button
                                size="sm"
                                className="bg-emerald-600 text-white hover:bg-emerald-700"
                                onClick={() => handleDisburse(row.original)}
                            >
                                <HandCoins className="mr-1 h-4 w-4" /> Mark
                                disbursed
                            </Button>
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() => openEdit(row.original)}
                            >
                                <Pencil className="h-4 w-4" />
                            </Button>
                        </>
                    )}
                </div>
            ),
        },
    ];

    const table = useReactTable({
        data: disbursements.data,
        columns,
        state: { sorting },
        onSortingChange: setSorting,
        getCoreRowModel: getCoreRowModel(),
        manualPagination: true,
        pageCount: disbursements.last_page || 1,
    });

    return (
        <>
            <Head title="Loan Disbursements" />

            <div className="mb-8 grid gap-4 md:grid-cols-3">
                <Card className="border-amber-100 bg-gradient-to-br from-amber-50 to-white">
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                        <CardTitle className="text-sm font-medium text-amber-800">
                            Prepared Payouts
                        </CardTitle>
                        <Clock className="h-4 w-4 text-amber-600" />
                    </CardHeader>
                    <CardContent>
                        <div className="text-2xl font-bold text-amber-900">
                            {summary.prepared_count}
                        </div>
                        <p className="text-xs text-amber-700">
                            {formatCurrency(summary.prepared_value)} net
                        </p>
                    </CardContent>
                </Card>
                <Card className="border-blue-100 bg-gradient-to-br from-blue-50 to-white">
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                        <CardTitle className="text-sm font-medium text-blue-800">
                            Completed This Month
                        </CardTitle>
                        <CheckCircle className="h-4 w-4 text-blue-600" />
                    </CardHeader>
                    <CardContent>
                        <div className="text-2xl font-bold text-blue-900">
                            {summary.completed_this_month_count}
                        </div>
                    </CardContent>
                </Card>
                <Card className="border-emerald-100 bg-gradient-to-br from-emerald-50 to-white">
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                        <CardTitle className="text-sm font-medium text-emerald-800">
                            Lifetime Net Paid
                        </CardTitle>
                        <Banknote className="h-4 w-4 text-emerald-600" />
                    </CardHeader>
                    <CardContent>
                        <div className="text-2xl font-bold text-emerald-900">
                            {formatCurrency(summary.lifetime_net_paid)}
                        </div>
                    </CardContent>
                </Card>
            </div>

            <div className="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <div className="border-b border-gray-200 p-6">
                    <div className="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                applyFilters();
                            }}
                            className="relative w-full lg:w-80"
                        >
                            <Search
                                className="absolute top-1/2 left-3 -translate-y-1/2 text-gray-400"
                                size={18}
                            />
                            <input
                                type="text"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Search reference, member, bank or account..."
                                className="w-full rounded-lg border border-gray-300 py-2 pr-4 pl-10 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500"
                            />
                        </form>

                        <div className="flex flex-wrap items-end gap-3">
                            <div>
                                <Label htmlFor="status">Status</Label>
                                <select
                                    id="status"
                                    value={status}
                                    onChange={(e) => setStatus(e.target.value)}
                                    className="mt-1 h-10 rounded-md border border-gray-300 bg-white px-3 text-sm"
                                >
                                    <option value="">All</option>
                                    <option value="prepared">Prepared</option>
                                    <option value="completed">Completed</option>
                                </select>
                            </div>
                            <div>
                                <Label htmlFor="from">From</Label>
                                <Input
                                    id="from"
                                    type="date"
                                    value={from}
                                    onChange={(e) => setFrom(e.target.value)}
                                    className="mt-1"
                                />
                            </div>
                            <div>
                                <Label htmlFor="to">To</Label>
                                <Input
                                    id="to"
                                    type="date"
                                    value={to}
                                    onChange={(e) => setTo(e.target.value)}
                                    className="mt-1"
                                />
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => applyFilters()}
                            >
                                Apply
                            </Button>
                            {can.export && (
                                <Button
                                    type="button"
                                    className="bg-emerald-600 text-white hover:bg-emerald-700"
                                    onClick={handleExport}
                                >
                                    <Download className="mr-2 h-4 w-4" />
                                    Export CSV
                                </Button>
                            )}
                        </div>
                    </div>
                </div>

                <div className="overflow-x-auto">
                    <table className="w-full min-w-[1000px] text-left text-sm text-gray-600">
                        <thead className="border-b border-gray-200 bg-gray-50 text-gray-900">
                            {table.getHeaderGroups().map((headerGroup) => (
                                <tr key={headerGroup.id}>
                                    {headerGroup.headers.map((header) => (
                                        <th
                                            key={header.id}
                                            className={`px-4 py-4 font-medium ${
                                                SORTABLE.includes(header.id)
                                                    ? 'cursor-pointer transition-colors hover:bg-gray-100'
                                                    : ''
                                            }`}
                                            onClick={() =>
                                                handleSort(header.id)
                                            }
                                        >
                                            <div className="flex items-center gap-2">
                                                {flexRender(
                                                    header.column.columnDef
                                                        .header,
                                                    header.getContext(),
                                                )}
                                                {SORTABLE.includes(
                                                    header.id,
                                                ) && (
                                                    <ArrowUpDown
                                                        size={14}
                                                        className="text-gray-400"
                                                    />
                                                )}
                                            </div>
                                        </th>
                                    ))}
                                </tr>
                            ))}
                        </thead>
                        <tbody className="divide-y divide-gray-200">
                            {table.getRowModel().rows.map((row) => (
                                <tr
                                    key={row.id}
                                    className="transition-colors hover:bg-gray-50"
                                >
                                    {row.getVisibleCells().map((cell) => (
                                        <td key={cell.id} className="px-4 py-4">
                                            {flexRender(
                                                cell.column.columnDef.cell,
                                                cell.getContext(),
                                            )}
                                        </td>
                                    ))}
                                </tr>
                            ))}
                            {table.getRowModel().rows.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={columns.length}
                                        className="px-6 py-12 text-center text-gray-500"
                                    >
                                        No disbursements found matching your
                                        filters.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>

                {disbursements.last_page > 1 && (
                    <div className="flex items-center justify-between border-t border-gray-200 bg-gray-50 p-4">
                        <p className="text-sm text-gray-500">
                            Showing{' '}
                            <span className="font-medium">
                                {disbursements.from}
                            </span>{' '}
                            to{' '}
                            <span className="font-medium">
                                {disbursements.to}
                            </span>{' '}
                            of{' '}
                            <span className="font-medium">
                                {disbursements.total}
                            </span>{' '}
                            disbursements
                        </p>
                        <div className="flex gap-2">
                            {disbursements.links.map((link, idx) => (
                                <button
                                    key={idx}
                                    disabled={!link.url}
                                    onClick={() => {
                                        if (link.url) {
                                            router.get(
                                                link.url,
                                                {},
                                                { preserveState: true },
                                            );
                                        }
                                    }}
                                    className={`rounded-md border px-3 py-1 text-sm ${
                                        link.active
                                            ? 'border-emerald-600 bg-emerald-600 text-white'
                                            : 'border-gray-300 bg-white text-gray-700 hover:bg-gray-100'
                                    } ${!link.url ? 'cursor-not-allowed opacity-50' : ''}`}
                                    dangerouslySetInnerHTML={{
                                        __html: link.label,
                                    }}
                                />
                            ))}
                        </div>
                    </div>
                )}
            </div>

            <Dialog.Root
                open={editing !== null}
                onOpenChange={(open) => !open && setEditing(null)}
            >
                <Dialog.Portal>
                    <Dialog.Overlay className="fixed inset-0 z-40 bg-black/40" />
                    <Dialog.Content className="fixed top-1/2 left-1/2 z-50 w-full max-w-md -translate-x-1/2 -translate-y-1/2 rounded-xl bg-white p-6 shadow-xl">
                        <Dialog.Title className="mb-4 text-lg font-bold text-gray-900">
                            Edit payout bank details
                        </Dialog.Title>
                        <form onSubmit={submitBankDetails} className="space-y-4">
                            <div className="space-y-1">
                                <Label htmlFor="bank_name">Bank Name</Label>
                                <Input
                                    id="bank_name"
                                    value={bankName}
                                    onChange={(e) => setBankName(e.target.value)}
                                />
                                <InputError message={errors.bank_name} />
                            </div>
                            <div className="space-y-1">
                                <Label htmlFor="account_name">
                                    Account Name
                                </Label>
                                <Input
                                    id="account_name"
                                    value={accountName}
                                    onChange={(e) =>
                                        setAccountName(e.target.value)
                                    }
                                />
                                <InputError message={errors.account_name} />
                            </div>
                            <div className="space-y-1">
                                <Label htmlFor="account_number">
                                    Account Number
                                </Label>
                                <Input
                                    id="account_number"
                                    inputMode="numeric"
                                    maxLength={10}
                                    value={accountNumber}
                                    onChange={(e) =>
                                        setAccountNumber(
                                            e.target.value.replace(/\D/g, ''),
                                        )
                                    }
                                />
                                <InputError
                                    message={errors.account_number}
                                />
                            </div>
                            <div className="mt-6 flex justify-end gap-3">
                                <button
                                    type="button"
                                    onClick={() => setEditing(null)}
                                    className="rounded-lg px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"
                                >
                                    Cancel
                                </button>
                                <button
                                    type="submit"
                                    disabled={saving}
                                    className="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-700 disabled:opacity-50"
                                >
                                    Save
                                </button>
                            </div>
                        </form>
                    </Dialog.Content>
                </Dialog.Portal>
            </Dialog.Root>
        </>
    );
}

LoanDisbursementsIndex.layout = (page: any) => (
    <AdminLayout title="Loan Disbursements">{page}</AdminLayout>
);