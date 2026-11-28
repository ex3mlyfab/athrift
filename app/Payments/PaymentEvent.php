<?php

declare(strict_types=1);

namespace App\Payments;

use Carbon\CarbonImmutable;

/**
 * Normalized outcome of a provider event (webhook) for one payment.
 */
final readonly class PaymentEvent
{
    public function __construct(
        public string $reference,
        public float $amount,
        public string $status,
        public ?CarbonImmutable $paidAt = null,
    ) {}

    public function isSuccessful(): bool
    {
        return $this->status === 'successful';
    }
}
