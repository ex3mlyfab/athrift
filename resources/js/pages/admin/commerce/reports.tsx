import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowDownRight,
    ArrowUpRight,
    BarChart3,
    Download,
    PackageSearch,
    RotateCcw,
} from 'lucide-react';
import { useState } from 'react';
import AdminLayout from '@/layouts/AdminLayout';

interface Totals {
    orders: number;
    units: number;
    revenue: number;
    cogs: number;
    margin: number;
    margin_rate: number;
}

interface Report {
    period: { start: string; end: string };
    totals: Totals;
    by_day: { date: string; orders: number; revenue: number; margin: number }[];
    by_channel: {
        channel: string;
        orders: number;
        revenue: number;
        margin: number;
    }[];
    by_member: { member: string; orders: number; revenue: number }[];
    by_category: {
        category: string;
        units: number;
        revenue: number;
        margin: number;
    }[];
    by_product: {
        product_id: string;
        product: string;
        sku: string | null;
        units: number;
        revenue: number;
        cogs: number;
        margin: number;
        margin_rate: number;
    }[];
    returns: {
        count: number;
        amount: number;
        rate: number;
        by_product: { product: string; quantity: number; amount: number }[];
        by_reason: { reason: string; count: number; amount: number }[];
    };
    stock: { valuation: number; ledger: number; variance: number };
    slow_movers: { product: string; sku: string | null; stock: number }[];
    low_stock: {
        product: string;
        sku: string | null;
        stock: number;
        threshold: number;
    }[];
}

interface Props {
    report: Report;
    filters: { from?: string | null; to?: string | null };
    can: { export: boolean };
}

const currency = new Intl.NumberFormat('en-NG', {
    style: 'currency',
    currency: 'NGN',
});

