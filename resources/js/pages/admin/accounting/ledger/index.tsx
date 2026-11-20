import { Head, router } from '@inertiajs/react';
import type { FormEvent } from 'react';
import AdminLayout from '@/layouts/AdminLayout';

interface LedgerRow {
    id: string;
    recorded_at: string | null;
    reference: string | null;
    description: string | null;
    account: { code: string | null; name: string | null };
    member: string | null;
    type: string;
    amount: string;
    balance_after: string;
    currency: string;
}

interface AccountOption {
    id: string;
    code: string;
    name: string;
}

interface Filters {
    account_id: string;
    member_id: string;
    start_date: string;
    end_date: string;
}

interface Props {
    lines: LedgerRow[];
    accounts: AccountOption[];
    filters: Filters;
}

export default function LedgerIndex({ lines, accounts, filters }: Props) {
    const applyFilters = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const form = new FormData(event.currentTarget);
        router.get('/admin/accounting/ledger', Object.fromEntries(form), {
            preserveScroll: true,
        });
    };

    return (
        <>
            <Head title="General Ledger" />
            <div className="dashboard-body">
                <div className="mb-6 flex items-center justify-between">
                    <h3 className="dashboard-placeholder__title m-0">
                        General Ledger
                    </h3>
                </div>

                <form
                    onSubmit={applyFilters}
                    className="mb-4 flex flex-wrap items-end gap-3 rounded bg-white p-4 shadow-sm"
                >
                    <div>
                        <label className="mb-1 block text-xs text-secondary">
                            Account
                        </label>
                        <select
                            name="account_id"
                            defaultValue={filters.account_id}
                            className="rounded border px-2 py-1.5 text-sm"
                        >
                            <option value="">All accounts</option>
                            {accounts.map((account) => (
                                <option key={account.id} value={account.id}>
                                    {account.code} - {account.name}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div>
                        <label className="mb-1 block text-xs text-secondary">
                            Member ID
                        </label>
                        <input
                            name="member_id"
                            defaultValue={filters.member_id}
                            className="rounded border px-2 py-1.5 text-sm"
                        />
                    </div>
                    <div>
                        <label className="mb-1 block text-xs text-secondary">
                            From
                        </label>
                        <input
                            type="date"
                            name="start_date"
                            defaultValue={filters.start_date}
                            className="rounded border px-2 py-1.5 text-sm"
                        />
                    </div>
                    <div>
                        <label className="mb-1 block text-xs text-secondary">
                            To
                        </label>
                        <input
                            type="date"
                            name="end_date"
                            defaultValue={filters.end_date}
                            className="rounded border px-2 py-1.5 text-sm"
                        />
                    </div>
                    <button
                        type="submit"
                        className="rounded bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-800"
                    >
                        Filter
                    </button>
                </form>

                <div className="overflow-hidden rounded bg-white shadow-sm">
                    <table className="w-full border-collapse text-left">
                        <thead className="bg-surface-container border-b text-sm text-secondary">
                            <tr>
                                <th className="p-4">Date</th>
                                <th className="p-4">Journal Ref</th>
                                <th className="p-4">Account</th>
                                <th className="p-4">Member</th>
                                <th className="p-4 text-right">Debit</th>
                                <th className="p-4 text-right">Credit</th>
                                <th className="p-4 text-right">Balance</th>
                            </tr>
                        </thead>
                        <tbody>
                            {lines.length === 0 ? (
                                <tr>
                                    <td
                                        colSpan={7}
                                        className="p-6 text-center text-secondary"
                                    >
                                        No ledger lines found.
                                    </td>
                                </tr>
                            ) : (
                                lines.map((l) => (
                                    <tr
                                        key={l.id}
                                        className="hover:bg-surface-container/50 border-b"
                                    >
                                        <td className="p-4 font-mono text-sm">
                                            {l.recorded_at
                                                ? new Date(
                                                      l.recorded_at,
                                                  ).toLocaleString()
                                                : '-'}
                                        </td>
                                        <td className="p-4 font-mono text-sm">
                                            {l.reference}
                                        </td>
                                        <td className="p-4 text-sm">
                                            {l.account?.name} ({l.account?.code}
                                            )
                                        </td>
                                        <td className="p-4 text-sm">
                                            {l.member ?? '-'}
                                        </td>
                                        <td className="p-4 text-right font-mono text-sm">
                                            {l.type === 'debit'
                                                ? new Intl.NumberFormat(
                                                      'en-NG',
                                                      {
                                                          style: 'currency',
                                                          currency: l.currency,
                                                      },
                                                  ).format(Number(l.amount))
                                                : '-'}
                                        </td>
                                        <td className="p-4 text-right font-mono text-sm">
                                            {l.type === 'credit'
                                                ? new Intl.NumberFormat(
                                                      'en-NG',
                                                      {
                                                          style: 'currency',
                                                          currency: l.currency,
                                                      },
                                                  ).format(Number(l.amount))
                                                : '-'}
                                        </td>
                                        <td className="p-4 text-right font-mono text-sm">
                                            {new Intl.NumberFormat('en-NG', {
                                                style: 'currency',
                                                currency: l.currency,
                                            }).format(Number(l.balance_after))}
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>
            </div>
        </>
    );
}

LedgerIndex.layout = (page: any) => (
    <AdminLayout title="General Ledger">{page}</AdminLayout>
);
