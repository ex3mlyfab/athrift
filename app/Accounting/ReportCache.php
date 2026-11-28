<?php

namespace App\Accounting;

use Illuminate\Support\Facades\Cache;

/**
 * Version gate that keeps cached reports coherent with the ledger.
 *
 * Every posting or reversal bumps the version, so cached payloads keyed by
 * the previous version are simply never read again.
 */
final class ReportCache
{
    public const VERSION_KEY = 'accounting.reports.version';

    public static function version(): int
    {
        return (int) Cache::get(self::VERSION_KEY, 1);
    }

    public static function invalidate(): void
    {
        Cache::forever(self::VERSION_KEY, self::version() + 1);
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    public static function key(string $report, array $parameters): string
    {
        return 'accounting.reports.v'.self::version().'.'.$report.'.'.md5((string) json_encode($parameters));
    }
}