export default function MarketplaceReports({ report, filters, can }: Props) {
    const [from, setFrom] = useState(filters.from ?? report.period.start);
    const [to, setTo] = useState(filters.to ?? report.period.end);

    const applyFilters = (event: React.FormEvent) => {
        event.preventDefault();
        router.get(
            '/admin/commerce/reports',
            { from, to },
            { preserveState: true, preserveScroll: true },
        );
    };

    const exportUrl = `/admin/commerce/reports/export?from=${encodeURIComponent(from)}&to=${encodeURIComponent(to)}`;
    const varianceTone =
        report.stock.variance === 0 ? 'text-emerald-700' : 'text-rose-700';

    return (
        <>
            <Head title="Trade Reports" />

            <div className="space-y-6">
                <header className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <p className="text-xs font-semibold tracking-wide text-indigo-600 uppercase">
                            Commerce
                        </p>
                        <h1 className="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">
                            Trade Reports
                        </h1>
                        <p className="mt-2 max-w-2xl text-sm leading-relaxed text-slate-600">
                            Posted marketplace sales only. Revenue excludes
                            delivery fees; margin is revenue less FIFO cost of
                            goods sold.
                        </p>
                    </div>
                    {can.export && (
                        <a
                            href={exportUrl}
                            className="inline-flex h-10 items-center gap-2 rounded-lg bg-indigo-600 px-4 text-sm font-semibold text-white transition hover:bg-indigo-700 focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 focus-visible:outline-none"
                        >
                            <Download className="h-4 w-4" /> Export CSV
                        </a>
                    )}
                </header>

                <form
                    onSubmit={applyFilters}
                    className="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm"
                >
                    <label className="text-xs font-semibold text-slate-600">
                        From
                        <input
                            type="date"
                            value={from}
                            onChange={(event) => setFrom(event.target.value)}
                            className="mt-1 block h-9 rounded-lg border border-slate-300 px-2 text-sm text-slate-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/30 focus:outline-none"
                        />
                    </label>
                    <label className="text-xs font-semibold text-slate-600">
                        To
                        <input
                            type="date"
                            value={to}
                            onChange={(event) => setTo(event.target.value)}
                            className="mt-1 block h-9 rounded-lg border border-slate-300 px-2 text-sm text-slate-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/30 focus:outline-none"
                        />
                    </label>
                    <button
                        type="submit"
                        className="inline-flex h-9 items-center gap-2 rounded-lg border border-indigo-300 bg-indigo-50 px-4 text-sm font-semibold text-indigo-700 transition hover:bg-indigo-100 focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 focus-visible:outline-none"
                    >
                        <BarChart3 className="h-4 w-4" /> Apply
                    </button>
                    <p className="ml-auto text-xs text-slate-500">
                        {report.period.start} → {report.period.end}
                    </p>
                </form>

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <div className="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                        <p className="text-xs font-semibold tracking-wide text-slate-500 uppercase">
                            Goods revenue
                        </p>
                        <p className="mt-2 text-2xl font-bold text-slate-900">
                            {currency.format(report.totals.revenue)}
                        </p>
                        <p className="mt-1 text-xs text-slate-500">
                            {report.totals.orders} orders ·{' '}
                            {report.totals.units} units
                        </p>
                    </div>
                    <div className="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                        <p className="text-xs font-semibold tracking-wide text-slate-500 uppercase">
                            Cost of goods
                        </p>
                        <p className="mt-2 text-2xl font-bold text-slate-900">
                            {currency.format(report.totals.cogs)}
                        </p>
                        <p className="mt-1 text-xs text-slate-500">
                            FIFO cost at sale
                        </p>
                    </div>
                    <div className="rounded-xl border border-indigo-200 bg-indigo-50 p-4 shadow-sm">
                        <p className="flex items-center gap-1.5 text-xs font-semibold tracking-wide text-indigo-700 uppercase">
                            {report.totals.margin >= 0 ? (
                                <ArrowUpRight className="h-4 w-4" />
                            ) : (
                                <ArrowDownRight className="h-4 w-4" />
                            )}
                            Gross margin
                        </p>
                        <p className="mt-2 text-2xl font-bold text-indigo-800">
                            {currency.format(report.totals.margin)}
                        </p>
                        <p className="mt-1 text-xs text-indigo-700">
                            {report.totals.margin_rate}% of revenue
                        </p>
                    </div>
                    <div className="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                        <p className="flex items-center gap-1.5 text-xs font-semibold tracking-wide text-slate-500 uppercase">
                            <RotateCcw className="h-4 w-4 text-rose-600" />{' '}
                            Returns
                        </p>
                        <p className="mt-2 text-2xl font-bold text-slate-900">
                            {currency.format(report.returns.amount)}
                        </p>
                        <p className="mt-1 text-xs text-slate-500">
                            {report.returns.count} returns ·{' '}
                            {report.returns.rate}% of revenue
                        </p>
                    </div>
                </div>

                <div className="grid gap-6 lg:grid-cols-2">
                    <section className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                        <h2 className="border-b border-slate-200 px-5 py-3 text-base font-semibold text-slate-900">
                            Sales by channel
                        </h2>
                        <table className="w-full text-left text-sm">
                            <thead className="bg-slate-50 text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                <tr>
                                    <th className="px-5 py-2">Channel</th>
                                    <th className="px-5 py-2 text-right">
                                        Orders
                                    </th>
                                    <th className="px-5 py-2 text-right">
                                        Revenue
                                    </th>
                                    <th className="px-5 py-2 text-right">
                                        Margin
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {report.by_channel.map((row) => (
                                    <tr key={row.channel}>
                                        <td className="px-5 py-2 text-slate-700 capitalize">
                                            {row.channel === 'pos'
                                                ? 'Counter (POS)'
                                                : 'Member portal'}
                                        </td>
                                        <td className="px-5 py-2 text-right text-slate-700">
                                            {row.orders}
                                        </td>
                                        <td className="px-5 py-2 text-right font-semibold text-slate-900">
                                            {currency.format(row.revenue)}
                                        </td>
                                        <td className="px-5 py-2 text-right text-slate-700">
                                            {currency.format(row.margin)}
                                        </td>
                                    </tr>
                                ))}
                                {report.by_channel.length === 0 && (
                                    <tr>
                                        <td
                                            colSpan={4}
                                            className="px-5 py-8 text-center text-slate-500"
                                        >
                                            No posted sales in this period.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </section>

                    <section className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                        <h2 className="border-b border-slate-200 px-5 py-3 text-base font-semibold text-slate-900">
                            Sales by category
                        </h2>
                        <table className="w-full text-left text-sm">
                            <thead className="bg-slate-50 text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                <tr>
                                    <th className="px-5 py-2">Category</th>
                                    <th className="px-5 py-2 text-right">
                                        Units
                                    </th>
                                    <th className="px-5 py-2 text-right">
                                        Revenue
                                    </th>
                                    <th className="px-5 py-2 text-right">
                                        Margin
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {report.by_category.map((row) => (
                                    <tr key={row.category}>
                                        <td className="px-5 py-2 text-slate-700">
                                            {row.category}
                                        </td>
                                        <td className="px-5 py-2 text-right text-slate-700">
                                            {row.units}
                                        </td>
                                        <td className="px-5 py-2 text-right font-semibold text-slate-900">
                                            {currency.format(row.revenue)}
                                        </td>
                                        <td className="px-5 py-2 text-right text-slate-700">
                                            {currency.format(row.margin)}
                                        </td>
                                    </tr>
                                ))}
                                {report.by_category.length === 0 && (
                                    <tr>
                                        <td
                                            colSpan={4}
                                            className="px-5 py-8 text-center text-slate-500"
                                        >
                                            No posted sales in this period.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </section>
                </div>

                <section className="overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm">
                    <h2 className="border-b border-slate-200 px-5 py-3 text-base font-semibold text-slate-900">
                        Product margin
                    </h2>
                    <table className="w-full min-w-[720px] text-left text-sm">
                        <thead className="bg-slate-50 text-xs font-semibold tracking-wide text-slate-500 uppercase">
                            <tr>
                                <th className="px-5 py-2">Product</th>
                                <th className="px-5 py-2 text-right">Units</th>
                                <th className="px-5 py-2 text-right">
                                    Revenue
                                </th>
                                <th className="px-5 py-2 text-right">COGS</th>
                                <th className="px-5 py-2 text-right">Margin</th>
                                <th className="px-5 py-2 text-right">
                                    Margin %
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {report.by_product.map((row) => (
                                <tr key={row.product_id}>
                                    <td className="px-5 py-2">
                                        <p className="font-medium text-slate-900">
                                            {row.product}
                                        </p>
                                        <p className="text-xs text-slate-500">
                                            {row.sku ?? '—'}
                                        </p>
                                    </td>
                                    <td className="px-5 py-2 text-right text-slate-700">
                                        {row.units}
                                    </td>
                                    <td className="px-5 py-2 text-right font-semibold text-slate-900">
                                        {currency.format(row.revenue)}
                                    </td>
                                    <td className="px-5 py-2 text-right text-slate-700">
                                        {currency.format(row.cogs)}
                                    </td>
                                    <td
                                        className={`px-5 py-2 text-right font-semibold ${row.margin >= 0 ? 'text-emerald-700' : 'text-rose-700'}`}
                                    >
                                        {currency.format(row.margin)}
                                    </td>
                                    <td className="px-5 py-2 text-right text-slate-700">
                                        {row.margin_rate}%
                                    </td>
                                </tr>
                            ))}
                            {report.by_product.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={6}
                                        className="px-5 py-8 text-center text-slate-500"
                                    >
                                        No posted sales in this period.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </section>

                <div className="grid gap-6 lg:grid-cols-2">
                    <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                        <h2 className="flex items-center gap-2 text-base font-semibold text-slate-900">
                            <BarChart3 className="h-4 w-4 text-indigo-600" />{' '}
                            Stock position
                        </h2>
                        <dl className="mt-4 space-y-2 text-sm">
                            <div className="flex justify-between">
                                <dt className="text-slate-600">
                                    Batch valuation
                                </dt>
                                <dd className="font-semibold text-slate-900">
                                    {currency.format(report.stock.valuation)}
                                </dd>
                            </div>
                            <div className="flex justify-between">
                                <dt className="text-slate-600">
                                    Ledger (1400)
                                </dt>
                                <dd className="font-semibold text-slate-900">
                                    {currency.format(report.stock.ledger)}
                                </dd>
                            </div>
                            <div className="flex justify-between border-t border-slate-100 pt-2">
                                <dt className="text-slate-600">Variance</dt>
                                <dd className={`font-bold ${varianceTone}`}>
                                    {currency.format(report.stock.variance)}
                                </dd>
                            </div>
                        </dl>
                    </section>

                    <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                        <h2 className="flex items-center gap-2 text-base font-semibold text-slate-900">
                            <PackageSearch className="h-4 w-4 text-amber-600" />{' '}
                            Slow movers
                        </h2>
                        <ul className="mt-3 divide-y divide-slate-100 text-sm">
                            {report.slow_movers.map((row) => (
                                <li
                                    key={row.product}
                                    className="flex items-center justify-between py-2"
                                >
                                    <span className="text-slate-700">
                                        {row.product}{' '}
                                        <span className="text-xs text-slate-400">
                                            {row.sku}
                                        </span>
                                    </span>
                                    <span className="font-semibold text-slate-900">
                                        {row.stock} on hand
                                    </span>
                                </li>
                            ))}
                            {report.slow_movers.length === 0 && (
                                <li className="py-4 text-slate-500">
                                    Every tracked product sold recently.
                                </li>
                            )}
                        </ul>
                    </section>
                </div>

                <div className="grid gap-6 lg:grid-cols-3">
                    <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                        <h2 className="text-base font-semibold text-slate-900">
                            Low stock
                        </h2>
                        <ul className="mt-3 divide-y divide-slate-100 text-sm">
                            {report.low_stock.map((row) => (
                                <li
                                    key={row.product}
                                    className="flex items-center justify-between py-2"
                                >
                                    <span className="text-slate-700">
                                        {row.product}{' '}
                                        <span className="text-xs text-slate-400">
                                            {row.sku}
                                        </span>
                                    </span>
                                    <span className="font-semibold text-amber-700">
                                        {row.stock} of {row.threshold}
                                    </span>
                                </li>
                            ))}
                            {report.low_stock.length === 0 && (
                                <li className="py-4 text-slate-500">
                                    All tracked products are above the reorder
                                    threshold.
                                </li>
                            )}
                        </ul>
                    </section>

                    <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                        <h2 className="text-base font-semibold text-slate-900">
                            Returns by product
                        </h2>
                        <ul className="mt-3 divide-y divide-slate-100 text-sm">
                            {report.returns.by_product.map((row) => (
                                <li
                                    key={row.product}
                                    className="flex items-center justify-between py-2"
                                >
                                    <span className="text-slate-700">
                                        {row.product}
                                    </span>
                                    <span className="font-semibold text-rose-700">
                                        {row.quantity} ·{' '}
                                        {currency.format(row.amount)}
                                    </span>
                                </li>
                            ))}
                            {report.returns.by_product.length === 0 && (
                                <li className="py-4 text-slate-500">
                                    No completed returns in this period.
                                </li>
                            )}
                        </ul>
                    </section>

                    <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                        <h2 className="text-base font-semibold text-slate-900">
                            Returns by reason
                        </h2>
                        <ul className="mt-3 divide-y divide-slate-100 text-sm">
                            {report.returns.by_reason.map((row) => (
                                <li
                                    key={row.reason}
                                    className="flex items-center justify-between py-2"
                                >
                                    <span className="text-slate-700">
                                        {row.reason}
                                    </span>
                                    <span className="font-semibold text-slate-900">
                                        {row.count} ·{' '}
                                        {currency.format(row.amount)}
                                    </span>
                                </li>
                            ))}
                            {report.returns.by_reason.length === 0 && (
                                <li className="py-4 text-slate-500">
                                    No completed returns in this period.
                                </li>
                            )}
                        </ul>
                    </section>
                </div>

                <div className="flex flex-wrap gap-3 text-sm">
                    <Link
                        href="/admin/commerce/orders"
                        className="font-semibold text-indigo-700 underline-offset-4 hover:underline"
                    >
                        Orders
                    </Link>
                    <Link
                        href="/admin/commerce/inventory"
                        className="font-semibold text-indigo-700 underline-offset-4 hover:underline"
                    >
                        Inventory
                    </Link>
                    <Link
                        href="/admin/commerce/returns"
                        className="font-semibold text-indigo-700 underline-offset-4 hover:underline"
                    >
                        Returns
                    </Link>
                </div>
            </div>
        </>
    );
}

MarketplaceReports.layout = (page: React.ReactNode) => (
    <AdminLayout title="Trade Reports">{page}</AdminLayout>
);
