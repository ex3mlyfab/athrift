<?php

declare(strict_types=1);

use App\Accounting\JournalLine;
use App\Accounting\JournalPayload;
use App\Accounting\LedgerService;
use App\Models\MemberReceivable;
use App\Models\User;
use App\Services\ReconciliationService;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);
});

function backfillLegacyCharge(User $member, string $amount = '300.00'): void
{
    app(LedgerService::class)->post(new JournalPayload(
        date: now(),
        memo: 'Legacy receivable charge',
        lines: [
            JournalLine::debit('receivable.members', $amount, $member->id, 'Legacy credit sale'),
            JournalLine::credit('revenue.fees', $amount, $member->id, 'Legacy fee'),
        ],
        idempotencyKey: 'legacy.receivable:'.$member->id,
    ));
}

it('registers an opening receivable for a control balance with no register row', function () {
    $member = User::factory()->create();

    backfillLegacyCharge($member);

    expect(app(ReconciliationService::class)->check('receivables'))->toHaveCount(1);

    $this->artisan('athrift:backfill-receivables')->assertSuccessful();

    $receivable = MemberReceivable::sole();

    expect($receivable->user_id)->toBe($member->id)
        ->and($receivable->type)->toBe(MemberReceivable::TYPE_OPENING)
        ->and($receivable->source_id)->toBeNull()
        ->and((string) $receivable->amount)->toBe('300.00')
        ->and((string) $receivable->settled_amount)->toBe('0.00')
        ->and($receivable->status)->toBe(MemberReceivable::STATUS_OPEN)
        ->and(app(ReconciliationService::class)->check('receivables'))->toBe([]);
});

it('is idempotent on a second run', function () {
    $member = User::factory()->create();

    backfillLegacyCharge($member);

    $this->artisan('athrift:backfill-receivables')->assertSuccessful();
    $this->artisan('athrift:backfill-receivables')->assertSuccessful();

    expect(MemberReceivable::count())->toBe(1)
        ->and((string) MemberReceivable::sole()->amount)->toBe('300.00');
});

it('only fills the gap when some of the balance is already registered', function () {
    $member = User::factory()->create();

    backfillLegacyCharge($member, '300.00');

    MemberReceivable::factory()->create([
        'user_id' => $member->id,
        'amount' => 200,
        'settled_amount' => 100,
    ]);

    $this->artisan('athrift:backfill-receivables')->assertSuccessful();

    $opening = MemberReceivable::query()->where('type', MemberReceivable::TYPE_OPENING)->sole();

    expect((string) $opening->amount)->toBe('200.00')
        ->and((float) MemberReceivable::query()->where('type', MemberReceivable::TYPE_OPENING)->sum('amount'))->toBe(200.0)
        ->and(app(ReconciliationService::class)->check('receivables'))->toBe([]);
});

it('does nothing when the register already matches the control balance', function () {
    $member = User::factory()->create();

    backfillLegacyCharge($member);

    MemberReceivable::factory()->create([
        'user_id' => $member->id,
        'amount' => 300,
        'settled_amount' => 0,
    ]);

    $this->artisan('athrift:backfill-receivables')
        ->expectsOutputToContain('Created 0 opening receivable(s) and topped up 0 existing one(s).')
        ->assertSuccessful();

    expect(MemberReceivable::query()->where('type', MemberReceivable::TYPE_OPENING)->count())->toBe(0)
        ->and(app(ReconciliationService::class)->check('receivables'))->toBe([]);
});

it('warns and fails when the register exceeds the control balance', function () {
    $member = User::factory()->create();

    MemberReceivable::factory()->create([
        'user_id' => $member->id,
        'amount' => 150,
        'settled_amount' => 0,
    ]);

    $this->artisan('athrift:backfill-receivables')
        ->expectsOutputToContain('register outstanding exceeds the control balance')
        ->assertExitCode(1);

    expect(MemberReceivable::query()->where('type', MemberReceivable::TYPE_OPENING)->count())->toBe(0);
});

it('tops up the opening row when a legacy charge appears after the first run', function () {
    $member = User::factory()->create();

    backfillLegacyCharge($member, '300.00');
    $this->artisan('athrift:backfill-receivables')->assertSuccessful();

    app(LedgerService::class)->post(new JournalPayload(
        date: now(),
        memo: 'Late legacy receivable charge',
        lines: [
            JournalLine::debit('receivable.members', '100.00', $member->id, 'Late legacy charge'),
            JournalLine::credit('revenue.fees', '100.00', $member->id, 'Late legacy fee'),
        ],
        idempotencyKey: 'legacy.receivable.late:'.$member->id,
    ));

    $this->artisan('athrift:backfill-receivables')
        ->expectsOutputToContain('Created 0 opening receivable(s) and topped up 1 existing one(s).')
        ->assertSuccessful();

    $opening = MemberReceivable::query()->where('type', MemberReceivable::TYPE_OPENING)->sole();

    expect((string) $opening->amount)->toBe('400.00')
        ->and((string) $opening->settled_amount)->toBe('0.00')
        ->and(MemberReceivable::count())->toBe(1)
        ->and(app(ReconciliationService::class)->check('receivables'))->toBe([]);
});

it('reopens a settled opening row when a late legacy charge appears', function () {
    $member = User::factory()->create();

    backfillLegacyCharge($member, '300.00');
    $this->artisan('athrift:backfill-receivables')->assertSuccessful();

    app(LedgerService::class)->post(new JournalPayload(
        date: now(),
        memo: 'Legacy cash settlement',
        lines: [
            JournalLine::debit('cash.bank', '300.00', $member->id, 'Legacy settlement'),
            JournalLine::credit('receivable.members', '300.00', $member->id, 'Legacy settlement'),
        ],
        idempotencyKey: 'legacy.receivable.settled:'.$member->id,
    ));

    MemberReceivable::query()->where('type', MemberReceivable::TYPE_OPENING)->update([
        'settled_amount' => '300.00',
        'status' => MemberReceivable::STATUS_SETTLED,
        'settled_at' => now(),
    ]);

    app(LedgerService::class)->post(new JournalPayload(
        date: now(),
        memo: 'Late legacy receivable charge',
        lines: [
            JournalLine::debit('receivable.members', '100.00', $member->id, 'Late legacy charge'),
            JournalLine::credit('revenue.fees', '100.00', $member->id, 'Late legacy fee'),
        ],
        idempotencyKey: 'legacy.receivable.late:'.$member->id,
    ));

    $this->artisan('athrift:backfill-receivables')->assertSuccessful();

    $opening = MemberReceivable::query()->where('type', MemberReceivable::TYPE_OPENING)->sole();

    expect((string) $opening->amount)->toBe('400.00')
        ->and((string) $opening->settled_amount)->toBe('300.00')
        ->and($opening->status)->toBe(MemberReceivable::STATUS_OPEN)
        ->and($opening->settled_at)->toBeNull()
        ->and(app(ReconciliationService::class)->check('receivables'))->toBe([]);
});
