import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import React from 'react';
import {
    show,
    update,
} from '@/actions/App/Http/Controllers/Admin/Accounting/SupplierController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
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
}

export default function SupplierEdit({ supplier }: { supplier: Supplier }) {
    const { data, setData, put, processing, errors } = useForm({
        name: supplier.name,
        legal_name: supplier.legal_name || '',
        contact_person: supplier.contact_person || '',
        email: supplier.email || '',
        phone: supplier.phone || '',
        address: supplier.address || '',
        tax_id: supplier.tax_id || '',
        status: supplier.status,
        payment_terms_days: String(supplier.payment_terms_days),
        credit_limit: supplier.credit_limit || '',
        default_vat_rate: supplier.default_vat_rate,
        default_wht_rate: supplier.default_wht_rate,
    });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        put(update.url(supplier.id));
    };

    return (
        <>
            <Head title={`Edit ${supplier.name} — Supplier`} />
            <div className="mx-auto max-w-4xl space-y-6">
                <Link
                    href={show.url(supplier.id)}
                    className="inline-flex items-center gap-1 text-sm font-semibold text-indigo-700 hover:underline dark:text-indigo-400"
                >
                    <ArrowLeft className="h-4 w-4" /> Back to supplier
                </Link>
                <div className="rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-700 dark:bg-slate-900">
                    <div className="mb-6 border-b border-slate-200 pb-5 dark:border-slate-700">
                        <h1 className="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl dark:text-slate-100">
                            Edit supplier
                        </h1>
                        <p className="mt-2 font-mono text-sm text-slate-600 dark:text-slate-300">
                            {supplier.code} · Profile and commercial terms
                        </p>
                    </div>
                    <form onSubmit={submit} className="space-y-6">
                        <div className="grid gap-5 md:grid-cols-2">
                            <div className="space-y-2">
                                <Label htmlFor="name">Trading name *</Label>
                                <Input
                                    id="name"
                                    value={data.name}
                                    onChange={(event) =>
                                        setData('name', event.target.value)
                                    }
                                    required
                                />
                                <InputError message={errors.name} />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="legal_name">Legal name</Label>
                                <Input
                                    id="legal_name"
                                    value={data.legal_name}
                                    onChange={(event) =>
                                        setData(
                                            'legal_name',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError message={errors.legal_name} />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="contact_person">
                                    Contact person
                                </Label>
                                <Input
                                    id="contact_person"
                                    value={data.contact_person}
                                    onChange={(event) =>
                                        setData(
                                            'contact_person',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError message={errors.contact_person} />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="email">Email</Label>
                                <Input
                                    id="email"
                                    type="email"
                                    value={data.email}
                                    onChange={(event) =>
                                        setData('email', event.target.value)
                                    }
                                />
                                <InputError message={errors.email} />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="phone">Phone</Label>
                                <Input
                                    id="phone"
                                    value={data.phone}
                                    onChange={(event) =>
                                        setData('phone', event.target.value)
                                    }
                                />
                                <InputError message={errors.phone} />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="tax_id">Tax ID / TIN</Label>
                                <Input
                                    id="tax_id"
                                    value={data.tax_id}
                                    onChange={(event) =>
                                        setData('tax_id', event.target.value)
                                    }
                                />
                                <InputError message={errors.tax_id} />
                            </div>
                            <div className="space-y-2">
                                <Label>Status *</Label>
                                <Select
                                    value={data.status}
                                    onValueChange={(value) =>
                                        setData('status', value)
                                    }
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="active">
                                            Active
                                        </SelectItem>
                                        <SelectItem value="inactive">
                                            Inactive
                                        </SelectItem>
                                        <SelectItem value="blocked">
                                            Blocked
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.status} />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="payment_terms_days">
                                    Payment terms (days)
                                </Label>
                                <Input
                                    id="payment_terms_days"
                                    type="number"
                                    min="0"
                                    max="365"
                                    value={data.payment_terms_days}
                                    onChange={(event) =>
                                        setData(
                                            'payment_terms_days',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={errors.payment_terms_days}
                                />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="credit_limit">
                                    Credit limit (NGN)
                                </Label>
                                <Input
                                    id="credit_limit"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    value={data.credit_limit}
                                    onChange={(event) =>
                                        setData(
                                            'credit_limit',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError message={errors.credit_limit} />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="default_vat_rate">
                                    Default VAT rate
                                </Label>
                                <Input
                                    id="default_vat_rate"
                                    type="number"
                                    min="0"
                                    max="1"
                                    step="0.0001"
                                    value={data.default_vat_rate}
                                    onChange={(event) =>
                                        setData(
                                            'default_vat_rate',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError message={errors.default_vat_rate} />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="default_wht_rate">
                                    Default WHT rate
                                </Label>
                                <Input
                                    id="default_wht_rate"
                                    type="number"
                                    min="0"
                                    max="1"
                                    step="0.0001"
                                    value={data.default_wht_rate}
                                    onChange={(event) =>
                                        setData(
                                            'default_wht_rate',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError message={errors.default_wht_rate} />
                            </div>
                            <div className="space-y-2 md:col-span-2">
                                <Label htmlFor="address">Address</Label>
                                <Textarea
                                    id="address"
                                    value={data.address}
                                    onChange={(event) =>
                                        setData('address', event.target.value)
                                    }
                                    rows={3}
                                />
                                <InputError message={errors.address} />
                            </div>
                        </div>
                        <div className="flex justify-end border-t border-slate-200 pt-6 dark:border-slate-700">
                            <Button
                                type="submit"
                                disabled={processing}
                                className="h-11 px-6 font-semibold"
                            >
                                Save Supplier
                            </Button>
                        </div>
                    </form>
                </div>
            </div>
        </>
    );
}

SupplierEdit.layout = (page: React.ReactNode) => (
    <AdminLayout title="Edit Supplier">{page}</AdminLayout>
);
