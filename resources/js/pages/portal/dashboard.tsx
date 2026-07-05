import { Head, Link } from '@inertiajs/react';
import { AlertCircle, CheckCircle, Clock, Wallet, PiggyBank, TrendingUp } from 'lucide-react';
import { dashboard } from '@/routes/portal';
import { motion } from 'framer-motion';

const containerVariants = {
    hidden: { opacity: 0 },
    show: {
        opacity: 1,
        transition: {
            staggerChildren: 0.1
        }
    }
};

const itemVariants = {
    hidden: { opacity: 0, y: 20 },
    show: { opacity: 1, y: 0, transition: { type: 'spring', stiffness: 300, damping: 24 } }
};

export default function Dashboard({ auth }: { auth: any }) {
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
                <motion.div variants={itemVariants} className="flex items-center justify-between">
                    <h1 className="text-2xl md:text-3xl font-bold text-foreground tracking-tight">
                        Welcome back, {auth.user.name.split(' ')[0]}
                    </h1>
                </motion.div>

                {/* KYC Banners */}
                {kycStatus === 'pending' && (
                    <motion.div 
                        variants={itemVariants}
                        whileHover={{ scale: 1.01 }}
                        className="relative overflow-hidden bg-amber-100/50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-900/50 rounded-2xl p-6 flex flex-col md:flex-row items-center justify-between gap-6 transition-all hover:shadow-md"
                    >
                        <div className="absolute top-0 right-0 -mt-4 -mr-4 w-24 h-24 bg-amber-500/10 rounded-full blur-2xl"></div>
                        <div className="flex items-start md:items-center gap-4 relative z-10">
                            <div className="p-3 bg-amber-200/50 dark:bg-amber-800/50 rounded-full flex-shrink-0">
                                <AlertCircle className="text-amber-700 dark:text-amber-400 w-6 h-6" />
                            </div>
                            <div>
                                <h3 className="text-amber-900 dark:text-amber-300 font-semibold text-lg">Complete Your Profile</h3>
                                <p className="text-amber-700 dark:text-amber-400/80 text-sm mt-1">Please submit your KYC documents to unlock all cooperative features and activate your wallet.</p>
                            </div>
                        </div>
                        <Link 
                            href="/portal/kyc" 
                            className="relative z-10 bg-amber-600 hover:bg-amber-700 dark:bg-amber-500 dark:hover:bg-amber-600 text-white shadow-sm hover:shadow px-6 py-2.5 rounded-xl font-medium transition-all whitespace-nowrap active:scale-95"
                        >
                            Complete KYC
                        </Link>
                    </motion.div>
                )}

                {kycStatus === 'submitted' && (
                    <motion.div variants={itemVariants} className="bg-blue-50 dark:bg-blue-900/20 border border-blue-200 dark:border-blue-900/50 rounded-2xl p-6 flex flex-col md:flex-row items-center gap-4">
                        <div className="p-3 bg-blue-200/50 dark:bg-blue-800/50 rounded-full flex-shrink-0">
                            <Clock className="text-blue-700 dark:text-blue-400 w-6 h-6" />
                        </div>
                        <div>
                            <h3 className="text-blue-900 dark:text-blue-300 font-semibold text-lg">KYC Under Review</h3>
                            <p className="text-blue-700 dark:text-blue-400/80 text-sm mt-1">Your documents have been submitted and are pending verification. We'll notify you soon.</p>
                        </div>
                    </motion.div>
                )}

                {kycStatus === 'rejected' && (
                    <motion.div variants={itemVariants} className="bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-900/50 rounded-2xl p-6 flex flex-col md:flex-row items-center justify-between gap-6">
                        <div className="flex items-start md:items-center gap-4">
                            <div className="p-3 bg-red-200/50 dark:bg-red-800/50 rounded-full flex-shrink-0">
                                <AlertCircle className="text-red-700 dark:text-red-400 w-6 h-6" />
                            </div>
                            <div>
                                <h3 className="text-red-900 dark:text-red-300 font-semibold text-lg">KYC Rejected</h3>
                                <p className="text-red-700 dark:text-red-400/80 text-sm mt-1">Your previous submission was rejected. Please review our guidelines and resubmit.</p>
                            </div>
                        </div>
                        <Link 
                            href="/portal/kyc" 
                            className="bg-red-600 hover:bg-red-700 text-white shadow-sm hover:shadow px-6 py-2.5 rounded-xl font-medium transition-all whitespace-nowrap active:scale-95"
                        >
                            Resubmit KYC
                        </Link>
                    </motion.div>
                )}

                {kycStatus === 'verified' && (
                    <motion.div variants={itemVariants} className="bg-emerald-50 dark:bg-emerald-900/20 border border-emerald-200 dark:border-emerald-900/50 rounded-2xl p-6 flex flex-col md:flex-row items-center gap-4">
                        <div className="p-3 bg-emerald-200/50 dark:bg-emerald-800/50 rounded-full flex-shrink-0">
                            <CheckCircle className="text-emerald-700 dark:text-emerald-400 w-6 h-6" />
                        </div>
                        <div>
                            <h3 className="text-emerald-900 dark:text-emerald-300 font-semibold text-lg">Account Verified</h3>
                            <p className="text-emerald-700 dark:text-emerald-400/80 text-sm mt-1">Your account is fully verified. You have full access to all features.</p>
                        </div>
                    </motion.div>
                )}

                {/* Dashboard Metrics Grid */}
                <div className="grid grid-cols-1 md:grid-cols-2 gap-6 mt-2">
                    <motion.div 
                        variants={itemVariants}
                        whileHover={{ y: -5 }}
                        className="group bg-card/80 backdrop-blur-xl border border-border/60 hover:border-border rounded-2xl p-6 shadow-sm hover:shadow-xl transition-all duration-300 relative overflow-hidden"
                    >
                        <div className="absolute top-0 right-0 p-6 opacity-10 group-hover:opacity-20 transition-opacity transform group-hover:scale-110 group-hover:-translate-y-2 group-hover:translate-x-2 duration-500">
                            <PiggyBank className="w-16 h-16 text-primary" />
                        </div>
                        <div className="relative z-10">
                            <div className="flex items-center gap-3 mb-3">
                                <div className="p-2 bg-primary/10 rounded-lg">
                                    <PiggyBank className="w-5 h-5 text-primary" />
                                </div>
                                <h4 className="text-sm font-medium text-muted-foreground uppercase tracking-wider">Total Savings</h4>
                            </div>
                            <p className="text-3xl font-bold text-foreground tracking-tight">
                                {new Intl.NumberFormat('en-NG', { style: 'currency', currency: 'NGN' }).format(Number(auth.stats?.total_savings || 0))}
                            </p>
                        </div>
                    </motion.div>

                    <motion.div 
                        variants={itemVariants}
                        whileHover={{ y: -5 }}
                        className="group bg-card/80 backdrop-blur-xl border border-border/60 hover:border-border rounded-2xl p-6 shadow-sm hover:shadow-xl transition-all duration-300 relative overflow-hidden"
                    >
                        <div className="absolute top-0 right-0 p-6 opacity-10 group-hover:opacity-20 transition-opacity transform group-hover:scale-110 group-hover:-translate-y-2 group-hover:translate-x-2 duration-500">
                            <TrendingUp className="w-16 h-16 text-blue-500" />
                        </div>
                        <div className="relative z-10">
                            <div className="flex items-center gap-3 mb-3">
                                <div className="p-2 bg-blue-500/10 rounded-lg">
                                    <TrendingUp className="w-5 h-5 text-blue-500" />
                                </div>
                                <h4 className="text-sm font-medium text-muted-foreground uppercase tracking-wider">Active Loans Balance</h4>
                            </div>
                            <p className="text-3xl font-bold text-foreground tracking-tight">
                                {new Intl.NumberFormat('en-NG', { style: 'currency', currency: 'NGN' }).format(Number(auth.stats?.active_loans || 0))}
                            </p>
                        </div>
                    </motion.div>
                </div>

                {/* Recent Transactions */}
                <motion.div variants={itemVariants} className="mt-8">
                    <div className="flex items-center justify-between mb-4">
                        <h2 className="text-xl font-bold text-foreground tracking-tight">Recent Transactions</h2>
                        <Link href="/portal/transactions" className="text-primary hover:text-primary/80 font-medium text-sm transition-colors">
                            View All &rarr;
                        </Link>
                    </div>
                    
                    <div className="bg-card border border-border/60 rounded-2xl overflow-hidden shadow-sm">
                        {auth.transactions && auth.transactions.length > 0 ? (
                            <div className="divide-y divide-border/50">
                                {auth.transactions.map((tx: any, index: number) => (
                                    <motion.div 
                                        key={tx.id} 
                                        initial={{ opacity: 0, x: -10 }}
                                        animate={{ opacity: 1, x: 0 }}
                                        transition={{ delay: 0.1 * index }}
                                        className="p-4 flex items-center justify-between hover:bg-muted/30 transition-colors"
                                    >
                                        <div className="flex items-center gap-4">
                                            <div className={`p-2 rounded-full ${tx.type === 'savings' ? 'bg-primary/10 text-primary' : 'bg-blue-500/10 text-blue-500'}`}>
                                                {tx.type === 'savings' ? <PiggyBank className="w-5 h-5" /> : <Wallet className="w-5 h-5" />}
                                            </div>
                                            <div>
                                                <p className="font-semibold text-foreground">{tx.description}</p>
                                                <p className="text-xs text-muted-foreground">{tx.date}</p>
                                            </div>
                                        </div>
                                        <div className="text-right">
                                            <p className="font-mono font-semibold text-foreground">
                                                {new Intl.NumberFormat('en-NG', { style: 'currency', currency: 'NGN' }).format(Number(tx.amount))}
                                            </p>
                                            <span className="text-xs font-medium text-emerald-600 bg-emerald-100 dark:bg-emerald-900/30 dark:text-emerald-400 px-2 py-0.5 rounded-full capitalize">
                                                {tx.status}
                                            </span>
                                        </div>
                                    </motion.div>
                                ))}
                            </div>
                        ) : (
                            <div className="p-8 text-center">
                                <p className="text-muted-foreground">No recent transactions found.</p>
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
