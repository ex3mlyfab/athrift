<?php

declare(strict_types=1);

namespace App\Services;

use App\Accounting\JournalLine;
use App\Accounting\JournalPayload;
use App\Accounting\LedgerService;
use App\Models\JournalEntry;
use Athrift\Shared\Domain\Money;
use DomainException;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Petty cash funding and spending, posted against the mapped petty cash account.
 */
class PettyCashService
{
    public const EXPENSE_PURPOSES = [
        'expense.admin' => 'Administrative Expense',
        'expense.bank_charges' => 'Bank Charges',
        'expense.interest' => 'Interest Expense',
        'expense.software' => 'Software Expense',
    ];

    public function __construct(
        private readonly LedgerService $ledger
    ) {}

    public function fund(
        float $amount,
        ?string $reference = null,
        int|string|null $actorId = null,
        ?string $idempotencyKey = null
    ): JournalEntry {
        if ($amount <= 0) {
            throw new DomainException('The funding amount must be greater than zero.');
        }

        $money = Money::ofNaira($amount)->toDecimal();
        $memo = 'Petty cash funding'.($reference !== null ? ' ('.$reference.')' : '');

        return $this->ledger->post(new JournalPayload(
            date: now(),
            memo: $memo,
            lines: [
                JournalLine::debit('cash.petty', $money, memo: $memo),
                JournalLine::credit('cash.bank', $money, memo: $memo),
            ],
            idempotencyKey: $idempotencyKey ?? 'petty_cash.funding:'.Str::ulid(),
            actorId: $actorId,
        ));
    }

    public function spend(
        float $amount,
        string $purpose,
        ?string $reference = null,
        int|string|null $actorId = null,
        ?string $idempotencyKey = null
    ): JournalEntry {
        if ($amount <= 0) {
            throw new DomainException('The expense amount must be greater than zero.');
        }

        if (! array_key_exists($purpose, self::EXPENSE_PURPOSES)) {
            throw new InvalidArgumentException("Unsupported petty cash expense purpose [$purpose].");
        }

        $money = Money::ofNaira($amount)->toDecimal();
        $memo = 'Petty cash expense'.($reference !== null ? ' ('.$reference.')' : '');

        return $this->ledger->post(new JournalPayload(
            date: now(),
            memo: $memo,
            lines: [
                JournalLine::debit($purpose, $money, memo: $memo),
                JournalLine::credit('cash.petty', $money, memo: $memo),
            ],
            idempotencyKey: $idempotencyKey ?? 'petty_cash.expense:'.Str::ulid(),
            actorId: $actorId,
        ));
    }
}
