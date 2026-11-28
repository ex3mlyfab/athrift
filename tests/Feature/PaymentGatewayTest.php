<?php

use App\Models\SavingsContribution;
use App\Models\SavingsPlan;
use App\Models\User;
use App\Models\UserSavingsAccount;
use App\Payments\Contracts\PaymentGateway;
use App\Payments\ManualGateway;
use App\Payments\PaystackGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'payments.driver' => 'manual',
        'payments.paystack.secret_key' => 'sk_test_gap04',
        'payments.paystack.base_url' => 'https://api.paystack.co',
        'payments.paystack.currency' => 'NGN',
    ]);

    app()->forgetInstance(PaymentGateway::class);
});

function gap04GatewayAccount(): SavingsContribution
{
    $user = User::factory()->create(['email' => 'member@example.com']);

    $plan = SavingsPlan::create([
        'name' => 'Auto Save',
        'type' => 'regular',
        'interest_rate' => 0,
        'minimum_balance' => 0,
    ]);

    $account = UserSavingsAccount::create([
        'user_id' => $user->id,
        'savings_plan_id' => $plan->id,
        'status' => 'active',
        'balance' => 0,
    ]);

    return SavingsContribution::create([
        'user_savings_account_id' => $account->id,
        'amount' => 1500,
        'type' => 'deposit',
        'channel' => 'bank_transfer',
        'status' => 'pending',
        'reference' => 'DEP-GAP04INIT',
        'declared_at' => now(),
    ]);
}

it('binds the manual gateway by default', function () {
    expect(app(PaymentGateway::class))->toBeInstanceOf(ManualGateway::class);
});

it('binds the paystack gateway when configured', function () {
    config(['payments.driver' => 'paystack']);
    app()->forgetInstance(PaymentGateway::class);

    expect(app(PaymentGateway::class))->toBeInstanceOf(PaystackGateway::class);
});

it('initializes a paystack checkout with the amount in kobo', function () {
    config(['payments.driver' => 'paystack']);
    app()->forgetInstance(PaymentGateway::class);

    Http::preventStrayRequests();
    Http::fake([
        'api.paystack.co/transaction/initialize' => Http::response([
            'status' => true,
            'data' => [
                'authorization_url' => 'https://checkout.paystack.com/gap04',
                'reference' => 'DEP-GAP04INIT',
            ],
        ]),
    ]);

    $contribution = gap04GatewayAccount();

    $initialized = app(PaymentGateway::class)->initialize($contribution);

    expect($initialized)->toBe([
        'authorization_url' => 'https://checkout.paystack.com/gap04',
        'reference' => 'DEP-GAP04INIT',
    ]);

    Http::assertSent(function (Request $request): bool {
        return $request->url() === 'https://api.paystack.co/transaction/initialize'
            && $request->method() === 'POST'
            && $request['email'] === 'member@example.com'
            && $request['amount'] === 150000
            && $request['currency'] === 'NGN'
            && $request['reference'] === 'DEP-GAP04INIT'
            && $request->hasHeader('Authorization', 'Bearer sk_test_gap04');
    });
});

it('refuses to initialize without a secret key', function () {
    config([
        'payments.driver' => 'paystack',
        'payments.paystack.secret_key' => '',
    ]);
    app()->forgetInstance(PaymentGateway::class);

    app(PaymentGateway::class)->initialize(gap04GatewayAccount());
})->throws(DomainException::class);

it('verifies the webhook signature against the raw body', function () {
    $gateway = new PaystackGateway;
    $body = '{"event":"charge.success"}';
    $signature = hash_hmac('sha512', $body, 'sk_test_gap04');

    expect($gateway->verifySignature($body, $signature))->toBeTrue()
        ->and($gateway->verifySignature($body, str_repeat('a', 128)))->toBeFalse()
        ->and($gateway->verifySignature($body, null))->toBeFalse()
        ->and($gateway->verifySignature($body.' ', $signature))->toBeFalse();
});

it('parses a successful paystack event', function () {
    $event = (new PaystackGateway)->parseEvent([
        'event' => 'charge.success',
        'data' => [
            'reference' => 'DEP-GAP04INIT',
            'amount' => 250050,
            'status' => 'success',
            'paid_at' => '2026-11-28T10:00:00.000Z',
        ],
    ]);

    expect($event->reference)->toBe('DEP-GAP04INIT')
        ->and($event->amount)->toBe(2500.5)
        ->and($event->status)->toBe('successful')
        ->and($event->isSuccessful())->toBeTrue()
        ->and($event->paidAt)->not->toBeNull();
});

it('maps non-success paystack events to failed', function () {
    $event = (new PaystackGateway)->parseEvent([
        'event' => 'charge.failed',
        'data' => [
            'reference' => 'DEP-GAP04INIT',
            'amount' => 150000,
            'status' => 'failed',
            'paid_at' => null,
        ],
    ]);

    expect($event->status)->toBe('failed')
        ->and($event->isSuccessful())->toBeFalse()
        ->and($event->paidAt)->toBeNull();
});

it('rejects a malformed paystack event payload', function () {
    (new PaystackGateway)->parseEvent(['event' => 'charge.success']);
})->throws(InvalidArgumentException::class);

it('never initializes or verifies under the manual gateway', function () {
    $gateway = new ManualGateway;

    expect($gateway->verifySignature('{}', str_repeat('a', 128)))->toBeFalse();

    $gateway->initialize(gap04GatewayAccount());
})->throws(DomainException::class);
