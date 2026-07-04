import React from 'react';
import { Head, Link } from '@inertiajs/react';
import { PiggyBank, Wallet, ArrowLeft } from 'lucide-react';
import { dashboard } from '@/routes/portal';

export default function Transactions({ transactions }: { transactions: any }) {
    const formatCurrency = (amount: number | string) => {
        return new Intl.NumberFormat('en-NG', { style: 'currency', currency: 'NGN' }).format(Number(amount));
    };

    return (
        <>
            <Head title="Transaction History" />
            
            <div className="flex h-full flex-1 flex-col gap-6 overflow-x-auto p-4 md:p-8">
                <div className="flex items-center gap-4">
                    <Link href={dashboard()} className="p-2 rounded-full hover:bg-muted transition-colors">
                        <ArrowLeft className="w-5 h-5 text-muted-foreground" />
                    </Link>
                    <div>
                        <h1 className="text-2xl font-bold text-foreground tracking-tight">Transaction History</h1>
                        <p className="text-sm text-muted-foreground">All your recent savings deposits and loan repayments.</p>
                    </div>
                </div>

                <div className="bg-card border border-border/60 rounded-2xl overflow-hidden shadow-sm mt-4">
                    {transactions && transactions.length > 0 ? (
                        <div className="divide-y divide-border/50">
                            {transactions.map((tx: any) => (
                                <div key={tx.id} className="p-4 sm:p-6 flex items-center justify-between hover:bg-muted/30 transition-colors">
                                    <div className="flex items-center gap-4">
                                        <div className={`p-3 rounded-full ${tx.type === 'savings' ? 'bg-primary/10 text-primary' : 'bg-blue-500/10 text-blue-500'}`}>
                                            {tx.type === 'savings' ? <PiggyBank className="w-6 h-6" /> : <Wallet className="w-6 h-6" />}
                                        </div>
                                        <div>
                                            <p className="font-semibold text-foreground text-base sm:text-lg">{tx.description}</p>
                                            <p className="text-sm text-muted-foreground">{tx.date}</p>
                                        </div>
                                    </div>
                                    <div className="text-right">
                                        <p className="font-mono font-bold text-foreground text-base sm:text-lg">
                                            {formatCurrency(tx.amount)}
                                        </p>
                                        <span className="text-xs font-medium text-emerald-600 bg-emerald-100 dark:bg-emerald-900/30 dark:text-emerald-400 px-2.5 py-1 rounded-full capitalize">
                                            {tx.status}
                                        </span>
                                    </div>
                                </div>
                            ))}
                        </div>
                    ) : (
                        <div className="p-12 text-center">
                            <p className="text-muted-foreground">No transactions found.</p>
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
