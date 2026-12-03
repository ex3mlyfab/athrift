<?php

use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\LedgerLine;
use App\Models\User;
use App\Services\EquityService;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;

beforeEach(function () {
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);
});

function acc10Line(JournalEntry $journal, string $code): ?LedgerLine
{
    $accountId = Account::where('code', $code)->value('id');

    return $journal->lines->firstWhere('account_id', $accountId);
}

function acc10Journal(string $key): JournalEntry
{
    return JournalEntry::where('idempotency_key', $key)->firstOrFail();
}

it('posts a share purchase to share capital', function () {
    $member = User::factory()->create();

    app(EquityService::class)->purchaseShares($member->id, 25000.0, 'SH-001');

    $journal = acc10Journal('share.purchase:SH-001');

    expect(acc10Line($journal, '1000')->type)->toBe('debit')
        ->and(acc10Line($journal, '1000')->member_id)->toBe($member->id)
        ->and((string) acc10Line($journal, '1000')->amount)->toBe('25000.0000')
        ->and(acc10Line($journal, '3000')->type)->toBe('credit');
});

it('does not double post a replayed share purchase', function () {
    $service = app(EquityService::class);
    $member = User::factory()->create();

    $service->purchaseShares($member->id, 5000.0, 'SH-002');
    $service->purchaseShares($member->id, 5000.0, 'SH-002');

    expect(JournalEntry::where('idempotency_key', 'share.purchase:SH-002')->count())->toBe(1);
});

it('posts dividend declaration and payment', function () {
    $service = app(EquityService::class);

    $service->declareDividend(10000.0, 'DIV-2026');
    $service->payDividend(4000.0, 'DIV-2026-P1');

    $declared = acc10Journal('dividend.declared:DIV-2026');
    $paid = acc10Journal('dividend.paid:DIV-2026-P1');

    expect(acc10Line($declared, '3100')->type)->toBe('debit')
        ->and(acc10Line($declared, '2300')->type)->toBe('credit')
        ->and((string) acc10Line($declared, '2300')->amount)->toBe('10000.0000')
        ->and(acc10Line($paid, '2300')->type)->toBe('debit')
        ->and(acc10Line($paid, '1000')->type)->toBe('credit')
        ->and((string) acc10Line($paid, '1000')->amount)->toBe('4000.0000');
});

it('posts uncollected and collected fines to fine revenue', function () {
    $member = User::factory()->create();
    $service = app(EquityService::class);

    $service->chargeFine($member->id, 500.0, 'FINE-UNPAID');
    $service->chargeFine($member->id, 300.0, 'FINE-PAID', collected: true);

    $unpaid = acc10Journal('fine.charged:FINE-UNPAID');
    $collected = acc10Journal('fine.charged:FINE-PAID');

    expect(acc10Line($unpaid, '1200')->type)->toBe('debit')
        ->and(acc10Line($unpaid, '1200')->member_id)->toBe($member->id)
        ->and(acc10Line($unpaid, '4200')->type)->toBe('credit')
        ->and(acc10Line($collected, '1000')->type)->toBe('debit')
        ->and(acc10Line($collected, '4200')->type)->toBe('credit');
});

it('posts a bank charge as an expense against cash', function () {
    app(EquityService::class)->recordBankCharge(150.0, 'BC-01');

    $journal = acc10Journal('bank.charge:BC-01');

    expect(acc10Line($journal, '5100')->type)->toBe('debit')
        ->and(acc10Line($journal, '1000')->type)->toBe('credit')
        ->and((string) acc10Line($journal, '1000')->amount)->toBe('150.0000');
});

it('posts inventory shrinkage and gains in opposite directions', function () {
    $service = app(EquityService::class);

    $service->recordInventoryShrinkage(900.0, 'ADJ-SHRINK');
    $service->recordInventoryGain(400.0, 'ADJ-GAIN');

    $shrinkage = acc10Journal('inventory.shrinkage:ADJ-SHRINK');
    $gain = acc10Journal('inventory.gain:ADJ-GAIN');

    expect(acc10Line($shrinkage, '5600')->type)->toBe('debit')
        ->and(acc10Line($shrinkage, '1400')->type)->toBe('credit')
        ->and(acc10Line($gain, '1400')->type)->toBe('debit')
        ->and(acc10Line($gain, '4500')->type)->toBe('credit')
        ->and((string) acc10Line($gain, '4500')->amount)->toBe('400.0000');
});

it('transfers retained earnings to reserves', function () {
    app(EquityService::class)->transferToReserve(7500.0, 'YE-2026');

    $journal = acc10Journal('year_end.reserve:YE-2026');

    expect(acc10Line($journal, '3100')->type)->toBe('debit')
        ->and(acc10Line($journal, '3200')->type)->toBe('credit')
        ->and((string) acc10Line($journal, '3200')->amount)->toBe('7500.0000');
});

it('posts member-tagged dividend payouts and savings-collected fines', function () {
    $member = User::factory()->create();
    $service = app(EquityService::class);

    $service->payDividendTo($member->id, 1200.0, 'DIV-2026-A1');
    $service->collectFineFromSavings($member->id, 200.0, 'FINE-SAV-01');

    $dividend = acc10Journal('dividend.paid:DIV-2026-A1');
    $fine = acc10Journal('fine.savings:FINE-SAV-01');

    expect(acc10Line($dividend, '2300')->type)->toBe('debit')
        ->and(acc10Line($dividend, '2300')->member_id)->toBe($member->id)
        ->and(acc10Line($dividend, '1000')->type)->toBe('credit')
        ->and(acc10Line($fine, '2100')->type)->toBe('debit')
        ->and(acc10Line($fine, '2100')->member_id)->toBe($member->id)
        ->and(acc10Line($fine, '4200')->type)->toBe('credit')
        ->and((string) acc10Line($fine, '4200')->amount)->toBe('200.0000');
});

it('rejects non-positive amounts and blank references', function () {
    $service = app(EquityService::class);

    expect(fn () => $service->recordBankCharge(0.0, 'BC-02'))
        ->toThrow(InvalidArgumentException::class)
        ->and(fn () => $service->recordBankCharge(100.0, ' '))
        ->toThrow(InvalidArgumentException::class)
        ->and(JournalEntry::count())->toBe(0);
});
