import { Head, Link } from '@inertiajs/react';
import {
    ArrowUpRight,
    Coins,
    Landmark,
    PieChart,
    Receipt,
    Users,
} from 'lucide-react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AdminLayout from '@/layouts/AdminLayout';

interface Props {
    balances: {
        share_capital: string;
        retained: string;
        reserve: string;
        dividend_payable: string;
        fines_revenue: string;
    };
    summary: {
        total_shares: number;
        shareholders: number;
        pending_dividends: number;
        pending_allocations: number;
        fines_this_year: number;
    };
    parValue: number;
    dividends: {
        id: string;
        reference: string;
        financial_year: string;
        basis_date: string;
        total_amount: string;
        status: string;
    }[];
    recentShares: {
        id: string;
        quantity: number;
        amount: string;
        reference: string;
        created_at: string;
        user: { first_name: string; last_name: string };
    }[];
}

const currency = new Intl.NumberFormat('en-NG', {
    style: 'currency',
    currency: 'NGN',
    minimumFractionDigits: 2,
});

function formatDate(value: string): string {
    return new Date(value).toLocaleDateString('en-NG', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
}

export default function EquityIndex({
    balances,
    summary,
    parValue,
    dividends,
    recentShares,
}: Props) {
    const cards = [
        {
            label: 'Share capital',
            value: balances.share_capital,
            icon: Landmark,
            tone: 'text-emerald-600',
        },
        {
            label: 'Retained earnings',
            value: balances.retained,
            icon: PieChart,
            tone: 'text-blue-600',
        },
        {
            label: 'Reserves',
            value: balances.reserve,
            icon: Coins,
            tone: 'text-amber-600',
        },
        {
            label: 'Dividends payable',
            value: balances.dividend_payable,
            icon: Receipt,
            tone: 'text-rose-600',
        },
    ];

    return (
        <>
            <Head title="Equity" />

            <div className="space-y-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 className="text-xl font-bold tracking-tight">
                            Equity
                        </h2>
                        <p className="text-sm text-gray-500">
                            Share capital, dividends and fines. One share is
                            worth {currency.format(parValue)}.
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Link
                            href="/admin/equity/shares"
                            className="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"
                        >
                            Share register
                        </Link>
                        <Link
                            href="/admin/equity/dividends"
                            className="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"
                        >
                            Dividends
                        </Link>
                        <Link
                            href="/admin/equity/fines"
                            className="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"
                        >
                            Fines
                        </Link>
                    </div>
                </div>

                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    {cards.map((card) => {
                        const Icon = card.icon;

                        return (
                            <Card key={card.label}>
                                <CardHeader className="flex flex-row items-center justify-between pb-2">
                                    <CardTitle className="text-sm font-medium text-gray-500">
                                        {card.label}
                                    </CardTitle>
                                    <Icon
                                        className={`h-4 w-4 ${card.tone}`}
                                        aria-hidden="true"
                                    />
                                </CardHeader>
                                <CardContent>
                                    <div className="text-2xl font-bold">
                                        {currency.format(
                                            Number(card.value ?? 0),
                                        )}
                                    </div>
                                </CardContent>
                            </Card>
                        );
                    })}
                </div>

                <div className="grid grid-cols-1 gap-4 lg:grid-cols-3">
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between pb-2">
                            <CardTitle className="text-sm font-medium text-gray-500">
                                Shares outstanding
                            </CardTitle>
                            <Coins className="h-4 w-4 text-emerald-600" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {summary.total_shares.toLocaleString()}
                            </div>
                            <p className="text-xs text-gray-500">
                                held by {summary.shareholders} member
                                {summary.shareholders === 1 ? '' : 's'}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between pb-2">
                            <CardTitle className="text-sm font-medium text-gray-500">
                                Pending dividends
                            </CardTitle>
                            <Receipt className="h-4 w-4 text-rose-600" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {currency.format(summary.pending_dividends)}
                            </div>
                            <p className="text-xs text-gray-500">
                                {summary.pending_allocations} unpaid allocation
                                {summary.pending_allocations === 1 ? '' : 's'}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between pb-2">
                            <CardTitle className="text-sm font-medium text-gray-500">
                                Fines this year
                            </CardTitle>
                            <Users className="h-4 w-4 text-amber-600" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {currency.format(summary.fines_this_year)}
                            </div>
                            <p className="text-xs text-gray-500">
                                Lifetime revenue{' '}
                                {currency.format(Number(balances.fines_revenue))}
                            </p>
                        </CardContent>
                    </Card>
                </div>

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                    <div className="overflow-hidden rounded-xl border border-gray-200 bg-white">
                        <div className="flex items-center justify-between border-b px-4 py-3">
                            <h3 className="font-semibold text-gray-900">
                                Recent dividends
                            </h3>
                            <Link
                                href="/admin/equity/dividends"
                                className="flex items-center text-xs font-medium text-emerald-700 hover:underline"
                            >
                                View all <ArrowUpRight className="ml-1 h-3 w-3" />
                            </Link>
                        </div>
                        <table className="w-full text-left text-sm">
                            <thead className="border-b bg-gray-50 text-xs font-semibold text-gray-600 uppercase">
                                <tr>
                                    <th className="px-4 py-2">Year</th>
                                    <th className="px-4 py-2">Basis</th>
                                    <th className="px-4 py-2 text-right">
                                        Amount
                                    </th>
                                    <th className="px-4 py-2">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                {dividends.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={4}
                                            className="px-4 py-8 text-center text-gray-500"
                                        >
                                            No dividends declared yet.
                                        </td>
                                    </tr>
                                ) : (
                                    dividends.map((dividend) => (
                                        <tr
                                            key={dividend.id}
                                            className="border-b last:border-0"
                                        >
                                            <td className="px-4 py-2">
                                                <Link
                                                    href={`/admin/equity/dividends/${dividend.id}`}
                                                    className="font-medium text-emerald-700 hover:underline"
                                                >
                                                    {dividend.financial_year}
                                                </Link>
                                            </td>
                                            <td className="px-4 py-2 text-gray-600">
                                                {formatDate(dividend.basis_date)}
                                            </td>
                                            <td className="px-4 py-2 text-right">
                                                {currency.format(
                                                    Number(
                                                        dividend.total_amount,
                                                    ),
                                                )}
                                            </td>
                                            <td className="px-4 py-2">
                                                <span
                                                    className={`rounded px-2 py-1 text-xs font-medium uppercase ${
                                                        dividend.status ===
                                                        'completed'
                                                            ? 'bg-emerald-100 text-emerald-800'
                                                            : 'bg-amber-100 text-amber-800'
                                                    }`}
                                                >
                                                    {dividend.status}
                                                </span>
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>

                    <div className="overflow-hidden rounded-xl border border-gray-200 bg-white">
                        <div className="flex items-center justify-between border-b px-4 py-3">
                            <h3 className="font-semibold text-gray-900">
                                Recent share purchases
                            </h3>
                            <Link
                                href="/admin/equity/shares"
                                className="flex items-center text-xs font-medium text-emerald-700 hover:underline"
                            >
                                View all <ArrowUpRight className="ml-1 h-3 w-3" />
                            </Link>
                        </div>
                        <table className="w-full text-left text-sm">
                            <thead className="border-b bg-gray-50 text-xs font-semibold text-gray-600 uppercase">
                                <tr>
                                    <th className="px-4 py-2">Member</th>
                                    <th className="px-4 py-2 text-right">
                                        Shares
                                    </th>
                                    <th className="px-4 py-2 text-right">
                                        Amount
                                    </th>
                                    <th className="px-4 py-2">Date</th>
                                </tr>
                            </thead>
                            <tbody>
                                {recentShares.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={4}
                                            className="px-4 py-8 text-center text-gray-500"
                                        >
                                            No share purchases recorded yet.
                                        </td>
                                    </tr>
                                ) : (
                                    recentShares.map((row) => (
                                        <tr
                                            key={row.id}
                                            className="border-b last:border-0"
                                        >
                                            <td className="px-4 py-2">
                                                {row.user.first_name}{' '}
                                                {row.user.last_name}
                                            </td>
                                            <td className="px-4 py-2 text-right">
                                                {row.quantity.toLocaleString()}
                                            </td>
                                            <td className="px-4 py-2 text-right">
                                                {currency.format(
                                                    Number(row.amount),
                                                )}
                                            </td>
                                            <td className="px-4 py-2 text-gray-600">
                                                {formatDate(row.created_at)}
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </>
    );
}

EquityIndex.layout = (page: any) => (
    <AdminLayout title="Equity">{page}</AdminLayout>
);