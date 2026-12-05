<?php

use App\Commerce\OrderService;
use App\Models\Loan;
use App\Models\LoanRepayment;
use App\Models\Sale;
use App\Models\User;
use App\Notifications\LoanApprovedNotification;
use App\Notifications\LoanDisbursedNotification;
use App\Notifications\OrderReadyNotification;
use App\Notifications\RepaymentReminderNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use NotificationChannels\WebPush\WebPushChannel;

uses(RefreshDatabase::class);

it('adds the web push channel to member notifications', function () {
    $loan = Loan::factory()->create();
    $repayment = LoanRepayment::factory()->for($loan)->create();
    $sale = Sale::create([
        'order_no' => 'ORD-PUSH-0001',
        'member_id' => $loan->user_id,
        'sale_type' => 'CASH',
        'total_amount' => 2000,
        'sale_date' => now(),
    ]);

    $member = $loan->user;

    expect((new LoanApprovedNotification($loan))->via($member))->toContain(WebPushChannel::class)
        ->and((new LoanDisbursedNotification($loan))->via($member))->toContain(WebPushChannel::class)
        ->and((new RepaymentReminderNotification($repayment))->via($member))->toContain(WebPushChannel::class)
        ->and((new OrderReadyNotification($sale))->via($member))->toContain(WebPushChannel::class);
});

it('builds loan push payloads with a title, body, and deep link', function () {
    $loan = Loan::factory()->create();
    $member = $loan->user;

    $approved = new LoanApprovedNotification($loan);
    $approvedPayload = $approved->toWebPush($member, $approved)->toArray();

    $disbursed = new LoanDisbursedNotification($loan);
    $disbursedPayload = $disbursed->toWebPush($member, $disbursed)->toArray();

    expect($approvedPayload['title'])->toBe('Loan approved')
        ->and($approvedPayload['body'])->toContain($loan->product->name)
        ->and($approvedPayload['data']['url'])->toBe('/portal/loans/'.$loan->id)
        ->and($disbursedPayload['title'])->toBe('Loan disbursed')
        ->and($disbursedPayload['body'])->toContain(number_format((float) $loan->principal_amount, 2))
        ->and($disbursedPayload['data']['url'])->toBe('/portal/loans/'.$loan->id);
});

it('stores database notifications for users with ULID identifiers', function () {
    $loan = Loan::factory()->create();
    $member = $loan->user;

    Notification::sendNow($member, new LoanDisbursedNotification($loan), ['database']);

    $this->assertDatabaseHas('notifications', [
        'notifiable_id' => $member->id,
        'notifiable_type' => User::class,
    ]);
});

it('builds repayment and order-ready push payloads with deep links', function () {
    $loan = Loan::factory()->create();
    $repayment = LoanRepayment::factory()->for($loan)->create();

    $reminder = new RepaymentReminderNotification($repayment);
    $reminderPayload = $reminder->toWebPush($loan->user, $reminder)->toArray();

    $sale = Sale::create([
        'order_no' => 'ORD-PUSH-0002',
        'member_id' => $loan->user_id,
        'sale_type' => 'CASH',
        'total_amount' => 2000,
        'sale_date' => now(),
    ]);

    $ready = new OrderReadyNotification($sale);
    $readyPayload = $ready->toWebPush($loan->user, $ready)->toArray();

    expect($reminderPayload['title'])->toBe('Repayment due')
        ->and($reminderPayload['data']['url'])->toBe('/portal/loans/'.$loan->id)
        ->and($readyPayload['title'])->toBe('Order ready')
        ->and($readyPayload['body'])->toContain('ready for pickup')
        ->and($readyPayload['data']['url'])->toBe('/portal/orders/'.$sale->id);
});

it('notifies the member when an order becomes ready', function () {
    Notification::fake();

    $member = User::factory()->create();
    $admin = User::factory()->admin()->create();

    $sale = Sale::create([
        'order_no' => 'ORD-PUSH-0003',
        'member_id' => $member->id,
        'sale_type' => 'CASH',
        'total_amount' => 2000,
        'sale_date' => now(),
        'status' => 'processing',
        'fulfilment_type' => 'pickup',
    ]);

    app(OrderService::class)->markReady($sale, $admin);

    expect($sale->fresh()->status)->toBe('ready');

    Notification::assertSentTo($member, OrderReadyNotification::class);
});
