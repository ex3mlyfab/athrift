<?php

use App\Models\ActivityLog;
use App\Models\JournalEntry;
use App\Models\Loan;
use App\Models\LoanRepayment;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RbacSeeder::class);
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);
});

function sec11MemberWithRepayment(): array
{
    $member = User::factory()->create();

    $loan = Loan::factory()->create([
        'user_id' => $member->id,
        'status' => 'active',
        'balance' => 5000,
    ]);

    $repayment = LoanRepayment::factory()->create(['loan_id' => $loan->id]);

    return [$member, $loan, $repayment];
}

function sec11LoginAdminWithRole(string $role): User
{
    $admin = User::factory()->admin()->create();
    $admin->roles()->attach(Role::where('name', $role)->firstOrFail());
    app('auth')->guard('admin')->setUser($admin);

    return $admin;
}

it('only records an intent when a member requests a repayment', function () {
    [$member, $loan, $repayment] = sec11MemberWithRepayment();

    $this->actingAs($member)
        ->post(route('portal.loans.repayments.pay', $repayment->id))
        ->assertRedirect();

    $repayment->refresh();

    expect($repayment->status)->toBe('pending')
        ->and($repayment->paid_at)->toBeNull()
        ->and($repayment->payment_method)->toBeNull()
        ->and($loan->fresh()->balance)->toBe('5000.00')
        ->and($loan->fresh()->status)->toBe('active')
        ->and(JournalEntry::count())->toBe(0);

    $intent = ActivityLog::where('action', 'loan.repayment.intent')->firstOrFail();

    expect($intent->actor_id)->toBe($member->id)
        ->and($intent->actor_type)->toBe('member')
        ->and($intent->subject_type)->toBe(LoanRepayment::class)
        ->and($intent->subject_id)->toBe($repayment->id)
        ->and($intent->new_values['amount'])->toEqual(5000);
});

it('lets an admin holding loans.repayments.record settle the repayment and post a balanced journal', function () {
    [$member, $loan, $repayment] = sec11MemberWithRepayment();
    $admin = sec11LoginAdminWithRole('loan_officer');

    expect(auth()->check())->toBeFalse();

    $this->post(route('admin.loans.repayments.record', $repayment->id), [
        'payment_method' => 'bank_transfer',
    ])->assertRedirect();

    $repayment->refresh();

    expect($repayment->status)->toBe('paid')
        ->and($repayment->paid_at)->not->toBeNull()
        ->and($repayment->payment_method)->toBe('bank_transfer')
        ->and($loan->fresh()->balance)->toBe('0.00')
        ->and($loan->fresh()->status)->toBe('completed');

    $journal = JournalEntry::where('idempotency_key', 'loan.repayment:'.$repayment->id)->firstOrFail();

    expect($journal->status)->toBe('posted')
        ->and($journal->created_by)->toBe($admin->id);

    $debits = $journal->lines()->where('type', 'debit')->sum('amount');
    $credits = $journal->lines()->where('type', 'credit')->sum('amount');

    expect((float) $debits)->toBe(5000.0)
        ->and((float) $credits)->toBe(5000.0);
});

it('forbids admins without loans.repayments.record from recording a repayment', function () {
    [$member, $loan, $repayment] = sec11MemberWithRepayment();
    sec11LoginAdminWithRole('auditor');

    $this->post(route('admin.loans.repayments.record', $repayment->id), [
        'payment_method' => 'cash',
    ])->assertForbidden();

    expect($repayment->fresh()->status)->toBe('pending')
        ->and($loan->fresh()->balance)->toBe('5000.00')
        ->and(JournalEntry::count())->toBe(0);
});
