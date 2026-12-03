import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type {
    GoodsReceipt,
    GoodsReceiptItem,
    GoodsReceiptStatus,
} from './goods-receipt-types';
import { formatAmount, formatKobo, formatRate } from './purchase-order-types';

const STATUS_STYLES: Record<GoodsReceiptStatus, string> = {
    draft: 'border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-700 dark:bg-amber-950/50 dark:text-amber-200',
    received:
        'border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-700 dark:bg-amber-950/50 dark:text-amber-200',
    confirmed:
        'border-emerald-300 bg-emerald-50 text-emerald-800 dark:border-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-200',
    cancelled:
        'border-slate-300 bg-slate-100 text-slate-700 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200',
    reversed:
        'border-red-300 bg-red-50 text-red-800 dark:border-red-700 dark:bg-red-950/50 dark:text-red-200',
};

export function GoodsReceiptStatusBadge({
    status,
}: {
    status: GoodsReceiptStatus;
}) {
    return (
        <span
            className={`inline-flex rounded-full border px-2.5 py-1 text-xs font-bold ${STATUS_STYLES[status]}`}
        >
            {status.replace('_', ' ').toUpperCase()}
        </span>
    );
}

export function GoodsReceiptItemsTable({
    items,
}: {
    items: GoodsReceiptItem[];
}) {
    return (
        <div className="overflow-x-auto rounded-lg border border-slate-200 dark:border-slate-700">
            <Table>
                <TableHeader className="bg-slate-50 dark:bg-slate-800/60">
                    <TableRow>
                        <TableHead className="px-3 text-xs font-bold tracking-wide text-slate-600 uppercase dark:text-slate-300">
                            Product / batch
                        </TableHead>
                        <TableHead className="px-3 text-right text-xs font-bold tracking-wide text-slate-600 uppercase dark:text-slate-300">
                            Accepted
                        </TableHead>
                        <TableHead className="px-3 text-right text-xs font-bold tracking-wide text-slate-600 uppercase dark:text-slate-300">
                            Rejected
                        </TableHead>
                        <TableHead className="px-3 text-right text-xs font-bold tracking-wide text-slate-600 uppercase dark:text-slate-300">
                            Unit cost
                        </TableHead>
                        <TableHead className="px-3 text-right text-xs font-bold tracking-wide text-slate-600 uppercase dark:text-slate-300">
                            VAT
                        </TableHead>
                        <TableHead className="px-3 text-right text-xs font-bold tracking-wide text-slate-600 uppercase dark:text-slate-300">
                            Landed cost
                        </TableHead>
                        <TableHead className="px-3 text-right text-xs font-bold tracking-wide text-slate-600 uppercase dark:text-slate-300">
                            Total
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {items.map((item) => (
                        <TableRow key={item.id}>
                            <TableCell className="min-w-52 px-3 py-3">
                                <p className="font-semibold text-slate-900 dark:text-slate-100">
                                    {item.product?.name ?? item.product_id}
                                </p>
                                <p className="mt-1 text-xs text-slate-600 dark:text-slate-300">
                                    {item.batch?.batch_number ??
                                        'Batch pending confirmation'}
                                </p>
                                {item.rejected_quantity > 0 && (
                                    <p className="mt-1 max-w-72 text-xs text-red-700 dark:text-red-300">
                                        {item.rejection_reason}
                                    </p>
                                )}
                            </TableCell>
                            <TableCell className="px-3 text-right font-semibold tabular-nums">
                                {item.accepted_quantity}
                            </TableCell>
                            <TableCell className="px-3 text-right tabular-nums">
                                {item.rejected_quantity}
                            </TableCell>
                            <TableCell className="px-3 text-right tabular-nums">
                                {formatAmount(item.unit_cost)}
                            </TableCell>
                            <TableCell className="px-3 text-right tabular-nums">
                                {formatRate(item.tax_rate)}
                                {!item.tax_recoverable && (
                                    <span className="mt-1 block text-xs font-semibold text-amber-700 dark:text-amber-300">
                                        Nonrecoverable
                                    </span>
                                )}
                            </TableCell>
                            <TableCell className="px-3 text-right tabular-nums">
                                {formatAmount(item.landed_cost)}
                            </TableCell>
                            <TableCell className="px-3 text-right font-semibold tabular-nums">
                                {formatAmount(item.total_amount)}
                            </TableCell>
                        </TableRow>
                    ))}
                </TableBody>
            </Table>
        </div>
    );
}

export function GoodsReceiptTotals({ grn }: { grn: GoodsReceipt }) {
    return (
        <dl className="mt-5 ml-auto w-full max-w-sm space-y-2 text-sm">
            {[
                ['Accepted goods', grn.subtotal],
                ['Recoverable input VAT', grn.tax_total],
                ['Freight', grn.freight_amount],
                ['Nonrecoverable VAT', grn.nonrecoverable_tax_amount],
                [
                    'Additional nonrecoverable tax',
                    grn.additional_nonrecoverable_tax_amount,
                ],
            ].map(([label, value]) => (
                <div key={label} className="flex justify-between gap-6">
                    <dt className="text-slate-600 dark:text-slate-300">
                        {label}
                    </dt>
                    <dd className="font-medium tabular-nums">
                        {formatAmount(value)}
                    </dd>
                </div>
            ))}
            <div className="flex justify-between gap-6 border-t border-slate-200 pt-3 text-base font-bold text-slate-900 dark:border-slate-700 dark:text-slate-100">
                <dt>Supplier payable</dt>
                <dd className="tabular-nums">{formatKobo(grn.total_kobo)}</dd>
            </div>
        </dl>
    );
}
