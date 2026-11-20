import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import AdminLayout from '@/layouts/AdminLayout';

interface Bill {
    id: string;
    reference: string;
    supplier: { name: string } | null;
    issue_date: string;
    due_date: string;
    amount: string;
    purpose: string;
    currency: string;
    status: string;
    notes: string | null;
}

const STATUS_CLASSES: Record<string, string> = {
    pending: 'bg-orange-100 text-orange-800',
    sent: 'bg-blue-100 text-blue-800',
    paid: 'bg-emerald-100 text-emerald-800',
    overdue: 'bg-red-100 text-red-800',
};

export default function ShowBill({ bill }: { bill: Bill }) {
    const formatCurrency = (amount: number | string) =>
        new Intl.NumberFormat('en-NG', {
            style: 'currency',
            currency: bill.currency || 'NGN',
        }).format(Number(amount));

    const formatDate = (value: string) => new Date(value).toLocaleDateString();

    return (
        <>
            <Head title={`Bill ${bill.reference}`} />

            <div className="mb-6">
                <Link
                    href="/admin/accounting/bills"
                    className="flex items-center text-sm text-muted-foreground hover:text-primary"
                >
                    <ArrowLeft className="mr-1 h-4 w-4" /> Back to Bills
                </Link>
            </div>

            <div className="mx-auto max-w-3xl rounded-xl border border-gray-100 bg-white p-6 shadow-sm">
                <div className="mb-6 flex items-start justify-between">
                    <div>
                        <h1 className="text-xl font-semibold">
                            {bill.reference}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {bill.supplier?.name ?? 'Unknown supplier'}
                        </p>
                    </div>
                    <span
                        className={`rounded-full px-3 py-1 text-xs font-semibold uppercase ${
                            STATUS_CLASSES[bill.status] ??
                            'bg-gray-100 text-gray-800'
                        }`}
                    >
                        {bill.status}
                    </span>
                </div>

                <dl className="grid grid-cols-1 gap-5 sm:grid-cols-2">
                    <div>
                        <dt className="text-xs tracking-wide text-muted-foreground uppercase">
                            Amount
                        </dt>
                        <dd className="text-2xl font-bold">
                            {formatCurrency(bill.amount)}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-xs tracking-wide text-muted-foreground uppercase">
                            Posting purpose
                        </dt>
                        <dd className="font-mono text-sm">{bill.purpose}</dd>
                    </div>
                    <div>
                        <dt className="text-xs tracking-wide text-muted-foreground uppercase">
                            Issue date
                        </dt>
                        <dd className="text-sm">
                            {formatDate(bill.issue_date)}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-xs tracking-wide text-muted-foreground uppercase">
                            Due date
                        </dt>
                        <dd className="text-sm">{formatDate(bill.due_date)}</dd>
                    </div>
                    <div className="sm:col-span-2">
                        <dt className="text-xs tracking-wide text-muted-foreground uppercase">
                            Notes
                        </dt>
                        <dd className="text-sm">{bill.notes || '—'}</dd>
                    </div>
                </dl>
            </div>
        </>
    );
}

ShowBill.layout = (page: any) => (
    <AdminLayout title="Supplier Bill">{page}</AdminLayout>
);
