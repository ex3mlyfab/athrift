<?php

use App\Models\JournalEntry;
use App\Models\PaymentTransaction;
use App\Models\SavingsContribution;
use App\Models\SavingsPlan;
use App\Models\User;
use App\Models\UserSavingsAccount;
use App\Payments\Contracts\PaymentGateway;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);

    config([
        'payments.driver' => 'paystack',
        'payments.paystack.secret_key' => 'sk_test_gap04',
        'payments.paystack.base_url' => 'https://api.paystack.co',
        'payments.paystack.currency' => 'NGN',
    ]);

    app()->forgetInstance(PaymentGateway::class);
});

function gap04MemberAccount(float $balance = 0): array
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
        'balance' => $balance,
    ]);

    return [$user, $account];
}

function gap04Deposit(UserSavingsAccount $account, float $amount = 1500, string $reference = 'DEP-GAP04A'): array
{
    $contribution = SavingsContribution::create([
        'user_savings_account_id' => $account->id,
        'amount' => $amount,
        'type' => 'deposit',
        'channel' => 'bank_transfer',
        'status' => 'pending',
        'reference' => $reference,
        'declared_at' => now(),
    ]);

    $transaction = PaymentTransaction::create([
        'user_id' => $account->user_id,
        'savings_contribution_id' => $contribution->id,
        'provider' => 'paystack',
        'reference' => $reference,
        'amount' => $amount,
        'currency' => 'NGN',
        'status' => 'pending',
    ]);

    return [$contribution, $transaction];
}

function gap04Event(string $reference, int $amountKobo = 150000, string $status = 'success'): array
{
    return [
        'event' => $status === 'success' ? 'charge.success' : 'charge.failed',
        'data' => [
            'reference' => $reference,
            'amount' => $amountKobo,
            'status' => $status,
            'paid_at' => '2026-11-28T10:00:00.000Z',
        ],
    ];
}

/**
 * @param  array<string, mixed>  $payload
 */
function gap04Webhook(array $payload, ?string $signature = null)
{
    $body = json_encode($payload, JSON_THROW_ON_ERROR);
    $signature ??= hash_hmac('sha512', $body, 'sk_test_gap04');

    return test()->call('POST', route('webhooks.payments.paystack'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_PAYSTACK_SIGNATURE' => $signature,
    ], $body);
}

it('rejects a webhook with an invalid signature without writing anything', function () {
    [, $account] = gap04MemberAccount();
    [$contribution, $transaction] = gap04Deposit($account);

    gap04Webhook(gap04Event('DEP-GAP04A'), 'not-a-real-signature')->assertStatus(401);

    expect((float) $account->fresh()->balance)->toBe(0.0)
        ->and($contribution->fresh()->status)->toBe('pending')
        ->and($transaction->fresh()->status)->toBe('pending')
        ->and(JournalEntry::count())->toBe(0);
});

it('confirms the deposit once for a valid success event', function () {
    [, $account] = gap04MemberAccount();
    [$contribution, $transaction] = gap04Deposit($account);

    gap04Webhook(gap04Event('DEP-GAP04A'))->assertOk();

    expect((float) $account->fresh()->balance)->toBe(1500.0)
        ->and($contribution->fresh()->status)->toBe('completed')
        ->and($contribution->fresh()->confirmed_at)->not->toBeNull()
        ->and(JournalEntry::count())->toBe(1);

    $transaction->refresh();

    expect($transaction->status)->toBe('successful')
        ->and($transaction->paid_at)->not->toBeNull()
        ->and($transaction->payload['event'])->toBe('charge.success');

    gap04Webhook(gap04Event('DEP-GAP04A'))->assertOk();

    expect((float) $account->fresh()->balance)->toBe(1500.0)
        ->and(JournalEntry::count())->toBe(1)
        ->and($transaction->fresh()->status)->toBe('successful');
});

it('records a failure and refuses to credit when the amount does not match', function () {
    [, $account] = gap04MemberAccount();
    [$contribution, $transaction] = gap04Deposit($account);

    gap04Webhook(gap04Event('DEP-GAP04A', 500))->assertStatus(422);

    expect((float) $account->fresh()->balance)->toBe(0.0)
        ->and($contribution->fresh()->status)->toBe('pending')
        ->and($transaction->fresh()->status)->toBe('failed')
        ->and(JournalEntry::count())->toBe(0);

    gap04Webhook(gap04Event('DEP-GAP04A'))->assertOk();

    expect((float) $account->fresh()->balance)->toBe(0.0)
        ->and($contribution->fresh()->status)->toBe('pending')
        ->and(JournalEntry::count())->toBe(0);
});

it('ignores webhooks for unknown references', function () {
    gap04Webhook(gap04Event('DEP-UNKNOWN'))->assertOk();

    expect(PaymentTransaction::count())->toBe(0)
        ->and(SavingsContribution::count())->toBe(0);
});

it('marks the transaction failed and leaves the deposit pending for a failed payment', function () {
    [, $account] = gap04MemberAccount();
    [$contribution, $transaction] = gap04Deposit($account);

    gap04Webhook(gap04Event('DEP-GAP04A', 150000, 'failed'))->assertOk();

    expect((float) $account->fresh()->balance)->toBe(0.0)
        ->and($contribution->fresh()->status)->toBe('pending')
        ->and($transaction->fresh()->status)->toBe('failed')
        ->and(JournalEntry::count())->toBe(0);
});

it('keeps the manual declare flow when no provider is configured', function () {
    config(['payments.driver' => 'manual']);
    app()->forgetInstance(PaymentGateway::class);

    [$member, $account] = gap04MemberAccount(500);

    test()->actingAs($member)
        ->post(route('portal.savings.deposits.store', $account->id), [
            'amount' => 700,
            'channel' => 'bank_transfer',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect((float) $account->fresh()->balance)->toBe(500.0)
        ->and(SavingsContribution::sole()->status)->toBe('pending')
        ->and(PaymentTransaction::count())->toBe(0);
});

it('starts a paystack checkout for portal deposits when configured', function () {
    Http::preventStrayRequests();
    Http::fake(function ($request) {
        return Http::response([
            'status' => true,
            'data' => [
                'authorization_url' => 'https://checkout.paystack.com/gap04',
                'reference' => $request['reference'],
            ],
        ]);
    });

    [$member, $account] = gap04MemberAccount();

    test()->actingAs($member)
        ->post(route('portal.savings.deposits.store', $account->id), [
            'amount' => 1500,
            'channel' => 'bank_transfer',
            'idempotency_key' => 'gap04-checkout',
        ], ['X-Inertia' => 'true'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', 'https://checkout.paystack.com/gap04');

    $contribution = SavingsContribution::sole();
    $transaction = PaymentTransaction::sole();

    expect($contribution->status)->toBe('pending')
        ->and($transaction->status)->toBe('pending')
        ->and($transaction->provider)->toBe('paystack')
        ->and($transaction->reference)->toBe($contribution->reference)
        ->and($transaction->savings_contribution_id)->toBe($contribution->id)
        ->and($transaction->payload['authorization_url'])->toBe('https://checkout.paystack.com/gap04')
        ->and((float) $account->fresh()->balance)->toBe(0.0);

    Http::assertSent(fn ($request): bool => $request['amount'] === 150000
        && $request['email'] === 'member@example.com'
        && $request['reference'] === $contribution->reference);
});
