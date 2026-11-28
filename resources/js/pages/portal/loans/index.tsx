import { Head, Link, useForm } from '@inertiajs/react';
import { Briefcase, AlertCircle, CheckCircle, ArrowRight } from 'lucide-react';
import React from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardFooter,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

interface LoanProduct {
    id: string;
    name: string;
    interest_rate: string;
    effective_interest_rate: string;
    interest_rate_category: string;
    processing_fee: string;
    type: string;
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

export default function PortalLoansIndex({
    products,
    catalogProducts,
    loans,
    eligibility,
}: Props) {
    const { data, setData, post, processing, errors, reset } = useForm({
        loan_product_id: '',
        principal_amount: '',
        tenure_months: '1',
        items: [] as { product_id: string; quantity: number }[],
        payout_bank_name: '',
        payout_account_name: '',
        payout_account_number: '',
    });

    const selectedProduct = products.find((p) => p.id === data.loan_product_id);
    const loanType = selectedProduct ? selectedProduct.type : 'cash';

    const rateCategoryLabel: Record<string, string> = {
        executive: 'Executive rate',
        member: 'Member rate',
        product: 'Product rate',
    };

    const principalValue = Number(data.principal_amount || 0);
    const tenureValue = Number(data.tenure_months || 0);
    const rateValue = selectedProduct
        ? Number(selectedProduct.effective_interest_rate)
        : 0;
    const processingFee = selectedProduct
        ? Number(selectedProduct.processing_fee || 0)
        : 0;
    const flatInterest = principalValue * (rateValue / 100) * tenureValue;
    const netPayout = principalValue - flatInterest - processingFee;

    const formatCurrency = (amount: number | string) => {
        return new Intl.NumberFormat('en-NG', {
            style: 'currency',
            currency: 'NGN',
        }).format(Number(amount));
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post('/portal/loans', {
            onSuccess: () => reset(),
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
        setData(
            'items',
            data.items.filter((_, i) => i !== index),
        );
    };

    const calculateTotalItemsPrice = () => {
        return data.items.reduce((total, item) => {
            const prod = catalogProducts.find((p) => p.id === item.product_id);

            if (prod) {
                return total + Number(prod.price) * item.quantity;
            }

            return total;
        }, 0);
    };

    return (
        <>
            <Head title="My Loans" />

            <div className="mx-auto max-w-7xl space-y-8">
                {/* Eligibility Banner */}
                <div
                    className={`flex items-start gap-3 rounded-xl border p-4 ${eligibility.is_eligible ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-red-200 bg-red-50 text-red-800'}`}
                >
                    {eligibility.is_eligible ? (
                        <CheckCircle className="mt-0.5 h-5 w-5" />
                    ) : (
                        <AlertCircle className="mt-0.5 h-5 w-5" />
                    )}
                    <div>
                        <h3 className="font-semibold">
                            {eligibility.is_eligible
                                ? 'You are eligible for a loan'
                                : 'Loan Application Unavailable'}
                        </h3>
                        <p className="mt-1 text-sm">{eligibility.message}</p>
                        {eligibility.is_eligible && (
                            <p className="mt-2 text-sm font-medium">
                                Maximum Borrowing Limit:{' '}
                                {formatCurrency(eligibility.max_amount)}
                            </p>
                        )}
                    </div>
                </div>

                <div className="grid grid-cols-1 gap-6 md:grid-cols-3">
                    {/* Apply for Loan Form */}
                    <div className="md:col-span-1">
                        <Card>
                            <CardHeader>
                                <CardTitle>Apply for a Loan</CardTitle>
                                <CardDescription>
                                    Select a product and enter the amount you
                                    wish to borrow.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <form onSubmit={submit} className="space-y-4">
                                    <div className="space-y-2">
                                        <Label htmlFor="loan_product_id">
                                            Loan Product
                                        </Label>
                                        <Select
                                            value={data.loan_product_id}
                                            onValueChange={(v) => {
                                                const p = products.find(
                                                    (prod) => prod.id === v,
                                                );
                                                setData((data) => ({
                                                    ...data,
                                                    loan_product_id: v,
                                                    principal_amount: '',
                                                    items:
                                                        p &&
                                                        p.type === 'itemized'
                                                            ? [
                                                                  {
                                                                      product_id:
                                                                          '',
                                                                      quantity: 1,
                                                                  },
                                                              ]
                                                            : [],
                                                }));
                                            }}
                                            disabled={!eligibility.is_eligible}
                                        >
                                            <SelectTrigger>
                                                <SelectValue placeholder="Select a product" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {products.map((product) => (
                                                    <SelectItem
                                                        key={product.id}
                                                        value={product.id}
                                                    >
                                                        {product.name} (
                                                        {
                                                            product.effective_interest_rate
                                                        }
                                                        %)
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        <InputError
                                            message={errors.loan_product_id}
                                        />
                                    </div>

                                    {loanType === 'cash' && (
                                        <>
                                            <div className="space-y-2">
                                                <Label htmlFor="principal_amount">
                                                    Amount (NGN)
                                                </Label>
                                                <Input
                                                    id="principal_amount"
                                                    type="number"
                                                    value={
                                                        data.principal_amount
                                                    }
                                                    onChange={(e) =>
                                                        setData(
                                                            'principal_amount',
                                                            e.target.value,
                                                        )
                                                    }
                                                    disabled={
                                                        !eligibility.is_eligible
                                                    }
                                                    placeholder={`Max: ${formatCurrency(eligibility.max_amount)}`}
                                                />
                                                <InputError
                                                    message={
                                                        errors.principal_amount
                                                    }
                                                />
                                            </div>

                                            <div className="space-y-2">
                                                <Label htmlFor="payout_bank_name">
                                                    Bank Name
                                                </Label>
                                                <Input
                                                    id="payout_bank_name"
                                                    value={
                                                        data.payout_bank_name
                                                    }
                                                    onChange={(e) =>
                                                        setData(
                                                            'payout_bank_name',
                                                            e.target.value,
                                                        )
                                                    }
                                                    disabled={
                                                        !eligibility.is_eligible
                                                    }
                                                    placeholder="e.g. GTBank"
                                                />
                                                <InputError
                                                    message={
                                                        errors.payout_bank_name
                                                    }
                                                />
                                            </div>

                                            <div className="space-y-2">
                                                <Label htmlFor="payout_account_name">
                                                    Account Name
                                                </Label>
                                                <Input
                                                    id="payout_account_name"
                                                    value={
                                                        data.payout_account_name
                                                    }
                                                    onChange={(e) =>
                                                        setData(
                                                            'payout_account_name',
                                                            e.target.value,
                                                        )
                                                    }
                                                    disabled={
                                                        !eligibility.is_eligible
                                                    }
                                                    placeholder="Name on the account"
                                                />
                                                <InputError
                                                    message={
                                                        errors.payout_account_name
                                                    }
                                                />
                                            </div>

                                            <div className="space-y-2">
                                                <Label htmlFor="payout_account_number">
                                                    Account Number (NUBAN)
                                                </Label>
                                                <Input
                                                    id="payout_account_number"
                                                    inputMode="numeric"
                                                    maxLength={10}
                                                    value={
                                                        data.payout_account_number
                                                    }
                                                    onChange={(e) =>
                                                        setData(
                                                            'payout_account_number',
                                                            e.target.value.replace(
                                                                /\D/g,
                                                                '',
                                                            ),
                                                        )
                                                    }
                                                    disabled={
                                                        !eligibility.is_eligible
                                                    }
                                                    placeholder="10-digit account number"
                                                />
                                                <InputError
                                                    message={
                                                        errors.payout_account_number
                                                    }
                                                />
                                            </div>
                                        </>
                                    )}

                                    {loanType === 'itemized' && (
                                        <div className="space-y-4 rounded-lg border bg-gray-50 p-4">
                                            <Label>
                                                Select Goods / Services
                                            </Label>
                                            {data.items.map((item, index) => (
                                                <div
                                                    key={index}
                                                    className="flex items-start gap-2"
                                                >
                                                    <div className="flex-1 space-y-2">
                                                        <Select
                                                            value={
                                                                item.product_id
                                                            }
                                                            onValueChange={(
                                                                v,
                                                            ) =>
                                                                updateItem(
                                                                    index,
                                                                    'product_id',
                                                                    v,
                                                                )
                                                            }
                                                        >
                                                            <SelectTrigger>
                                                                <SelectValue placeholder="Select product" />
                                                            </SelectTrigger>
                                                            <SelectContent>
                                                                {catalogProducts.map(
                                                                    (p) => (
                                                                        <SelectItem
                                                                            key={
                                                                                p.id
                                                                            }
                                                                            value={
                                                                                p.id
                                                                            }
                                                                        >
                                                                            {
                                                                                p.name
                                                                            }{' '}
                                                                            -{' '}
                                                                            {formatCurrency(
                                                                                p.price,
                                                                            )}
                                                                        </SelectItem>
                                                                    ),
                                                                )}
                                                            </SelectContent>
                                                        </Select>
                                                        <InputError
                                                            message={
                                                                (errors as any)[
                                                                    `items.${index}.product_id`
                                                                ]
                                                            }
                                                        />
                                                    </div>
                                                    <div className="w-24 space-y-2">
                                                        <Input
                                                            type="number"
                                                            min="1"
                                                            value={
                                                                item.quantity
                                                            }
                                                            onChange={(e) =>
                                                                updateItem(
                                                                    index,
                                                                    'quantity',
                                                                    parseInt(
                                                                        e.target
                                                                            .value,
                                                                    ) || 1,
                                                                )
                                                            }
                                                        />
                                                        <InputError
                                                            message={
                                                                (errors as any)[
                                                                    `items.${index}.quantity`
                                                                ]
                                                            }
                                                        />
                                                    </div>
                                                    <Button
                                                        type="button"
                                                        variant="destructive"
                                                        size="icon"
                                                        onClick={() =>
                                                            removeItem(index)
                                                        }
                                                    >
                                                        X
                                                    </Button>
                                                </div>
                                            ))}

                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={addItem}
                                            >
                                                + Add Another Item
                                            </Button>

                                            <div className="flex justify-between border-t pt-2 font-semibold">
                                                <span>Total Amount:</span>
                                                <span>
                                                    {formatCurrency(
                                                        calculateTotalItemsPrice(),
                                                    )}
                                                </span>
                                            </div>
                                            {calculateTotalItemsPrice() >
                                                eligibility.max_amount && (
                                                <p className="text-sm text-red-600">
                                                    Total exceeds eligible limit
                                                    of{' '}
                                                    {formatCurrency(
                                                        eligibility.max_amount,
                                                    )}
                                                </p>
                                            )}
                                        </div>
                                    )}

                                    <div className="space-y-2">
                                        <Label htmlFor="tenure_months">
                                            Tenure (Months)
                                        </Label>
                                        <Input
                                            id="tenure_months"
                                            type="number"
                                            min="1"
                                            value={data.tenure_months}
                                            onChange={(e) =>
                                                setData(
                                                    'tenure_months',
                                                    e.target.value,
                                                )
                                            }
                                            disabled={!eligibility.is_eligible}
                                        />
                                        <InputError
                                            message={errors.tenure_months}
                                        />
                                    </div>

                                    {loanType === 'cash' && selectedProduct && (
                                        <div className="space-y-1 rounded-lg border bg-gray-50 p-4 text-sm">
                                            <div className="flex justify-between">
                                                <span className="text-gray-500">
                                                    {rateCategoryLabel[
                                                        selectedProduct
                                                            .interest_rate_category
                                                    ] ?? 'Rate'}
                                                </span>
                                                <span className="font-medium">
                                                    {rateValue}% / month
                                                </span>
                                            </div>
                                            <div className="flex justify-between">
                                                <span className="text-gray-500">
                                                    Principal
                                                </span>
                                                <span>
                                                    {formatCurrency(
                                                        principalValue,
                                                    )}
                                                </span>
                                            </div>
                                            <div className="flex justify-between">
                                                <span className="text-gray-500">
                                                    Flat interest (deducted
                                                    upfront)
                                                </span>
                                                <span>
                                                    −
                                                    {formatCurrency(
                                                        flatInterest,
                                                    )}
                                                </span>
                                            </div>
                                            <div className="flex justify-between">
                                                <span className="text-gray-500">
                                                    Processing fee
                                                </span>
                                                <span>
                                                    −
                                                    {formatCurrency(
                                                        processingFee,
                                                    )}
                                                </span>
                                            </div>
                                            <div className="flex justify-between border-t pt-1 font-semibold">
                                                <span>Net payout</span>
                                                <span>
                                                    {formatCurrency(netPayout)}
                                                </span>
                                            </div>
                                            <p className="pt-1 text-xs text-gray-500">
                                                You repay the principal only:
                                                {formatCurrency(principalValue)}{' '}
                                                over {tenureValue || 0}{' '}
                                                month
                                                {tenureValue === 1 ? '' : 's'}.
                                            </p>
                                        </div>
                                    )}

                                    <Button
                                        type="submit"
                                        className="w-full"
                                        disabled={
                                            !eligibility.is_eligible ||
                                            processing
                                        }
                                    >
                                        Submit Application
                                    </Button>
                                </form>
                            </CardContent>
                        </Card>
                    </div>

                    {/* Active & Past Loans */}
                    <div className="space-y-4 md:col-span-2">
                        <h3 className="text-lg font-semibold">My Loans</h3>
                        {loans.length === 0 ? (
                            <div className="rounded-xl border border-gray-200 bg-white p-8 text-center text-gray-500">
                                <Briefcase className="mx-auto mb-4 h-12 w-12 text-gray-300" />
                                <p>You have not applied for any loans yet.</p>
                            </div>
                        ) : (
                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                {loans.map((loan) => (
                                    <Card
                                        key={loan.id}
                                        className="transition-shadow hover:shadow-md"
                                    >
                                        <CardHeader className="pb-2">
                                            <div className="flex items-start justify-between">
                                                <CardTitle className="text-base">
                                                    {loan.product.name}
                                                </CardTitle>
                                                <span
                                                    className={`rounded px-2 py-0.5 text-xs font-medium uppercase ${
                                                        loan.status ===
                                                        'pending'
                                                            ? 'bg-yellow-100 text-yellow-800'
                                                            : loan.status ===
                                                                'approved'
                                                              ? 'bg-blue-100 text-blue-800'
                                                              : loan.status ===
                                                                  'active'
                                                                ? 'bg-emerald-100 text-emerald-800'
                                                                : 'bg-gray-100 text-gray-800'
                                                    }`}
                                                >
                                                    {loan.status}
                                                </span>
                                            </div>
                                            <CardDescription>
                                                Principal:{' '}
                                                {formatCurrency(
                                                    loan.principal_amount,
                                                )}
                                            </CardDescription>
                                        </CardHeader>
                                        <CardContent className="pb-4">
                                            <div className="mb-1 flex justify-between text-sm">
                                                <span className="text-gray-500">
                                                    Balance:
                                                </span>
                                                <span className="font-semibold">
                                                    {formatCurrency(
                                                        loan.balance,
                                                    )}
                                                </span>
                                            </div>
                                            <div className="flex justify-between text-sm">
                                                <span className="text-gray-500">
                                                    Total Payable:
                                                </span>
                                                <span>
                                                    {formatCurrency(
                                                        loan.total_payable,
                                                    )}
                                                </span>
                                            </div>
                                        </CardContent>
                                        <CardFooter className="mt-4 flex justify-end border-t pt-0">
                                            <Link
                                                href={`/portal/loans/${loan.id}`}
                                                className="flex items-center pt-3 text-sm font-medium text-emerald-600 hover:text-emerald-700"
                                            >
                                                View Details{' '}
                                                <ArrowRight className="ml-1 h-4 w-4" />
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
