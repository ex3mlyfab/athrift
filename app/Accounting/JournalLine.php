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
        public readonly ?string $supplierId = null,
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

    public static function debit(string $purpose, int|float|string $amount, ?string $memberId = null, ?string $memo = null, ?string $supplierId = null): self
    {
        return new self($purpose, 'debit', $amount, $memberId, $memo, $supplierId);
    }

    public static function credit(string $purpose, int|float|string $amount, ?string $memberId = null, ?string $memo = null, ?string $supplierId = null): self
    {
        return new self($purpose, 'credit', $amount, $memberId, $memo, $supplierId);
    }

    public function amount(): string
    {
        return number_format($this->kobo / 100, 4, '.', '');
    }

    public static function toKobo(int|float|string $amount): int
    {
        if (is_int($amount)) {
            return $amount;
        }

        if (is_float($amount)) {
            throw new InvalidArgumentException('Journal amounts must be integer kobo or numeric strings, never floats.');
        }

        $value = trim($amount);

        if (! preg_match('/^(-?)(\d+)(?:\.(\d{1,4}))?$/D', $value, $matches)) {
            throw new InvalidArgumentException("Journal amount [$amount] is not a valid decimal.");
        }

        $scaled = ((int) $matches[2] * 10_000) + (int) str_pad($matches[3] ?? '', 4, '0');
        $kobo = intdiv($scaled, 100);

        if ($scaled % 100 >= 50) {
            $kobo++;
        }

        return $matches[1] === '-' ? -$kobo : $kobo;
    }
}
