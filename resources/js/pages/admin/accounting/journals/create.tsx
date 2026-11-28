import { Head, useForm, Link } from '@inertiajs/react';
import { Plus, Trash2, ArrowLeft } from 'lucide-react';
import React from 'react';
import InputError from '@/components/input-error';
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
    type: string;
}

interface Props {
    accounts: Account[];
}

export default function CreateJournal({ accounts }: Props) {
    const { data, setData, post, processing, errors } = useForm({
        transaction_date: new Date().toISOString().split('T')[0],
        description: '',
        lines: [
            { account_id: '', type: 'debit', amount: '' },
            { account_id: '', type: 'credit', amount: '' },
        ],
    });

    const addLine = () => {
        setData('lines', [
            ...data.lines,
            { account_id: '', type: 'debit', amount: '' },
        ]);
    };

    const removeLine = (index: number) => {
        const newLines = [...data.lines];
        newLines.splice(index, 1);
        setData('lines', newLines);
    };

    const updateLine = (index: number, field: string, value: string) => {
        const newLines = [...data.lines] as any;
        newLines[index][field] = value;
        setData('lines', newLines);
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post('/admin/accounting/journals');
    };

    const totalDebits = data.lines
        .filter((l) => l.type === 'debit')
        .reduce((acc, l) => acc + (parseFloat(l.amount) || 0), 0);
    const totalCredits = data.lines
        .filter((l) => l.type === 'credit')
        .reduce((acc, l) => acc + (parseFloat(l.amount) || 0), 0);

    return (
        <>
            <Head title="New Journal Entry" />

            <div className="mb-6">
                <Link
                    href="/admin/accounting/journals"
                    className="flex items-center text-sm text-muted-foreground hover:text-primary"
                >
                    <ArrowLeft className="mr-1 h-4 w-4" /> Back to Journals
                </Link>
            </div>

            <div className="mx-auto max-w-4xl rounded-xl border border-gray-100 bg-white p-6 shadow-sm">
                <form onSubmit={submit} className="space-y-6">
                    <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
                        <div className="space-y-2">
                            <Label htmlFor="transaction_date">
                                Transaction Date
                            </Label>
                            <Input
                                id="transaction_date"
                                type="date"
                                value={data.transaction_date}
                                onChange={(e) =>
                                    setData('transaction_date', e.target.value)
                                }
                            />
                            <InputError
                                message={errors.transaction_date}
                                className="mt-2"
                            />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="description">Description</Label>
                            <Textarea
                                id="description"
                                value={data.description}
                                onChange={(e) =>
                                    setData('description', e.target.value)
                                }
                                rows={2}
                            />
                            <InputError
                                message={errors.description}
                                className="mt-2"
                            />
                        </div>
                    </div>

                    <div className="border-t pt-4">
                        <div className="mb-4 flex items-center justify-between">
                            <h3 className="text-lg font-medium">
                                Journal Lines
                            </h3>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={addLine}
                            >
                                <Plus className="mr-2 h-4 w-4" /> Add Line
                            </Button>
                        </div>

                        <InputError
                            message={errors.lines as any}
                            className="mb-4"
                        />

                        <div className="space-y-3">
                            {data.lines.map((line, index) => (
                                <div
                                    key={index}
                                    className="flex items-end gap-4"
                                >
                                    <div className="flex-1 space-y-2">
                                        <Label>Account</Label>
                                        <Select
                                            value={line.account_id}
                                            onValueChange={(v) =>
                                                updateLine(
                                                    index,
                                                    'account_id',
                                                    v,
                                                )
                                            }
                                        >
                                            <SelectTrigger>
                                                <SelectValue placeholder="Select Account" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {accounts.map((acc) => (
                                                    <SelectItem
                                                        key={acc.id}
                                                        value={acc.id}
                                                    >
                                                        {acc.code} - {acc.name}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        <InputError
                                            message={
                                                (errors as any)[
                                                    `lines.${index}.account_id`
                                                ]
                                            }
                                        />
                                    </div>
                                    <div className="w-32 space-y-2">
                                        <Label>Type</Label>
                                        <Select
                                            value={line.type}
                                            onValueChange={(v) =>
                                                updateLine(index, 'type', v)
                                            }
                                        >
                                            <SelectTrigger>
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="debit">
                                                    Debit
                                                </SelectItem>
                                                <SelectItem value="credit">
                                                    Credit
                                                </SelectItem>
                                            </SelectContent>
                                        </Select>
                                    </div>
                                    <div className="w-48 space-y-2">
                                        <Label>Amount</Label>
                                        <Input
                                            type="number"
                                            step="0.01"
                                            value={line.amount}
                                            onChange={(e) =>
                                                updateLine(
                                                    index,
                                                    'amount',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                        <InputError
                                            message={
                                                (errors as any)[
                                                    `lines.${index}.amount`
                                                ]
                                            }
                                        />
                                    </div>
                                    <div className="pb-1">
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            className="text-red-500 hover:text-red-700"
                                            onClick={() => removeLine(index)}
                                            disabled={data.lines.length <= 2}
                                        >
                                            <Trash2 className="h-4 w-4" />
                                        </Button>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>

                    <div className="flex items-center justify-between rounded-lg border-t bg-gray-50 p-4 pt-4">
                        <div className="flex gap-8">
                            <div>
                                <span className="text-sm text-gray-500">
                                    Total Debits:
                                </span>
                                <div
                                    className={`text-xl font-semibold ${totalDebits !== totalCredits ? 'text-orange-500' : 'text-emerald-600'}`}
                                >
                                    {totalDebits.toFixed(2)}
                                </div>
                            </div>
                            <div>
                                <span className="text-sm text-gray-500">
                                    Total Credits:
                                </span>
                                <div
                                    className={`text-xl font-semibold ${totalDebits !== totalCredits ? 'text-orange-500' : 'text-emerald-600'}`}
                                >
                                    {totalCredits.toFixed(2)}
                                </div>
                            </div>
                        </div>
                        <Button
                            type="submit"
                            disabled={
                                processing ||
                                totalDebits !== totalCredits ||
                                totalDebits === 0
                            }
                        >
                            Post Journal
                        </Button>
                    </div>
                </form>
            </div>
        </>
    );
}

CreateJournal.layout = (page: any) => (
    <AdminLayout title="New Journal Entry">{page}</AdminLayout>
);
