<?php

use App\Models\Loan;
use App\Models\LoanRepayment;
use App\Models\User;
use App\Notifications\LoanApprovedNotification;
use App\Notifications\RepaymentReminderNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function inboxNotification(User $user, bool $read = false, array $data = []): DatabaseNotification
{
    return $user->notifications()->create([
        'id' => (string) Str::uuid(),
        'type' => LoanApprovedNotification::class,
        'data' => array_merge([
            'message' => 'Your loan application has been approved.',
            'url' => '/portal/loans/loan-1',
        ], $data),
        'read_at' => $read ? now() : null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

it('redirects guests from the notification inbox', function () {
    $this->get(route('portal.notifications.index'))->assertRedirect(route('portal.login'));
});

it('lists only the member notifications with their unread count', function () {
    $this->withoutVite();

    $member = User::factory()->create();
    $other = User::factory()->create();

    inboxNotification($member);
    inboxNotification($other);
    inboxNotification($member, read: true);

    $this->actingAs($member)
        ->get(route('portal.notifications.index'))
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->component('portal/notifications')
            ->has('notifications.data', 2)
            ->where('notifications.total', 2)
            ->where('unread', 1)
            ->where('unread_notifications', 1));
});

it('marks a single notification read for its owner only', function () {
    $member = User::factory()->create();
    $other = User::factory()->create();

    $own = inboxNotification($member);
    $foreign = inboxNotification($other);

    $this->actingAs($member)
        ->post(route('portal.notifications.read', $own->id))
        ->assertRedirect();

    expect($own->fresh()->read_at)->not->toBeNull();

    $this->actingAs($member)
        ->post(route('portal.notifications.read', $foreign->id))
        ->assertRedirect();

    expect($foreign->fresh()->read_at)->toBeNull()
        ->and($other->unreadNotifications()->count())->toBe(1);
});

it('marks all of the member notifications as read', function () {
    $member = User::factory()->create();
    $other = User::factory()->create();

    inboxNotification($member);
    inboxNotification($member);
    inboxNotification($member, read: true);
    inboxNotification($other);

    $this->actingAs($member)
        ->post(route('portal.notifications.read-all'))
        ->assertRedirect()
        ->assertSessionHas('success');

    expect($member->fresh()->unreadNotifications()->count())->toBe(0)
        ->and($other->fresh()->unreadNotifications()->count())->toBe(1);
});

it('deep links loan notifications to the member loan page', function () {
    $loan = Loan::factory()->create();

    $approved = (new LoanApprovedNotification($loan))->toArray($loan->user);
    $reminder = (new RepaymentReminderNotification(
        LoanRepayment::factory()->for($loan)->create()
    ))->toArray($loan->user);

    expect($approved['url'])->toBe('/portal/loans/'.$loan->id)
        ->and($approved['loan_id'])->toBe($loan->id)
        ->and($reminder['url'])->toBe('/portal/loans/'.$loan->id)
        ->and($reminder['loan_id'])->toBe($loan->id);
});
