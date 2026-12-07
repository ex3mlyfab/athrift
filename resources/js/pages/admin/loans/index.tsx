import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import * as Dialog from '@radix-ui/react-dialog';
import type { SortingState, VisibilityState } from '@tanstack/react-table';
import {
    useReactTable,
    getCoreRowModel,
    flexRender,
} from '@tanstack/react-table';
import {
    AlertTriangle,
    ArrowUpDown,
    BadgeDollarSign,
    Banknote,
    Briefcase,
    CheckCircle,
    Clock,
    CreditCard,
    Download,
    HandCoins,
    Plus,
    Search,
    XCircle,
} from 'lucide-react';
import React, { useMemo, useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { DataTable } from '@/components/ui/data-table';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AdminLayout from '@/layouts/AdminLayout';
import { show as showOrderRoute } from '@/routes/admin/commerce/orders';

interface LoanProduct {
    id: string;
    name: string;
    interest_rate: string;
    type: string;
    max_tenure_months: number;
    max_amount: string | null;
}

interface LoanRecord {
    id: string;
    status: string;
    balance: string;
    loan_type?: string;
    guarantors?: { id: string; first_name: string; last_name: string }[];
    sale?: { id: string; order_no: string } | null;
    interest_upfront?: boolean;
    user?: {
        name?: string;
        first_name?: string;
        last_name?: string;
    } | null;
    product?: { name: string } | null;
}

interface Props {
    products: LoanProduct[];
    loans: any; // paginated
    stats: {
        total_active: number;
        total_disbursed: string;
        total_interest: string;
        pending_count: number;
    };
    filters?: any;
    can: { payoff: boolean };
}

export default function AdminLoansIndex({
    products,
    loans,
    stats,
    filters = {},
    can,
}: Props) {
    const { data, setData, post, processing, errors, reset } = useForm({
        name: '',
        type: 'cash',
        interest_rate: '0',
        max_tenure_months: '12',
        max_amount: '',
    });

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
    const [columnVisibility, setColumnVisibility] = useState<VisibilityState>(
        {},
    );
    const [search, setSearch] = useState(filters.search || '');
    const [isImportOpen, setIsImportOpen] = useState(false);
    const [importFile, setImportFile] = useState<File | null>(null);
    const [payoffLoan, setPayoffLoan] = useState<LoanRecord | null>(null);
    const [paymentMethod, setPaymentMethod] = useState('bank_transfer');
    const [settlingPayoff, setSettlingPayoff] = useState(false);
    const { errors: pageErrors } = usePage<{
        errors: Record<string, string>;
    }>().props;

    const payoffMemberName =
        payoffLoan?.user?.name ||
        [payoffLoan?.user?.first_name, payoffLoan?.user?.last_name]
            .filter(Boolean)
            .join(' ') ||
        'Member';

    const formatCurrency = (amount: number | string) => {
        return new Intl.NumberFormat('en-NG', {
            style: 'currency',
            currency: 'NGN',
        }).format(Number(amount));
    };

    const submitProduct = (e: React.FormEvent) => {
        e.preventDefault();
        post('/admin/loans/products', {
            onSuccess: () => reset(),
        });
    };

    const handleSearch = (e: React.FormEvent) => {
        e.preventDefault();
        router.get(
            '/admin/loans',
            { ...filters, search, page: 1 },
            { preserveState: true },
        );
    };

    const handleSort = (field: string) => {
        const isDesc =
            sorting.length && sorting[0].id === field
                ? !sorting[0].desc
                : false;
        setSorting([{ id: field, desc: isDesc }]);
        router.get(
            '/admin/loans',
            {
                ...filters,
                sortField: field,
                sortDirection: isDesc ? 'desc' : 'asc',
                page: 1,
            },
            { preserveState: true },
        );
    };

    const handleApprove = (loanId: string) => {
        if (confirm('Are you sure you want to approve this loan?')) {
            router.post(`/admin/loans/${loanId}/approve`);
        }
    };

    const handleReject = (loanId: string) => {
        if (confirm('Are you sure you want to reject this loan?')) {
            router.post(`/admin/loans/${loanId}/reject`);
        }
    };

    const handleDisburse = (loanId: string) => {
        if (
            confirm(
                'Are you sure you want to disburse this loan? This will generate accounting journals.',
            )
        ) {
            router.post(`/admin/loans/${loanId}/disburse`);
        }
    };

    const submitPayoff = (e: React.FormEvent) => {
        e.preventDefault();

        if (!payoffLoan) {
            return;
        }

        setSettlingPayoff(true);
        router.post(
            `/admin/loans/${payoffLoan.id}/payoff`,
            { payment_method: paymentMethod },
            {
                preserveScroll: true,
                onSuccess: () => setPayoffLoan(null),
                onFinish: () => setSettlingPayoff(false),
            },
        );
    };

    const handleImport = (e: React.FormEvent) => {
        e.preventDefault();

        if (!importFile) {
            return;
        }

        const formData = new FormData();
        formData.append('file', importFile);
        router.post('/admin/loans/import', formData, {
            onSuccess: () => setIsImportOpen(false),
        });
    };

    const productColumns = useMemo(
        () => [
            { accessorKey: 'name', header: 'Product Name' },
            {
                accessorKey: 'type',
                header: 'Type',
                cell: ({ row }: any) => (
                    <span className="capitalize">{row.original.type}</span>
                ),
            },
            { accessorKey: 'interest_rate', header: 'One-Time Rate (%)' },
            { accessorKey: 'max_tenure_months', header: 'Max Tenure (Months)' },
            {
                accessorKey: 'max_amount',
                header: 'Max Amount',
                cell: ({ row }: any) =>
                    row.original.max_amount
                        ? formatCurrency(row.original.max_amount)
                        : 'Unlimited',
            },
        ],
        [],
    );

    const loanColumns = useMemo(
        () => [
            {
                id: 'user_name',
                accessorFn: (row: any) => row.user?.name,
                header: 'Member',
                cell: (info: any) => (
                    <div>
                        <span className="font-medium text-gray-900">
                            {info.getValue() || '-'}
                        </span>
                        {info.row.original.loan_type === 'cash' &&
                            info.row.original.guarantors?.length > 0 && (
                                <p className="mt-1 text-xs text-gray-600">
                                    Guarantors:{' '}
                                    {info.row.original.guarantors
                                        .map(
                                            (guarantor: {
                                                first_name: string;
                                                last_name: string;
                                            }) =>
                                                `${guarantor.first_name} ${guarantor.last_name}`,
                                        )
                                        .join(', ')}
                                </p>
                            )}
                    </div>
                ),
            },
            {
                id: 'product_name',
                accessorFn: (row: any) => row.product?.name,
                header: 'Product',
                cell: ({ row }: any) => (
                    <div>
                        <div>{row.original.product?.name}</div>
                        <div className="text-xs text-gray-500">
                            {row.original.loan_type === 'itemized' &&
                            row.original.items
                                ? `Items: ${row.original.items.map((i: any) => `${i.quantity}x ${i.product?.name}`).join(', ')}`
                                : 'Cash Loan'}
                        </div>
                        {row.original.sale && (
                            <Link
                                href={showOrderRoute.url(
                                    row.original.sale.id,
                                )}
                                className="mt-1 inline-flex min-h-8 items-center text-xs font-medium text-indigo-700 underline underline-offset-4 hover:text-indigo-800 focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:outline-none dark:text-indigo-300 dark:hover:text-indigo-200"
                            >
                                Review order {row.original.sale.order_no}
                            </Link>
                        )}
                    </div>
                ),
            },
            {
                accessorKey: 'principal_amount',
                header: 'Principal',
                cell: ({ row }: any) =>
                    formatCurrency(row.original.principal_amount),
            },
            {
                accessorKey: 'tenure_months',
                header: 'Tenure',
                cell: (info: any) => `${info.getValue()} months`,
            },
            {
                accessorKey: 'status',
                header: 'Status',
                cell: ({ row }: any) => {
                    const s = row.original.status;
                    const color =
                        s === 'pending'
                            ? 'bg-amber-100 text-amber-800'
                            : s === 'approved'
                              ? 'bg-blue-100 text-blue-800'
                              : s === 'active'
                                ? 'bg-emerald-100 text-emerald-800'
                                : s === 'completed'
                                  ? 'bg-purple-100 text-purple-800'
                                  : 'bg-gray-100 text-gray-800';

                    return (
                        <span
                            className={`rounded px-2 py-1 text-xs font-semibold uppercase ${color}`}
                        >
                            {s}
                        </span>
                    );
                },
            },
            {
                id: 'actions',
                header: 'Actions',
                cell: ({ row }: any) => (
                    <div className="flex gap-2">
                        {row.original.status === 'pending' &&
                            !row.original.sale && (
                                <>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        className="border-emerald-200 text-emerald-600 hover:bg-emerald-50"
                                        onClick={() =>
                                            handleApprove(row.original.id)
                                        }
                                    >
                                        <CheckCircle className="h-4 w-4" />
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        className="border-red-200 text-red-600 hover:bg-red-50"
                                        onClick={() =>
                                            handleReject(row.original.id)
                                        }
                                    >
                                        <XCircle className="h-4 w-4" />
                                    </Button>
                                </>
                            )}
                        {row.original.status === 'approved' && (
                            <Button
                                size="sm"
                                className="bg-emerald-600 text-white hover:bg-emerald-700"
                                onClick={() => handleDisburse(row.original.id)}
                            >
                                <HandCoins className="mr-1 h-4 w-4" /> Disburse
                            </Button>
                        )}
                        {can.payoff &&
                            row.original.status === 'active' &&
                            Number(row.original.balance) > 0 && (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    className="border-indigo-200 text-indigo-700 hover:bg-indigo-50 dark:border-indigo-700 dark:text-indigo-300 dark:hover:bg-indigo-950"
                                    onClick={() => {
                                        setPayoffLoan(row.original);
                                        setPaymentMethod('bank_transfer');
                                    }}
                                >
                                    <BadgeDollarSign className="mr-1 h-4 w-4" />
                                    Settle early
                                </Button>
                            )}
                    </div>
                ),
            },
        ],
        [can.payoff],
    );

    const table = useReactTable({
        data: loans.data || [],
        columns: loanColumns,
        state: { sorting, columnVisibility },
        onSortingChange: setSorting,
        onColumnVisibilityChange: setColumnVisibility,
        getCoreRowModel: getCoreRowModel(),
        manualPagination: true,
        pageCount: loans.last_page || 1,
    });

    return (
        <>
            <Head title="Loan Administration" />

            {/* Dashboard Stats */}
            <div className="mb-8 grid gap-4 md:grid-cols-4">
                <Card className="border-blue-100 bg-gradient-to-br from-blue-50 to-white">
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                        <CardTitle className="text-sm font-medium text-blue-800">
                            Total Active Loans
                        </CardTitle>
                        <Briefcase className="h-4 w-4 text-blue-600" />
                    </CardHeader>
                    <CardContent>
                        <div className="text-2xl font-bold text-blue-900">
                            {stats.total_active}
                        </div>
                    </CardContent>
                </Card>
                <Card className="border-amber-100 bg-gradient-to-br from-amber-50 to-white">
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                        <CardTitle className="text-sm font-medium text-amber-800">
                            Pending Approvals
                        </CardTitle>
                        <Clock className="h-4 w-4 text-amber-600" />
                    </CardHeader>
                    <CardContent>
                        <div className="text-2xl font-bold text-amber-900">
                            {stats.pending_count}
                        </div>
                    </CardContent>
                </Card>
                <Card className="border-emerald-100 bg-gradient-to-br from-emerald-50 to-white">
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                        <CardTitle className="text-sm font-medium text-emerald-800">
                            Total Disbursed
                        </CardTitle>
                        <CreditCard className="h-4 w-4 text-emerald-600" />
                    </CardHeader>
                    <CardContent>
                        <div className="text-2xl font-bold text-emerald-900">
                            {formatCurrency(stats.total_disbursed)}
                        </div>
                    </CardContent>
                </Card>
                <Card className="border-purple-100 bg-gradient-to-br from-purple-50 to-white">
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                        <CardTitle className="text-sm font-medium text-purple-800">
                            Projected Interest
                        </CardTitle>
                        <Banknote className="h-4 w-4 text-purple-600" />
                    </CardHeader>
                    <CardContent>
                        <div className="text-2xl font-bold text-purple-900">
                            {formatCurrency(stats.total_interest)}
                        </div>
                    </CardContent>
                </Card>
            </div>

            <div className="mb-8 grid grid-cols-1 gap-6 lg:grid-cols-3">
                {/* Loan Products */}
                <div className="rounded-xl border border-gray-200 bg-white p-6 shadow-sm lg:col-span-2">
                    <h3 className="mb-4 text-lg font-bold text-gray-900">
                        Loan Products
                    </h3>
                    <DataTable columns={productColumns} data={products} />
                </div>

                {/* Create Product Form */}
                <div className="h-fit rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
                    <h3 className="mb-4 text-lg font-bold text-gray-900">
                        New Loan Product
                    </h3>
                    <form onSubmit={submitProduct} className="space-y-4">
                        <div className="space-y-1">
                            <Label htmlFor="name">Product Name</Label>
                            <Input
                                id="name"
                                value={data.name}
                                onChange={(e) =>
                                    setData('name', e.target.value)
                                }
                                placeholder="e.g. Asset Financing"
                                className="focus:ring-emerald-500"
                            />
                            <InputError message={errors.name} />
                        </div>

                        <div className="space-y-1">
                            <Label htmlFor="type">Product Type</Label>
                            <select
                                id="type"
                                value={data.type}
                                onChange={(e) =>
                                    setData('type', e.target.value)
                                }
                                className="flex h-10 w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm ring-offset-white file:border-0 file:bg-transparent file:text-sm file:font-medium placeholder:text-slate-500 focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                <option value="cash">Cash Loan</option>
                                <option value="itemized">
                                    Goods / Services (Itemized)
                                </option>
                            </select>
                            <InputError message={errors.type} />
                        </div>

                        <div className="space-y-1">
                            <Label htmlFor="interest_rate">
                                Default One-Time Interest Rate (%)
                            </Label>
                            <Input
                                id="interest_rate"
                                type="number"
                                step="0.01"
                                value={data.interest_rate}
                                onChange={(e) =>
                                    setData('interest_rate', e.target.value)
                                }
                                className="focus:ring-emerald-500"
                            />
                            <InputError message={errors.interest_rate} />
                        </div>

                        <div className="space-y-1">
                            <Label htmlFor="max_tenure_months">
                                Max Tenure (Months)
                            </Label>
                            <Input
                                id="max_tenure_months"
                                type="number"
                                value={data.max_tenure_months}
                                onChange={(e) =>
                                    setData('max_tenure_months', e.target.value)
                                }
                                className="focus:ring-emerald-500"
                            />
                            <InputError message={errors.max_tenure_months} />
                        </div>

                        <div className="space-y-1">
                            <Label htmlFor="max_amount">
                                Max Amount (Optional)
                            </Label>
                            <Input
                                id="max_amount"
                                type="number"
                                step="0.01"
                                value={data.max_amount}
                                onChange={(e) =>
                                    setData('max_amount', e.target.value)
                                }
                                placeholder="Leave empty for unlimited"
                                className="focus:ring-emerald-500"
                            />
                            <InputError message={errors.max_amount} />
                        </div>

                        <Button
                            type="submit"
                            className="w-full bg-emerald-600 hover:bg-emerald-700"
                            disabled={processing}
                        >
                            <Plus className="mr-2 h-4 w-4" /> Create Product
                        </Button>
                    </form>
                </div>
            </div>

            {/* All Loans Table */}
            <div className="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <div className="border-b border-gray-200 p-6">
                    <div className="flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-center">
                        <h3 className="text-lg font-bold text-gray-900">
                            Loan Applications & Active Loans
                        </h3>

                        <div className="flex w-full flex-col gap-3 sm:w-auto sm:flex-row">
                            <form
                                onSubmit={handleSearch}
                                className="relative w-full sm:w-80"
                            >
                                <Search
                                    className="absolute top-1/2 left-3 -translate-y-1/2 text-gray-400"
                                    size={18}
                                />
                                <input
                                    type="text"
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="Search by member name or email..."
                                    className="w-full rounded-lg border border-gray-300 py-2 pr-4 pl-10 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500"
                                />
                            </form>
                            <button
                                onClick={() => setIsImportOpen(true)}
                                className="inline-flex flex-1 items-center justify-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2 font-medium text-gray-700 transition-colors hover:bg-gray-50 sm:flex-none"
                            >
                                <Download size={18} />
                                Import CSV
                            </button>
                            <a
                                href="/admin/loans/disbursements"
                                className="inline-flex flex-1 items-center justify-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2 font-medium text-gray-700 transition-colors hover:bg-gray-50 sm:flex-none"
                            >
                                <HandCoins size={18} />
                                Disbursements
                            </a>
                        </div>
                    </div>
                </div>

                <div className="overflow-x-auto">
                    <table className="w-full min-w-[800px] text-left text-sm text-gray-600">
                        <thead className="border-b border-gray-200 bg-gray-50 text-gray-900">
                            {table.getHeaderGroups().map((headerGroup) => (
                                <tr key={headerGroup.id}>
                                    {headerGroup.headers.map((header) => (
                                        <th
                                            key={header.id}
                                            className="cursor-pointer px-6 py-4 font-medium transition-colors hover:bg-gray-100"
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
                                                {[
                                                    'principal_amount',
                                                    'status',
                                                    'tenure_months',
                                                ].includes(header.id) && (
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
                                        <td key={cell.id} className="px-6 py-4">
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
                                        colSpan={loanColumns.length}
                                        className="px-6 py-12 text-center text-gray-500"
                                    >
                                        No loans found matching your filters.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>

                {/* Pagination Controls */}
                {loans.last_page > 1 && (
                    <div className="flex items-center justify-between border-t border-gray-200 bg-gray-50 p-4">
                        <p className="text-sm text-gray-500">
                            Showing{' '}
                            <span className="font-medium">{loans.from}</span> to{' '}
                            <span className="font-medium">{loans.to}</span> of{' '}
                            <span className="font-medium">{loans.total}</span>{' '}
                            loans
                        </p>
                        <div className="flex gap-2">
                            {loans.links.map((link: any, idx: number) => (
                                <button
                                    key={idx}
                                    disabled={!link.url}
                                    onClick={() =>
                                        link.url &&
                                        router.get(
                                            link.url,
                                            {},
                                            { preserveState: true },
                                        )
                                    }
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

            {/* Early Payoff Modal */}
            <Dialog.Root
                open={payoffLoan !== null}
                onOpenChange={(open) => {
                    if (!open && !settlingPayoff) {
                        setPayoffLoan(null);
                    }
                }}
            >
                <Dialog.Portal>
                    <Dialog.Overlay className="fixed inset-0 z-40 bg-slate-950/60" />
                    <Dialog.Content className="fixed top-1/2 left-1/2 z-50 max-h-[90vh] w-[calc(100%-2rem)] max-w-lg -translate-x-1/2 -translate-y-1/2 overflow-y-auto rounded-2xl border border-slate-200 bg-white p-6 shadow-2xl dark:border-slate-700 dark:bg-slate-900">
                        <Dialog.Title className="text-xl font-bold tracking-tight text-slate-900 dark:text-slate-100">
                            Settle loan early
                        </Dialog.Title>
                        <Dialog.Description className="mt-2 text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                            Confirm that the full outstanding balance has been
                            received. This closes the loan and posts the
                            repayment journal.
                        </Dialog.Description>

                        {payoffLoan && (
                            <form
                                onSubmit={submitPayoff}
                                className="mt-6 space-y-5"
                            >
                                <div className="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-700 dark:bg-slate-800/60">
                                    <p className="font-semibold text-slate-900 dark:text-slate-100">
                                        {payoffMemberName}
                                    </p>
                                    <p className="mt-1 text-sm text-slate-600 dark:text-slate-300">
                                        {payoffLoan.product?.name ||
                                            'Loan product'}
                                    </p>
                                    <div className="mt-4 flex items-end justify-between gap-4">
                                        <div>
                                            <p className="text-xs font-semibold tracking-wide text-slate-600 uppercase dark:text-slate-300">
                                                Outstanding balance
                                            </p>
                                            <p className="mt-1 text-2xl font-bold text-slate-950 dark:text-white">
                                                {formatCurrency(
                                                    payoffLoan.balance,
                                                )}
                                            </p>
                                        </div>
                                        <span className="rounded-full border border-indigo-200 bg-indigo-50 px-3 py-1 text-xs font-semibold text-indigo-700 dark:border-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300">
                                            Active loan
                                        </span>
                                    </div>
                                </div>

                                <div className="flex gap-3 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm leading-relaxed text-amber-900 dark:border-amber-800 dark:bg-amber-950/50 dark:text-amber-200">
                                    <AlertTriangle
                                        className="mt-0.5 h-5 w-5 shrink-0"
                                        aria-hidden="true"
                                    />
                                    <p>
                                        <strong>
                                            Full balance is collected.
                                        </strong>{' '}
                                        {payoffLoan.interest_upfront
                                            ? 'Interest was deducted upfront, so this payoff is principal only.'
                                            : 'Remaining scheduled interest is included; there is no early-settlement rebate.'}
                                    </p>
                                </div>

                                <div className="space-y-1">
                                    <Label htmlFor="payoff_payment_method">
                                        Payment method
                                    </Label>
                                    <select
                                        id="payoff_payment_method"
                                        value={paymentMethod}
                                        onChange={(e) =>
                                            setPaymentMethod(e.target.value)
                                        }
                                        disabled={settlingPayoff}
                                        className="flex h-10 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-60 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100"
                                    >
                                        <option value="bank_transfer">
                                            Bank transfer
                                        </option>
                                        <option value="cash">Cash</option>
                                        <option value="savings">
                                            Member savings
                                        </option>
                                        <option value="tscc">
                                            TSCC / salary deduction
                                        </option>
                                    </select>
                                    <InputError
                                        message={pageErrors.payment_method}
                                    />
                                    {paymentMethod === 'savings' && (
                                        <p className="pt-1 text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                                            The full amount is withdrawn from
                                            the member's available savings
                                            accounts. Settlement is blocked if
                                            the available balance is
                                            insufficient.
                                        </p>
                                    )}
                                </div>

                                {pageErrors.error && (
                                    <div
                                        role="alert"
                                        className="flex gap-3 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700 dark:border-red-800 dark:bg-red-950/50 dark:text-red-300"
                                    >
                                        <AlertTriangle
                                            className="h-5 w-5 shrink-0"
                                            aria-hidden="true"
                                        />
                                        <span>{pageErrors.error}</span>
                                    </div>
                                )}

                                <div className="flex justify-end gap-3">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        disabled={settlingPayoff}
                                        onClick={() => setPayoffLoan(null)}
                                    >
                                        Cancel
                                    </Button>
                                    <Button
                                        type="submit"
                                        disabled={settlingPayoff}
                                        className="bg-indigo-600 text-white hover:bg-indigo-700 active:bg-indigo-800"
                                    >
                                        <BadgeDollarSign className="mr-2 h-4 w-4" />
                                        {settlingPayoff
                                            ? 'Settling...'
                                            : 'Confirm full settlement'}
                                    </Button>
                                </div>
                            </form>
                        )}
                    </Dialog.Content>
                </Dialog.Portal>
            </Dialog.Root>

            {/* Import CSV Modal */}
            <Dialog.Root open={isImportOpen} onOpenChange={setIsImportOpen}>
                <Dialog.Portal>
                    <Dialog.Overlay className="fixed inset-0 z-40 bg-black/40" />
                    <Dialog.Content className="fixed top-1/2 left-1/2 z-50 w-full max-w-md -translate-x-1/2 -translate-y-1/2 rounded-xl bg-white p-6 shadow-xl">
                        <Dialog.Title className="mb-4 text-lg font-bold text-gray-900">
                            Import Loans via CSV
                        </Dialog.Title>
                        <form onSubmit={handleImport}>
                            <div className="space-y-4">
                                <div className="rounded-xl border-2 border-dashed border-gray-300 p-8 text-center transition-colors hover:border-emerald-500">
                                    <input
                                        type="file"
                                        accept=".csv,.txt"
                                        onChange={(e) =>
                                            setImportFile(
                                                e.target.files?.[0] || null,
                                            )
                                        }
                                        className="block w-full text-sm text-gray-500 file:mr-4 file:rounded-full file:border-0 file:bg-emerald-50 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-emerald-700 hover:file:bg-emerald-100"
                                    />
                                </div>
                                <div className="rounded-lg bg-blue-50 p-4 text-sm text-blue-800">
                                    <p className="mb-1 font-semibold">
                                        Required Columns:
                                    </p>
                                    <ul className="list-disc space-y-1 pl-5">
                                        <li>
                                            <strong>Email:</strong> The member's
                                            exact email.
                                        </li>
                                        <li>
                                            <strong>Product:</strong> The exact
                                            name of the Loan Product.
                                        </li>
                                        <li>
                                            <strong>Amount:</strong> The
                                            principal amount borrowed.
                                        </li>
                                        <li>
                                            <strong>Tenure:</strong> Total
                                            months for repayment.
                                        </li>
                                    </ul>
                                    <p className="mt-3 text-xs opacity-90">
                                        Note: All imported loans will
                                        automatically bypass disbursement
                                        journals and be marked as{' '}
                                        <strong>Active</strong>. Interest and
                                        total payables will be calculated
                                        automatically based on the product.
                                    </p>
                                </div>
                            </div>
                            <div className="mt-6 flex justify-end gap-3">
                                <button
                                    type="button"
                                    onClick={() => setIsImportOpen(false)}
                                    className="rounded-lg px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"
                                >
                                    Cancel
                                </button>
                                <button
                                    type="submit"
                                    disabled={!importFile}
                                    className="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-700 disabled:opacity-50"
                                >
                                    Upload & Import
                                </button>
                            </div>
                        </form>
                    </Dialog.Content>
                </Dialog.Portal>
            </Dialog.Root>
        </>
    );
}

AdminLoansIndex.layout = (page: any) => (
    <AdminLayout title="Loan Management">{page}</AdminLayout>
);
