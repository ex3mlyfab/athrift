<?php

declare(strict_types=1);

namespace Athrift\Shared\Domain;

use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * ULID Value Object — wraps Universally Unique Lexicographically Sortable Identifiers.
 *
 * WHY ULID over UUID or auto-increment:
 *   - Sortable by creation time (safe for B-tree index performance).
 *   - URL-safe (26 chars, no hyphens).
 *   - No integer enumeration vulnerability.
 *   - Works with Laravel's HasUlids trait natively.
 *
 * Every aggregate root and entity in Athrift uses a ULID as its identity.
 */
final class UlidValue
{
    private function __construct(
        public readonly string $value,
    ) {
        if (! $this->isValid($value)) {
            throw new InvalidArgumentException(
                "Invalid ULID value: {$value}"
            );
        }
    }

    /**
     * Generate a new random ULID.
     */
    public static function generate(): self
    {
        return new self((string) Str::ulid());
    }

    /**
     * Create from an existing ULID string (e.g., from database).
     */
    public static function fromString(string $value): self
    {
        return new self($value);
    }

    public function equals(UlidValue $other): bool
    {
        return $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }

    private function isValid(string $value): bool
    {
        // ULID is 26 characters of Crockford's Base32
        return (bool) preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/', $value);
    }
}
