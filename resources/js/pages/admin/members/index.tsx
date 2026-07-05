import AdminLayout from '@/layouts/AdminLayout';
import { Head, Link, router } from '@inertiajs/react';
import { useState, useMemo } from 'react';
import { 
    Users, UserCheck, Clock, Download, Plus, Search, 
    ChevronDown, SlidersHorizontal, ArrowUpDown 
} from 'lucide-react';
import {
    useReactTable,
    getCoreRowModel,
    getPaginationRowModel,
    getSortedRowModel,
    flexRender,
    SortingState,
    VisibilityState,
} from '@tanstack/react-table';
import * as Dialog from '@radix-ui/react-dialog';

export default function MemberIndex({ members, filters }: { members: any, filters: any }) {
    const [sorting, setSorting] = useState<SortingState>(
        filters.sortField ? [{ id: filters.sortField, desc: filters.sortDirection === 'desc' }] : []
    );
    const [columnVisibility, setColumnVisibility] = useState<VisibilityState>({});
    const [search, setSearch] = useState(filters.search || '');
    
    // Modals
    const [isCreateOpen, setIsCreateOpen] = useState(false);
    const [isImportOpen, setIsImportOpen] = useState(false);

    // Form states
    const [createForm, setCreateForm] = useState({ 
        first_name: '', 
        middle_name: '', 
        last_name: '', 
        ippis_no: '', 
        email: '',
        status: 'active',
        monthly_savings_commitment: ''
    });
    const [importFile, setImportFile] = useState<File | null>(null);

    // Summary data calculation
    const totalMembers = members.total;
    const activeMembers = members.data.filter((m: any) => m.status === 'active').length;
    const pendingKyc = members.data.filter((m: any) => m.profile?.kyc_status === 'pending' || m.profile?.kyc_status === 'submitted').length;

    const handleSearch = (e: React.FormEvent) => {
        e.preventDefault();
        router.get('/admin/members', { ...filters, search, page: 1 }, { preserveState: true });
    };

    const handleSort = (field: string) => {
        const isDesc = sorting.length && sorting[0].id === field ? !sorting[0].desc : false;
        setSorting([{ id: field, desc: isDesc }]);
        router.get('/admin/members', { ...filters, sortField: field, sortDirection: isDesc ? 'desc' : 'asc', page: 1 }, { preserveState: true });
    };

    const handleCreate = (e: React.FormEvent) => {
        e.preventDefault();
        router.post('/admin/members', createForm, {
            onSuccess: () => {
                setIsCreateOpen(false);
                setCreateForm({ first_name: '', middle_name: '', last_name: '', ippis_no: '', email: '', status: 'active', monthly_savings_commitment: '' });
            }
        });
    };

    const handleImport = (e: React.FormEvent) => {
        e.preventDefault();
        if (!importFile) return;
        const formData = new FormData();
        formData.append('file', importFile);
        router.post('/admin/members/import', formData, {
            onSuccess: () => setIsImportOpen(false)
        });
    };

    const columns = useMemo(() => [
        {
            accessorKey: 'name',
            header: 'Name',
            cell: (info: any) => <span className="font-medium text-gray-900">{info.getValue()}</span>,
        },
        {
            accessorKey: 'ippis_no',
            header: 'IPPIS No',
            cell: (info: any) => <span className="text-gray-500">{info.getValue() || '-'}</span>,
        },
        {
            accessorKey: 'email',
            header: 'Email',
        },
        {
            id: 'kyc_status',
            accessorFn: (row: any) => row.profile?.kyc_status,
            header: 'KYC Status',
            cell: (info: any) => {
                const status = info.getValue() || 'pending';
                const styles: any = {
                    verified: 'bg-emerald-100 text-emerald-800',
                    submitted: 'bg-amber-100 text-amber-800',
                    rejected: 'bg-red-100 text-red-800',
                    pending: 'bg-gray-100 text-gray-800',
                };
                return (
                    <span className={`px-2 py-1 text-xs font-semibold rounded-md ${styles[status] || styles.pending}`}>
                        {status.toUpperCase()}
                    </span>
                );
            }
        },
        {
            accessorKey: 'status',
            header: 'Account Status',
            cell: (info: any) => {
                const status = info.getValue();
                return (
                    <span className={`px-2 py-1 text-xs font-semibold rounded-md ${status === 'active' ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800'}`}>
                        {status.toUpperCase()}
                    </span>
                );
            }
        },
        {
            id: 'actions',
            header: 'Actions',
            cell: (info: any) => (
                <div className="text-right">
                    <Link href={`/admin/members/${info.row.original.id}`} className="text-emerald-600 hover:text-emerald-700 font-medium">
                        View Profile
                    </Link>
                </div>
            )
        }
    ], []);

    const table = useReactTable({
        data: members.data,
        columns,
        state: { sorting, columnVisibility },
        onSortingChange: setSorting,
        onColumnVisibilityChange: setColumnVisibility,
        getCoreRowModel: getCoreRowModel(),
        manualPagination: true,
        pageCount: members.last_page,
    });

    return (
        <>
            <Head title="Members" />

            {/* Summary Cards */}
            <div className="grid grid-cols-1 sm:grid-cols-3 gap-6 mb-8">
                <div className="bg-white p-6 rounded-xl border border-gray-200 shadow-sm flex items-center justify-between">
                    <div>
                        <p className="text-sm font-medium text-gray-500">Total Members</p>
                        <p className="text-2xl font-bold text-gray-900">{totalMembers}</p>
                    </div>
                    <div className="bg-blue-50 p-3 rounded-lg"><Users className="text-blue-600" /></div>
                </div>
                <div className="bg-white p-6 rounded-xl border border-gray-200 shadow-sm flex items-center justify-between">
                    <div>
                        <p className="text-sm font-medium text-gray-500">Active Members</p>
                        <p className="text-2xl font-bold text-gray-900">{activeMembers}</p>
                    </div>
                    <div className="bg-emerald-50 p-3 rounded-lg"><UserCheck className="text-emerald-600" /></div>
                </div>
                <div className="bg-white p-6 rounded-xl border border-gray-200 shadow-sm flex items-center justify-between">
                    <div>
                        <p className="text-sm font-medium text-gray-500">Pending KYC</p>
                        <p className="text-2xl font-bold text-gray-900">{pendingKyc}</p>
                    </div>
                    <div className="bg-amber-50 p-3 rounded-lg"><Clock className="text-amber-600" /></div>
                </div>
            </div>

            {/* Controls */}
            <div className="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 mb-6">
                <form onSubmit={handleSearch} className="relative w-full sm:w-96">
                    <Search className="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400" size={18} />
                    <input 
                        type="text" 
                        value={search}
                        onChange={e => setSearch(e.target.value)}
                        placeholder="Search members by name or email..." 
                        className="w-full pl-10 pr-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500"
                    />
                </form>

                <div className="flex gap-3 w-full sm:w-auto">
                    <button 
                        onClick={() => setIsImportOpen(true)}
                        className="flex-1 sm:flex-none inline-flex items-center justify-center gap-2 px-4 py-2 bg-white border border-gray-300 text-gray-700 font-medium rounded-lg hover:bg-gray-50"
                    >
                        <Download size={18} />
                        Import CSV
                    </button>
                    <button 
                        onClick={() => setIsCreateOpen(true)}
                        className="flex-1 sm:flex-none inline-flex items-center justify-center gap-2 px-4 py-2 bg-emerald-600 text-white font-medium rounded-lg hover:bg-emerald-700"
                    >
                        <Plus size={18} />
                        New Member
                    </button>
                </div>
            </div>

            {/* DataTable */}
            <div className="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden overflow-x-auto">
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
                                            {['name', 'email', 'status'].includes(header.id) && <ArrowUpDown size={14} className="text-gray-400" />}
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
                                <td colSpan={columns.length} className="px-6 py-12 text-center text-gray-500">
                                    No members found matching your filters.
                                </td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>

            {/* Pagination Controls */}
            {members.last_page > 1 && (
                <div className="flex justify-between items-center mt-4">
                    <p className="text-sm text-gray-500">
                        Showing <span className="font-medium">{members.from}</span> to <span className="font-medium">{members.to}</span> of <span className="font-medium">{members.total}</span> members
                    </p>
                    <div className="flex gap-2">
                        {members.links.map((link: any, idx: number) => (
                            <button
                                key={idx}
                                disabled={!link.url}
                                onClick={() => link.url && router.get(link.url, {}, { preserveState: true })}
                                className={`px-3 py-1 rounded-md text-sm border ${
                                    link.active ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50'
                                } ${!link.url ? 'opacity-50 cursor-not-allowed' : ''}`}
                                dangerouslySetInnerHTML={{ __html: link.label }}
                            />
                        ))}
                    </div>
                </div>
            )}

            {/* Create Member Modal */}
            <Dialog.Root open={isCreateOpen} onOpenChange={setIsCreateOpen}>
                <Dialog.Portal>
                    <Dialog.Overlay className="fixed inset-0 bg-black/40 z-40" />
                    <Dialog.Content className="fixed top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 bg-white rounded-xl shadow-xl w-full max-w-md p-6 z-50">
                        <Dialog.Title className="text-lg font-bold text-gray-900 mb-4">Create New Member</Dialog.Title>
                        <form onSubmit={handleCreate}>
                            <div className="space-y-4">
                                <div>
                                    <label className="block text-sm font-medium text-gray-700 mb-1">First Name</label>
                                    <input 
                                        type="text" 
                                        required
                                        value={createForm.first_name}
                                        onChange={e => setCreateForm({...createForm, first_name: e.target.value})}
                                        className="w-full border-gray-300 rounded-lg shadow-sm focus:ring-emerald-500 focus:border-emerald-500"
                                    />
                                </div>
                                <div>
                                    <label className="block text-sm font-medium text-gray-700 mb-1">Middle Name (Optional)</label>
                                    <input 
                                        type="text" 
                                        value={createForm.middle_name}
                                        onChange={e => setCreateForm({...createForm, middle_name: e.target.value})}
                                        className="w-full border-gray-300 rounded-lg shadow-sm focus:ring-emerald-500 focus:border-emerald-500"
                                    />
                                </div>
                                <div>
                                    <label className="block text-sm font-medium text-gray-700 mb-1">Last Name</label>
                                    <input 
                                        type="text" 
                                        required
                                        value={createForm.last_name}
                                        onChange={e => setCreateForm({...createForm, last_name: e.target.value})}
                                        className="w-full border-gray-300 rounded-lg shadow-sm focus:ring-emerald-500 focus:border-emerald-500"
                                    />
                                </div>
                                <div>
                                    <label className="block text-sm font-medium text-gray-700 mb-1">IPPIS No (Optional)</label>
                                    <input 
                                        type="text" 
                                        value={createForm.ippis_no}
                                        onChange={e => setCreateForm({...createForm, ippis_no: e.target.value})}
                                        className="w-full border-gray-300 rounded-lg shadow-sm focus:ring-emerald-500 focus:border-emerald-500"
                                    />
                                </div>
                                <div>
                                    <label className="block text-sm font-medium text-gray-700 mb-1">Email Address</label>
                                    <input 
                                        type="email" 
                                        required
                                        value={createForm.email}
                                        onChange={e => setCreateForm({...createForm, email: e.target.value})}
                                        className="w-full border-gray-300 rounded-lg shadow-sm focus:ring-emerald-500 focus:border-emerald-500"
                                    />
                                </div>
                                <div>
                                    <label className="block text-sm font-medium text-gray-700 mb-1">Status</label>
                                    <select 
                                        required
                                        value={createForm.status}
                                        onChange={e => setCreateForm({...createForm, status: e.target.value})}
                                        className="w-full border-gray-300 rounded-lg shadow-sm focus:ring-emerald-500 focus:border-emerald-500"
                                    >
                                        <option value="active">Active</option>
                                        <option value="pending">Pending</option>
                                        <option value="suspended">Suspended</option>
                                        <option value="inactive">Inactive</option>
                                    </select>
                                </div>
                                <div>
                                    <label className="block text-sm font-medium text-gray-700 mb-1">Monthly Savings Commitment</label>
                                    <input 
                                        type="number" 
                                        required
                                        min="0"
                                        step="0.01"
                                        value={createForm.monthly_savings_commitment}
                                        onChange={e => setCreateForm({...createForm, monthly_savings_commitment: e.target.value})}
                                        className="w-full border-gray-300 rounded-lg shadow-sm focus:ring-emerald-500 focus:border-emerald-500"
                                    />
                                </div>
                                <p className="text-xs text-gray-500">
                                    Default password will be generated as <strong>FirstName1234</strong>. The user will be forced to change it upon first login.
                                </p>
                            </div>
                            <div className="mt-6 flex justify-end gap-3">
                                <button type="button" onClick={() => setIsCreateOpen(false)} className="px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 rounded-lg">Cancel</button>
                                <button type="submit" className="px-4 py-2 text-sm font-medium text-white bg-emerald-600 hover:bg-emerald-700 rounded-lg">Create Member</button>
                            </div>
                        </form>
                    </Dialog.Content>
                </Dialog.Portal>
            </Dialog.Root>

            {/* Import CSV Modal */}
            <Dialog.Root open={isImportOpen} onOpenChange={setIsImportOpen}>
                <Dialog.Portal>
                    <Dialog.Overlay className="fixed inset-0 bg-black/40 z-40" />
                    <Dialog.Content className="fixed top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 bg-white rounded-xl shadow-xl w-full max-w-md p-6 z-50">
                        <Dialog.Title className="text-lg font-bold text-gray-900 mb-4">Import Members via CSV</Dialog.Title>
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
                                <p className="text-xs text-gray-500">
                                    Upload a CSV file containing at least <strong>first_name</strong>, <strong>last_name</strong>, <strong>email</strong>, and optionally <strong>monthly_savings_commitment</strong> columns. Default passwords (FirstName1234) will be generated automatically.
                                </p>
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


MemberIndex.layout = (page: any) => (
    <AdminLayout title="Members Directory">
        {page}
    </AdminLayout>
);
