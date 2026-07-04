import React, { useState } from 'react';
import { Head, useForm } from '@inertiajs/react';
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Briefcase, AlertCircle, CheckCircle, ArrowRight } from 'lucide-react';
import InputError from '@/components/input-error';

interface LoanProduct {
    id: string;
    name: string;
    interest_rate: string;
    max_tenure_months: number;
    max_amount: string | null;
}

interface CatalogProduct {
    id: string;
    name: string;
    description: string;
    type: string;
    price: string;
}

interface Loan {
    id: string;
    product: { name: string };
    principal_amount: string;
    total_payable: string;
    balance: string;
    status: string;
}

interface Props {
    products: LoanProduct[];
    loans: Loan[];
    catalogProducts: CatalogProduct[];
    eligibility: {
        is_eligible: boolean;
        message: string;
        max_amount: number;
    };
}

export default function PortalLoansIndex({ products, catalogProducts, loans, eligibility }: Props) {
    const { data, setData, post, processing, errors, reset } = useForm({
        loan_product_id: '',
        loan_type: 'cash',
        principal_amount: '',
        tenure_months: '1',
        items: [] as { product_id: string; quantity: number }[],
    });

    const formatCurrency = (amount: number | string) => {
        return new Intl.NumberFormat('en-NG', { style: 'currency', currency: 'NGN' }).format(Number(amount));
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post('/portal/loans', {
            onSuccess: () => reset()
        });
    };

    const addItem = () => {
        setData('items', [...data.items, { product_id: '', quantity: 1 }]);
    };

    const updateItem = (index: number, field: string, value: any) => {
        const newItems = [...data.items];
        newItems[index] = { ...newItems[index], [field]: value };
        setData('items', newItems);
    };

    const removeItem = (index: number) => {
        setData('items', data.items.filter((_, i) => i !== index));
    };

    const calculateTotalItemsPrice = () => {
        return data.items.reduce((total, item) => {
            const prod = catalogProducts.find(p => p.id === item.product_id);
            if (prod) {
                return total + (Number(prod.price) * item.quantity);
            }
            return total;
        }, 0);
    };

    return (
        <>
            <Head title="My Loans" />

            <div className="max-w-7xl mx-auto space-y-8">
                {/* Eligibility Banner */}
                <div className={`p-4 rounded-xl border flex items-start gap-3 ${eligibility.is_eligible ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-red-50 border-red-200 text-red-800'}`}>
                    {eligibility.is_eligible ? <CheckCircle className="h-5 w-5 mt-0.5" /> : <AlertCircle className="h-5 w-5 mt-0.5" />}
                    <div>
                        <h3 className="font-semibold">{eligibility.is_eligible ? 'You are eligible for a loan' : 'Loan Application Unavailable'}</h3>
                        <p className="text-sm mt-1">{eligibility.message}</p>
                        {eligibility.is_eligible && (
                            <p className="text-sm font-medium mt-2">Maximum Borrowing Limit: {formatCurrency(eligibility.max_amount)}</p>
                        )}
                    </div>
                </div>

                <div className="grid grid-cols-1 md:grid-cols-3 gap-6">
                    {/* Apply for Loan Form */}
                    <div className="md:col-span-1">
                        <Card>
                            <CardHeader>
                                <CardTitle>Apply for a Loan</CardTitle>
                                <CardDescription>Select a product and enter the amount you wish to borrow.</CardDescription>
                            </CardHeader>
                            <CardContent>
                                <form onSubmit={submit} className="space-y-4">
                                    <div className="space-y-2">
                                        <Label htmlFor="loan_product_id">Loan Product</Label>
                                        <Select value={data.loan_product_id} onValueChange={v => setData('loan_product_id', v)} disabled={!eligibility.is_eligible}>
                                            <SelectTrigger>
                                                <SelectValue placeholder="Select a product" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {products.map(product => (
                                                    <SelectItem key={product.id} value={product.id}>
                                                        {product.name} ({product.interest_rate}%)
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        <InputError message={errors.loan_product_id} />
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="loan_type">Loan Type</Label>
                                        <Select value={data.loan_type} onValueChange={v => {
                                            setData(data => ({
                                                ...data,
                                                loan_type: v,
                                                principal_amount: '',
                                                items: v === 'itemized' ? [{ product_id: '', quantity: 1 }] : []
                                            }));
                                        }} disabled={!eligibility.is_eligible}>
                                            <SelectTrigger>
                                                <SelectValue placeholder="Select type" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="cash">Cash Loan</SelectItem>
                                                <SelectItem value="itemized">Goods / Services Loan</SelectItem>
                                            </SelectContent>
                                        </Select>
                                        <InputError message={errors.loan_type} />
                                    </div>

                                    {data.loan_type === 'cash' && (
                                        <div className="space-y-2">
                                            <Label htmlFor="principal_amount">Amount (NGN)</Label>
                                            <Input
                                                id="principal_amount"
                                                type="number"
                                                value={data.principal_amount}
                                                onChange={e => setData('principal_amount', e.target.value)}
                                                disabled={!eligibility.is_eligible}
                                                placeholder={`Max: ${formatCurrency(eligibility.max_amount)}`}
                                            />
                                            <InputError message={errors.principal_amount} />
                                        </div>
                                    )}

                                    {data.loan_type === 'itemized' && (
                                        <div className="space-y-4 border p-4 rounded-lg bg-gray-50">
                                            <Label>Select Goods / Services</Label>
                                            {data.items.map((item, index) => (
                                                <div key={index} className="flex gap-2 items-start">
                                                    <div className="flex-1 space-y-2">
                                                        <Select value={item.product_id} onValueChange={v => updateItem(index, 'product_id', v)}>
                                                            <SelectTrigger>
                                                                <SelectValue placeholder="Select product" />
                                                            </SelectTrigger>
                                                            <SelectContent>
                                                                {catalogProducts.map(p => (
                                                                    <SelectItem key={p.id} value={p.id}>
                                                                        {p.name} - {formatCurrency(p.price)}
                                                                    </SelectItem>
                                                                ))}
                                                            </SelectContent>
                                                        </Select>
                                                        <InputError message={(errors as any)[`items.${index}.product_id`]} />
                                                    </div>
                                                    <div className="w-24 space-y-2">
                                                        <Input
                                                            type="number"
                                                            min="1"
                                                            value={item.quantity}
                                                            onChange={e => updateItem(index, 'quantity', parseInt(e.target.value) || 1)}
                                                        />
                                                        <InputError message={(errors as any)[`items.${index}.quantity`]} />
                                                    </div>
                                                    <Button type="button" variant="destructive" size="icon" onClick={() => removeItem(index)}>
                                                        X
                                                    </Button>
                                                </div>
                                            ))}
                                            
                                            <Button type="button" variant="outline" size="sm" onClick={addItem}>
                                                + Add Another Item
                                            </Button>

                                            <div className="pt-2 border-t flex justify-between font-semibold">
                                                <span>Total Amount:</span>
                                                <span>{formatCurrency(calculateTotalItemsPrice())}</span>
                                            </div>
                                            {calculateTotalItemsPrice() > eligibility.max_amount && (
                                                <p className="text-red-600 text-sm">Total exceeds eligible limit of {formatCurrency(eligibility.max_amount)}</p>
                                            )}
                                        </div>
                                    )}

                                    <div className="space-y-2">
                                        <Label htmlFor="tenure_months">Tenure (Months)</Label>
                                        <Input
                                            id="tenure_months"
                                            type="number"
                                            min="1"
                                            value={data.tenure_months}
                                            onChange={e => setData('tenure_months', e.target.value)}
                                            disabled={!eligibility.is_eligible}
                                        />
                                        <InputError message={errors.tenure_months} />
                                    </div>

                                    <Button type="submit" className="w-full" disabled={!eligibility.is_eligible || processing}>
                                        Submit Application
                                    </Button>
                                </form>
                            </CardContent>
                        </Card>
                    </div>

                    {/* Active & Past Loans */}
                    <div className="md:col-span-2 space-y-4">
                        <h3 className="text-lg font-semibold">My Loans</h3>
                        {loans.length === 0 ? (
                            <div className="bg-white rounded-xl border border-gray-200 p-8 text-center text-gray-500">
                                <Briefcase className="h-12 w-12 mx-auto text-gray-300 mb-4" />
                                <p>You have not applied for any loans yet.</p>
                            </div>
                        ) : (
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                {loans.map(loan => (
                                    <Card key={loan.id} className="hover:shadow-md transition-shadow">
                                        <CardHeader className="pb-2">
                                            <div className="flex justify-between items-start">
                                                <CardTitle className="text-base">{loan.product.name}</CardTitle>
                                                <span className={`px-2 py-0.5 rounded text-xs font-medium uppercase ${
                                                    loan.status === 'pending' ? 'bg-yellow-100 text-yellow-800' :
                                                    loan.status === 'approved' ? 'bg-blue-100 text-blue-800' :
                                                    loan.status === 'active' ? 'bg-emerald-100 text-emerald-800' :
                                                    'bg-gray-100 text-gray-800'
                                                }`}>
                                                    {loan.status}
                                                </span>
                                            </div>
                                            <CardDescription>Principal: {formatCurrency(loan.principal_amount)}</CardDescription>
                                        </CardHeader>
                                        <CardContent className="pb-4">
                                            <div className="flex justify-between text-sm mb-1">
                                                <span className="text-gray-500">Balance:</span>
                                                <span className="font-semibold">{formatCurrency(loan.balance)}</span>
                                            </div>
                                            <div className="flex justify-between text-sm">
                                                <span className="text-gray-500">Total Payable:</span>
                                                <span>{formatCurrency(loan.total_payable)}</span>
                                            </div>
                                        </CardContent>
                                        <CardFooter className="pt-0 border-t mt-4 flex justify-end">
                                            <Link href={`/portal/loans/${loan.id}`} className="text-sm font-medium text-emerald-600 hover:text-emerald-700 flex items-center pt-3">
                                                View Details <ArrowRight className="h-4 w-4 ml-1" />
                                            </Link>
                                        </CardFooter>
                                    </Card>
                                ))}
                            </div>
                        )}
                    </div>
                </div>
            </div>
        </>
    );
}

PortalLoansIndex.layout = {
    breadcrumbs: [
        {
            title: 'My Loans',
            href: '/portal/loans',
        },
    ],
};
