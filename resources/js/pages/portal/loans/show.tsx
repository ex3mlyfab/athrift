import { Head, router } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import React from 'react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { DataTable } from '@/components/ui/data-table';
import {
    payoff as payoffRoute,
    statement as statementRoute,
} from '@/routes/portal/loans';
import { pay as payRoute } from '@/routes/portal/loans/repayments';

interface Repayment {
    id: string;
    due_date: string;
    amount: string;
    principal_portion: string;
    interest_portion: string;
    status: string;
    paid_at: string | null;
}

interface LoanItem {
    id: string;
    product: { name: string };
    quantity: number;
    unit_price: string;
    total_price: string;
}

interface Loan {
    id: string;
    product: { name: string; processing_fee?: string };
    loan_type: string;
    tenure_months: number;
    principal_amount: string;
    total_interest: string;
    interest_rate: string;
    interest_rate_category: string;
    interest_upfront: boolean;
    total_payable: string;
    balance: string;
    status: string;
    payout_bank_name: string | null;
    payout_account_name: string | null;
    payout_account_number: string | null;
    guarantors?: {
        id: string;
        first_name: string;
        last_name: string;
        ippis_no: string | null;
    }[];
    repayments: Repayment[];
    items?: LoanItem[];
}

interface Props {
    loan: Loan;
}

