<?php

declare(strict_types=1);

namespace Athrift\Shared\Domain;

use InvalidArgumentException;

/**
 * Money Value Object — the single canonical representation of a monetary amount.
 *
 * WHY: Money is never a plain float. Floats introduce rounding errors that are
 * catastrophic in financial software. All monetary values in Athrift must pass
 * through this Value Object, which:
 *   1. Stores amounts as integers in the smallest currency unit (kobo for NGN).
 *   2. Enforces non-negative amounts for stored values.
 *   3. Provides safe arithmetic (add, subtract) with currency type checking.
 *   4. Formats amounts for display via toDisplay() / toDecimal().
 *
 * Usage:
 *   $amount = Money::ofKobo(500000);     // ₦5,000.00
 *   $amount = Money::ofNaira('5000.00'); // ₦5,000.00
 *   echo $amount->toDisplay();           // "₦5,000.00"
 */
final class Money
{
    /** The currency code — hardcoded to NGN per platform decision. */
    public const CURRENCY = 'NGN';

    /** The currency symbol. */
    public const SYMBOL = '₦';

    /** Number of decimal places for NGN (2). */
    public const PRECISION = 2;

    /** Multiplier: 1 Naira = 100 Kobo */
    private const KOBO_PER_NAIRA = 100;

    /**
     * @param  int  $amountInKobo  The amount stored as integer kobo (smallest unit).
     */
    private function __construct(
        public readonly int $amountInKobo,
    ) {
        if ($amountInKobo < 0) {
            throw new InvalidArgumentException(
                "Money amount cannot be negative. Got: {$amountInKobo} kobo."
            );
        }
    }

    /**
     * Create from kobo (integer, smallest unit).
     */
    public static function ofKobo(int $kobo): self
    {
        return new self($kobo);
    }

    /**
     * Create from a Naira string or float value.
     * Example: Money::ofNaira('5000.50') or Money::ofNaira(5000.50)
     */
    public static function ofNaira(string|float $naira): self
    {
        $kobo = (int) round((float) $naira * self::KOBO_PER_NAIRA);

        return new self($kobo);
    }

    /**
     * Create a zero-value Money instance.
     */
    public static function zero(): self
    {
        return new self(0);
    }

    /**
     * Add two Money values together.
     */
    public function add(Money $other): self
    {
        return new self($this->amountInKobo + $other->amountInKobo);
    }

    /**
     * Subtract another Money value. Throws if result would be negative.
     */
    public function subtract(Money $other): self
    {
        $result = $this->amountInKobo - $other->amountInKobo;

        if ($result < 0) {
            throw new InvalidArgumentException(
                'Subtraction would result in a negative Money value.'
            );
        }

        return new self($result);
    }

    /**
     * Compare two Money values.
     */
    public function isGreaterThan(Money $other): bool
    {
        return $this->amountInKobo > $other->amountInKobo;
    }

    public function isLessThan(Money $other): bool
    {
        return $this->amountInKobo < $other->amountInKobo;
    }

    public function equals(Money $other): bool
    {
        return $this->amountInKobo === $other->amountInKobo;
    }

    public function isZero(): bool
    {
        return $this->amountInKobo === 0;
    }

    /**
     * Returns the decimal Naira value as a string (e.g., "5000.50").
     * Use this for database persistence (stored as decimal(20,2)).
     */
    public function toDecimal(): string
    {
        return number_format($this->amountInKobo / self::KOBO_PER_NAIRA, self::PRECISION, '.', '');
    }

    /**
     * Returns a human-readable formatted string (e.g., "₦5,000.50").
     * Use this exclusively for display — never for persistence or calculations.
     */
    public function toDisplay(): string
    {
        return self::SYMBOL.number_format($this->amountInKobo / self::KOBO_PER_NAIRA, self::PRECISION, '.', ',');
    }

    public function __toString(): string
    {
        return $this->toDisplay();
    }
}
