import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import React from 'react';
import {
    index,
    store,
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

export default function SupplierCreate() {
    const { data, setData, post, processing, errors } = useForm({
        code: '',
        name: '',
        legal_name: '',
        contact_person: '',
        email: '',
        phone: '',
        address: '',
        tax_id: '',
        status: 'active',
        payment_terms_days: '30',
        credit_limit: '',
        default_vat_rate: '0.0000',
        default_wht_rate: '0.0000',
        bank_details: {
            bank_name: '',
            account_name: '',
            account_number: '',
        },
    });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        post(store.url());
    };

    return (
        <>
            <Head title="Create Supplier — Accounting" />

            <div className="mb-6">
                <Link
                    href={index.url()}
                    className="flex items-center gap-1 text-sm font-medium text-indigo-700 hover:underline dark:text-indigo-400"
                >
                    <ArrowLeft className="h-4 w-4" /> Back to Suppliers
                </Link>
            </div>

            <div className="mx-auto max-w-5xl rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-700 dark:bg-slate-900">
                <div className="mb-6 border-b border-slate-200 pb-5 dark:border-slate-700">
                    <h1 className="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl dark:text-slate-100">
                        Create supplier
                    </h1>
                    <p className="mt-2 text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                        Set commercial terms and protected bank details. Bank
                        changes always require a second administrator’s
                        approval.
                    </p>
                </div>

                <form onSubmit={submit} className="space-y-8">
                    <section className="space-y-5">
                        <h2 className="text-lg font-semibold text-slate-900 dark:text-slate-100">
                            Identity and contacts
                        </h2>
                        <div className="grid gap-5 md:grid-cols-2">
                            <div className="space-y-2">
                                <Label htmlFor="code">Supplier code</Label>
                                <Input
                                    id="code"
                                    value={data.code}
                                    onChange={(event) =>
                                        setData('code', event.target.value)
                                    }
                                    placeholder="Auto-generated if blank"
                                />
                                <InputError message={errors.code} />
                            </div>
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
                    </section>

                    <section className="space-y-5 border-t border-slate-200 pt-7 dark:border-slate-700">
                        <h2 className="text-lg font-semibold text-slate-900 dark:text-slate-100">
                            Commercial terms
                        </h2>
                        <div className="grid gap-5 md:grid-cols-2 xl:grid-cols-4">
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
                        </div>
                    </section>

                    <section className="space-y-5 border-t border-slate-200 pt-7 dark:border-slate-700">
                        <div>
                            <h2 className="text-lg font-semibold text-slate-900 dark:text-slate-100">
                                Bank details
                            </h2>
                            <p className="mt-1 text-sm text-slate-600 dark:text-slate-300">
                                Encrypted at rest and masked in audit history.
                                Leave all fields blank to add them later.
                            </p>
                        </div>
                        <div className="grid gap-5 md:grid-cols-3">
                            <div className="space-y-2">
                                <Label htmlFor="bank_name">Bank name</Label>
                                <Input
                                    id="bank_name"
                                    value={data.bank_details.bank_name}
                                    onChange={(event) =>
                                        setData(
                                            'bank_details.bank_name',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={errors['bank_details.bank_name']}
                                />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="account_name">
                                    Account name
                                </Label>
                                <Input
                                    id="account_name"
                                    value={data.bank_details.account_name}
                                    onChange={(event) =>
                                        setData(
                                            'bank_details.account_name',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={
                                        errors['bank_details.account_name']
                                    }
                                />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="account_number">
                                    Account number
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
                                />
                                <InputError
                                    message={
                                        errors['bank_details.account_number']
                                    }
                                />
                            </div>
                        </div>
                    </section>

                    <div className="flex justify-end border-t border-slate-200 pt-6 dark:border-slate-700">
                        <Button
                            type="submit"
                            disabled={processing}
                            className="h-11 px-6 font-semibold"
                        >
                            Create Supplier
                        </Button>
                    </div>
                </form>
            </div>
        </>
    );
}

SupplierCreate.layout = (page: React.ReactNode) => (
    <AdminLayout title="Create Supplier">{page}</AdminLayout>
);
