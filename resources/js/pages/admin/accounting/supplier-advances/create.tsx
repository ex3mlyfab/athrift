import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Info, WalletCards } from 'lucide-react';
import { useState } from 'react';
import {
    index,
    store,
} from '@/actions/App/Http/Controllers/Admin/Accounting/SupplierAdvanceController';
import InputError from '@/components/input-error';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import AdminLayout from '@/layouts/AdminLayout';

interface Account {
    id: string;
    code: string;
    name: string;
}

interface Props {
    suppliers: { id: string; name: string }[];
    accounts: Account[];
}

export default function SupplierAdvanceCreate({ suppliers, accounts }: Props) {
    const [idempotencyKey] = useState(() => crypto.randomUUID());
    const { data, setData, post, processing, errors } = useForm({
        idempotency_key: idempotencyKey,
        supplier_id: '',
        account_id: '',
        amount: '',
        payment_date: new Date().toISOString().slice(0, 10),
        description: '',
    });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        post(store.url());
    };

    return (
        <>
            <Head title="Record Supplier Advance — Accounting" />
            <div className="dashboard-body mx-auto max-w-5xl space-y-6">
                <Link
                    href={index.url()}
                    className="inline-flex items-center gap-2 text-sm font-semibold text-indigo-700 hover:underline dark:text-indigo-400"
                >
                    <ArrowLeft className="h-4 w-4" /> Back to supplier advances
                </Link>

                <div>
                    <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                        Record a supplier advance
                    </h1>
                    <p className="mt-2 text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                        Save a prepayment for independent approval. Nothing
                        reaches the ledger until a different administrator
                        approves it.
                    </p>
                </div>

                <Alert>
                    <WalletCards className="h-4 w-4" />
                    <AlertTitle>Separate from accounts payable</AlertTitle>
                    <AlertDescription>
                        Approval debits Supplier Advances and credits the
                        selected cash account. Applying the advance later clears
                        a named payable without moving cash again.
                    </AlertDescription>
                </Alert>

                <form
                    onSubmit={submit}
                    className="space-y-7 rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-700 dark:bg-slate-900"
                >
                    <div className="grid gap-5 md:grid-cols-2">
                        <div className="space-y-2">
                            <Label htmlFor="supplier_id">
                                Active supplier *
                            </Label>
                            <Select
                                value={data.supplier_id || undefined}
                                onValueChange={(value) =>
                                    setData('supplier_id', value)
                                }
                            >
                                <SelectTrigger id="supplier_id">
                                    <SelectValue placeholder="Choose supplier" />
                                </SelectTrigger>
                                <SelectContent>
                                    {suppliers.map((supplier) => (
                                        <SelectItem
                                            key={supplier.id}
                                            value={supplier.id}
                                        >
                                            {supplier.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={errors.supplier_id} />
                        </div>
                        <div className="space-y-2">
                            <Label htmlFor="account_id">
                                Payment account *
                            </Label>
                            <Select
                                value={data.account_id || undefined}
                                onValueChange={(value) =>
                                    setData('account_id', value)
                                }
                            >
                                <SelectTrigger id="account_id">
                                    <SelectValue placeholder="Choose bank or cash" />
                                </SelectTrigger>
                                <SelectContent>
                                    {accounts.map((account) => (
                                        <SelectItem
                                            key={account.id}
                                            value={account.id}
                                        >
                                            {account.code} · {account.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={errors.account_id} />
                        </div>
                        <div className="space-y-2">
                            <Label htmlFor="amount">Amount (NGN) *</Label>
                            <Input
                                id="amount"
                                inputMode="decimal"
                                value={data.amount}
                                onChange={(event) =>
                                    setData('amount', event.target.value)
                                }
                                placeholder="0.00"
                                required
                            />
                            <p className="text-xs text-slate-500 dark:text-slate-400">
                                Positive amount, up to four decimal places.
                            </p>
                            <InputError message={errors.amount} />
                        </div>
                        <div className="space-y-2">
                            <Label htmlFor="payment_date">Payment date *</Label>
                            <Input
                                id="payment_date"
                                type="date"
                                value={data.payment_date}
                                onChange={(event) =>
                                    setData('payment_date', event.target.value)
                                }
                                required
                            />
                            <InputError message={errors.payment_date} />
                        </div>
                        <div className="space-y-2 md:col-span-2">
                            <Label htmlFor="description">
                                Purpose / description *
                            </Label>
                            <Textarea
                                id="description"
                                rows={4}
                                maxLength={5000}
                                value={data.description}
                                onChange={(event) =>
                                    setData('description', event.target.value)
                                }
                                placeholder="Why is this supplier being prepaid?"
                                required
                            />
                            <InputError message={errors.description} />
                        </div>
                    </div>

                    {(errors as Record<string, string | undefined>).error && (
                        <Alert variant="destructive">
                            <Info className="h-4 w-4" />
                            <AlertTitle>Advance not saved</AlertTitle>
                            <AlertDescription>
                                {
                                    (
                                        errors as Record<
                                            string,
                                            string | undefined
                                        >
                                    ).error
                                }
                            </AlertDescription>
                        </Alert>
                    )}

                    <div className="flex flex-wrap justify-end gap-3 border-t border-slate-200 pt-6 dark:border-slate-700">
                        <Button asChild variant="outline">
                            <Link href={index.url()}>Cancel</Link>
                        </Button>
                        <Button
                            type="submit"
                            disabled={processing}
                            size="lg"
                            className="font-semibold"
                        >
                            {processing ? 'Saving…' : 'Save draft'}
                        </Button>
                    </div>
                </form>
            </div>
        </>
    );
}

SupplierAdvanceCreate.layout = (page: React.ReactNode) => (
    <AdminLayout title="Record Supplier Advance">{page}</AdminLayout>
);
