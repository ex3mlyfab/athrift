import { Head, Link, router } from '@inertiajs/react';
import * as Dialog from '@radix-ui/react-dialog';
import type { SortingState, VisibilityState } from '@tanstack/react-table';
import {
    useReactTable,
    getCoreRowModel,
    flexRender,
} from '@tanstack/react-table';
import {
    Users,
    UserCheck,
    Clock,
    Download,
    Plus,
    Search,
    ArrowUpDown,
} from 'lucide-react';
import { useState, useMemo } from 'react';
import AdminLayout from '@/layouts/AdminLayout';
import { show as showMember } from '@/routes/admin/members';

export default function MemberIndex({
    members,
    filters,
}: {
    members: any;
    filters: any;
}) {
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
        monthly_savings_commitment: '',
    });
    const [importFile, setImportFile] = useState<File | null>(null);

    // Summary data calculation
    const totalMembers = members.total;
    const activeMembers = members.data.filter(
        (m: any) => m.status === 'active',
    ).length;
    const pendingKyc = members.data.filter(
        (m: any) =>
            m.profile?.kyc_status === 'pending' ||
            m.profile?.kyc_status === 'submitted',
    ).length;

    const handleSearch = (e: React.FormEvent) => {
        e.preventDefault();
        router.get(
            '/admin/members',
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
            '/admin/members',
            {
                ...filters,
                sortField: field,
                sortDirection: isDesc ? 'desc' : 'asc',
                page: 1,
            },
            { preserveState: true },
        );
    };

    const handleCreate = (e: React.FormEvent) => {
        e.preventDefault();
        router.post('/admin/members', createForm, {
            onSuccess: () => {
                setIsCreateOpen(false);
                setCreateForm({
                    first_name: '',
                    middle_name: '',
                    last_name: '',
                    ippis_no: '',
                    email: '',
                    status: 'active',
                    monthly_savings_commitment: '',
                });
            },
        });
    };

    const handleImport = (e: React.FormEvent) => {
        e.preventDefault();

        if (!importFile) {
            return;
        }

        const formData = new FormData();
        formData.append('file', importFile);
        router.post('/admin/members/import', formData, {
            onSuccess: () => setIsImportOpen(false),
        });
    };

    const columns = useMemo(
        () => [
            {
                accessorKey: 'name',
                header: 'Name',
                cell: (info: any) => (
                    <span className="font-medium text-gray-900">
                        {info.getValue()}
                    </span>
                ),
            },
            {
                accessorKey: 'ippis_no',
                header: 'IPPIS No',
                cell: (info: any) => (
                    <span className="text-gray-500">
                        {info.getValue() || '-'}
                    </span>
                ),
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
                        <span
                            className={`rounded-md px-2 py-1 text-xs font-semibold ${styles[status] || styles.pending}`}
                        >
                            {status.toUpperCase()}
                        </span>
                    );
                },
            },
            {
                accessorKey: 'status',
                header: 'Account Status',
                cell: (info: any) => {
                    const status = info.getValue();

                    return (
                        <span
                            className={`rounded-md px-2 py-1 text-xs font-semibold ${status === 'active' ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800'}`}
                        >
                            {status.toUpperCase()}
                        </span>
                    );
                },
            },
            {
                id: 'actions',
                header: 'Actions',
                cell: (info: any) => (
                    <div className="text-right">
                        <Link
                            href={showMember.url(info.row.original.id)}
                            className="font-medium text-emerald-600 hover:text-emerald-700"
                        >
                            Manage member
                        </Link>
                    </div>
                ),
            },
        ],
        [],
    );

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
            <div className="mb-8 grid grid-cols-1 gap-6 sm:grid-cols-3">
                <div className="flex items-center justify-between rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
                    <div>
                        <p className="text-sm font-medium text-gray-500">
                            Total Members
                        </p>
                        <p className="text-2xl font-bold text-gray-900">
                            {totalMembers}
                        </p>
                    </div>
                    <div className="rounded-lg bg-blue-50 p-3">
                        <Users className="text-blue-600" />
                    </div>
                </div>
                <div className="flex items-center justify-between rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
                    <div>
                        <p className="text-sm font-medium text-gray-500">
                            Active Members
                        </p>
                        <p className="text-2xl font-bold text-gray-900">
                            {activeMembers}
                        </p>
                    </div>
                    <div className="rounded-lg bg-emerald-50 p-3">
                        <UserCheck className="text-emerald-600" />
                    </div>
                </div>
                <div className="flex items-center justify-between rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
                    <div>
                        <p className="text-sm font-medium text-gray-500">
                            Pending KYC
                        </p>
                        <p className="text-2xl font-bold text-gray-900">
                            {pendingKyc}
                        </p>
                    </div>
                    <div className="rounded-lg bg-amber-50 p-3">
                        <Clock className="text-amber-600" />
                    </div>
                </div>
            </div>

            {/* Controls */}
            <div className="mb-6 flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-center">
                <form
                    onSubmit={handleSearch}
                    className="relative w-full sm:w-96"
                >
                    <Search
                        className="absolute top-1/2 left-3 -translate-y-1/2 text-gray-400"
                        size={18}
                    />
                    <input
                        type="text"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder="Search members by name or email..."
                        className="w-full rounded-lg border border-gray-300 py-2 pr-4 pl-10 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500"
                    />
                </form>

                <div className="flex w-full gap-3 sm:w-auto">
                    <button
                        onClick={() => setIsImportOpen(true)}
                        className="inline-flex flex-1 items-center justify-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2 font-medium text-gray-700 hover:bg-gray-50 sm:flex-none"
                    >
                        <Download size={18} />
                        Import CSV
                    </button>
                    <button
                        onClick={() => setIsCreateOpen(true)}
                        className="inline-flex flex-1 items-center justify-center gap-2 rounded-lg bg-emerald-600 px-4 py-2 font-medium text-white hover:bg-emerald-700 sm:flex-none"
                    >
                        <Plus size={18} />
                        New Member
                    </button>
                </div>
            </div>

            {/* DataTable */}
            <div className="overflow-hidden overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
                <table className="w-full min-w-[800px] text-left text-sm text-gray-600">
                    <thead className="border-b border-gray-200 bg-gray-50 text-gray-900">
                        {table.getHeaderGroups().map((headerGroup) => (
                            <tr key={headerGroup.id}>
                                {headerGroup.headers.map((header) => (
                                    <th
                                        key={header.id}
                                        className="cursor-pointer px-6 py-4 font-medium transition-colors hover:bg-gray-100"
                                        onClick={() => handleSort(header.id)}
                                    >
                                        <div className="flex items-center gap-2">
                                            {flexRender(
                                                header.column.columnDef.header,
                                                header.getContext(),
                                            )}
                                            {[
                                                'name',
                                                'email',
                                                'status',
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
                                    colSpan={columns.length}
                                    className="px-6 py-12 text-center text-gray-500"
                                >
                                    No members found matching your filters.
                                </td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>

            {/* Pagination Controls */}
            {members.last_page > 1 && (
                <div className="mt-4 flex items-center justify-between">
                    <p className="text-sm text-gray-500">
                        Showing{' '}
                        <span className="font-medium">{members.from}</span> to{' '}
                        <span className="font-medium">{members.to}</span> of{' '}
                        <span className="font-medium">{members.total}</span>{' '}
                        members
                    </p>
                    <div className="flex gap-2">
                        {members.links.map((link: any, idx: number) => (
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
                                        : 'border-gray-300 bg-white text-gray-700 hover:bg-gray-50'
                                } ${!link.url ? 'cursor-not-allowed opacity-50' : ''}`}
                                dangerouslySetInnerHTML={{ __html: link.label }}
                            />
                        ))}
                    </div>
                </div>
            )}

            {/* Create Member Modal */}
            <Dialog.Root open={isCreateOpen} onOpenChange={setIsCreateOpen}>
                <Dialog.Portal>
                    <Dialog.Overlay className="fixed inset-0 z-40 bg-black/40" />
                    <Dialog.Content className="fixed top-1/2 left-1/2 z-50 w-full max-w-md -translate-x-1/2 -translate-y-1/2 rounded-xl bg-white p-6 shadow-xl">
                        <Dialog.Title className="mb-4 text-lg font-bold text-gray-900">
                            Create New Member
                        </Dialog.Title>
                        <form onSubmit={handleCreate}>
                            <div className="space-y-4">
                                <div>
                                    <label className="mb-1 block text-sm font-medium text-gray-700">
                                        First Name
                                    </label>
                                    <input
                                        type="text"
                                        required
                                        value={createForm.first_name}
                                        onChange={(e) =>
                                            setCreateForm({
                                                ...createForm,
                                                first_name: e.target.value,
                                            })
                                        }
                                        className="w-full rounded-lg border-gray-300 shadow-sm focus:border-emerald-500 focus:ring-emerald-500"
                                    />
                                </div>
                                <div>
                                    <label className="mb-1 block text-sm font-medium text-gray-700">
                                        Middle Name (Optional)
                                    </label>
                                    <input
                                        type="text"
                                        value={createForm.middle_name}
                                        onChange={(e) =>
                                            setCreateForm({
                                                ...createForm,
                                                middle_name: e.target.value,
                                            })
                                        }
                                        className="w-full rounded-lg border-gray-300 shadow-sm focus:border-emerald-500 focus:ring-emerald-500"
                                    />
                                </div>
                                <div>
                                    <label className="mb-1 block text-sm font-medium text-gray-700">
                                        Last Name
                                    </label>
                                    <input
                                        type="text"
                                        required
                                        value={createForm.last_name}
                                        onChange={(e) =>
                                            setCreateForm({
                                                ...createForm,
                                                last_name: e.target.value,
                                            })
                                        }
                                        className="w-full rounded-lg border-gray-300 shadow-sm focus:border-emerald-500 focus:ring-emerald-500"
                                    />
                                </div>
                                <div>
                                    <label className="mb-1 block text-sm font-medium text-gray-700">
                                        IPPIS No (Optional)
                                    </label>
                                    <input
                                        type="text"
                                        value={createForm.ippis_no}
                                        onChange={(e) =>
                                            setCreateForm({
                                                ...createForm,
                                                ippis_no: e.target.value,
                                            })
                                        }
                                        className="w-full rounded-lg border-gray-300 shadow-sm focus:border-emerald-500 focus:ring-emerald-500"
                                    />
                                </div>
                                <div>
                                    <label className="mb-1 block text-sm font-medium text-gray-700">
                                        Email Address
                                    </label>
                                    <input
                                        type="email"
                                        required
                                        value={createForm.email}
                                        onChange={(e) =>
                                            setCreateForm({
                                                ...createForm,
                                                email: e.target.value,
                                            })
                                        }
                                        className="w-full rounded-lg border-gray-300 shadow-sm focus:border-emerald-500 focus:ring-emerald-500"
                                    />
                                </div>
                                <div>
                                    <label className="mb-1 block text-sm font-medium text-gray-700">
                                        Status
                                    </label>
                                    <select
                                        required
                                        value={createForm.status}
                                        onChange={(e) =>
                                            setCreateForm({
                                                ...createForm,
                                                status: e.target.value,
                                            })
                                        }
                                        className="w-full rounded-lg border-gray-300 shadow-sm focus:border-emerald-500 focus:ring-emerald-500"
                                    >
                                        <option value="active">Active</option>
                                        <option value="pending">Pending</option>
                                        <option value="suspended">
                                            Suspended
                                        </option>
                                        <option value="inactive">
                                            Inactive
                                        </option>
                                    </select>
                                </div>
                                <div>
                                    <label className="mb-1 block text-sm font-medium text-gray-700">
                                        Monthly Savings Commitment
                                    </label>
                                    <input
                                        type="number"
                                        required
                                        min="0"
                                        step="0.01"
                                        value={
                                            createForm.monthly_savings_commitment
                                        }
                                        onChange={(e) =>
                                            setCreateForm({
                                                ...createForm,
                                                monthly_savings_commitment:
                                                    e.target.value,
                                            })
                                        }
                                        className="w-full rounded-lg border-gray-300 shadow-sm focus:border-emerald-500 focus:ring-emerald-500"
                                    />
                                </div>
                                <p className="text-xs text-gray-500">
                                    Default password will be generated as{' '}
                                    <strong>FirstName1234</strong>. The user
                                    will be forced to change it upon first
                                    login.
                                </p>
                            </div>
                            <div className="mt-6 flex justify-end gap-3">
                                <button
                                    type="button"
                                    onClick={() => setIsCreateOpen(false)}
                                    className="rounded-lg px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"
                                >
                                    Cancel
                                </button>
                                <button
                                    type="submit"
                                    className="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-700"
                                >
                                    Create Member
                                </button>
                            </div>
                        </form>
                    </Dialog.Content>
                </Dialog.Portal>
            </Dialog.Root>

            {/* Import CSV Modal */}
            <Dialog.Root open={isImportOpen} onOpenChange={setIsImportOpen}>
                <Dialog.Portal>
                    <Dialog.Overlay className="fixed inset-0 z-40 bg-black/40" />
                    <Dialog.Content className="fixed top-1/2 left-1/2 z-50 w-full max-w-md -translate-x-1/2 -translate-y-1/2 rounded-xl bg-white p-6 shadow-xl">
                        <Dialog.Title className="mb-4 text-lg font-bold text-gray-900">
                            Import Members via CSV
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
                                <p className="text-xs text-gray-500">
                                    Upload a CSV file containing at least{' '}
                                    <strong>first_name</strong>,{' '}
                                    <strong>last_name</strong>, and at least one
                                    of <strong>email</strong> or{' '}
                                    <strong>ippis_no</strong>. Members with an
                                    email address can use “Forgot your
                                    password?” on the portal login page to set
                                    their password. Imports do not email
                                    passwords or invitations.
                                </p>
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

MemberIndex.layout = (page: any) => (
    <AdminLayout title="Members Directory">{page}</AdminLayout>
);
