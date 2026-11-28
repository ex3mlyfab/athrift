<?php

declare(strict_types=1);

namespace App\Commerce;

use App\Models\SaleReturn;

/**
 * Sequential, month-scoped return references: RET-202611-0001.
 *
 * Must be called inside the transaction that inserts the return so the unique
 * index on `sale_returns.return_no` guards against duplicates.
 */
final class ReturnNumber
{
    public static function next(): string
    {
        $period = now()->format('Ym');
        $pattern = 'RET-'.$period.'-%';

        $last = SaleReturn::query()
            ->where('return_no', 'like', $pattern)
            ->orderByDesc('return_no')
            ->value('return_no');

        $sequence = $last === null ? 1 : ((int) substr((string) $last, -4)) + 1;

        return sprintf('RET-%s-%04d', $period, $sequence);
    }
}
