import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import { statusLabel, statusValue } from './purchase-order-types';
import type {
    PurchaseOrderStatus,
    PurchaseOrderStatusOption,
} from './purchase-order-types';

const STATUS_STYLES: Record<PurchaseOrderStatus, string> = {
    draft: 'border-slate-300 bg-slate-100 text-slate-700 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200',
    pending_approval:
        'border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-700 dark:bg-amber-950/60 dark:text-amber-300',
    approved:
        'border-indigo-300 bg-indigo-50 text-indigo-800 dark:border-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300',
    partially_received:
        'border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-700 dark:bg-amber-950/60 dark:text-amber-300',
    received:
        'border-emerald-300 bg-emerald-50 text-emerald-800 dark:border-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300',
    closed: 'border-emerald-300 bg-emerald-50 text-emerald-800 dark:border-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300',
    cancelled:
        'border-red-300 bg-red-50 text-red-800 dark:border-red-700 dark:bg-red-950/60 dark:text-red-300',
    rejected:
        'border-red-300 bg-red-50 text-red-800 dark:border-red-700 dark:bg-red-950/60 dark:text-red-300',
};

export function PurchaseOrderStatusBadge({
    status,
    className,
}: {
    status: PurchaseOrderStatusOption;
    className?: string;
}) {
    const value = statusValue(status);

    return (
        <Badge
            variant="outline"
            className={cn(
                'gap-1.5 px-2.5 py-1 text-xs font-bold tracking-wide uppercase',
                STATUS_STYLES[value],
                className,
            )}
        >
            <span
                className="size-1.5 rounded-full bg-current"
                aria-hidden="true"
            />
            {statusLabel(status)}
        </Badge>
    );
}
