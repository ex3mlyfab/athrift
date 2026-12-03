import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    Building2,
    FileText,
    Landmark,
    Pencil,
    Printer,
    ShieldCheck,
} from 'lucide-react';
import React from 'react';
import {
    approveBanking,
    banking,
    edit,
    index,
    statement,
} from '@/actions/App/Http/Controllers/Admin/Accounting/SupplierController';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AdminLayout from '@/layouts/AdminLayout';

interface Supplier {
    id: string;
    code: string;
    name: string;
    legal_name: string | null;
    contact_person: string | null;
    email: string | null;
    phone: string | null;
    address: string | null;
    tax_id: string | null;
    status: string;
    payment_terms_days: number;
    credit_limit: string | null;
    default_vat_rate: string;
    default_wht_rate: string;
    bank_details: {
        bank_name: string;
        account_name: string;
        account_number: string;
    } | null;
    bank_details_status: string;
    bank_details_approved_at: string | null;
}

interface Payable {
    id: string;
    document_type: string;
    document_number: string;
    document_date: string;
    due_date: string;
    recognized_amount: string;
    outstanding_amount: string;
    status: string;
}

interface SupplierBalance {
    subledger: string;
    ledger: string;
    difference: string;
    difference_kobo: number;
    balanced: boolean;
}

interface SupplierReconciliation {
    suppliers: SupplierBalance;
    supplier_advances: SupplierBalance;
    supplier_wht: SupplierBalance;
    balanced: boolean;
}

interface Props {
    supplier: Supplier;
    summary: {
        original_kobo: number;
        recognized_kobo: number;
        settled_kobo: number;
        outstanding_kobo: number;
    };
    aging: Record<string, number>;
    reconciliation: {
        register_kobo: number;
        ledger_kobo: number;
        difference_kobo: number;
    };
    supplierReconciliation: SupplierReconciliation | null;
    payables: Payable[];
    activities: {
        id: string;
        action: string;
        occurred_at: string;
        actor_id: string | null;
    }[];
    canViewBanking: boolean;
    canManage: boolean;
    canApproveBanking: boolean;
}

const currency = (kobo: number) =>
    new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: 'NGN',
    }).format(kobo / 100);
const naira = (value: string | null) =>
    value === null ? '—' : currency(Math.round(Number(value) * 100));

