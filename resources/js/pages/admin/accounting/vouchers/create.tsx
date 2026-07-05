import React, { useEffect, useMemo } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import AdminLayout from '@/layouts/AdminLayout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { ArrowLeft } from 'lucide-react';
import InputError from '@/components/input-error';

interface Supplier {
    id: string;
    name: string;
}

interface Account {
    id: string;
    name: string;
    code: string;
}

interface OutstandingGrn {
    id: string;
    supplier_id: string;
    grn_number: string;
    total: number;
}

interface Props {
    suppliers: Supplier[];
    accounts: Account[];
    outstandingGrns: OutstandingGrn[];
}

export default function CreateVoucher({ suppliers, accounts, outstandingGrns }: Props) {
    const { data, setData, post, processing, errors } = useForm({
        supplier_id: '',
        account_id: '',
        grn_id: '',
        amount: '',
        description: '',
        paid_at: new Date().toISOString().split('T')[0],
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post('/admin/accounting/vouchers');
    };

    const availableGrns = useMemo(() => {
        if (!data.supplier_id) return [];
        return outstandingGrns.filter(g => g.supplier_id === data.supplier_id);
    }, [data.supplier_id, outstandingGrns]);

    // Handle auto-fill when GRN is selected
    useEffect(() => {
        if (data.grn_id) {
            const grn = availableGrns.find(g => g.id === data.grn_id);
            if (grn) {
                setData(data => ({
                    ...data,
                    amount: grn.total.toString(),
                    description: `Payment for Goods Received Note: ${grn.grn_number}`
                }));
            }
        }
    }, [data.grn_id, availableGrns]);

    return (
        <>
            <Head title="Create Payment Voucher" />

            <div className="mb-6">
                <Link href="/admin/accounting/vouchers" className="text-sm text-muted-foreground flex items-center hover:text-primary">
                    <ArrowLeft className="mr-1 h-4 w-4" /> Back to Vouchers
                </Link>
            </div>

            <div className="bg-white p-6 rounded-xl shadow-sm border border-gray-100 max-w-3xl mx-auto">
                <div className="mb-6 border-b pb-4">
                    <h3 className="text-lg font-semibold m-0">Create Payment Voucher</h3>
                    <p className="text-sm text-secondary">Record a new payment to a supplier.</p>
                </div>

                <form onSubmit={submit} className="space-y-6">
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div className="space-y-2">
                            <Label>Supplier</Label>
                            <Select 
                                value={data.supplier_id} 
                                onValueChange={v => {
                                    setData(data => ({ ...data, supplier_id: v, grn_id: '' }));
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Select Supplier" />
                                </SelectTrigger>
                                <SelectContent>
                                    {suppliers.map(sup => (
                                        <SelectItem key={sup.id} value={sup.id}>{sup.name}</SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={errors.supplier_id} />
                        </div>

                        {data.supplier_id && (
                            <div className="space-y-2">
                                <Label>Linked GRN (Optional)</Label>
                                <Select value={data.grn_id} onValueChange={v => setData('grn_id', v === 'none' ? '' : v)}>
                                    <SelectTrigger>
                                        <SelectValue placeholder="Select a GRN" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="none">No GRN / Independent Payment</SelectItem>
                                        {availableGrns.map(grn => (
                                            <SelectItem key={grn.id} value={grn.id}>
                                                {grn.grn_number} (NGN {grn.total.toLocaleString()})
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.grn_id} />
                            </div>
                        )}

                        <div className="space-y-2">
                            <Label>Payment Account</Label>
                            <Select value={data.account_id} onValueChange={v => setData('account_id', v)}>
                                <SelectTrigger>
                                    <SelectValue placeholder="Select Account (e.g. Bank/Cash)" />
                                </SelectTrigger>
                                <SelectContent>
                                    {accounts.map(acc => (
                                        <SelectItem key={acc.id} value={acc.id}>
                                            {acc.code} - {acc.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={errors.account_id} />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="amount">Amount (NGN)</Label>
                            <Input
                                id="amount"
                                type="number"
                                step="0.01"
                                value={data.amount}
                                onChange={e => setData('amount', e.target.value)}
                                placeholder="0.00"
                            />
                            <InputError message={errors.amount} />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="paid_at">Payment Date</Label>
                            <Input
                                id="paid_at"
                                type="date"
                                value={data.paid_at}
                                onChange={e => setData('paid_at', e.target.value)}
                            />
                            <InputError message={errors.paid_at} />
                        </div>

                        <div className="space-y-2 md:col-span-2">
                            <Label htmlFor="description">Description / Notes</Label>
                            <Textarea
                                id="description"
                                value={data.description}
                                onChange={e => setData('description', e.target.value)}
                                rows={3}
                                placeholder="Payment details..."
                            />
                            <InputError message={errors.description} />
                        </div>
                    </div>

                    <div className="pt-4 flex justify-end">
                        <Button type="submit" disabled={processing}>
                            Save Voucher
                        </Button>
                    </div>
                </form>
            </div>
        </>
    );
}

CreateVoucher.layout = (page: any) => (
    <AdminLayout title="Create Voucher">
        {page}
    </AdminLayout>
);
