import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { cn } from '@/lib/utils';
import { formatAmount, formatRate } from './purchase-order-types';
import type {
    PurchaseOrderLine,
    ReceiptProgressItem,
} from './purchase-order-types';

export function PurchaseOrderItemsTable({
    items,
    progressItems,
    className,
}: {
    items: PurchaseOrderLine[];
    progressItems?: ReceiptProgressItem[];
    className?: string;
}) {
    const progressByItem = new Map(
        (progressItems ?? []).map((item) => [item.id, item]),
    );

    return (
        <Table className={cn('min-w-[760px]', className)}>
            <TableHeader>
                <TableRow className="border-b-2 border-slate-200 hover:bg-transparent dark:border-slate-700">
                    <TableHead className="text-xs font-bold tracking-wide text-slate-600 uppercase dark:text-slate-300">
                        Product
                    </TableHead>
                    <TableHead className="text-xs font-bold tracking-wide text-slate-600 uppercase dark:text-slate-300">
                        UOM
                    </TableHead>
                    <TableHead className="text-right text-xs font-bold tracking-wide text-slate-600 uppercase dark:text-slate-300">
                        Quantity
                    </TableHead>
                    {progressItems && (
                        <TableHead className="text-right text-xs font-bold tracking-wide text-slate-600 uppercase dark:text-slate-300">
                            Confirmed
                        </TableHead>
                    )}
                    <TableHead className="text-right text-xs font-bold tracking-wide text-slate-600 uppercase dark:text-slate-300">
                        Unit cost
                    </TableHead>
                    <TableHead className="text-right text-xs font-bold tracking-wide text-slate-600 uppercase dark:text-slate-300">
                        VAT
                    </TableHead>
                    <TableHead className="text-right text-xs font-bold tracking-wide text-slate-600 uppercase dark:text-slate-300">
                        Line total
                    </TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {items.map((item) => {
                    const progress = progressByItem.get(item.id);

                    return (
                        <TableRow key={item.id}>
                            <TableCell className="max-w-[280px] py-4 align-top">
                                <div className="font-semibold text-slate-900 dark:text-slate-100">
                                    {item.description}
                                </div>
                                <div className="mt-1 font-mono text-xs text-slate-600 dark:text-slate-300">
                                    {item.sku || item.product_id}
                                </div>
                            </TableCell>
                            <TableCell className="py-4 align-top">
                                {item.uom || '—'}
                            </TableCell>
                            <TableCell className="py-4 text-right align-top font-semibold tabular-nums">
                                {item.quantity.toLocaleString('en-NG')}
                            </TableCell>
                            {progressItems && (
                                <TableCell className="py-4 text-right align-top tabular-nums">
                                    <span className="font-semibold text-emerald-700 dark:text-emerald-400">
                                        {progress?.received_quantity ?? 0}
                                    </span>
                                    <span className="text-slate-600 dark:text-slate-300">
                                        {' '}
                                        / {item.quantity}
                                    </span>
                                </TableCell>
                            )}
                            <TableCell className="py-4 text-right align-top tabular-nums">
                                {formatAmount(item.unit_cost)}
                            </TableCell>
                            <TableCell className="py-4 text-right align-top tabular-nums">
                                {formatRate(item.tax_rate)}
                            </TableCell>
                            <TableCell className="py-4 text-right align-top font-bold tabular-nums">
                                {formatAmount(item.line_total)}
                            </TableCell>
                        </TableRow>
                    );
                })}
            </TableBody>
        </Table>
    );
}

export function PurchaseOrderTotals({
    subtotal,
    taxTotal,
    total,
    className,
}: {
    subtotal: string;
    taxTotal: string;
    total: string;
    className?: string;
}) {
    return (
        <dl
            className={cn(
                'ml-auto w-full max-w-xs space-y-3 text-sm',
                className,
            )}
        >
            <div className="flex items-center justify-between gap-6">
                <dt className="text-slate-600 dark:text-slate-300">Subtotal</dt>
                <dd className="font-semibold tabular-nums">
                    {formatAmount(subtotal)}
                </dd>
            </div>
            <div className="flex items-center justify-between gap-6">
                <dt className="text-slate-600 dark:text-slate-300">VAT</dt>
                <dd className="font-semibold tabular-nums">
                    {formatAmount(taxTotal)}
                </dd>
            </div>
            <div className="flex items-center justify-between gap-6 border-t border-slate-200 pt-3 dark:border-slate-700">
                <dt className="font-bold text-slate-900 dark:text-slate-100">
                    Total
                </dt>
                <dd className="text-lg font-bold text-indigo-700 tabular-nums dark:text-indigo-300">
                    {formatAmount(total)}
                </dd>
            </div>
        </dl>
    );
}
