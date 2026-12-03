import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, LockKeyhole } from 'lucide-react';
import React from 'react';
import {
    show,
    updateBanking,
} from '@/actions/App/Http/Controllers/Admin/Accounting/SupplierController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AdminLayout from '@/layouts/AdminLayout';

interface Supplier {
    id: string;
    name: string;
    code: string;
    bank_details: {
        bank_name: string;
        account_name: string;
        account_number: string;
    } | null;
    bank_details_status: string;
}

export default function SupplierBanking({ supplier }: { supplier: Supplier }) {
    const { data, setData, put, processing, errors } = useForm({
        bank_details: { bank_name: '', account_name: '', account_number: '' },
    });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        put(updateBanking.url(supplier.id));
    };

    return (
        <>
            <Head title={`Bank details — ${supplier.name}`} />
            <div className="mx-auto max-w-3xl space-y-6">
                <Link
                    href={show.url(supplier.id)}
                    className="inline-flex items-center gap-1 text-sm font-semibold text-indigo-700 hover:underline dark:text-indigo-400"
                >
                    <ArrowLeft className="h-4 w-4" /> Back to supplier
                </Link>
                <div className="rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-700 dark:bg-slate-900">
                    <div className="mb-6 border-b border-slate-200 pb-5 dark:border-slate-700">
                        <h1 className="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl dark:text-slate-100">
                            Update bank details
                        </h1>
                        <p className="mt-2 text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                            {supplier.name} · {supplier.code}. Saving changes
                            clears approval and requires a different
                            administrator to approve.
                        </p>
                    </div>
                    {supplier.bank_details && (
                        <div className="mb-6 rounded-lg border border-slate-200 bg-slate-50 p-4 text-sm dark:border-slate-700 dark:bg-slate-800">
                            <p className="font-semibold">
                                Current approved view
                            </p>
                            <p className="mt-1 text-slate-600 dark:text-slate-300">
                                {supplier.bank_details.bank_name} ·{' '}
                                {supplier.bank_details.account_name} ·{' '}
                                <span className="font-mono font-bold">
                                    {supplier.bank_details.account_number}
                                </span>
                            </p>
                            <p className="mt-1 text-xs font-semibold text-amber-700 uppercase dark:text-amber-400">
                                Status: {supplier.bank_details_status}
                            </p>
                        </div>
                    )}
                    <form onSubmit={submit} className="space-y-5">
                        <div className="space-y-2">
                            <Label htmlFor="bank_name">Bank name *</Label>
                            <Input
                                id="bank_name"
                                value={data.bank_details.bank_name}
                                onChange={(event) =>
                                    setData(
                                        'bank_details.bank_name',
                                        event.target.value,
                                    )
                                }
                                required
                            />
                            <InputError
                                message={errors['bank_details.bank_name']}
                            />
                        </div>
                        <div className="space-y-2">
                            <Label htmlFor="account_name">Account name *</Label>
                            <Input
                                id="account_name"
                                value={data.bank_details.account_name}
                                onChange={(event) =>
                                    setData(
                                        'bank_details.account_name',
                                        event.target.value,
                                    )
                                }
                                required
                            />
                            <InputError
                                message={errors['bank_details.account_name']}
                            />
                        </div>
                        <div className="space-y-2">
                            <Label htmlFor="account_number">
                                Account number *
                            </Label>
                            <Input
                                id="account_number"
                                value={data.bank_details.account_number}
                                onChange={(event) =>
                                    setData(
                                        'bank_details.account_number',
                                        event.target.value,
                                    )
                                }
                                required
                            />
                            <InputError
                                message={errors['bank_details.account_number']}
                            />
                        </div>
                        <div className="flex items-start gap-2 rounded-lg bg-indigo-50 p-3 text-sm text-indigo-900 dark:bg-indigo-950/50 dark:text-indigo-200">
                            <LockKeyhole className="mt-0.5 h-4 w-4 shrink-0" />
                            <span>
                                Full account numbers are encrypted at rest,
                                hidden from serialized models, and never copied
                                into audit logs.
                            </span>
                        </div>
                        <div className="flex justify-end border-t border-slate-200 pt-6 dark:border-slate-700">
                            <Button
                                type="submit"
                                disabled={processing}
                                className="h-11 px-6 font-semibold"
                            >
                                Save and request approval
                            </Button>
                        </div>
                    </form>
                </div>
            </div>
        </>
    );
}

SupplierBanking.layout = (page: React.ReactNode) => (
    <AdminLayout title="Supplier Bank Details">{page}</AdminLayout>
);
