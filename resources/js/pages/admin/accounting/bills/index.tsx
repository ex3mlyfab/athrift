import { Head, Link, router } from '@inertiajs/react';
import {
    AlertCircle,
    ArrowUpRight,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    Clock3,
    FilePlus2,
    PackageCheck,
    ReceiptText,
    RotateCcw,
    Search,
} from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import {
    create,
    index,
    show,
} from '@/actions/App/Http/Controllers/Admin/Accounting/BillController';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import AdminLayout from '@/layouts/AdminLayout';

type BillStatus =
    | 'draft'
    | 'pending_match'
    | 'approved'
    | 'posted'
    | 'partially_paid'
    | 'paid'
    | 'disputed'
    | 'cancelled'
    | 'overdue'
    | 'sent';

interface BillRow {
    id: string;
    reference: string;
    supplier_id: string;
    supplier_invoice_number: string | null;
    bill_type: 'direct' | 'stock';
    supplier: { id: string; name: string } | null;
    issue_date: string;
    due_date: string;
    amount: string;
    total_amount: string | null;
    variance_amount: string | null;
    status: BillStatus;
}

interface Paginator<T> {
    data: T[];
    total: number;
    per_page: number;
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
}

interface Filters {
    supplier_id: string;
    status: string;
    bill_type: string;
    period: string;
    search: string;
}

interface Props {
    bills: Paginator<BillRow>;
    suppliers: Array<{ id: string; name: string }>;
    filters: Filters;
    canManage: boolean;
}

const STATUS_LABELS: Record<BillStatus, string> = {
    draft: 'Draft',
    pending_match: 'Pending match',
    approved: 'Approved',
    posted: 'Posted',
    partially_paid: 'Part-paid',
    paid: 'Paid',
    disputed: 'Disputed',
    cancelled: 'Cancelled',
    overdue: 'Overdue',
    sent: 'Sent',
};

const STATUS_STYLES: Record<BillStatus, string> = {
    draft: 'border-slate-300 bg-slate-100 text-slate-700 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200',
    pending_match:
        'border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-700 dark:bg-amber-950/60 dark:text-amber-300',
    approved:
        'border-indigo-300 bg-indigo-50 text-indigo-800 dark:border-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300',
    posted: 'border-blue-300 bg-blue-50 text-blue-800 dark:border-blue-700 dark:bg-blue-950/60 dark:text-blue-300',
    partially_paid:
        'border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-700 dark:bg-amber-950/60 dark:text-amber-300',
    paid: 'border-emerald-300 bg-emerald-50 text-emerald-800 dark:border-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300',
    disputed:
        'border-red-300 bg-red-50 text-red-800 dark:border-red-700 dark:bg-red-950/60 dark:text-red-300',
    cancelled:
        'border-slate-300 bg-slate-100 text-slate-600 line-through dark:border-slate-600 dark:bg-slate-800 dark:text-slate-400',
    overdue:
        'border-red-300 bg-red-50 text-red-800 dark:border-red-700 dark:bg-red-950/60 dark:text-red-300',
    sent: 'border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-700 dark:bg-amber-950/60 dark:text-amber-300',
};

function formatCurrency(value: string | null): string {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: 'NGN',
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(Number(value ?? 0));
}

