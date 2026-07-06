import React, { useMemo, useState } from 'react';
import { Head, useForm, router, Link } from '@inertiajs/react';
import AdminLayout from '@/layouts/AdminLayout';
import { DataTable } from '@/components/ui/data-table';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Briefcase, CreditCard, Banknote, Clock, Plus, CheckCircle, XCircle, HandCoins, Search, Download, ArrowUpDown } from 'lucide-react';
import {
    useReactTable,
    getCoreRowModel,
    flexRender,
    SortingState,
    VisibilityState,
} from '@tanstack/react-table';
import * as Dialog from '@radix-ui/react-dialog';
import InputError from '@/components/input-error';

interface LoanProduct {
    id: string;
    name: string;
    interest_rate: string;
    type: string;
    max_tenure_months: number;
    max_amount: string | null;
}

interface Loan {
    id: string;
    user: { name: string; email: string };
    product: { name: string };
    principal_amount: string;
    tenure_months: number;
    total_payable: string;
    status: string;
    applied_at: string;
    loan_type: string;
    items?: {
        product: { name: string };
        quantity: number;
    }[];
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
}

export default function AdminLoansIndex({ products, loans, stats, filters = {} }: Props) {
    const { data, setData, post, processing, errors, reset } = useForm({
        name: '',
        type: 'cash',
        interest_rate: '0',
        max_tenure_months: '12',
        max_amount: '',
    });

    const [sorting, setSorting] = useState<SortingState>(
        filters.sortField ? [{ id: filters.sortField, desc: filters.sortDirection === 'desc' }] : []
    );
    const [columnVisibility, setColumnVisibility] = useState<VisibilityState>({});
    const [search, setSearch] = useState(filters.search || '');
    const [isImportOpen, setIsImportOpen] = useState(false);
    const [importFile, setImportFile] = useState<File | null>(null);

    const formatCurrency = (amount: number | string) => {
        return new Intl.NumberFormat('en-NG', { style: 'currency', currency: 'NGN' }).format(Number(amount));
    };

    const submitProduct = (e: React.FormEvent) => {
        e.preventDefault();
        post('/admin/loans/products', {
            onSuccess: () => reset()
        });
    };

    const handleSearch = (e: React.FormEvent) => {
        e.preventDefault();
        router.get('/admin/loans', { ...filters, search, page: 1 }, { preserveState: true });
    };

    const handleSort = (field: string) => {
        const isDesc = sorting.length && sorting[0].id === field ? !sorting[0].desc : false;
        setSorting([{ id: field, desc: isDesc }]);
        router.get('/admin/loans', { ...filters, sortField: field, sortDirection: isDesc ? 'desc' : 'asc', page: 1 }, { preserveState: true });
    };

    const handleApprove = (loanId: string) => {
        if(confirm('Are you sure you want to approve this loan?')) {
            router.post(`/admin/loans/${loanId}/approve`);
        }
    };
    
    const handleReject = (loanId: string) => {
        if(confirm('Are you sure you want to reject this loan?')) {
            router.post(`/admin/loans/${loanId}/reject`);
        }
    };

    const handleDisburse = (loanId: string) => {
        if(confirm('Are you sure you want to disburse this loan? This will generate accounting journals.')) {
            router.post(`/admin/loans/${loanId}/disburse`);
        }
    };

    const handleImport = (e: React.FormEvent) => {
        e.preventDefault();
        if (!importFile) return;
        const formData = new FormData();
        formData.append('file', importFile);
        router.post('/admin/loans/import', formData, {
            onSuccess: () => setIsImportOpen(false)
        });
    };

    const productColumns = useMemo(() => [
        { accessorKey: 'name', header: 'Product Name' },
        { 
            accessorKey: 'type', 
            header: 'Type',
            cell: ({ row }: any) => <span className="capitalize">{row.original.type}</span>
        },
        { accessorKey: 'interest_rate', header: 'Interest Rate (%)' },
        { accessorKey: 'max_tenure_months', header: 'Max Tenure (Months)' },
        { 
            accessorKey: 'max_amount', 
            header: 'Max Amount',
            cell: ({ row }: any) => row.original.max_amount ? formatCurrency(row.original.max_amount) : 'Unlimited'
        }
    ], []);

    const loanColumns = useMemo(() => [
        { 
            id: 'user_name',
            accessorFn: (row: any) => row.user?.name,
            header: 'Member',
            cell: (info: any) => <span className="font-medium text-gray-900">{info.getValue() || '-'}</span>
        },
        { 
            id: 'product_name',
            accessorFn: (row: any) => row.product?.name,
            header: 'Product',
            cell: ({ row }: any) => (
                <div>
                    <div>{row.original.product?.name}</div>
                    <div className="text-xs text-gray-500">
                        {row.original.loan_type === 'itemized' && row.original.items 
                            ? `Items: ${row.original.items.map((i: any) => `${i.quantity}x ${i.product?.name}`).join(', ')}`
                            : 'Cash Loan'}
                    </div>
                </div>
            )
        },
        { 
            accessorKey: 'principal_amount',  
            header: 'Principal',
            cell: ({ row }: any) => formatCurrency(row.original.principal_amount)
        },
        { 
            accessorKey: 'tenure_months',  
            header: 'Tenure',
            cell: (info: any) => `${info.getValue()} months`
        },
        { 
            accessorKey: 'status', 
            header: 'Status',
            cell: ({ row }: any) => {
                const s = row.original.status;
                const color = s === 'pending' ? 'bg-amber-100 text-amber-800' :
                              s === 'approved' ? 'bg-blue-100 text-blue-800' :
                              s === 'active' ? 'bg-emerald-100 text-emerald-800' :
                              s === 'completed' ? 'bg-purple-100 text-purple-800' : 'bg-gray-100 text-gray-800';
                return <span className={`px-2 py-1 rounded text-xs font-semibold uppercase ${color}`}>{s}</span>
            }
        },
        {
            id: 'actions',
            header: 'Actions',
            cell: ({ row }: any) => (
                <div className="flex gap-2">
                    {row.original.status === 'pending' && (
                        <>
                            <Button size="sm" variant="outline" className="text-emerald-600 border-emerald-200 hover:bg-emerald-50" onClick={() => handleApprove(row.original.id)}>
                                <CheckCircle className="h-4 w-4" />
                            </Button>
                            <Button size="sm" variant="outline" className="text-red-600 border-red-200 hover:bg-red-50" onClick={() => handleReject(row.original.id)}>
                                <XCircle className="h-4 w-4" />
                            </Button>
                        </>
                    )}
                    {row.original.status === 'approved' && (
                        <Button size="sm" className="bg-emerald-600 hover:bg-emerald-700 text-white" onClick={() => handleDisburse(row.original.id)}>
                            <HandCoins className="h-4 w-4 mr-1" /> Disburse
                        </Button>
                    )}
                </div>
            )
        }
    ], []);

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
            <div className="grid gap-4 md:grid-cols-4 mb-8">
                <Card className="bg-gradient-to-br from-blue-50 to-white border-blue-100">
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                        <CardTitle className="text-sm font-medium text-blue-800">Total Active Loans</CardTitle>
                        <Briefcase className="h-4 w-4 text-blue-600" />
                    </CardHeader>
                    <CardContent>
                        <div className="text-2xl font-bold text-blue-900">{stats.total_active}</div>
                    </CardContent>
                </Card>
                <Card className="bg-gradient-to-br from-amber-50 to-white border-amber-100">
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                        <CardTitle className="text-sm font-medium text-amber-800">Pending Approvals</CardTitle>
                        <Clock className="h-4 w-4 text-amber-600" />
                    </CardHeader>
                    <CardContent>
                        <div className="text-2xl font-bold text-amber-900">{stats.pending_count}</div>
                    </CardContent>
                </Card>
                <Card className="bg-gradient-to-br from-emerald-50 to-white border-emerald-100">
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                        <CardTitle className="text-sm font-medium text-emerald-800">Total Disbursed</CardTitle>
                        <CreditCard className="h-4 w-4 text-emerald-600" />
                    </CardHeader>
                    <CardContent>
                        <div className="text-2xl font-bold text-emerald-900">{formatCurrency(stats.total_disbursed)}</div>
                    </CardContent>
                </Card>
                <Card className="bg-gradient-to-br from-purple-50 to-white border-purple-100">
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                        <CardTitle className="text-sm font-medium text-purple-800">Projected Interest</CardTitle>
                        <Banknote className="h-4 w-4 text-purple-600" />
                    </CardHeader>
                    <CardContent>
                        <div className="text-2xl font-bold text-purple-900">{formatCurrency(stats.total_interest)}</div>
                    </CardContent>
                </Card>
            </div>

            <div className="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
                {/* Loan Products */}
                <div className="lg:col-span-2 bg-white p-6 rounded-xl shadow-sm border border-gray-200">
                    <h3 className="text-lg font-bold text-gray-900 mb-4">Loan Products</h3>
                    <DataTable columns={productColumns} data={products} />
                </div>

                {/* Create Product Form */}
                <div className="bg-white p-6 rounded-xl shadow-sm border border-gray-200 h-fit">
                    <h3 className="text-lg font-bold text-gray-900 mb-4">New Loan Product</h3>
                    <form onSubmit={submitProduct} className="space-y-4">
                        <div className="space-y-1">
                            <Label htmlFor="name">Product Name</Label>
                            <Input
                                id="name"
                                value={data.name}
                                onChange={e => setData('name', e.target.value)}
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
                                onChange={e => setData('type', e.target.value)}
                                className="flex h-10 w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm ring-offset-white file:border-0 file:bg-transparent file:text-sm file:font-medium placeholder:text-slate-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                <option value="cash">Cash Loan</option>
                                <option value="itemized">Goods / Services (Itemized)</option>
                            </select>
                            <InputError message={errors.type} />
                        </div>
                        
                        <div className="space-y-1">
                            <Label htmlFor="interest_rate">Interest Rate (%) - Flat</Label>
                            <Input
                                id="interest_rate"
                                type="number"
                                step="0.01"
                                value={data.interest_rate}
                                onChange={e => setData('interest_rate', e.target.value)}
                                className="focus:ring-emerald-500"
                            />
                            <InputError message={errors.interest_rate} />
                        </div>

                        <div className="space-y-1">
                            <Label htmlFor="max_tenure_months">Max Tenure (Months)</Label>
                            <Input
                                id="max_tenure_months"
                                type="number"
                                value={data.max_tenure_months}
                                onChange={e => setData('max_tenure_months', e.target.value)}
                                className="focus:ring-emerald-500"
                            />
                            <InputError message={errors.max_tenure_months} />
                        </div>

                        <div className="space-y-1">
                            <Label htmlFor="max_amount">Max Amount (Optional)</Label>
                            <Input
                                id="max_amount"
                                type="number"
                                step="0.01"
                                value={data.max_amount}
                                onChange={e => setData('max_amount', e.target.value)}
                                placeholder="Leave empty for unlimited"
                                className="focus:ring-emerald-500"
                            />
                            <InputError message={errors.max_amount} />
                        </div>

                        <Button type="submit" className="w-full bg-emerald-600 hover:bg-emerald-700" disabled={processing}>
                            <Plus className="mr-2 h-4 w-4" /> Create Product
                        </Button>
                    </form>
                </div>
            </div>

            {/* All Loans Table */}
            <div className="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                <div className="p-6 border-b border-gray-200">
                    <div className="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
                        <h3 className="text-lg font-bold text-gray-900">Loan Applications & Active Loans</h3>
                        
                        <div className="flex flex-col sm:flex-row gap-3 w-full sm:w-auto">
                            <form onSubmit={handleSearch} className="relative w-full sm:w-80">
                                <Search className="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400" size={18} />
                                <input 
                                    type="text" 
                                    value={search}
                                    onChange={e => setSearch(e.target.value)}
                                    placeholder="Search by member name or email..." 
                                    className="w-full pl-10 pr-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500"
                                />
                            </form>
                            <button 
                                onClick={() => setIsImportOpen(true)}
                                className="flex-1 sm:flex-none inline-flex items-center justify-center gap-2 px-4 py-2 bg-white border border-gray-300 text-gray-700 font-medium rounded-lg hover:bg-gray-50 transition-colors"
                            >
                                <Download size={18} />
                                Import CSV
                            </button>
                        </div>
                    </div>
                </div>

                <div className="overflow-x-auto">
                    <table className="w-full text-left text-sm text-gray-600 min-w-[800px]">
                        <thead className="bg-gray-50 border-b border-gray-200 text-gray-900">
                            {table.getHeaderGroups().map(headerGroup => (
                                <tr key={headerGroup.id}>
                                    {headerGroup.headers.map(header => (
                                        <th 
                                            key={header.id} 
                                            className="px-6 py-4 font-medium cursor-pointer hover:bg-gray-100 transition-colors"
                                            onClick={() => handleSort(header.id)}
                                        >
                                            <div className="flex items-center gap-2">
                                                {flexRender(header.column.columnDef.header, header.getContext())}
                                                {['principal_amount', 'status', 'tenure_months'].includes(header.id) && <ArrowUpDown size={14} className="text-gray-400" />}
                                            </div>
                                        </th>
                                    ))}
                                </tr>
                            ))}
                        </thead>
                        <tbody className="divide-y divide-gray-200">
                            {table.getRowModel().rows.map(row => (
                                <tr key={row.id} className="hover:bg-gray-50 transition-colors">
                                    {row.getVisibleCells().map(cell => (
                                        <td key={cell.id} className="px-6 py-4">
                                            {flexRender(cell.column.columnDef.cell, cell.getContext())}
                                        </td>
                                    ))}
                                </tr>
                            ))}
                            {table.getRowModel().rows.length === 0 && (
                                <tr>
                                    <td colSpan={loanColumns.length} className="px-6 py-12 text-center text-gray-500">
                                        No loans found matching your filters.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>

                {/* Pagination Controls */}
                {loans.last_page > 1 && (
                    <div className="p-4 border-t border-gray-200 flex justify-between items-center bg-gray-50">
                        <p className="text-sm text-gray-500">
                            Showing <span className="font-medium">{loans.from}</span> to <span className="font-medium">{loans.to}</span> of <span className="font-medium">{loans.total}</span> loans
                        </p>
                        <div className="flex gap-2">
                            {loans.links.map((link: any, idx: number) => (
                                <button
                                    key={idx}
                                    disabled={!link.url}
                                    onClick={() => link.url && router.get(link.url, {}, { preserveState: true })}
                                    className={`px-3 py-1 rounded-md text-sm border ${
                                        link.active ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-100'
                                    } ${!link.url ? 'opacity-50 cursor-not-allowed' : ''}`}
                                    dangerouslySetInnerHTML={{ __html: link.label }}
                                />
                            ))}
                        </div>
                    </div>
                )}
            </div>

            {/* Import CSV Modal */}
            <Dialog.Root open={isImportOpen} onOpenChange={setIsImportOpen}>
                <Dialog.Portal>
                    <Dialog.Overlay className="fixed inset-0 bg-black/40 z-40" />
                    <Dialog.Content className="fixed top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 bg-white rounded-xl shadow-xl w-full max-w-md p-6 z-50">
                        <Dialog.Title className="text-lg font-bold text-gray-900 mb-4">Import Loans via CSV</Dialog.Title>
                        <form onSubmit={handleImport}>
                            <div className="space-y-4">
                                <div className="border-2 border-dashed border-gray-300 rounded-xl p-8 text-center hover:border-emerald-500 transition-colors">
                                    <input 
                                        type="file" 
                                        accept=".csv,.txt"
                                        onChange={e => setImportFile(e.target.files?.[0] || null)}
                                        className="block w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-sm file:font-semibold file:bg-emerald-50 file:text-emerald-700 hover:file:bg-emerald-100"
                                    />
                                </div>
                                <div className="bg-blue-50 text-blue-800 p-4 rounded-lg text-sm">
                                    <p className="font-semibold mb-1">Required Columns:</p>
                                    <ul className="list-disc pl-5 space-y-1">
                                        <li><strong>Email:</strong> The member's exact email.</li>
                                        <li><strong>Product:</strong> The exact name of the Loan Product.</li>
                                        <li><strong>Amount:</strong> The principal amount borrowed.</li>
                                        <li><strong>Tenure:</strong> Total months for repayment.</li>
                                    </ul>
                                    <p className="mt-3 text-xs opacity-90">Note: All imported loans will automatically bypass disbursement journals and be marked as <strong>Active</strong>. Interest and total payables will be calculated automatically based on the product.</p>
                                </div>
                            </div>
                            <div className="mt-6 flex justify-end gap-3">
                                <button type="button" onClick={() => setIsImportOpen(false)} className="px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 rounded-lg">Cancel</button>
                                <button type="submit" disabled={!importFile} className="px-4 py-2 text-sm font-medium text-white bg-emerald-600 hover:bg-emerald-700 rounded-lg disabled:opacity-50">Upload & Import</button>
                            </div>
                        </form>
                    </Dialog.Content>
                </Dialog.Portal>
            </Dialog.Root>

        </>
    );
}


AdminLoansIndex.layout = (page: any) => (
    <AdminLayout title="Loan Management">
        {page}
    </AdminLayout>
);
