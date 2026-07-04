<?php

declare(strict_types=1);

namespace Athrift\Shared\Domain\Exceptions;

use RuntimeException;

/**
 * Thrown when a domain business rule is violated.
 *
 * Examples:
 *   - Attempting to lock a savings plan that is already locked.
 *   - A loan amount exceeding the member's eligible limit.
 *   - A contribution cycle that has already been paid.
 *
 * Controllers should catch this and return 422 Unprocessable Entity responses.
 */
final class DomainRuleViolationException extends RuntimeException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