function formatDate(value: string): string {
    return new Intl.DateTimeFormat('en-NG', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(new Date(`${value.slice(0, 10)}T00:00:00Z`));
}

function StatusBadge({ status }: { status: BillStatus }) {
    const Icon =
        status === 'paid'
            ? CheckCircle2
            : status === 'disputed' || status === 'overdue'
              ? AlertCircle
              : status === 'draft'
                ? ReceiptText
                : Clock3;

    return (
        <span
            className={`inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-bold whitespace-nowrap ${STATUS_STYLES[status]}`}
        >
            <Icon className="size-3.5" />
            {STATUS_LABELS[status]}
        </span>
    );
}

export default function BillsIndex({
    bills,
    suppliers,
    filters,
    canManage,
}: Props) {
    const [form, setForm] = useState<Filters>(filters);

    const visit = (next: Filters, page?: number) => {
        const query = {
            supplier_id: next.supplier_id,
            status: next.status,
            bill_type: next.bill_type,
            period: next.period,
            search: next.search,
            ...(page && page > 1 ? { page } : {}),
        };

        router.get(
            index.url({ query }),
            {},
            {
                preserveScroll: true,
                preserveState: true,
                replace: true,
            },
        );
    };

    const applyFilters = (event: FormEvent) => {
        event.preventDefault();
        visit(form);
    };

    const resetFilters = () => {
        const empty = {
            supplier_id: '',
            status: '',
            bill_type: '',
            period: 'all',
            search: '',
        };
        setForm(empty);
        visit(empty);
    };

    const hasFilters =
        filters.supplier_id !== '' ||
        filters.status !== '' ||
        filters.bill_type !== '' ||
        (filters.period !== '' && filters.period !== 'all') ||
        filters.search !== '';
    const today = new Date().toISOString().slice(0, 10);

    return (
        <>
            <Head title="Supplier bills" />
            <div className="space-y-6">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <p className="text-xs font-bold tracking-widest text-indigo-700 uppercase dark:text-indigo-300">
                            Accounts payable
                        </p>
                        <h1 className="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl dark:text-slate-100">
                            Supplier bills
                        </h1>
                        <p className="mt-2 max-w-2xl text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                            Review supplier documents, three-way matches and
                            posting readiness before they enter the payable
                            ledger.
                        </p>
                    </div>
                    {canManage && (
                        <Link href={create.url()}>
                            <Button size="lg">
                                <FilePlus2 className="size-4" /> Enter supplier
                                bill
                            </Button>
                        </Link>
                    )}
                </div>

                <Card>
                    <CardContent className="pt-6">
                        <form
                            onSubmit={applyFilters}
                            className="grid gap-4 md:grid-cols-2 xl:grid-cols-[minmax(180px,1.2fr)_minmax(150px,1fr)_140px_160px_minmax(180px,1.2fr)_auto]"
                        >
                            <div className="space-y-2">
                                <Label htmlFor="bill-search">Search</Label>
                                <div className="relative">
                                    <Search className="pointer-events-none absolute top-3 left-3 size-4 text-slate-500 dark:text-slate-400" />
                                    <Input
                                        id="bill-search"
                                        value={form.search}
                                        onChange={(event) =>
                                            setForm({
                                                ...form,
                                                search: event.target.value,
                                            })
                                        }
                                        placeholder="Invoice, reference, supplier"
                                        className="pl-9"
                                    />
                                </div>
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="bill-supplier">Supplier</Label>
                                <Select
                                    value={form.supplier_id || undefined}
                                    onValueChange={(value) =>
                                        setForm({ ...form, supplier_id: value })
                                    }
                                >
                                    <SelectTrigger id="bill-supplier">
                                        <SelectValue placeholder="All suppliers" />
                                    </SelectTrigger>
                                    <SelectContent>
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
                            <div className="space-y-2">
                                <Label htmlFor="bill-status">Status</Label>
                                <Select
                                    value={form.status || undefined}
                                    onValueChange={(value) =>
                                        setForm({ ...form, status: value })
                                    }
                                >
                                    <SelectTrigger id="bill-status">
                                        <SelectValue placeholder="All statuses" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {Object.entries(STATUS_LABELS).map(
                                            ([value, label]) => (
                                                <SelectItem
                                                    key={value}
                                                    value={value}
                                                >
                                                    {label}
                                                </SelectItem>
                                            ),
                                        )}
                                    </SelectContent>
                                </Select>
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="bill-type">Type</Label>
                                <Select
                                    value={form.bill_type || undefined}
                                    onValueChange={(value) =>
                                        setForm({ ...form, bill_type: value })
                                    }
                                >
                                    <SelectTrigger id="bill-type">
                                        <SelectValue placeholder="All types" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="direct">
                                            Direct expense
                                        </SelectItem>
                                        <SelectItem value="stock">
                                            Stock / GRN
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="bill-period">Period</Label>
                                <Select
                                    value={form.period || 'all'}
                                    onValueChange={(value) =>
                                        setForm({ ...form, period: value })
                                    }
                                >
                                    <SelectTrigger id="bill-period">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            All time
                                        </SelectItem>
                                        <SelectItem value="today">
                                            Today
                                        </SelectItem>
                                        <SelectItem value="this_week">
                                            This week
                                        </SelectItem>
                                        <SelectItem value="this_month">
                                            This month
                                        </SelectItem>
                                        <SelectItem value="last_month">
                                            Last month
                                        </SelectItem>
                                        <SelectItem value="this_year">
                                            This year
                                        </SelectItem>
                                        <SelectItem value="last_year">
                                            Last year
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div className="flex items-end gap-2">
                                <Button type="submit">Apply</Button>
                                {hasFilters && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="icon"
                                        onClick={resetFilters}
                                        aria-label="Reset bill filters"
                                    >
                                        <RotateCcw className="size-4" />
                                    </Button>
                                )}
                            </div>
                        </form>
                    </CardContent>
                </Card>

                <Card className="overflow-hidden">
                    <div className="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-700">
                        <div>
                            <h2 className="text-base font-bold text-slate-900 dark:text-slate-100">
                                Bill register
                            </h2>
                            <p className="mt-1 text-sm text-slate-600 dark:text-slate-300">
                                {bills.total}{' '}
                                {bills.total === 1 ? 'bill' : 'bills'} found
                            </p>
                        </div>
                        {hasFilters && (
                            <span className="rounded-full border border-indigo-200 bg-indigo-50 px-3 py-1 text-xs font-bold text-indigo-800 dark:border-indigo-800 dark:bg-indigo-950/50 dark:text-indigo-300">
                                Filtered view
                            </span>
                        )}
                    </div>

                    {bills.data.length === 0 ? (
                        <div className="flex flex-col items-center px-6 py-14 text-center">
                            <div className="rounded-full border border-indigo-200 bg-indigo-50 p-4 dark:border-indigo-800 dark:bg-indigo-950/50">
                                <ReceiptText className="size-7 text-indigo-600 dark:text-indigo-300" />
                            </div>
                            <h3 className="mt-4 text-base font-bold text-slate-900 dark:text-slate-100">
                                No supplier bills match this view
                            </h3>
                            <p className="mt-2 max-w-md text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                                Clear the filters or enter the next supplier
                                document as a draft for matching and approval.
                            </p>
                            <div className="mt-5 flex gap-2">
                                {hasFilters && (
                                    <Button
                                        variant="outline"
                                        onClick={resetFilters}
                                    >
                                        Clear filters
                                    </Button>
                                )}
                                {canManage && (
                                    <Link href={create.url()}>
                                        <Button>Enter supplier bill</Button>
                                    </Link>
                                )}
                            </div>
                        </div>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[980px] text-sm">
                                <thead className="border-b-2 border-slate-200 bg-muted/60 dark:border-slate-700">
                                    <tr className="text-left text-xs font-bold tracking-wide text-slate-700 uppercase dark:text-slate-200">
                                        <th className="px-5 py-3">
                                            Supplier document
                                        </th>
                                        <th className="px-5 py-3">Supplier</th>
                                        <th className="px-5 py-3">Type</th>
                                        <th className="px-5 py-3">
                                            Issue date
                                        </th>
                                        <th className="px-5 py-3">Due date</th>
                                        <th className="px-5 py-3 text-right">
                                            Amount
                                        </th>
                                        <th className="px-5 py-3">Status</th>
                                        <th className="px-5 py-3 text-right">
                                            Open
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-200 dark:divide-slate-700">
                                    {bills.data.map((bill) => {
                                        const overdue =
                                            bill.due_date.slice(0, 10) <
                                                today &&
                                            ![
                                                'paid',
                                                'cancelled',
                                                'draft',
                                            ].includes(bill.status);

                                        return (
                                            <tr
                                                key={bill.id}
                                                className="h-16 transition hover:bg-slate-50 dark:hover:bg-slate-800/50"
                                            >
                                                <td className="px-5 py-3">
                                                    <Link
                                                        href={show.url(bill.id)}
                                                        className="font-bold text-indigo-700 hover:underline dark:text-indigo-300"
                                                    >
                                                        {bill.supplier_invoice_number ||
                                                            bill.reference}
                                                    </Link>
                                                    <p className="mt-1 text-xs font-medium text-slate-600 dark:text-slate-400">
                                                        {bill.reference}
                                                    </p>
                                                </td>
                                                <td className="px-5 py-3 font-semibold text-slate-900 dark:text-slate-100">
                                                    {bill.supplier?.name ??
                                                        'Supplier removed'}
                                                </td>
                                                <td className="px-5 py-3">
                                                    <span className="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-700 dark:text-slate-200">
                                                        {bill.bill_type ===
                                                        'stock' ? (
                                                            <PackageCheck className="size-4 text-indigo-600 dark:text-indigo-400" />
                                                        ) : (
                                                            <ReceiptText className="size-4 text-indigo-600 dark:text-indigo-400" />
                                                        )}
                                                        {bill.bill_type ===
                                                        'stock'
                                                            ? 'Stock'
                                                            : 'Direct'}
                                                    </span>
                                                </td>
                                                <td className="px-5 py-3 whitespace-nowrap text-slate-700 dark:text-slate-200">
                                                    {formatDate(
                                                        bill.issue_date,
                                                    )}
                                                </td>
                                                <td className="px-5 py-3 whitespace-nowrap">
                                                    <span
                                                        className={
                                                            overdue
                                                                ? 'font-bold text-red-700 dark:text-red-400'
                                                                : 'text-slate-700 dark:text-slate-200'
                                                        }
                                                    >
                                                        {formatDate(
                                                            bill.due_date,
                                                        )}
                                                    </span>
                                                    {overdue && (
                                                        <span className="mt-1 block text-xs font-semibold text-red-700 dark:text-red-400">
                                                            Past due
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="px-5 py-3 text-right font-bold text-slate-900 tabular-nums dark:text-slate-100">
                                                    {formatCurrency(
                                                        bill.total_amount ??
                                                            bill.amount,
                                                    )}
                                                </td>
                                                <td className="px-5 py-3">
                                                    <StatusBadge
                                                        status={bill.status}
                                                    />
                                                </td>
                                                <td className="px-5 py-3 text-right">
                                                    <Link
                                                        href={show.url(bill.id)}
                                                        className="inline-flex items-center gap-1 text-sm font-bold text-indigo-700 hover:underline dark:text-indigo-300"
                                                        aria-label={`Open ${bill.reference}`}
                                                    >
                                                        View{' '}
                                                        <ArrowUpRight className="size-4" />
                                                    </Link>
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    )}

                    {bills.last_page > 1 && (
                        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 px-5 py-4 dark:border-slate-700">
                            <p className="text-sm text-slate-600 dark:text-slate-300">
                                Showing {bills.from ?? 0}–{bills.to ?? 0} of{' '}
                                {bills.total}
                            </p>
                            <div className="flex gap-2">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={bills.current_page <= 1}
                                    onClick={() =>
                                        visit(filters, bills.current_page - 1)
                                    }
                                >
                                    <ChevronLeft className="size-4" /> Previous
                                </Button>
                                <span className="flex items-center px-2 text-sm font-semibold text-slate-700 dark:text-slate-200">
                                    Page {bills.current_page} of{' '}
                                    {bills.last_page}
                                </span>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={
                                        bills.current_page >= bills.last_page
                                    }
                                    onClick={() =>
                                        visit(filters, bills.current_page + 1)
                                    }
                                >
                                    Next <ChevronRight className="size-4" />
                                </Button>
                            </div>
                        </div>
                    )}
                </Card>
            </div>
        </>
    );
}

BillsIndex.layout = (page: any) => (
    <AdminLayout title="Supplier Bills">{page}</AdminLayout>
);