export default function PortalLoansShow({ loan }: Props) {
    const formatCurrency = (amount: number | string) => {
        return new Intl.NumberFormat('en-NG', {
            style: 'currency',
            currency: 'NGN',
        }).format(Number(amount));
    };

    const handlePay = (repaymentId: string) => {
        if (
            confirm(
                'Record a payment request for this installment? Your balance updates only after an admin confirms the funds were received (bank transfer or salary deduction).',
            )
        ) {
            router.post(payRoute.url(repaymentId));
        }
    };

    const handlePayoff = () => {
        if (
            confirm(
                'Request to settle the full outstanding balance now? No early-settlement rebate applies. An admin will confirm the funds were received before the loan is closed.',
            )
        ) {
            router.post(payoffRoute.url(loan.id));
        }
    };

    const outstanding = Number(loan.balance);
    const pendingInstalments = loan.repayments.filter(
        (repayment) => repayment.status !== 'paid',
    ).length;
    const canPayOff = loan.status === 'active' && outstanding > 0;
    const expectedMonthlyRepayment =
        loan.tenure_months > 0
            ? Number(loan.total_payable) / loan.tenure_months
            : 0;

    const columns: ColumnDef<Repayment>[] = [
        {
            accessorKey: 'due_date',
            header: 'Due Date',
        },
        {
            accessorKey: 'amount',
            header: 'Total Amount',
            cell: ({ row }) => (
                <span className="font-medium">
                    {formatCurrency(row.original.amount)}
                </span>
            ),
        },
        {
            accessorKey: 'principal_portion',
            header: 'Principal',
            cell: ({ row }) => formatCurrency(row.original.principal_portion),
        },
        {
            accessorKey: 'interest_portion',
            header: 'Interest',
            cell: ({ row }) => formatCurrency(row.original.interest_portion),
        },
        {
            accessorKey: 'status',
            header: 'Status',
            cell: ({ row }) => {
                const s = row.original.status;
                const color =
                    s === 'pending'
                        ? 'bg-yellow-100 text-yellow-800'
                        : s === 'paid'
                          ? 'bg-emerald-100 text-emerald-800'
                          : 'bg-red-100 text-red-800';

                return (
                    <span
                        className={`rounded px-2 py-1 text-xs font-medium uppercase ${color}`}
                    >
                        {s}
                    </span>
                );
            },
        },
        {
            id: 'actions',
            header: 'Action',
            cell: ({ row }) => {
                if (row.original.status === 'pending') {
                    return (
                        <Button
                            size="sm"
                            onClick={() => handlePay(row.original.id)}
                        >
                            Request Payment
                        </Button>
                    );
                }

                return row.original.paid_at ? (
                    <span className="text-xs text-gray-500">
                        Paid on{' '}
                        {new Date(row.original.paid_at).toLocaleDateString()}
                    </span>
                ) : null;
            },
        },
    ];

    return (
        <>
            <Head title={`Loan: ${loan.product.name}`} />

            <div className="mx-auto max-w-7xl space-y-6">
                <div className="flex items-center justify-between">
                    <h2 className="text-xl font-bold tracking-tight">
                        Loan Summary
                    </h2>
                    <a
                        href={statementRoute.url(loan.id)}
                        target="_blank"
                        className="inline-flex h-10 items-center justify-center rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-medium whitespace-nowrap text-slate-700 ring-offset-background transition-colors hover:bg-slate-50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800"
                    >
                        Download Statement
                    </a>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Repayment overview</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-4">
                            <div>
                                <p className="text-sm font-medium text-slate-600 dark:text-slate-300">
                                    Amount financed
                                </p>
                                <p className="mt-1 text-base font-semibold tabular-nums">
                                    {formatCurrency(loan.principal_amount)}
                                </p>
                            </div>
                            <div>
                                <p className="text-sm font-medium text-slate-600 dark:text-slate-300">
                                    Interest amount
                                </p>
                                <p className="mt-1 text-base font-semibold tabular-nums">
                                    {formatCurrency(loan.total_interest)}
                                </p>
                            </div>
                            <div>
                                <p className="text-sm font-medium text-slate-600 dark:text-slate-300">
                                    Total repayment
                                </p>
                                <p className="mt-1 text-base font-semibold tabular-nums">
                                    {formatCurrency(loan.total_payable)}
                                </p>
                            </div>
                            <div>
                                <p className="text-sm font-medium text-slate-600 dark:text-slate-300">
                                    Estimated monthly amount
                                </p>
                                <p className="mt-1 text-base font-semibold tabular-nums text-indigo-700 dark:text-indigo-300">
                                    {formatCurrency(expectedMonthlyRepayment)}
                                </p>
                            </div>
                        </div>
                        <p className="text-sm leading-relaxed text-slate-700 dark:text-slate-200">
                            Total repayment is spread across{' '}
                            {loan.tenure_months} month
                            {loan.tenure_months === 1 ? '' : 's'}. The final
                            instalment may vary slightly to account for rounding.
                        </p>
                        {loan.loan_type === 'cash' && (
                            <div className="grid grid-cols-1 gap-3 border-t border-border pt-4 sm:grid-cols-2">
                                <div>
                                    <p className="text-sm font-medium text-slate-600 dark:text-slate-300">
                                        Disbursement bank
                                    </p>
                                    <p className="mt-1 text-sm font-semibold">
                                        {loan.payout_bank_name || 'Not provided'}
                                    </p>
                                </div>
                                <div>
                                    <p className="text-sm font-medium text-slate-600 dark:text-slate-300">
                                        Account name and number
                                    </p>
                                    <p className="mt-1 text-sm font-semibold">
                                        {loan.payout_account_name || 'Not provided'}
                                        {loan.payout_account_number
                                            ? ` · ${loan.payout_account_number}`
                                            : ''}
                                    </p>
                                </div>
                                <div className="sm:col-span-2">
                                    <p className="text-sm font-medium text-slate-600 dark:text-slate-300">
                                        Guarantors
                                    </p>
                                    <p className="mt-1 text-sm font-semibold">
                                        {loan.guarantors?.length
                                            ? loan.guarantors
                                                  .map(
                                                      (guarantor) =>
                                                          `${guarantor.first_name} ${guarantor.last_name}`,
                                                  )
                                                  .join(', ')
                                            : 'No guarantors recorded'}
                                    </p>
                                </div>
                            </div>
                        )}
                    </CardContent>
                </Card>

                <div className="grid grid-cols-1 gap-4 md:grid-cols-4">
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-medium text-gray-500">
                                Loan Product
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-xl font-bold">
                                {loan.product.name}
                            </div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-medium text-gray-500">
                                Status
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-xl font-bold uppercase">
                                {loan.status}
                            </div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-medium text-gray-500">
                                Total Payable
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-xl font-bold">
                                {formatCurrency(loan.total_payable)}
                            </div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-medium text-gray-500">
                                Remaining Balance
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-xl font-bold text-emerald-600">
                                {formatCurrency(loan.balance)}
                            </div>
                        </CardContent>
                    </Card>
                </div>

                {canPayOff && (
                    <div className="rounded-xl border border-indigo-200 bg-indigo-50 p-5 sm:p-6 dark:border-indigo-800 dark:bg-indigo-950/60">
                        <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <h3 className="text-base font-semibold text-indigo-900 dark:text-indigo-100">
                                    Settle this loan early
                                </h3>
                                <p className="mt-1 max-w-2xl text-sm leading-relaxed text-indigo-800 dark:text-indigo-200">
                                    Pay the full outstanding balance of{' '}
                                    <span className="font-semibold">
                                        {formatCurrency(loan.balance)}
                                    </span>{' '}
                                    in one payment and close the{' '}
                                    {pendingInstalments} remaining installment
                                    {pendingInstalments === 1 ? '' : 's'}. The{' '}
                                    {loan.interest_upfront
                                        ? 'Interest was deducted upfront, so this payoff is principal only.'
                                        : 'The full balance includes all remaining scheduled interest. Early payment does not earn a rebate.'}{' '}
                                    An admin confirms the funds before the loan
                                    is closed.
                                </p>
                            </div>
                            <Button
                                size="lg"
                                onClick={handlePayoff}
                                className="shrink-0"
                            >
                                Request early payoff
                            </Button>
                        </div>
                    </div>
                )}

                {loan.interest_upfront && (
                    <div className="rounded-xl border border-gray-100 bg-white p-6 shadow-sm">
                        <h3 className="mb-4 text-lg font-medium">
                            Disbursement Breakdown
                        </h3>
                        <dl className="grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                            <div className="flex justify-between rounded-lg bg-gray-50 px-4 py-2">
                                <dt className="text-gray-500">
                                    {loan.interest_rate_category === 'executive'
                                        ? 'Executive rate'
                                        : loan.interest_rate_category ===
                                            'member'
                                          ? 'Member rate'
                                          : 'Product rate'}
                                </dt>
                                <dd className="font-medium">
                                    {Number(loan.interest_rate)}% / month
                                </dd>
                            </div>
                            <div className="flex justify-between rounded-lg bg-gray-50 px-4 py-2">
                                <dt className="text-gray-500">Principal</dt>
                                <dd className="font-medium">
                                    {formatCurrency(loan.principal_amount)}
                                </dd>
                            </div>
                            <div className="flex justify-between rounded-lg bg-gray-50 px-4 py-2">
                                <dt className="text-gray-500">
                                    Flat interest deducted upfront
                                </dt>
                                <dd className="font-medium">
                                    −{formatCurrency(loan.total_interest)}
                                </dd>
                            </div>
                            <div className="flex justify-between rounded-lg bg-gray-50 px-4 py-2">
                                <dt className="text-gray-500">
                                    Processing fee
                                </dt>
                                <dd className="font-medium">
                                    −
                                    {formatCurrency(
                                        loan.product.processing_fee ?? 0,
                                    )}
                                </dd>
                            </div>
                            <div className="flex justify-between rounded-lg bg-emerald-50 px-4 py-2 sm:col-span-2">
                                <dt className="font-medium text-emerald-800">
                                    Net payout to your bank
                                </dt>
                                <dd className="font-semibold text-emerald-800">
                                    {formatCurrency(
                                        Number(loan.principal_amount) -
                                            Number(loan.total_interest) -
                                            Number(
                                                loan.product.processing_fee ??
                                                    0,
                                            ),
                                    )}
                                </dd>
                            </div>
                        </dl>
                    </div>
                )}

                {loan.loan_type === 'itemized' &&
                    loan.items &&
                    loan.items.length > 0 && (
                        <div className="rounded-xl border border-gray-100 bg-white p-6 shadow-sm">
                            <h3 className="mb-4 text-lg font-medium">
                                Financed Items
                            </h3>
                            <div className="overflow-x-auto">
                                <table className="w-full text-left text-sm text-gray-500">
                                    <thead className="border-b bg-gray-50 text-xs text-gray-700 uppercase">
                                        <tr>
                                            <th className="px-4 py-3">
                                                Product/Service
                                            </th>
                                            <th className="px-4 py-3 text-right">
                                                Quantity
                                            </th>
                                            <th className="px-4 py-3 text-right">
                                                Unit Price
                                            </th>
                                            <th className="px-4 py-3 text-right">
                                                Total
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {loan.items.map((item) => (
                                            <tr
                                                key={item.id}
                                                className="border-b"
                                            >
                                                <td className="px-4 py-3 font-medium text-gray-900">
                                                    {item.product?.name}
                                                </td>
                                                <td className="px-4 py-3 text-right">
                                                    {item.quantity}
                                                </td>
                                                <td className="px-4 py-3 text-right">
                                                    {formatCurrency(
                                                        item.unit_price,
                                                    )}
                                                </td>
                                                <td className="px-4 py-3 text-right">
                                                    {formatCurrency(
                                                        item.total_price,
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    )}

                <div className="rounded-xl border border-gray-100 bg-white p-6 shadow-sm">
                    <h3 className="mb-4 text-lg font-medium">
                        Repayment Schedule
                    </h3>
                    {loan.repayments.length > 0 ? (
                        <DataTable columns={columns} data={loan.repayments} />
                    ) : (
                        <p className="text-gray-500">
                            Schedule will be generated once the loan is
                            disbursed.
                        </p>
                    )}
                </div>
            </div>
        </>
    );
}

PortalLoansShow.layout = {
    breadcrumbs: [
        {
            title: 'My Loans',
            href: '/portal/loans',
        },
        {
            title: 'Loan Details',
            href: '',
        },
    ],
};
