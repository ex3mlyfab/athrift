<?php

declare(strict_types=1);

namespace App\Payments\Contracts;

use App\Models\SavingsContribution;
use App\Payments\PaymentEvent;

interface PaymentGateway
{
    /**
     * Start a hosted checkout for a declared deposit.
     *
     * @return array{authorization_url: string, reference: string}
     */
    public function initialize(SavingsContribution $contribution): array;

    /**
     * Verify a webhook body against the provider signature header.
     */
    public function verifySignature(string $rawBody, ?string $signature): bool;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function parseEvent(array $payload): PaymentEvent;
}
