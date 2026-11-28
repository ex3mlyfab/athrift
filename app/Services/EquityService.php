<?php

namespace App\Services;

use App\Accounting\JournalLine;
use App\Accounting\JournalPayload;
use App\Accounting\LedgerService;
use App\Models\JournalEntry;
use Athrift\Shared\Domain\Money;
use InvalidArgumentException;

/**
 * Posts equity, dividend, fine, bank charge and inventory adjustment events.
 *
 * Each event is an explicit business trigger with a deterministic idempotency
 * key so retried admin actions cannot double post.
 */
class EquityService
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly MemberReceivableService $receivables,
    ) {}

    public function purchaseShares(string $memberId, float $amount, string $reference, ?string $idempotencyKey = null): JournalEntry
    {
        return $this->post('share.purchase', $reference, 'Share purchase', [
            JournalLine::debit('cash.bank', $this->value($amount), $memberId, 'Share purchase'),
            JournalLine::credit('equity.share_capital', $this->value($amount), $memberId, 'Share purchase'),
        ], $idempotencyKey);
    }

    public function refundShares(string $memberId, float $amount, string $reference, ?string $idempotencyKey = null, string $creditPurpose = 'cash.bank'): JournalEntry
    {
        return $this->post('share.refund', $reference, 'Share refund', [
            JournalLine::debit('equity.share_capital', $this->value($amount), $memberId, 'Share refund'),
            JournalLine::credit($creditPurpose, $this->value($amount), $memberId, 'Share refund'),
        ], $idempotencyKey);
    }

    public function declareDividend(float $amount, string $reference, ?string $idempotencyKey = null): JournalEntry
    {
        return $this->post('dividend.declared', $reference, 'Dividend declared', [
            JournalLine::debit('equity.retained', $this->value($amount), memo: 'Dividend declared'),
            JournalLine::credit('dividend.payable', $this->value($amount), memo: 'Dividend declared'),
        ], $idempotencyKey);
    }

    public function payDividend(float $amount, string $reference, ?string $idempotencyKey = null): JournalEntry
    {
        return $this->post('dividend.paid', $reference, 'Dividend paid', [
            JournalLine::debit('dividend.payable', $this->value($amount), memo: 'Dividend paid'),
            JournalLine::credit('cash.bank', $this->value($amount), memo: 'Dividend paid'),
        ], $idempotencyKey);
    }

    /**
     * Pay one member's dividend allocation, tagging the payable debit so the
     * member-level dividend subledger can be reconciled. Withheld tax is
     * accrued to `dividend.wht_payable` instead of leaving the bank.
     */
    public function payDividendTo(string $memberId, float $amount, string $reference, ?string $idempotencyKey = null, float $whtAmount = 0.0): JournalEntry
    {
        $gross = round($amount, 2);
        $wht = round($whtAmount, 2);

        if ($wht < 0 || $wht > $gross) {
            throw new InvalidArgumentException('The withholding tax must be between zero and the dividend amount.');
        }

        $net = round($gross - $wht, 2);

        $lines = [
            JournalLine::debit('dividend.payable', $this->value($gross), $memberId, 'Dividend paid'),
        ];

        if ($net > 0) {
            $lines[] = JournalLine::credit('cash.bank', $this->value($net), $memberId, 'Dividend paid');
        }

        if ($wht > 0) {
            $lines[] = JournalLine::credit('dividend.wht_payable', $this->value($wht), $memberId, 'Dividend WHT withheld');
        }

        return $this->post('dividend.paid', $reference, 'Dividend paid', $lines, $idempotencyKey);
    }

    public function remitDividendWht(float $amount, string $reference, ?string $idempotencyKey = null): JournalEntry
    {
        return $this->post('dividend.wht_remitted', $reference, 'Dividend WHT remitted', [
            JournalLine::debit('dividend.wht_payable', $this->value($amount), memo: 'Dividend WHT remitted'),
            JournalLine::credit('cash.bank', $this->value($amount), memo: 'Dividend WHT remitted'),
        ], $idempotencyKey);
    }

    public function chargeFine(string $memberId, float $amount, string $reference, bool $collected = false, ?string $idempotencyKey = null): JournalEntry
    {
        $entry = $this->post('fine.charged', $reference, 'Member fine', [
            JournalLine::debit($collected ? 'cash.bank' : 'receivable.members', $this->value($amount), $memberId, 'Member fine'),
            JournalLine::credit('revenue.fines', $this->value($amount), $memberId, 'Member fine'),
        ], $idempotencyKey);

        if (! $collected) {
            $this->receivables->chargeFine($memberId, $amount, $reference);
        }

        return $entry;
    }

    /**
     * Collect a fine by debiting member savings; the money stays in the society.
     */
    public function collectFineFromSavings(string $memberId, float $amount, string $reference, ?string $idempotencyKey = null): JournalEntry
    {
        return $this->post('fine.savings', $reference, 'Member fine (savings)', [
            JournalLine::debit('savings.control', $this->value($amount), $memberId, 'Member fine'),
            JournalLine::credit('revenue.fines', $this->value($amount), $memberId, 'Member fine'),
        ], $idempotencyKey);
    }

    public function recordBankCharge(float $amount, string $reference, ?string $idempotencyKey = null): JournalEntry
    {
        return $this->post('bank.charge', $reference, 'Bank charge', [
            JournalLine::debit('expense.bank_charges', $this->value($amount), memo: 'Bank charge'),
            JournalLine::credit('cash.bank', $this->value($amount), memo: 'Bank charge'),
        ], $idempotencyKey);
    }

    public function recordInventoryShrinkage(float $amount, string $reference, ?string $idempotencyKey = null): JournalEntry
    {
        return $this->post('inventory.shrinkage', $reference, 'Inventory shrinkage', [
            JournalLine::debit('expense.inventory_shrinkage', $this->value($amount), memo: 'Inventory shrinkage'),
            JournalLine::credit('inventory', $this->value($amount), memo: 'Inventory shrinkage'),
        ], $idempotencyKey);
    }

    public function recordInventoryGain(float $amount, string $reference, ?string $idempotencyKey = null): JournalEntry
    {
        return $this->post('inventory.gain', $reference, 'Inventory adjustment gain', [
            JournalLine::debit('inventory', $this->value($amount), memo: 'Inventory gain'),
            JournalLine::credit('revenue.inventory_adjustment', $this->value($amount), memo: 'Inventory gain'),
        ], $idempotencyKey);
    }

    public function transferToReserve(float $amount, string $reference, ?string $idempotencyKey = null): JournalEntry
    {
        return $this->post('year_end.reserve', $reference, 'Year-end reserve transfer', [
            JournalLine::debit('equity.retained', $this->value($amount), memo: 'Reserve transfer'),
            JournalLine::credit('equity.reserve', $this->value($amount), memo: 'Reserve transfer'),
        ], $idempotencyKey);
    }

    /**
     * @param  list<JournalLine>  $lines
     */
    private function post(string $event, string $reference, string $memo, array $lines, ?string $idempotencyKey): JournalEntry
    {
        if (trim($reference) === '') {
            throw new InvalidArgumentException('A reference is required for '.$event.'.');
        }

        return $this->ledger->post(new JournalPayload(
            date: now(),
            memo: $memo.' ['.$reference.']',
            lines: $lines,
            idempotencyKey: $idempotencyKey ?? $event.':'.$reference,
            actorId: auth('admin')->id() ?? auth()->id(),
        ));
    }

    private function value(float $amount): string
    {
        if ($amount <= 0) {
            throw new InvalidArgumentException('The posting amount must be greater than zero.');
        }

        return Money::ofNaira($amount)->toDecimal();
    }
}
