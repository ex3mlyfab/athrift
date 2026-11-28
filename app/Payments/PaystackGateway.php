<?php

declare(strict_types=1);

namespace App\Payments;

use App\Models\SavingsContribution;
use App\Payments\Contracts\PaymentGateway;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;

/**
 * Paystack hosted checkout + signed webhooks.
 *
 * Paystack speaks kobo (integer minor units) and signs every webhook body with
 * HMAC-SHA512 keyed by the secret key, sent as `x-paystack-signature`.
 */
class PaystackGateway implements PaymentGateway
{
    public function initialize(SavingsContribution $contribution): array
    {
        $secret = $this->secretKey();

        if ($secret === '') {
            throw new DomainException('Paystack is not configured: the secret key is missing.');
        }

        $contribution->loadMissing('userSavingsAccount.user');
        $member = $contribution->userSavingsAccount->user;

        $response = Http::baseUrl((string) config('payments.paystack.base_url', 'https://api.paystack.co'))
            ->withToken($secret)
            ->acceptJson()
            ->timeout(15)
            ->connectTimeout(5)
            ->post('transaction/initialize', [
                'email' => $member->email,
                'amount' => (int) round((float) $contribution->amount * 100),
                'currency' => (string) config('payments.paystack.currency', 'NGN'),
                'reference' => $contribution->reference,
                'callback_url' => route('portal.savings.index'),
                'metadata' => ['contribution_id' => $contribution->id],
            ])
            ->throw();

        $authorizationUrl = $response->json('data.authorization_url');
        $reference = $response->json('data.reference');

        if (! is_string($authorizationUrl) || $authorizationUrl === ''
            || ! is_string($reference) || $reference === '') {
            throw new RuntimeException('Paystack returned an unexpected initialization response.');
        }

        return [
            'authorization_url' => $authorizationUrl,
            'reference' => $reference,
        ];
    }

    public function verifySignature(string $rawBody, ?string $signature): bool
    {
        $secret = $this->secretKey();

        if ($secret === '' || $signature === null || $signature === '') {
            return false;
        }

        return hash_equals(hash_hmac('sha512', $rawBody, $secret), $signature);
    }

    public function parseEvent(array $payload): PaymentEvent
    {
        $data = $payload['data'] ?? null;

        if (! is_array($data)) {
            throw new InvalidArgumentException('Malformed Paystack event payload.');
        }

        $reference = $data['reference'] ?? null;
        $amount = $data['amount'] ?? null;

        if (! is_string($reference) || $reference === '' || ! is_numeric($amount)) {
            throw new InvalidArgumentException('Malformed Paystack event payload.');
        }

        $paidAt = $data['paid_at'] ?? null;

        return new PaymentEvent(
            reference: $reference,
            amount: (int) $amount / 100,
            status: ($data['status'] ?? null) === 'success' ? 'successful' : 'failed',
            paidAt: is_string($paidAt) ? CarbonImmutable::make($paidAt) : null,
        );
    }

    private function secretKey(): string
    {
        return (string) config('payments.paystack.secret_key', '');
    }
}
