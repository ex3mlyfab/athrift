<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\PaymentTransaction;
use App\Payments\Contracts\PaymentGateway;
use App\Payments\PaymentEvent;
use App\Services\SavingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PaymentWebhookController extends Controller
{
    public function paystack(Request $request, PaymentGateway $gateway, SavingsService $savings): JsonResponse
    {
        $rawBody = $request->getContent();

        if (! $gateway->verifySignature($rawBody, $request->header('x-paystack-signature'))) {
            return response()->json(['message' => 'Invalid signature.'], 401);
        }

        /** @var array<string, mixed>|null $payload */
        $payload = json_decode($rawBody, true);

        if ($payload === null) {
            return response()->json(['message' => 'Malformed event.'], 422);
        }

        try {
            $event = $gateway->parseEvent($payload);
        } catch (InvalidArgumentException) {
            return response()->json(['message' => 'Malformed event.'], 422);
        }

        $transaction = PaymentTransaction::where('reference', $event->reference)->first();

        if ($transaction === null) {
            return response()->json(['message' => 'Ignored.']);
        }

        if ($transaction->status !== 'pending') {
            return response()->json(['message' => 'Already processed.']);
        }

        if (! $this->amountsMatch($transaction, $event)) {
            $transaction->update([
                'status' => 'failed',
                'payload' => $payload,
            ]);

            return response()->json(['message' => 'Amount mismatch.'], 422);
        }

        if (! $event->isSuccessful()) {
            $transaction->update([
                'status' => 'failed',
                'payload' => $payload,
            ]);

            return response()->json(['message' => 'Payment failed.']);
        }

        $contribution = $transaction->savingsContribution;

        if ($contribution === null) {
            $transaction->update([
                'status' => 'failed',
                'payload' => $payload,
            ]);

            return response()->json(['message' => 'Missing contribution.'], 422);
        }

        DB::transaction(function () use ($savings, $contribution, $transaction, $event, $payload): void {
            $savings->confirmDeposit($contribution);

            $transaction->update([
                'status' => 'successful',
                'paid_at' => $event->paidAt ?? now(),
                'payload' => $payload,
            ]);
        });

        return response()->json(['message' => 'Processed.']);
    }

    /**
     * The provider amount must equal both the recorded transaction and the
     * contribution it settles; anything else is treated as a failed attempt.
     */
    private function amountsMatch(PaymentTransaction $transaction, PaymentEvent $event): bool
    {
        $contribution = $transaction->savingsContribution;

        if ($contribution === null) {
            return false;
        }

        return abs($event->amount - (float) $transaction->amount) < 0.005
            && abs($event->amount - (float) $contribution->amount) < 0.005;
    }
}
