import { Head, useForm, Link } from '@inertiajs/react';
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

interface Supplier {
    id: string;
    name: string;
}

interface Props {
    suppliers: Supplier[];
    purposes: Record<string, string>;
}

export default function CreateBill({ suppliers, purposes }: Props) {
    const { data, setData, post, processing, errors } = useForm({
        supplier_id: '',
        reference: '',
        issue_date: new Date().toISOString().split('T')[0],
        due_date: '',
        amount: '',
        purpose: 'expense.admin',
        notes: '',
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post('/admin/accounting/bills');
    };

    return (
        <>
            <Head title="Enter Bill" />

            <div className="mb-6">
                <Link
                    href="/admin/accounting/bills"
                    className="flex items-center text-sm text-muted-foreground hover:text-primary"
                >
                    <ArrowLeft className="mr-1 h-4 w-4" /> Back to Bills
                </Link>
            </div>

            <div className="mx-auto max-w-3xl rounded-xl border border-gray-100 bg-white p-6 shadow-sm">
                <form onSubmit={submit} className="space-y-6">
                    <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
                        <div className="space-y-2">
                            <Label>Supplier</Label>
                            <Select
                                value={data.supplier_id}
                                onValueChange={(v) => setData('supplier_id', v)}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Select Supplier" />
                                </SelectTrigger>
                                <SelectContent>
                                    {suppliers.map((sup) => (
                                        <SelectItem key={sup.id} value={sup.id}>
                                            {sup.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={errors.supplier_id} />
                        </div>

                        <div className="space-y-2">
                            <Label>Post To</Label>
                            <Select
                                value={data.purpose}
                                onValueChange={(v) => setData('purpose', v)}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Select account purpose" />
                                </SelectTrigger>
                                <SelectContent>
                                    {Object.entries(purposes).map(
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
                            <InputError message={errors.purpose} />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="reference">
                                Reference / Invoice No (Optional)
                            </Label>
                            <Input
                                id="reference"
                                value={data.reference}
                                onChange={(e) =>
                                    setData('reference', e.target.value)
                                }
                                placeholder="Auto-generated if left blank"
                            />
                            <InputError message={errors.reference} />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="issue_date">Issue Date</Label>
                            <Input
                                id="issue_date"
                                type="date"
                                value={data.issue_date}
                                onChange={(e) =>
                                    setData('issue_date', e.target.value)
                                }
                            />
                            <InputError message={errors.issue_date} />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="due_date">Due Date</Label>
                            <Input
                                id="due_date"
                                type="date"
                                value={data.due_date}
                                onChange={(e) =>
                                    setData('due_date', e.target.value)
                                }
                            />
                            <InputError message={errors.due_date} />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="amount">Amount (NGN)</Label>
                            <Input
                                id="amount"
                                type="number"
                                step="0.01"
                                value={data.amount}
                                onChange={(e) =>
                                    setData('amount', e.target.value)
                                }
                            />
                            <InputError message={errors.amount} />
                        </div>

                        <div className="space-y-2 md:col-span-2">
                            <Label htmlFor="notes">Notes / Description</Label>
                            <Textarea
                                id="notes"
                                value={data.notes}
                                onChange={(e) =>
                                    setData('notes', e.target.value)
                                }
                                rows={3}
                            />
                            <InputError message={errors.notes} />
                        </div>
                    </div>

                    <div className="flex justify-end pt-4">
                        <Button type="submit" disabled={processing}>
                            Save Bill
                        </Button>
                    </div>
                </form>
            </div>
        </>
    );
}

CreateBill.layout = (page: any) => (
    <AdminLayout title="Enter New Bill">{page}</AdminLayout>
);
