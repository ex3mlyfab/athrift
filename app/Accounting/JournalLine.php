<?php

namespace App\Accounting;

use InvalidArgumentException;

/**
 * One debit or credit line addressed by business purpose.
 *
 * Amounts are integer kobo or numeric NGN strings. Floats are rejected so
 * money arithmetic never accumulates binary rounding error.
 */
final class JournalLine
{
    public readonly string $type;

    public readonly int $kobo;

    public function __construct(
        public readonly string $purpose,
        string $type,
        int|float|string $amount,
        public readonly ?string $memberId = null,
        public readonly ?string $memo = null,
    ) {
        if (! in_array($type, ['debit', 'credit'], true)) {
            throw new InvalidArgumentException("Unknown journal line type [$type].");
        }

        if (is_float($amount)) {
            throw new InvalidArgumentException('Journal amounts must be integer kobo or numeric strings, never floats.');
        }

        $this->type = $type;
        $this->kobo = self::toKobo($amount);

        if ($this->kobo <= 0) {
            throw new InvalidArgumentException('Journal line amounts must be greater than zero.');
        }
    }

    public static function debit(string $purpose, int|float|string $amount, ?string $memberId = null, ?string $memo = null): self
    {
        return new self($purpose, 'debit', $amount, $memberId, $memo);
    }

    public static function credit(string $purpose, int|float|string $amount, ?string $memberId = null, ?string $memo = null): self
    {
        return new self($purpose, 'credit', $amount, $memberId, $memo);
    }

    public function amount(): string
    {
        return number_format($this->kobo / 100, 4, '.', '');
    }

    private static function toKobo(int|float|string $amount): int
    {
        if (is_int($amount)) {
            return $amount;
        }

        if (! is_numeric($amount)) {
            throw new InvalidArgumentException("Journal amount [$amount] is not numeric.");
        }

        return (int) round((float) $amount * 100);
    }
}
