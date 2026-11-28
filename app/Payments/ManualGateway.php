<?php

declare(strict_types=1);

namespace App\Payments;

use App\Models\SavingsContribution;
use App\Payments\Contracts\PaymentGateway;
use DomainException;

/**
 * No provider configured: deposits are declared and confirmed by finance.
 */
class ManualGateway implements PaymentGateway
{
    public function initialize(SavingsContribution $contribution): array
    {
        throw new DomainException('No online payment provider is configured.');
    }

    public function verifySignature(string $rawBody, ?string $signature): bool
    {
        return false;
    }

    public function parseEvent(array $payload): PaymentEvent
    {
        throw new DomainException('No online payment provider is configured.');
    }
}
