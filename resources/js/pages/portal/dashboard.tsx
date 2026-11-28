import { Head, Link } from '@inertiajs/react';
import { motion } from 'framer-motion';
import type { Variants } from 'framer-motion';
import {
    AlertCircle,
    CheckCircle,
    Clock,
    Wallet,
    PiggyBank,
    TrendingUp,
} from 'lucide-react';
import { dashboard } from '@/routes/portal';

const containerVariants: Variants = {
    hidden: { opacity: 0 },
    show: {
        opacity: 1,
        transition: {
            staggerChildren: 0.1,
        },
    },
};

const itemVariants: Variants = {
    hidden: { opacity: 0, y: 20 },
    show: {
        opacity: 1,
        y: 0,
        transition: { type: 'spring', stiffness: 300, damping: 24 },
    },
};

interface DashboardStats {
    total_savings: number;
    active_loans: number;
    wallet_balance: number;
}

export default function Dashboard({
    auth,
    stats,
}: {
    auth: any;
    stats: DashboardStats;
}) {
    const kycStatus = auth.user.profile?.kyc_status || 'pending';

    return (
        <>
            <Head title="Dashboard" />

            <motion.div
                className="flex h-full flex-1 flex-col gap-6 overflow-x-auto p-4 md:p-8"
                variants={containerVariants}
                initial="hidden"
                animate="show"
            >
                <motion.div
                    variants={itemVariants}
                    className="flex items-center justify-between"
                >
                    <h1 className="text-2xl font-bold tracking-tight text-foreground md:text-3xl">
                        Welcome back, {auth.user.name.split(' ')[0]}
                    </h1>
                </motion.div>

                {/* KYC Banners */}
                {kycStatus === 'pending' && (
                    <motion.div
                        variants={itemVariants}
                        whileHover={{ scale: 1.01 }}
                        className="relative flex flex-col items-center justify-between gap-6 overflow-hidden rounded-2xl border border-amber-200 bg-amber-100/50 p-6 transition-all hover:shadow-md md:flex-row dark:border-amber-900/50 dark:bg-amber-900/20"
                    >
                        <div className="absolute top-0 right-0 -mt-4 -mr-4 h-24 w-24 rounded-full bg-amber-500/10 blur-2xl"></div>
                        <div className="relative z-10 flex items-start gap-4 md:items-center">
                            <div className="flex-shrink-0 rounded-full bg-amber-200/50 p-3 dark:bg-amber-800/50">
                                <AlertCircle className="h-6 w-6 text-amber-700 dark:text-amber-400" />
                            </div>
                            <div>
                                <h3 className="text-lg font-semibold text-amber-900 dark:text-amber-300">
                                    Complete Your Profile
                                </h3>
                                <p className="mt-1 text-sm text-amber-700 dark:text-amber-400/80">
                                    Please submit your KYC documents to unlock
                                    all cooperative features and activate your
                                    wallet.
                                </p>
                            </div>
                        </div>
                        <Link
                            href="/portal/kyc"
                            className="relative z-10 rounded-xl bg-amber-600 px-6 py-2.5 font-medium whitespace-nowrap text-white shadow-sm transition-all hover:bg-amber-700 hover:shadow active:scale-95 dark:bg-amber-500 dark:hover:bg-amber-600"
                        >
                            Complete KYC
                        </Link>
                    </motion.div>
                )}

                {kycStatus === 'submitted' && (
                    <motion.div
                        variants={itemVariants}
                        className="flex flex-col items-center gap-4 rounded-2xl border border-blue-200 bg-blue-50 p-6 md:flex-row dark:border-blue-900/50 dark:bg-blue-900/20"
                    >
                        <div className="flex-shrink-0 rounded-full bg-blue-200/50 p-3 dark:bg-blue-800/50">
                            <Clock className="h-6 w-6 text-blue-700 dark:text-blue-400" />
                        </div>
                        <div>
                            <h3 className="text-lg font-semibold text-blue-900 dark:text-blue-300">
                                KYC Under Review
                            </h3>
                            <p className="mt-1 text-sm text-blue-700 dark:text-blue-400/80">
                                Your documents have been submitted and are
                                pending verification. We'll notify you soon.
                            </p>
                        </div>
                    </motion.div>
                )}

                {kycStatus === 'rejected' && (
                    <motion.div
                        variants={itemVariants}
                        className="flex flex-col items-center justify-between gap-6 rounded-2xl border border-red-200 bg-red-50 p-6 md:flex-row dark:border-red-900/50 dark:bg-red-900/20"
                    >
                        <div className="flex items-start gap-4 md:items-center">
                            <div className="flex-shrink-0 rounded-full bg-red-200/50 p-3 dark:bg-red-800/50">
                                <AlertCircle className="h-6 w-6 text-red-700 dark:text-red-400" />
                            </div>
                            <div>
                                <h3 className="text-lg font-semibold text-red-900 dark:text-red-300">
                                    KYC Rejected
                                </h3>
                                <p className="mt-1 text-sm text-red-700 dark:text-red-400/80">
                                    Your previous submission was rejected.
                                    Please review our guidelines and resubmit.
                                </p>
                            </div>
                        </div>
                        <Link
                            href="/portal/kyc"
                            className="rounded-xl bg-red-600 px-6 py-2.5 font-medium whitespace-nowrap text-white shadow-sm transition-all hover:bg-red-700 hover:shadow active:scale-95"
                        >
                            Resubmit KYC
                        </Link>
                    </motion.div>
                )}

                {kycStatus === 'verified' && (
                    <motion.div
                        variants={itemVariants}
                        className="flex flex-col items-center gap-4 rounded-2xl border border-emerald-200 bg-emerald-50 p-6 md:flex-row dark:border-emerald-900/50 dark:bg-emerald-900/20"
                    >
                        <div className="flex-shrink-0 rounded-full bg-emerald-200/50 p-3 dark:bg-emerald-800/50">
                            <CheckCircle className="h-6 w-6 text-emerald-700 dark:text-emerald-400" />
                        </div>
                        <div>
                            <h3 className="text-lg font-semibold text-emerald-900 dark:text-emerald-300">
                                Account Verified
                            </h3>
                            <p className="mt-1 text-sm text-emerald-700 dark:text-emerald-400/80">
                                Your account is fully verified. You have full
                                access to all features.
                            </p>
                        </div>
                    </motion.div>
                )}

                {/* Dashboard Metrics Grid */}
                <div className="mt-2 grid grid-cols-1 gap-6 md:grid-cols-2">
                    <motion.div
                        variants={itemVariants}
                        whileHover={{ y: -5 }}
                        className="group relative overflow-hidden rounded-2xl border border-border/60 bg-card/80 p-6 shadow-sm backdrop-blur-xl transition-all duration-300 hover:border-border hover:shadow-xl"
                    >
                        <div className="absolute top-0 right-0 transform p-6 opacity-10 transition-opacity duration-500 group-hover:translate-x-2 group-hover:-translate-y-2 group-hover:scale-110 group-hover:opacity-20">
                            <PiggyBank className="h-16 w-16 text-primary" />
                        </div>
                        <div className="relative z-10">
                            <div className="mb-3 flex items-center gap-3">
                                <div className="rounded-lg bg-primary/10 p-2">
                                    <PiggyBank className="h-5 w-5 text-primary" />
                                </div>
                                <h4 className="text-sm font-medium tracking-wider text-muted-foreground uppercase">
                                    Total Savings
                                </h4>
                            </div>
                            <p className="text-3xl font-bold tracking-tight text-foreground">
                                {new Intl.NumberFormat('en-NG', {
                                    style: 'currency',
                                    currency: 'NGN',
                                }).format(Number(stats.total_savings || 0))}
                            </p>
                        </div>
                    </motion.div>

                    <motion.div
                        variants={itemVariants}
                        whileHover={{ y: -5 }}
                        className="group relative overflow-hidden rounded-2xl border border-border/60 bg-card/80 p-6 shadow-sm backdrop-blur-xl transition-all duration-300 hover:border-border hover:shadow-xl"
                    >
                        <div className="absolute top-0 right-0 transform p-6 opacity-10 transition-opacity duration-500 group-hover:translate-x-2 group-hover:-translate-y-2 group-hover:scale-110 group-hover:opacity-20">
                            <TrendingUp className="h-16 w-16 text-blue-500" />
                        </div>
                        <div className="relative z-10">
                            <div className="mb-3 flex items-center gap-3">
                                <div className="rounded-lg bg-blue-500/10 p-2">
                                    <TrendingUp className="h-5 w-5 text-blue-500" />
                                </div>
                                <h4 className="text-sm font-medium tracking-wider text-muted-foreground uppercase">
                                    Active Loans Balance
                                </h4>
                            </div>
                            <p className="text-3xl font-bold tracking-tight text-foreground">
                                {new Intl.NumberFormat('en-NG', {
                                    style: 'currency',
                                    currency: 'NGN',
                                }).format(Number(stats.active_loans || 0))}
                            </p>
                        </div>
                    </motion.div>
                </div>

                {/* Recent Transactions */}
                <motion.div variants={itemVariants} className="mt-8">
                    <div className="mb-4 flex items-center justify-between">
                        <h2 className="text-xl font-bold tracking-tight text-foreground">
                            Recent Transactions
                        </h2>
                        <Link
                            href="/portal/transactions"
                            className="text-sm font-medium text-primary transition-colors hover:text-primary/80"
                        >
                            View All &rarr;
                        </Link>
                    </div>

                    <div className="overflow-hidden rounded-2xl border border-border/60 bg-card shadow-sm">
                        {auth.transactions && auth.transactions.length > 0 ? (
                            <div className="divide-y divide-border/50">
                                {auth.transactions.map(
                                    (tx: any, index: number) => (
                                        <motion.div
                                            key={tx.id}
                                            initial={{ opacity: 0, x: -10 }}
                                            animate={{ opacity: 1, x: 0 }}
                                            transition={{ delay: 0.1 * index }}
                                            className="flex items-center justify-between p-4 transition-colors hover:bg-muted/30"
                                        >
                                            <div className="flex items-center gap-4">
                                                <div
                                                    className={`rounded-full p-2 ${tx.type === 'savings' ? 'bg-primary/10 text-primary' : 'bg-blue-500/10 text-blue-500'}`}
                                                >
                                                    {tx.type === 'savings' ? (
                                                        <PiggyBank className="h-5 w-5" />
                                                    ) : (
                                                        <Wallet className="h-5 w-5" />
                                                    )}
                                                </div>
                                                <div>
                                                    <p className="font-semibold text-foreground">
                                                        {tx.description}
                                                    </p>
                                                    <p className="text-xs text-muted-foreground">
                                                        {tx.date}
                                                    </p>
                                                </div>
                                            </div>
                                            <div className="text-right">
                                                <p className="font-mono font-semibold text-foreground">
                                                    {new Intl.NumberFormat(
                                                        'en-NG',
                                                        {
                                                            style: 'currency',
                                                            currency: 'NGN',
                                                        },
                                                    ).format(Number(tx.amount))}
                                                </p>
                                                <span className="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-600 capitalize dark:bg-emerald-900/30 dark:text-emerald-400">
                                                    {tx.status}
                                                </span>
                                            </div>
                                        </motion.div>
                                    ),
                                )}
                            </div>
                        ) : (
                            <div className="p-8 text-center">
                                <p className="text-muted-foreground">
                                    No recent transactions found.
                                </p>
                            </div>
                        )}
                    </div>
                </motion.div>
            </motion.div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
    ],
};