export default function SupplierShow({
    supplier,
    summary,
    aging,
    reconciliation,
    supplierReconciliation,
    payables,
    activities,
    canViewBanking,
    canManage,
    canApproveBanking,
}: Props) {
    const pendingBanking = supplier.bank_details_status === 'pending';

    return (
        <>
            <Head title={`${supplier.name} — Supplier`} />
            <div className="dashboard-body space-y-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <Link
                            href={index.url()}
                            className="mb-3 inline-flex items-center gap-1 text-sm font-semibold text-indigo-700 hover:underline dark:text-indigo-400"
                        >
                            <ArrowLeft className="h-4 w-4" /> Suppliers
                        </Link>
                        <div className="flex flex-wrap items-center gap-3">
                            <h1 className="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl dark:text-slate-100">
                                {supplier.name}
                            </h1>
                            <span
                                className={`rounded-full border px-3 py-1 text-xs font-bold tracking-wide uppercase ${supplier.status === 'active' ? 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-400' : supplier.status === 'blocked' ? 'border-red-200 bg-red-50 text-red-700 dark:border-red-800 dark:bg-red-950/60 dark:text-red-400' : 'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-800 dark:bg-amber-950/60 dark:text-amber-400'}`}
                            >
                                {supplier.status}
                            </span>
                        </div>
                        <p className="mt-2 font-mono text-sm font-semibold text-slate-600 dark:text-slate-300">
                            {supplier.code} ·{' '}
                            {supplier.legal_name || 'Legal name not set'}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Link href={statement.url(supplier.id)}>
                            <Button variant="outline">
                                <Printer className="mr-2 h-4 w-4" /> Statement
                            </Button>
                        </Link>
                        {canManage && (
                            <Link href={edit.url(supplier.id)}>
                                <Button variant="outline">
                                    <Pencil className="mr-2 h-4 w-4" /> Edit
                                </Button>
                            </Link>
                        )}
                    </div>
                </div>

                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-sm font-semibold">
                                Outstanding AP
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-3xl font-bold text-indigo-700 tabular-nums dark:text-indigo-400">
                                {currency(summary.outstanding_kobo)}
                            </div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-sm font-semibold">
                                Recognized
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold tabular-nums">
                                {currency(summary.recognized_kobo)}
                            </div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-sm font-semibold">
                                Settled
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold text-emerald-700 tabular-nums dark:text-emerald-400">
                                {currency(summary.settled_kobo)}
                            </div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-sm font-semibold">
                                Over 90 days
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold text-red-700 tabular-nums dark:text-red-400">
                                {currency(aging.over_90 ?? 0)}
                            </div>
                        </CardContent>
                    </Card>
                </div>

                {supplierReconciliation && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-lg">
                                <ShieldCheck className="h-5 w-5 text-indigo-600" />{' '}
                                Supplier account reconciliation
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="grid gap-4 md:grid-cols-3">
                                {[
                                    [
                                        'Accounts payable',
                                        supplierReconciliation.suppliers,
                                    ],
                                    [
                                        'Advances & credits',
                                        supplierReconciliation.supplier_advances,
                                    ],
                                    [
                                        'Withholding tax',
                                        supplierReconciliation.supplier_wht,
                                    ],
                                ].map(([label, balance]) => {
                                    const item = balance as SupplierBalance;

                                    return (
                                        <div
                                            key={label as string}
                                            className="rounded-lg border border-slate-200 p-4 dark:border-slate-700"
                                        >
                                            <p className="text-xs font-semibold tracking-wide text-slate-500 uppercase dark:text-slate-400">
                                                {label as string}
                                            </p>
                                            <p className="mt-2 text-2xl font-bold tabular-nums">
                                                {naira(item.subledger)}
                                            </p>
                                            <p
                                                className={`mt-2 text-sm font-semibold ${item.balanced ? 'text-emerald-700 dark:text-emerald-400' : 'text-red-700 dark:text-red-400'}`}
                                            >
                                                {item.balanced
                                                    ? 'Reconciled'
                                                    : `Difference ${naira(item.difference)}`}
                                            </p>
                                            <p className="mt-1 text-xs text-slate-500 dark:text-slate-400">
                                                Ledger {naira(item.ledger)}
                                            </p>
                                        </div>
                                    );
                                })}
                            </div>
                        </CardContent>
                    </Card>
                )}

                <div className="grid gap-6 lg:grid-cols-3">
                    <Card className="lg:col-span-2">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-lg">
                                <Building2 className="h-5 w-5 text-indigo-600" />{' '}
                                Supplier profile
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <dl className="grid gap-x-8 gap-y-5 sm:grid-cols-2">
                                {[
                                    ['Contact', supplier.contact_person || '—'],
                                    ['Email', supplier.email || '—'],
                                    ['Phone', supplier.phone || '—'],
                                    ['Tax ID', supplier.tax_id || '—'],
                                    [
                                        'Payment terms',
                                        `${supplier.payment_terms_days} days`,
                                    ],
                                    [
                                        'Credit limit',
                                        naira(supplier.credit_limit),
                                    ],
                                    [
                                        'Default VAT',
                                        `${(Number(supplier.default_vat_rate) * 100).toFixed(2)}%`,
                                    ],
                                    [
                                        'Default WHT',
                                        `${(Number(supplier.default_wht_rate) * 100).toFixed(2)}%`,
                                    ],
                                ].map(([label, value]) => (
                                    <div key={label}>
                                        <dt className="text-xs font-semibold tracking-wide text-slate-500 uppercase dark:text-slate-400">
                                            {label}
                                        </dt>
                                        <dd className="mt-1 text-sm font-medium text-slate-900 dark:text-slate-100">
                                            {value}
                                        </dd>
                                    </div>
                                ))}
                                <div className="sm:col-span-2">
                                    <dt className="text-xs font-semibold tracking-wide text-slate-500 uppercase dark:text-slate-400">
                                        Address
                                    </dt>
                                    <dd className="mt-1 text-sm leading-relaxed text-slate-700 dark:text-slate-200">
                                        {supplier.address || '—'}
                                    </dd>
                                </div>
                            </dl>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-lg">
                                <Landmark className="h-5 w-5 text-indigo-600" />{' '}
                                Bank details
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {canViewBanking && supplier.bank_details ? (
                                <>
                                    <div>
                                        <p className="text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                            Bank
                                        </p>
                                        <p className="mt-1 font-semibold">
                                            {supplier.bank_details.bank_name}
                                        </p>
                                    </div>
                                    <div>
                                        <p className="text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                            Account name
                                        </p>
                                        <p className="font-sm mt-1">
                                            {supplier.bank_details.account_name}
                                        </p>
                                    </div>
                                    <div>
                                        <p className="text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                            Account number
                                        </p>
                                        <p className="mt-1 font-mono font-bold">
                                            {
                                                supplier.bank_details
                                                    .account_number
                                            }
                                        </p>
                                    </div>
                                    <span
                                        className={`inline-flex rounded-full px-3 py-1 text-xs font-bold uppercase ${supplier.bank_details_status === 'approved' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'}`}
                                    >
                                        {supplier.bank_details_status}
                                    </span>
                                    {canManage && (
                                        <Link
                                            href={banking.url(supplier.id)}
                                            className="block pt-2 text-sm font-semibold text-indigo-700 hover:underline dark:text-indigo-400"
                                        >
                                            Update bank details
                                        </Link>
                                    )}
                                    {pendingBanking && canApproveBanking && (
                                        <Button
                                            className="w-full"
                                            onClick={() =>
                                                router.post(
                                                    approveBanking.url(
                                                        supplier.id,
                                                    ),
                                                )
                                            }
                                        >
                                            <ShieldCheck className="mr-2 h-4 w-4" />{' '}
                                            Approve bank details
                                        </Button>
                                    )}
                                </>
                            ) : (
                                <p className="text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                                    {canViewBanking
                                        ? 'No bank details have been supplied.'
                                        : 'Bank details are restricted to finance roles.'}
                                </p>
                            )}
                        </CardContent>
                    </Card>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2 text-lg">
                            <FileText className="h-5 w-5 text-indigo-600" />{' '}
                            Payable register
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        {payables.length === 0 ? (
                            <p className="py-6 text-center text-sm text-slate-600 dark:text-slate-300">
                                No supplier payables have been recognized yet.
                            </p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-left text-sm">
                                    <thead className="border-b-2 border-slate-200 text-xs font-semibold tracking-wide text-slate-500 uppercase dark:border-slate-700 dark:text-slate-400">
                                        <tr>
                                            <th className="py-3">Document</th>
                                            <th className="py-3">Date</th>
                                            <th className="py-3">Due</th>
                                            <th className="py-3 text-right">
                                                Recognized
                                            </th>
                                            <th className="py-3 text-right">
                                                Outstanding
                                            </th>
                                            <th className="py-3">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {payables.map((payable) => (
                                            <tr
                                                key={payable.id}
                                                className="border-b border-slate-100 last:border-0 dark:border-slate-800"
                                            >
                                                <td className="py-3 font-semibold">
                                                    {payable.document_number}
                                                    <span className="ml-2 text-xs text-slate-500 uppercase">
                                                        {payable.document_type}
                                                    </span>
                                                </td>
                                                <td className="py-3">
                                                    {payable.document_date}
                                                </td>
                                                <td className="py-3">
                                                    {payable.due_date}
                                                </td>
                                                <td className="py-3 text-right font-mono">
                                                    {naira(
                                                        payable.recognized_amount,
                                                    )}
                                                </td>
                                                <td className="py-3 text-right font-mono font-bold">
                                                    {naira(
                                                        payable.outstanding_amount,
                                                    )}
                                                </td>
                                                <td className="py-3">
                                                    <span className="rounded-full bg-slate-100 px-2 py-1 text-xs font-semibold dark:bg-slate-800">
                                                        {payable.status}
                                                    </span>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                        <div
                            className={`mt-5 rounded-lg border p-4 text-sm ${reconciliation.difference_kobo === 0 ? 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300' : 'border-red-200 bg-red-50 text-red-800 dark:border-red-800 dark:bg-red-950/50 dark:text-red-300'}`}
                        >
                            <strong>Register vs ledger:</strong>{' '}
                            {currency(reconciliation.register_kobo)} vs{' '}
                            {currency(reconciliation.ledger_kobo)} · Difference{' '}
                            {currency(reconciliation.difference_kobo)}
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-lg">
                            Recent audit activity
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        {activities.length === 0 ? (
                            <p className="text-sm text-slate-600 dark:text-slate-300">
                                No activity recorded.
                            </p>
                        ) : (
                            <ul className="space-y-3">
                                {activities.map((activity) => (
                                    <li
                                        key={activity.id}
                                        className="flex flex-wrap justify-between gap-2 border-b border-slate-100 pb-3 text-sm last:border-0 dark:border-slate-800"
                                    >
                                        <span className="font-semibold">
                                            {activity.action}
                                        </span>
                                        <span className="text-slate-500 dark:text-slate-400">
                                            {activity.occurred_at}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

SupplierShow.layout = (page: React.ReactNode) => (
    <AdminLayout title="Supplier Details">{page}</AdminLayout>
);
