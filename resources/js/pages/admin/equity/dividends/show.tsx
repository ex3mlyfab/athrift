import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, Receipt } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AdminLayout from '@/layouts/AdminLayout';

interface Allocation {
    id: string;
    shares_held: number;
    amount: string;
    wht_amount: string;
    status: 'pending' | 'paid';
    paid_at: string | null;
    user: { first_name: string; last_name: string; email: string };
}

interface Props {
    dividend: {
        id: string;
        reference: string;
        financial_year: string;
        basis_date: string;
        total_amount: string;
        total_shares: number;
        wht_rate: string;
        wht_total: string;
        wht_remitted_at: string | null;
        status: 'declared' | 'completed';
        notes: string | null;
        declared_by: { first_name: string; last_name: string } | null;
        allocations: Allocation[];
    };
    summary: {
        pending_amount: number;
        pending_count: number;
        paid_amount: number;
        paid_count: number;
    };
    can: { manage: boolean };
}

const currency = new Intl.NumberFormat('en-NG', {
    style: 'currency',
    currency: 'NGN',
    minimumFractionDigits: 2,
});

function formatDate(value: string | null): string {
    if (!value) {
        return '—';
    }

    return new Date(value).toLocaleDateString('en-NG', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
}

export default function DividendShow({ dividend, summary, can }: Props) {
    const pay = (allocation: Allocation) => {
        router.post(
            `/admin/equity/dividends/${dividend.id}/allocations/${allocation.id}/pay`,
            {},
            { preserveScroll: true },
        );
    };

    const payPending = () => {
        router.post(
            `/admin/equity/dividends/${dividend.id}/pay-pending`,
            {},
            { preserveScroll: true },
        );
    };

    const remitWht = () => {
        router.post(
            `/admin/equity/dividends/${dividend.id}/remit-wht`,
            {},
            { preserveScroll: true },
        );
    };

    return (
        <>
            <Head title={`Dividend ${dividend.financial_year}`} />

            <div className="space-y-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <Link
                            href="/admin/equity/dividends"
                            className="mb-2 inline-flex items-center text-sm font-medium text-emerald-700 hover:underline"
                        >
                            <ArrowLeft className="mr-1 h-4 w-4" /> All dividends
                        </Link>
                        <h2 className="text-xl font-bold tracking-tight">
                            Dividend {dividend.financial_year}
                        </h2>
                        <p className="text-sm text-gray-500">
                            Basis {formatDate(dividend.basis_date)} ·{' '}
                            {dividend.reference}
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <span
                            className={`rounded px-3 py-1 text-xs font-semibold uppercase ${
                                dividend.status === 'completed'
                                    ? 'bg-emerald-100 text-emerald-800'
                                    : 'bg-amber-100 text-amber-800'
                            }`}
                        >
                            {dividend.status}
                        </span>
                        {can.manage && summary.pending_count > 0 && (
                            <Button onClick={payPending}>
                                <CheckCircle2 className="mr-2 h-4 w-4" /> Pay
                                all pending
                            </Button>
                        )}
                        {can.manage &&
                            dividend.status === 'completed' &&
                            Number(dividend.wht_total) > 0 &&
                            !dividend.wht_remitted_at && (
                                <Button variant="outline" onClick={remitWht}>
                                    Remit WHT
                                </Button>
                            )}
                    </div>
                </div>

                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-5">
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-medium text-gray-500">
                                Total declared
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {currency.format(Number(dividend.total_amount))}
                            </div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-medium text-gray-500">
                                Shares at basis
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {dividend.total_shares.toLocaleString()}
                            </div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-medium text-gray-500">
                                Pending
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold text-amber-600">
                                {currency.format(summary.pending_amount)}
                            </div>
                            <p className="text-xs text-gray-500">
                                {summary.pending_count} allocation
                                {summary.pending_count === 1 ? '' : 's'}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-medium text-gray-500">
                                Paid
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold text-emerald-600">
                                {currency.format(summary.paid_amount)}
                            </div>
                            <p className="text-xs text-gray-500">
                                {summary.paid_count} allocation
                                {summary.paid_count === 1 ? '' : 's'}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-medium text-gray-500">
                                WHT withheld
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold text-blue-600">
                                {currency.format(Number(dividend.wht_total))}
                            </div>
                            <p className="text-xs text-gray-500">
                                {Number(dividend.wht_rate) > 0
                                    ? `${Number(dividend.wht_rate).toFixed(2)}%`
                                    : 'No withholding'}
                                {Number(dividend.wht_total) > 0 &&
                                    (dividend.wht_remitted_at
                                        ? ` · remitted ${formatDate(
                                              dividend.wht_remitted_at,
                                          )}`
                                        : ' · awaiting remittance')}
                            </p>
                        </CardContent>
                    </Card>
                </div>

                {dividend.notes && (
                    <div className="rounded-xl border border-gray-200 bg-white p-4 text-sm text-gray-600">
                        {dividend.notes}
                    </div>
                )}

                <div className="overflow-hidden rounded-xl border border-gray-200 bg-white">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b bg-gray-50 text-xs font-semibold text-gray-600 uppercase">
                            <tr>
                                <th className="px-4 py-3">Member</th>
                                <th className="px-4 py-3 text-right">Shares</th>
                                <th className="px-4 py-3 text-right">Amount</th>
                                <th className="px-4 py-3 text-right">WHT</th>
                                <th className="px-4 py-3 text-right">Net</th>
                                <th className="px-4 py-3">Status</th>
                                <th className="px-4 py-3">Paid at</th>
                                <th className="px-4 py-3 text-right">
                                    Actions
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {dividend.allocations.length === 0 ? (
                                <tr>
                                    <td
                                        colSpan={8}
                                        className="px-4 py-10 text-center text-gray-500"
                                    >
                                        <Receipt className="mx-auto mb-2 h-8 w-8 text-gray-300" />
                                        No allocations.
                                    </td>
                                </tr>
                            ) : (
                                dividend.allocations.map((allocation) => (
                                    <tr
                                        key={allocation.id}
                                        className="border-b last:border-0"
                                    >
                                        <td className="px-4 py-3">
                                            <div className="font-medium text-gray-900">
                                                {allocation.user.first_name}{' '}
                                                {allocation.user.last_name}
                                            </div>
                                            <div className="text-xs text-gray-500">
                                                {allocation.user.email}
                                            </div>
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            {allocation.shares_held.toLocaleString()}
                                        </td>
                                        <td className="px-4 py-3 text-right font-medium">
                                            {currency.format(
                                                Number(allocation.amount),
                                            )}
                                        </td>
                                        <td className="px-4 py-3 text-right text-gray-600">
                                            {Number(allocation.wht_amount) > 0
                                                ? currency.format(
                                                      Number(
                                                          allocation.wht_amount,
                                                      ),
                                                  )
                                                : '—'}
                                        </td>
                                        <td className="px-4 py-3 text-right font-medium">
                                            {currency.format(
                                                Math.max(
                                                    0,
                                                    Number(allocation.amount) -
                                                        Number(
                                                            allocation.wht_amount,
                                                        ),
                                                ),
                                            )}
                                        </td>
                                        <td className="px-4 py-3">
                                            <span
                                                className={`rounded px-2 py-1 text-xs font-medium uppercase ${
                                                    allocation.status === 'paid'
                                                        ? 'bg-emerald-100 text-emerald-800'
                                                        : 'bg-amber-100 text-amber-800'
                                                }`}
                                            >
                                                {allocation.status}
                                            </span>
                                        </td>
                                        <td className="px-4 py-3 text-gray-600">
                                            {formatDate(allocation.paid_at)}
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            {can.manage &&
                                                allocation.status ===
                                                    'pending' && (
                                                    <Button
                                                        size="sm"
                                                        onClick={() =>
                                                            pay(allocation)
                                                        }
                                                    >
                                                        Pay
                                                    </Button>
                                                )}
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

DividendShow.layout = (page: any) => (
    <AdminLayout title="Dividend">{page}</AdminLayout>
);
