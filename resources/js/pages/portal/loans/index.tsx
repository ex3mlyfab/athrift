import { Head, Link, useForm } from '@inertiajs/react';
import {
    AlertCircle,
    ArrowRight,
    Banknote,
    Briefcase,
    CheckCircle,
    PackageSearch,
    Search,
    X,
} from 'lucide-react';
import React, { useEffect, useMemo, useState } from 'react';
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
import {
    show as showLoanRoute,
    store as storeLoanApplication,
} from '@/routes/portal/loans';
import { search as searchGuarantorsRoute } from '@/routes/portal/loans/guarantors';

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
    description: string | null;
    type: string;
    price: string;
    available_stock: number | null;
}

interface Guarantor {
    id: string;
    name: string;
    ippis_no: string | null;
}

interface Loan {
    id: string;
    product: { name: string };
    tenure_months: number;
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

type LoanType = 'cash' | 'itemized';

function newIdempotencyKey(): string {
    if (
        typeof crypto !== 'undefined' &&
        typeof crypto.randomUUID === 'function'
    ) {
        return crypto.randomUUID();
    }

    return `${Date.now()}-${Math.random().toString(16).slice(2)}`;
}

export default function PortalLoansIndex({
    products,
    catalogProducts,
    loans,
    eligibility,
}: Props) {
    const [loanTypeChoice, setLoanTypeChoice] = useState<LoanType>('cash');
    const [idempotencyKey, setIdempotencyKey] = useState(newIdempotencyKey);
    const [productSearch, setProductSearch] = useState('');
    const [guarantorSearch, setGuarantorSearch] = useState('');
    const [guarantorResults, setGuarantorResults] = useState<Guarantor[]>([]);
    const [selectedGuarantors, setSelectedGuarantors] = useState<Guarantor[]>(
        [],
    );
    const [isSearchingGuarantors, setIsSearchingGuarantors] = useState(false);
    const [guarantorSearchError, setGuarantorSearchError] = useState('');

    const { data, setData, post, processing, errors, reset } = useForm({
        loan_product_id: '',
        idempotency_key: idempotencyKey,
        principal_amount: '',
        tenure_months: '1',
        items: [] as { product_id: string; quantity: number }[],
        guarantor_ids: [] as string[],
        payout_bank_name: '',
        payout_account_name: '',
        payout_account_number: '',
    });
    const applicationError = errors['error' as keyof typeof errors];

    const availableLoanProducts = products.filter(
        (product) => product.type === loanTypeChoice,
    );
    const selectedProduct = availableLoanProducts.find(
        (product) => product.id === data.loan_product_id,
    );

    const rateCategoryLabel: Record<string, string> = {
        executive: 'Executive rate',
        member: 'Member rate',
        product: 'Product rate',
    };

    const selectedItems = data.items.flatMap((item) => {
        const product = catalogProducts.find(
            (catalogProduct) => catalogProduct.id === item.product_id,
        );

        return product ? [{ ...item, product }] : [];
    });
    const principalValue =
        loanTypeChoice === 'cash'
            ? Number(data.principal_amount || 0)
            : selectedItems.reduce(
                  (total, item) => total + Number(item.product.price) * item.quantity,
                  0,
              );
    const tenureValue = Number(data.tenure_months || 0);
    const rateValue = selectedProduct
        ? Number(selectedProduct.effective_interest_rate)
        : 0;
    const processingFee = selectedProduct
        ? Number(selectedProduct.processing_fee || 0)
        : 0;
    const flatInterest = principalValue * (rateValue / 100);
    const totalPayable = principalValue + flatInterest;
    const monthlyRepayment =
        tenureValue > 0
            ? Math.round((totalPayable / tenureValue) * 100) / 100
            : 0;
    const netPayout = principalValue - processingFee;
    const filteredMarketplaceProducts = useMemo(() => {
        const query = productSearch.trim().toLocaleLowerCase();

        return catalogProducts
            .filter(
                (product) =>
                    !data.items.some(
                        (item) => item.product_id === product.id,
                    ) &&
                    (query === '' ||
                        product.name.toLocaleLowerCase().includes(query) ||
                        (product.description ?? '')
                            .toLocaleLowerCase()
                            .includes(query)),
            )
            .slice(0, 20);
    }, [catalogProducts, data.items, productSearch]);

    const formatCurrency = (amount: number | string) => {
        return new Intl.NumberFormat('en-NG', {
            style: 'currency',
            currency: 'NGN',
        }).format(Number(amount));
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post(storeLoanApplication.url(), {
            onSuccess: () => {
                const nextKey = newIdempotencyKey();
                setIdempotencyKey(nextKey);
                reset();
                setData('idempotency_key', nextKey);
                setSelectedGuarantors([]);
                setProductSearch('');
                setGuarantorSearch('');
                setGuarantorResults([]);
                setGuarantorSearchError('');
                setIsSearchingGuarantors(false);
            },
        });
    };

    const changeLoanType = (loanType: LoanType) => {
        setLoanTypeChoice(loanType);
        setData((current) => ({
            ...current,
            loan_product_id: '',
            principal_amount: '',
            items: [],
            guarantor_ids: [],
            payout_bank_name: '',
            payout_account_name: '',
            payout_account_number: '',
        }));
        setSelectedGuarantors([]);
        setProductSearch('');
        setGuarantorSearch('');
    };

    const addMarketplaceProduct = (product: CatalogProduct) => {
        const selected = data.items.find((item) => item.product_id === product.id);

        setData(
            'items',
            selected
                ? data.items.map((item) =>
                      item.product_id === product.id
                          ? { ...item, quantity: item.quantity + 1 }
                          : item,
                  )
                : [...data.items, { product_id: product.id, quantity: 1 }],
        );
        setProductSearch('');
    };

    useEffect(() => {
        const query = guarantorSearch.trim();

        if (loanTypeChoice !== 'cash' || query.length < 2) {
            return;
        }

        const abortController = new AbortController();
        let isCurrentSearch = true;
        const timeout = window.setTimeout(async () => {
            setIsSearchingGuarantors(true);
            setGuarantorSearchError('');

            try {
                const response = await fetch(
                    searchGuarantorsRoute.url({ query: { q: query } }),
                    {
                        headers: {
                            Accept: 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        signal: abortController.signal,
                    },
                );

                if (!response.ok) {
                    throw new Error('Guarantor search request failed.');
                }

                const members = (await response.json()) as Guarantor[];
                setGuarantorResults(
                    members.filter(
                        (member) => !data.guarantor_ids.includes(member.id),
                    ),
                );
            } catch (error) {
                if (
                    !(error instanceof DOMException) ||
                    error.name !== 'AbortError'
                ) {
                    setGuarantorSearchError(
                        'Could not search members. Please try again.',
                    );
                }
            } finally {
                if (isCurrentSearch) {
                    setIsSearchingGuarantors(false);
                }
            }
        }, 250);

        return () => {
            isCurrentSearch = false;
            window.clearTimeout(timeout);
            abortController.abort();
        };
    }, [data.guarantor_ids, guarantorSearch, loanTypeChoice]);

    return (
        <>
            <Head title="My Loans" />

            <div className="mx-auto max-w-7xl space-y-8">
                {/* Eligibility Banner */}
                <div
                    className={`flex items-start gap-3 rounded-xl border p-4 ${eligibility.is_eligible ? 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300' : 'border-red-200 bg-red-50 text-red-800 dark:border-red-800 dark:bg-red-950/60 dark:text-red-300'}`}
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
                                    Choose cash or marketplace products, then
                                    review your repayment estimate.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <form onSubmit={submit} className="space-y-4">
                                    <InputError message={applicationError} />
                                    <div className="space-y-2">
                                        <Label>Choose a loan type</Label>
                                        <div className="grid grid-cols-2 gap-3">
                                            {([
                                                {
                                                    value: 'cash',
                                                    title: 'Cash',
                                                    description:
                                                        'Transfer funds to your bank',
                                                    Icon: Banknote,
                                                },
                                                {
                                                    value: 'itemized',
                                                    title: 'Marketplace',
                                                    description:
                                                        'Finance selected products',
                                                    Icon: PackageSearch,
                                                },
                                            ] as const).map(
                                                ({
                                                    value,
                                                    title,
                                                    description,
                                                    Icon,
                                                }) => (
                                                    <Button
                                                        key={value}
                                                        type="button"
                                                        variant={
                                                            loanTypeChoice ===
                                                            value
                                                                ? 'default'
                                                                : 'outline'
                                                        }
                                                        aria-pressed={
                                                            loanTypeChoice ===
                                                            value
                                                        }
                                                        className="h-auto min-h-20 justify-start whitespace-normal px-3 py-3 text-left"
                                                        onClick={() =>
                                                            changeLoanType(
                                                                value,
                                                            )
                                                        }
                                                        disabled={
                                                            !eligibility.is_eligible
                                                        }
                                                    >
                                                        <span className="flex items-start gap-2">
                                                            <Icon className="mt-0.5 h-4 w-4 shrink-0" />
                                                            <span>
                                                                <span className="block font-semibold">
                                                                    {title}
                                                                </span>
                                                                <span className="mt-1 block text-xs font-normal opacity-80">
                                                                    {
                                                                        description
                                                                    }
                                                                </span>
                                                            </span>
                                                        </span>
                                                    </Button>
                                                ),
                                            )}
                                        </div>
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="loan_product_id">
                                            Loan plan
                                        </Label>
                                        <Select
                                            value={data.loan_product_id}
                                            onValueChange={(value) =>
                                                setData(
                                                    'loan_product_id',
                                                    value,
                                                )
                                            }
                                            disabled={
                                                !eligibility.is_eligible ||
                                                availableLoanProducts.length ===
                                                    0
                                            }
                                        >
                                            <SelectTrigger id="loan_product_id">
                                                <SelectValue placeholder="Select a loan plan" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {availableLoanProducts.map(
                                                    (product) => (
                                                        <SelectItem
                                                            key={product.id}
                                                            value={product.id}
                                                        >
                                                            {product.name} ·{' '}
                                                            {
                                                                product.effective_interest_rate
                                                            }
                                                            % one-time
                                                        </SelectItem>
                                                    ),
                                                )}
                                            </SelectContent>
                                        </Select>
                                        <InputError
                                            message={errors.loan_product_id}
                                        />
                                        {availableLoanProducts.length ===
                                            0 && (
                                            <p className="text-sm text-slate-600 dark:text-slate-300">
                                                No active plans are available
                                                for this loan type.
                                            </p>
                                        )}
                                    </div>

                                    {loanTypeChoice === 'cash' && (
                                        <>
                                            <div className="space-y-2">
                                                <Label htmlFor="principal_amount">
                                                    Amount (NGN)
                                                </Label>
                                                <Input
                                                    id="principal_amount"
                                                    type="number"
                                                    min="1000"
                                                    step="0.01"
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
                                                        !eligibility.is_eligible ||
                                                        !selectedProduct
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
                                                <Label htmlFor="guarantor-search">
                                                    Choose two member
                                                    guarantors
                                                </Label>
                                                <Input
                                                    id="guarantor-search"
                                                    type="search"
                                                    value={guarantorSearch}
                                                    onChange={(event) => {
                                                        const query =
                                                            event.target.value;
                                                        setGuarantorSearch(
                                                            query,
                                                        );
                                                        setGuarantorResults([]);
                                                        setGuarantorSearchError(
                                                            '',
                                                        );
                                                        setIsSearchingGuarantors(
                                                            false,
                                                        );
                                                    }}
                                                    disabled={
                                                        !eligibility.is_eligible ||
                                                        !selectedProduct ||
                                                        selectedGuarantors.length >=
                                                            2
                                                    }
                                                    placeholder="Search by member name or ID"
                                                    autoComplete="off"
                                                />
                                                <p className="text-xs leading-relaxed text-slate-600 dark:text-slate-300">
                                                    {selectedGuarantors.length}
                                                    {' of 2 selected. '}
                                                    Search at least two
                                                    characters.
                                                </p>
                                                {isSearchingGuarantors && (
                                                    <p
                                                        className="text-sm text-slate-600 dark:text-slate-300"
                                                        role="status"
                                                    >
                                                        Searching members…
                                                    </p>
                                                )}
                                                {guarantorSearchError && (
                                                    <p
                                                        className="text-sm text-red-700 dark:text-red-400"
                                                        role="alert"
                                                    >
                                                        {guarantorSearchError}
                                                    </p>
                                                )}
                                                {guarantorResults.length > 0 && (
                                                    <ul className="max-h-44 space-y-1 overflow-y-auto rounded-md border border-slate-200 bg-white p-1 dark:border-slate-700 dark:bg-slate-950">
                                                        {guarantorResults.map(
                                                            (member) => (
                                                                <li
                                                                    key={
                                                                        member.id
                                                                    }
                                                                >
                                                                    <button
                                                                        type="button"
                                                                        className="flex min-h-11 w-full items-center justify-between gap-3 rounded px-3 py-2 text-left text-sm hover:bg-indigo-50 active:scale-[0.98] focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:outline-none dark:hover:bg-indigo-950"
                                                                        onClick={() => {
                                                                            if (
                                                                                data
                                                                                    .guarantor_ids
                                                                                    .length >=
                                                                                2
                                                                            ) {
                                                                                return;
                                                                            }

                                                                            setSelectedGuarantors(
                                                                                (
                                                                                    current,
                                                                                ) => [
                                                                                    ...current,
                                                                                    member,
                                                                                ],
                                                                            );
                                                                            setData(
                                                                                'guarantor_ids',
                                                                                [
                                                                                    ...data.guarantor_ids,
                                                                                    member.id,
                                                                                ],
                                                                            );
                                                                            setGuarantorSearch(
                                                                                '',
                                                                            );
                                                                            setGuarantorResults(
                                                                                [],
                                                                            );
                                                                        }}
                                                                    >
                                                                        <span className="font-medium text-slate-900 dark:text-slate-100">
                                                                            {
                                                                                member.name
                                                                            }
                                                                        </span>
                                                                        {member.ippis_no && (
                                                                            <span className="text-xs text-slate-600 dark:text-slate-300">
                                                                                ID{' '}
                                                                                {
                                                                                    member.ippis_no
                                                                                }
                                                                            </span>
                                                                        )}
                                                                    </button>
                                                                </li>
                                                            ),
                                                        )}
                                                    </ul>
                                                )}
                                                {guarantorSearch.trim()
                                                    .length >= 2 &&
                                                    !isSearchingGuarantors &&
                                                    !guarantorSearchError &&
                                                    guarantorResults.length ===
                                                        0 && (
                                                        <p className="text-sm text-slate-600 dark:text-slate-300">
                                                            No eligible members
                                                            found.
                                                        </p>
                                                    )}
                                                {selectedGuarantors.length >
                                                    0 && (
                                                    <ul className="space-y-2">
                                                        {selectedGuarantors.map(
                                                            (member) => (
                                                                <li
                                                                    key={
                                                                        member.id
                                                                    }
                                                                    className="flex min-h-11 items-center justify-between gap-3 rounded-md border border-indigo-200 bg-indigo-50 px-3 py-2 text-sm dark:border-indigo-800 dark:bg-indigo-950/60"
                                                                >
                                                                    <span className="font-medium text-indigo-900 dark:text-indigo-100">
                                                                        {
                                                                            member.name
                                                                        }
                                                                        {member.ippis_no &&
                                                                            ` · ID ${member.ippis_no}`}
                                                                    </span>
                                                                    <Button
                                                                        type="button"
                                                                        variant="ghost"
                                                                        size="icon"
                                                                        className="h-9 w-9 shrink-0"
                                                                        aria-label={`Remove ${member.name} as guarantor`}
                                                                        onClick={() => {
                                                                            setSelectedGuarantors(
                                                                                (
                                                                                    current,
                                                                                ) =>
                                                                                    current.filter(
                                                                                        (
                                                                                            selected,
                                                                                        ) =>
                                                                                            selected.id !==
                                                                                            member.id,
                                                                                    ),
                                                                            );
                                                                            setData(
                                                                                'guarantor_ids',
                                                                                data.guarantor_ids.filter(
                                                                                    (
                                                                                        id,
                                                                                    ) =>
                                                                                        id !==
                                                                                        member.id,
                                                                                ),
                                                                            );
                                                                        }}
                                                                    >
                                                                        <X className="h-4 w-4" />
                                                                    </Button>
                                                                </li>
                                                            ),
                                                        )}
                                                    </ul>
                                                )}
                                                <InputError
                                                    message={
                                                        errors.guarantor_ids ||
                                                        errors[
                                                            'guarantor_ids.0'
                                                        ] ||
                                                        errors[
                                                            'guarantor_ids.1'
                                                        ]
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
                                                        !eligibility.is_eligible ||
                                                        !selectedProduct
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
                                                        !eligibility.is_eligible ||
                                                        !selectedProduct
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
                                                        !eligibility.is_eligible ||
                                                        !selectedProduct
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

                                    {loanTypeChoice === 'itemized' && (
                                        <div className="space-y-4 rounded-lg border border-slate-200 bg-slate-50 p-4 dark:border-slate-700 dark:bg-slate-900">
                                            <div className="space-y-2">
                                                <Label htmlFor="marketplace-search">
                                                    Search marketplace
                                                </Label>
                                                <p className="text-xs leading-relaxed text-slate-600 dark:text-slate-300">
                                                    Product applications are
                                                    submitted as pickup orders
                                                    for staff approval.
                                                </p>
                                                <div className="relative">
                                                    <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-500" />
                                                    <Input
                                                        id="marketplace-search"
                                                        value={productSearch}
                                                        onChange={(event) =>
                                                            setProductSearch(
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        disabled={
                                                            !eligibility.is_eligible ||
                                                            !selectedProduct
                                                        }
                                                        className="pl-9"
                                                        placeholder="Find an eligible product"
                                                    />
                                                </div>
                                            </div>

                                            <div className="max-h-56 space-y-1 overflow-y-auto">
                                                {filteredMarketplaceProducts.map(
                                                    (product) => (
                                                        <button
                                                            key={product.id}
                                                            type="button"
                                                            className="flex min-h-12 w-full items-center justify-between gap-3 rounded-md border border-transparent bg-white px-3 py-2 text-left hover:border-indigo-300 hover:bg-indigo-50 active:scale-[0.99] focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:outline-none disabled:pointer-events-none disabled:opacity-60 dark:bg-slate-950 dark:hover:border-indigo-700 dark:hover:bg-indigo-950"
                                                            onClick={() =>
                                                                addMarketplaceProduct(
                                                                    product,
                                                                )
                                                            }
                                                            disabled={
                                                                !eligibility.is_eligible ||
                                                                !selectedProduct
                                                            }
                                                        >
                                                            <span className="min-w-0">
                                                                <span className="block truncate text-sm font-medium text-slate-900 dark:text-slate-100">
                                                                    {
                                                                        product.name
                                                                    }
                                                                </span>
                                                                <span className="block text-xs text-slate-600 dark:text-slate-300">
                                                                            {product.available_stock ===
                                                                            null
                                                                                ? product.type
                                                                                : `${product.available_stock} available`}
                                                                </span>
                                                            </span>
                                                            <span className="shrink-0 text-sm font-semibold tabular-nums text-indigo-700 dark:text-indigo-300">
                                                                {formatCurrency(
                                                                    product.price,
                                                                )}
                                                            </span>
                                                        </button>
                                                    ),
                                                )}
                                                {filteredMarketplaceProducts.length ===
                                                    0 && (
                                                    <p className="py-3 text-center text-sm text-slate-600 dark:text-slate-300">
                                                        {catalogProducts.length ===
                                                        0
                                                            ? 'No eligible marketplace products are available.'
                                                            : 'No products match your search.'}
                                                    </p>
                                                )}
                                            </div>

                                            {selectedItems.length > 0 && (
                                                <ul className="space-y-2 border-t border-slate-200 pt-3 dark:border-slate-700">
                                                    {selectedItems.map(
                                                        (item, index) => (
                                                            <li
                                                                key={
                                                                    item.product_id
                                                                }
                                                                className="flex items-center gap-2"
                                                            >
                                                                <div className="min-w-0 flex-1">
                                                                    <p className="truncate text-sm font-medium text-slate-900 dark:text-slate-100">
                                                                        {
                                                                            item
                                                                                .product
                                                                                .name
                                                                        }
                                                                    </p>
                                                                    <p className="text-xs tabular-nums text-slate-600 dark:text-slate-300">
                                                                        {formatCurrency(
                                                                            Number(
                                                                                item
                                                                                    .product
                                                                                    .price,
                                                                            ) *
                                                                                item.quantity,
                                                                        )}
                                                                    </p>
                                                                </div>
                                                                <Input
                                                                    aria-label={`Quantity of ${item.product.name}`}
                                                                    type="number"
                                                                    min="1"
                                                                    max={
                                                                        item
                                                                            .product
                                                                            .available_stock ??
                                                                        undefined
                                                                    }
                                                                    className="w-20"
                                                                    value={
                                                                        item.quantity
                                                                    }
                                                                    onChange={(
                                                                        event,
                                                                    ) => {
                                                                        const quantity =
                                                                            Number.parseInt(
                                                                                event
                                                                                    .target
                                                                                    .value,
                                                                                10,
                                                                            );
                                                                        const nextQuantity =
                                                                            Number.isNaN(
                                                                                quantity,
                                                                            )
                                                                                ? 1
                                                                                : Math.max(
                                                                                      1,
                                                                                      quantity,
                                                                                  );
                                                                        setData(
                                                                            'items',
                                                                            data.items.map(
                                                                                (
                                                                                    current,
                                                                                ) =>
                                                                                    current.product_id ===
                                                                                    item.product_id
                                                                                        ? {
                                                                                              ...current,
                                                                                              quantity:
                                                                                                  item
                                                                                                      .product
                                                                                                      .available_stock ===
                                                                                                  null
                                                                                                      ? nextQuantity
                                                                                                      : Math.min(
                                                                                                            nextQuantity,
                                                                                                            item
                                                                                                                .product
                                                                                                                .available_stock,
                                                                                                        ),
                                                                                          }
                                                                                        : current,
                                                                            ),
                                                                        );
                                                                    }}
                                                                />
                                                                <Button
                                                                    type="button"
                                                                    variant="ghost"
                                                                    size="icon"
                                                                    className="h-10 w-10 shrink-0 text-red-700 hover:bg-red-50 hover:text-red-800 dark:text-red-400 dark:hover:bg-red-950"
                                                                    aria-label={`Remove ${item.product.name}`}
                                                                    onClick={() =>
                                                                        setData(
                                                                            'items',
                                                                            data.items.filter(
                                                                                (
                                                                                    current,
                                                                                ) =>
                                                                                    current.product_id !==
                                                                                    item.product_id,
                                                                            ),
                                                                        )
                                                                    }
                                                                >
                                                                    <X className="h-4 w-4" />
                                                                </Button>
                                                                <InputError
                                                                    message={
                                                                        errors[
                                                                            `items.${index}.quantity`
                                                                        ]
                                                                    }
                                                                />
                                                            </li>
                                                        ),
                                                    )}
                                                </ul>
                                            )}

                                            <InputError
                                                message={errors.items}
                                            />
                                            {principalValue >
                                                eligibility.max_amount && (
                                                <p
                                                    className="text-sm font-medium text-red-700 dark:text-red-400"
                                                    role="alert"
                                                >
                                                    Total exceeds your eligible
                                                    limit of{' '}
                                                    {formatCurrency(
                                                        eligibility.max_amount,
                                                    )}
                                                </p>
                                            )}
                                        </div>
                                    )}

                                    <div className="space-y-2">
                                        <Label htmlFor="tenure_months">
                                            Repayment period
                                        </Label>
                                        <Select
                                            value={data.tenure_months}
                                            onValueChange={(value) =>
                                                setData(
                                                    'tenure_months',
                                                    value,
                                                )
                                            }
                                            disabled={
                                                !eligibility.is_eligible ||
                                                !selectedProduct
                                            }
                                        >
                                            <SelectTrigger id="tenure_months">
                                                <SelectValue placeholder="Choose months" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {Array.from(
                                                    {
                                                        length:
                                                            selectedProduct
                                                                ?.max_tenure_months ??
                                                            0,
                                                    },
                                                    (_, index) => index + 1,
                                                ).map((months) => (
                                                    <SelectItem
                                                        key={months}
                                                        value={String(months)}
                                                    >
                                                        {months} month
                                                        {months === 1
                                                            ? ''
                                                            : 's'}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        <InputError
                                            message={errors.tenure_months}
                                        />
                                    </div>

                                    {selectedProduct && (
                                        <section
                                            aria-labelledby="repayment-estimate"
                                            className="space-y-3 rounded-lg border border-indigo-200 bg-indigo-50 p-4 dark:border-indigo-800 dark:bg-indigo-950/60"
                                        >
                                            <div className="space-y-1">
                                                <h3
                                                    id="repayment-estimate"
                                                    className="text-sm font-semibold text-indigo-950 dark:text-indigo-100"
                                                >
                                                    Estimated monthly
                                                    repayment
                                                </h3>
                                                <p className="text-2xl font-bold tracking-tight tabular-nums text-indigo-800 dark:text-indigo-200">
                                                    {formatCurrency(
                                                        monthlyRepayment,
                                                    )}
                                                    <span className="ml-1 text-sm font-medium">
                                                        / month
                                                    </span>
                                                </p>
                                            </div>
                                            <dl className="space-y-2 border-t border-indigo-200 pt-3 text-sm dark:border-indigo-800">
                                                <div className="flex justify-between gap-3">
                                                    <dt className="text-slate-700 dark:text-slate-200">
                                                        {rateCategoryLabel[
                                                            selectedProduct
                                                                .interest_rate_category
                                                        ] ?? 'Interest rate'}
                                                    </dt>
                                                    <dd className="font-medium tabular-nums text-slate-950 dark:text-white">
                                                        {rateValue}% one-time
                                                    </dd>
                                                </div>
                                                <div className="flex justify-between gap-3">
                                                    <dt className="text-slate-700 dark:text-slate-200">
                                                        {loanTypeChoice ===
                                                        'cash'
                                                            ? 'Amount requested'
                                                            : 'Selected products'}
                                                    </dt>
                                                    <dd className="font-medium tabular-nums text-slate-950 dark:text-white">
                                                        {formatCurrency(
                                                            principalValue,
                                                        )}
                                                    </dd>
                                                </div>
                                                <div className="flex justify-between gap-3">
                                                    <dt className="text-slate-700 dark:text-slate-200">
                                                        One-time interest
                                                    </dt>
                                                    <dd className="font-medium tabular-nums text-slate-950 dark:text-white">
                                                        {formatCurrency(
                                                            flatInterest,
                                                        )}
                                                    </dd>
                                                </div>
                                                <div className="flex justify-between gap-3 border-t border-indigo-200 pt-2 font-semibold dark:border-indigo-800">
                                                    <dt className="text-slate-900 dark:text-slate-100">
                                                        Total repayment
                                                    </dt>
                                                    <dd className="tabular-nums text-slate-950 dark:text-white">
                                                        {formatCurrency(
                                                            totalPayable,
                                                        )}
                                                    </dd>
                                                </div>
                                            </dl>
                                            {loanTypeChoice === 'cash' && (
                                                <p className="text-xs leading-relaxed text-indigo-900 dark:text-indigo-100">
                                                    Estimated bank transfer
                                                    after the{' '}
                                                    {formatCurrency(
                                                        processingFee,
                                                    )}{' '}
                                                    processing fee:{' '}
                                                    <span className="font-semibold tabular-nums">
                                                        {formatCurrency(
                                                            netPayout,
                                                        )}
                                                    </span>
                                                </p>
                                            )}
                                            <p className="text-xs leading-relaxed text-indigo-900 dark:text-indigo-100">
                                                {formatCurrency(totalPayable)}{' '}
                                                divided over {tenureValue}{' '}
                                                month
                                                {tenureValue === 1
                                                    ? ''
                                                    : 's'}
                                                . Final instalment may vary by
                                                a few kobo due to rounding.
                                            </p>
                                        </section>
                                    )}

                                    <Button
                                        type="submit"
                                        className="w-full"
                                        disabled={
                                            !eligibility.is_eligible ||
                                            !selectedProduct ||
                                            principalValue < 1000 ||
                                            principalValue >
                                                eligibility.max_amount ||
                                            (selectedProduct.max_amount !==
                                                null &&
                                                principalValue >
                                                    Number(
                                                        selectedProduct.max_amount,
                                                    )) ||
                                            (loanTypeChoice === 'cash' &&
                                                (selectedGuarantors.length !==
                                                    2 ||
                                                    data.payout_bank_name.trim() ===
                                                        '' ||
                                                    data.payout_account_name.trim() ===
                                                        '' ||
                                                    data.payout_account_number.length !==
                                                        10)) ||
                                            (loanTypeChoice === 'itemized' &&
                                                selectedItems.length === 0) ||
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
                                            <div className="flex justify-between text-sm">
                                                <span className="text-gray-500">
                                                    Monthly repayment:
                                                </span>
                                                <span className="font-medium tabular-nums">
                                                    {formatCurrency(
                                                        Number(
                                                            loan.total_payable,
                                                        ) /
                                                            loan.tenure_months,
                                                    )}
                                                </span>
                                            </div>
                                        </CardContent>
                                        <CardFooter className="mt-4 flex justify-end border-t pt-0">
                                            <Link
                                                href={showLoanRoute.url(loan.id)}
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
