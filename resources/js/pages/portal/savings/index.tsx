import React, { useState } from 'react';
import { Head, useForm, Link } from '@inertiajs/react';
import { Card, CardContent, CardHeader, CardTitle, CardFooter } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { PiggyBank, Plus, ArrowUpRight } from 'lucide-react';
import InputError from '@/components/input-error';

interface SavingsPlan {
    id: string;
    name: string;
    type: string;
    interest_rate: string;
    minimum_balance: string;
}

interface Account {
    id: string;
    balance: string;
    status: string;
    target_amount: string | null;
    maturity_date: string | null;
    savings_plan: SavingsPlan;
    recurring_debits?: any[];
}

interface Props {
    accounts: Account[];
    plans: SavingsPlan[];
}

export default function PortalSavingsIndex({ accounts, plans }: Props) {
    const { data: createData, setData: setCreateData, post: postCreate, processing: createProcessing, errors: createErrors, reset: resetCreate } = useForm({
        savings_plan_id: '',
        target_amount: '',
        maturity_date: '',
        recurring_amount: '',
        recurring_frequency: '',
    });

    const [depositAccountId, setDepositAccountId] = useState<string>('');
    const { data: depositData, setData: setDepositData, post: postDeposit, processing: depositProcessing, errors: depositErrors, reset: resetDeposit } = useForm({
        amount: '',
    });

    const [commitmentAccountId, setCommitmentAccountId] = useState<string>('');
    const { data: commitmentData, setData: setCommitmentData, post: postCommitment, processing: commitmentProcessing, errors: commitmentErrors, reset: resetCommitment } = useForm({
        amount: '',
    });

    const formatCurrency = (amount: number | string) => {
        return new Intl.NumberFormat('en-NG', { style: 'currency', currency: 'NGN' }).format(Number(amount));
    };

    const submitCreate = (e: React.FormEvent) => {
        e.preventDefault();
        postCreate('/portal/savings/accounts', {
            onSuccess: () => resetCreate()
        });
    };

    const submitDeposit = (e: React.FormEvent) => {
        e.preventDefault();
        postDeposit(`/portal/savings/${depositAccountId}/deposit`, {
            onSuccess: () => {
                resetDeposit();
                setDepositAccountId('');
            }
        });
    };

    const submitCommitment = (e: React.FormEvent) => {
        e.preventDefault();
        postCommitment(`/portal/savings/${commitmentAccountId}/commitment`, {
            onSuccess: () => {
                resetCommitment();
                setCommitmentAccountId('');
            }
        });
    };

    return (
        <>
            <Head title="My Savings" />
            
            <div className="flex h-full flex-1 flex-col gap-6 overflow-x-auto p-4 md:p-8">
                <div className="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
                    <div>
                        <h1 className="text-2xl md:text-3xl font-bold text-foreground tracking-tight">My Savings</h1>
                        <p className="text-muted-foreground mt-1">Manage your savings plans and contributions</p>
                    </div>

                    <Dialog>
                        <DialogTrigger asChild>
                            <Button className="shadow-sm hover:shadow transition-shadow">
                                <Plus className="mr-2 h-4 w-4" /> Open New Plan
                            </Button>
                        </DialogTrigger>
                        <DialogContent className="sm:max-w-[425px]">
                            <DialogHeader>
                                <DialogTitle>Open Savings Plan</DialogTitle>
                            </DialogHeader>
                            <form onSubmit={submitCreate} className="space-y-4">
                                <div className="space-y-2">
                                    <Label>Select Plan</Label>
                                    <Select value={createData.savings_plan_id} onValueChange={v => setCreateData('savings_plan_id', v)}>
                                        <SelectTrigger>
                                            <SelectValue placeholder="Choose a plan" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {plans.map(p => (
                                                <SelectItem key={p.id} value={p.id}>{p.name} ({p.interest_rate}% p.a.)</SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={createErrors.savings_plan_id} />
                                </div>

                                <div className="space-y-2">
                                    <Label>Target Amount (Optional)</Label>
                                    <Input type="number" value={createData.target_amount} onChange={e => setCreateData('target_amount', e.target.value)} />
                                </div>

                                <div className="space-y-2">
                                    <Label>Maturity Date (Optional)</Label>
                                    <Input type="date" value={createData.maturity_date} onChange={e => setCreateData('maturity_date', e.target.value)} />
                                </div>
                                
                                <div className="border-t pt-4 mt-4">
                                    <h4 className="font-medium text-sm mb-2 text-foreground">Automate Savings (Optional)</h4>
                                    <div className="grid grid-cols-2 gap-4">
                                        <div className="space-y-2">
                                            <Label>Amount</Label>
                                            <Input type="number" value={createData.recurring_amount} onChange={e => setCreateData('recurring_amount', e.target.value)} />
                                        </div>
                                        <div className="space-y-2">
                                            <Label>Frequency</Label>
                                            <Select value={createData.recurring_frequency} onValueChange={v => setCreateData('recurring_frequency', v)}>
                                                <SelectTrigger>
                                                    <SelectValue placeholder="Frequency" />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    <SelectItem value="daily">Daily</SelectItem>
                                                    <SelectItem value="weekly">Weekly</SelectItem>
                                                    <SelectItem value="monthly">Monthly</SelectItem>
                                                </SelectContent>
                                            </Select>
                                        </div>
                                    </div>
                                </div>

                                <Button type="submit" className="w-full mt-4" disabled={createProcessing}>Create Account</Button>
                            </form>
                        </DialogContent>
                    </Dialog>
                </div>

                {accounts.length === 0 ? (
                    <div className="bg-card dark:bg-card/50 p-12 text-center rounded-2xl shadow-sm border border-border mt-4 transition-all hover:shadow-md">
                        <div className="bg-muted w-20 h-20 rounded-full flex items-center justify-center mx-auto mb-6">
                            <PiggyBank className="h-10 w-10 text-muted-foreground" />
                        </div>
                        <h3 className="text-xl font-semibold text-foreground">No active savings plans</h3>
                        <p className="text-muted-foreground mt-2 max-w-sm mx-auto">Open a savings plan to start growing your wealth and earning interest on your deposits.</p>
                    </div>
                ) : (
                    <div className="grid gap-6 md:grid-cols-2 lg:grid-cols-3 mt-4">
                        {accounts.map(account => (
                            <Card key={account.id} className="overflow-hidden border-border/60 hover:border-border transition-all duration-300 hover:shadow-lg group">
                                <div className="bg-gradient-to-br from-emerald-500 to-teal-600 dark:from-emerald-600 dark:to-teal-800 p-6 text-white relative">
                                    <div className="absolute top-0 right-0 p-4 opacity-10 group-hover:opacity-20 transition-opacity">
                                        <PiggyBank className="w-24 h-24 transform translate-x-4 -translate-y-4" />
                                    </div>
                                    <div className="relative z-10">
                                        <div className="flex justify-between items-start mb-4">
                                            <div>
                                                <p className="text-emerald-50 dark:text-emerald-100/80 text-sm font-medium tracking-wide uppercase">{account.savings_plan.name}</p>
                                                <h3 className="text-2xl md:text-3xl font-bold mt-1 tracking-tight truncate max-w-full" title={formatCurrency(account.balance)}>{formatCurrency(account.balance)}</h3>
                                            </div>
                                        </div>
                                        <div className="flex flex-wrap gap-3 text-xs font-medium text-emerald-100/90 bg-black/10 p-2.5 rounded-lg backdrop-blur-sm">
                                            {account.target_amount && (
                                                <div>Target: {formatCurrency(account.target_amount)}</div>
                                            )}
                                            {account.maturity_date && (
                                                <div>Maturity: {new Date(account.maturity_date).toLocaleDateString()}</div>
                                            )}
                                            {account.recurring_debits?.[0] && account.recurring_debits[0].amount > 0 && (
                                                <div>Commitment: {formatCurrency(account.recurring_debits[0].amount)}/mo</div>
                                            )}
                                            {!account.target_amount && !account.maturity_date && (
                                                <div>Flexible Savings</div>
                                            )}
                                        </div>
                                    </div>
                                </div>
                                <CardFooter className="bg-card p-4 justify-end gap-2 flex-wrap border-t border-border/50">
                                    <Link 
                                        href={`/portal/savings/${account.id}`} 
                                        className="inline-flex items-center justify-center whitespace-nowrap rounded-md text-sm font-medium ring-offset-background transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:pointer-events-none disabled:opacity-50 border border-input bg-background hover:bg-accent hover:text-accent-foreground h-9 px-3"
                                    >
                                        View Details
                                    </Link>
                                    <Dialog open={commitmentAccountId === account.id} onOpenChange={(open) => !open && setCommitmentAccountId('')}>
                                        <DialogTrigger asChild>
                                            <Button variant="outline" size="sm" onClick={() => {
                                                setCommitmentAccountId(account.id);
                                                setCommitmentData('amount', account.recurring_debits?.[0]?.amount || '');
                                            }} className="hover:bg-primary/5 hover:text-primary transition-colors">
                                                Update Commitment
                                            </Button>
                                        </DialogTrigger>
                                        <DialogContent>
                                            <DialogHeader>
                                                <DialogTitle>Update Monthly Commitment for {account.savings_plan.name}</DialogTitle>
                                            </DialogHeader>
                                            <form onSubmit={submitCommitment} className="space-y-4 mt-2">
                                                <div className="space-y-2">
                                                    <Label>New Monthly Amount</Label>
                                                    <Input type="number" step="0.01" value={commitmentData.amount} onChange={e => setCommitmentData('amount', e.target.value)} placeholder="e.g. 5000" />
                                                    <InputError message={commitmentErrors.amount} />
                                                </div>
                                                <Button type="submit" className="w-full" disabled={commitmentProcessing}>Save Commitment</Button>
                                            </form>
                                        </DialogContent>
                                    </Dialog>

                                    <Dialog open={depositAccountId === account.id} onOpenChange={(open) => !open && setDepositAccountId('')}>
                                        <DialogTrigger asChild>
                                            <Button variant="outline" size="sm" onClick={() => setDepositAccountId(account.id)} className="hover:bg-primary/5 hover:text-primary transition-colors">
                                                <ArrowUpRight className="mr-2 h-4 w-4" /> Quick Deposit
                                            </Button>
                                        </DialogTrigger>
                                        <a 
                                            href={`/portal/savings/${account.id}/statement`} 
                                            target="_blank" 
                                            className="inline-flex items-center justify-center whitespace-nowrap rounded-md text-sm font-medium ring-offset-background transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:pointer-events-none disabled:opacity-50 border border-input bg-background hover:bg-accent hover:text-accent-foreground h-9 px-3"
                                        >
                                            Statement
                                        </a>
                                        <DialogContent>
                                            <DialogHeader>
                                                <DialogTitle>Deposit to {account.savings_plan.name}</DialogTitle>
                                            </DialogHeader>
                                            <form onSubmit={submitDeposit} className="space-y-4 mt-2">
                                                <div className="space-y-2">
                                                    <Label>Amount to Deposit</Label>
                                                    <Input type="number" step="0.01" value={depositData.amount} onChange={e => setDepositData('amount', e.target.value)} placeholder="e.g. 5000" />
                                                    <InputError message={depositErrors.amount} />
                                                </div>
                                                <Button type="submit" className="w-full" disabled={depositProcessing}>Confirm Deposit</Button>
                                            </form>
                                        </DialogContent>
                                    </Dialog>
                                </CardFooter>
                            </Card>
                        ))}
                    </div>
                )}
            </div>
        </>
    );
}

PortalSavingsIndex.layout = {
    breadcrumbs: [
        {
            title: 'My Savings',
            href: '/portal/savings',
        },
    ],
};
