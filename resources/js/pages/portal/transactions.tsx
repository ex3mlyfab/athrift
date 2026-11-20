import { Head, Link } from '@inertiajs/react';
import { PiggyBank, Wallet, ArrowLeft } from 'lucide-react';
import React from 'react';
import { dashboard } from '@/routes/portal';

export default function Transactions({ transactions }: { transactions: any }) {
    const formatCurrency = (amount: number | string) => {
        return new Intl.NumberFormat('en-NG', {
            style: 'currency',
            currency: 'NGN',
        }).format(Number(amount));
    };

    return (
        <>
            <Head title="Transaction History" />

            <div className="flex h-full flex-1 flex-col gap-6 overflow-x-auto p-4 md:p-8">
                <div className="flex items-center gap-4">
                    <Link
                        href={dashboard()}
                        className="rounded-full p-2 transition-colors hover:bg-muted"
                    >
                        <ArrowLeft className="h-5 w-5 text-muted-foreground" />
                    </Link>
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight text-foreground">
                            Transaction History
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            All your recent savings deposits and loan
                            repayments.
                        </p>
                    </div>
                </div>

                <div className="mt-4 overflow-hidden rounded-2xl border border-border/60 bg-card shadow-sm">
                    {transactions && transactions.length > 0 ? (
                        <div className="divide-y divide-border/50">
                            {transactions.map((tx: any) => (
                                <div
                                    key={tx.id}
                                    className="flex items-center justify-between p-4 transition-colors hover:bg-muted/30 sm:p-6"
                                >
                                    <div className="flex items-center gap-4">
                                        <div
                                            className={`rounded-full p-3 ${tx.type === 'savings' ? 'bg-primary/10 text-primary' : 'bg-blue-500/10 text-blue-500'}`}
                                        >
                                            {tx.type === 'savings' ? (
                                                <PiggyBank className="h-6 w-6" />
                                            ) : (
                                                <Wallet className="h-6 w-6" />
                                            )}
                                        </div>
                                        <div>
                                            <p className="text-base font-semibold text-foreground sm:text-lg">
                                                {tx.description}
                                            </p>
                                            <p className="text-sm text-muted-foreground">
                                                {tx.date}
                                            </p>
                                        </div>
                                    </div>
                                    <div className="text-right">
                                        <p className="font-mono text-base font-bold text-foreground sm:text-lg">
                                            {formatCurrency(tx.amount)}
                                        </p>
                                        <span className="rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-medium text-emerald-600 capitalize dark:bg-emerald-900/30 dark:text-emerald-400">
                                            {tx.status}
                                        </span>
                                    </div>
                                </div>
                            ))}
                        </div>
                    ) : (
                        <div className="p-12 text-center">
                            <p className="text-muted-foreground">
                                No transactions found.
                            </p>
                        </div>
                    )}
                </div>
            </div>
        </>
    );
}

Transactions.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Transactions', href: '' },
    ],
};
