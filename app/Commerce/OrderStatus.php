<?php

declare(strict_types=1);

namespace App\Commerce;

use App\Commerce\Exceptions\InvalidOrderTransitionException;

/**
 * The order lifecycle shared by POS and portal sales.
 *
 * UI language is "order"; the underlying record is still a `sale`.
 */
enum OrderStatus: string
{
    case Draft = 'draft';
    case PendingPayment = 'pending_payment';
    case Paid = 'paid';
    case Processing = 'processing';
    case Ready = 'ready';
    case Dispatched = 'dispatched';
    case Fulfilled = 'fulfilled';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';

    /**
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::PendingPayment, self::Cancelled],
            self::PendingPayment => [self::Paid, self::Cancelled],
            self::Paid => [self::Processing, self::Cancelled, self::Refunded],
            self::Processing => [self::Ready, self::Cancelled, self::Refunded],
            self::Ready => [self::Dispatched, self::Fulfilled, self::Cancelled, self::Refunded],
            self::Dispatched => [self::Fulfilled, self::Cancelled, self::Refunded],
            self::Fulfilled => [self::Refunded],
            self::Cancelled, self::Refunded => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }

    public function isSettled(): bool
    {
        return in_array($this, [self::Paid, self::Processing, self::Ready, self::Dispatched, self::Fulfilled], true);
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Cancelled, self::Refunded], true);
    }

    public function assertTransitionTo(self $next): void
    {
        if (! $this->canTransitionTo($next)) {
            throw new InvalidOrderTransitionException(
                "An order cannot move from [{$this->value}] to [{$next->value}]."
            );
        }
    }
}
