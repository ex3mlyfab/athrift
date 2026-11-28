import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import React from 'react';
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
        name: '',
        contact_person: '',
        email: '',
        phone: '',
        address: '',
        tax_id: '',
        status: 'active',
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post('/admin/accounting/suppliers');
    };

    return (
        <>
            <Head title="Create Supplier — Accounting" />

            <div className="mb-6">
                <Link
                    href="/admin/accounting/suppliers"
                    className="flex items-center text-sm text-muted-foreground hover:text-primary"
                >
                    <ArrowLeft className="mr-1 h-4 w-4" /> Back to Suppliers
                </Link>
            </div>

            <div className="mx-auto max-w-3xl rounded-xl border border-gray-100 bg-white p-6 shadow-sm">
                <div className="mb-6 border-b pb-4">
                    <h3 className="m-0 text-lg font-semibold">
                        Create Supplier
                    </h3>
                    <p className="text-sm text-secondary">
                        Add a new supplier to the system.
                    </p>
                </div>

                <form onSubmit={submit} className="space-y-6">
                    <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
                        <div className="space-y-2">
                            <Label htmlFor="name">Supplier Name *</Label>
                            <Input
                                id="name"
                                value={data.name}
                                onChange={(e) =>
                                    setData('name', e.target.value)
                                }
                                placeholder="e.g. Acme Corp"
                                required
                            />
                            <InputError message={errors.name} />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="contact_person">
                                Contact Person
                            </Label>
                            <Input
                                id="contact_person"
                                value={data.contact_person}
                                onChange={(e) =>
                                    setData('contact_person', e.target.value)
                                }
                                placeholder="e.g. John Doe"
                            />
                            <InputError message={errors.contact_person} />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="email">Email Address</Label>
                            <Input
                                id="email"
                                type="email"
                                value={data.email}
                                onChange={(e) =>
                                    setData('email', e.target.value)
                                }
                                placeholder="e.g. contact@acme.com"
                            />
                            <InputError message={errors.email} />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="phone">Phone Number</Label>
                            <Input
                                id="phone"
                                value={data.phone}
                                onChange={(e) =>
                                    setData('phone', e.target.value)
                                }
                                placeholder="e.g. +234 800 000 0000"
                            />
                            <InputError message={errors.phone} />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="tax_id">Tax ID / TIN</Label>
                            <Input
                                id="tax_id"
                                value={data.tax_id}
                                onChange={(e) =>
                                    setData('tax_id', e.target.value)
                                }
                                placeholder="Optional"
                            />
                            <InputError message={errors.tax_id} />
                        </div>

                        <div className="space-y-2">
                            <Label>Status *</Label>
                            <Select
                                value={data.status}
                                onValueChange={(v) => setData('status', v)}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Select Status" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="active">
                                        Active
                                    </SelectItem>
                                    <SelectItem value="inactive">
                                        Inactive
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
                                onChange={(e) =>
                                    setData('address', e.target.value)
                                }
                                rows={3}
                                placeholder="Full physical or mailing address"
                            />
                            <InputError message={errors.address} />
                        </div>
                    </div>

                    <div className="flex justify-end pt-4">
                        <Button type="submit" disabled={processing}>
                            Create Supplier
                        </Button>
                    </div>
                </form>
            </div>
        </>
    );
}

SupplierCreate.layout = (page: any) => (
    <AdminLayout title="Create Supplier">{page}</AdminLayout>
);
