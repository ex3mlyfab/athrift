<?php

namespace Tests;

use App\Commerce\Exceptions\InvalidProcurementStateException;
use App\Models\PaymentVoucher;
use App\Models\User;
use App\Services\SupplierPaymentService;
use Closure;
use Illuminate\Support\Facades\DB;
use Throwable;

final class SupplierPaymentConcurrency
{
    public static function task(
        string $databasePath,
        string $paymentId,
        string $confirmerId,
        string $idempotencyKey,
        string $paymentReference,
        string $paidAt,
    ): Closure {
        return static fn (): array => self::confirm($databasePath, $paymentId, $confirmerId, $idempotencyKey, $paymentReference, $paidAt);
    }

    /**
     * @return array{result: string, payment_id?: string, message?: string, type?: string}
     */
    public static function confirm(
        string $databasePath,
        string $paymentId,
        string $confirmerId,
        string $idempotencyKey,
        string $paymentReference,
        string $paidAt,
    ): array {
        config([
            'database.default' => 'proc08_race',
            'database.connections.proc08_race' => [
                ...config('database.connections.sqlite'),
                'database' => $databasePath,
                'busy_timeout' => 10_000,
                'transaction_mode' => 'IMMEDIATE',
            ],
        ]);
        DB::setDefaultConnection('proc08_race');
        DB::purge('proc08_race');

        try {
            $paid = app(SupplierPaymentService::class)->confirm(
                PaymentVoucher::query()->findOrFail($paymentId),
                ['idempotency_key' => $idempotencyKey, 'payment_reference' => $paymentReference, 'paid_at' => $paidAt],
                User::query()->findOrFail($confirmerId),
            );

            return ['result' => 'paid', 'payment_id' => $paid->id];
        } catch (InvalidProcurementStateException $exception) {
            return ['result' => 'blocked', 'message' => $exception->getMessage()];
        } catch (Throwable $exception) {
            return ['result' => 'error', 'type' => $exception::class, 'message' => $exception->getMessage()];
        }
    }
}
