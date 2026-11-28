<?php

declare(strict_types=1);

namespace App\Commerce;

use App\Models\Sale;

/**
 * Sequential, month-scoped order references: ORD-202611-0001.
 *
 * Must be called inside the transaction that inserts the order so the unique
 * index on `sales.order_no` guards against duplicate references.
 */
final class OrderNumber
{
    public static function next(string $prefix = 'ORD'): string
    {
        $period = now()->format('Ym');
        $pattern = $prefix.'-'.$period.'-%';

        $last = Sale::query()
            ->where('order_no', 'like', $pattern)
            ->orderByDesc('order_no')
            ->value('order_no');

        $sequence = $last === null ? 1 : ((int) substr((string) $last, -4)) + 1;

        return sprintf('%s-%s-%04d', $prefix, $period, $sequence);
    }
}
