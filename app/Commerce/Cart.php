<?php

declare(strict_types=1);

namespace App\Commerce;

/**
 * Session-backed shopping cart.
 *
 * Only product ids and quantities are stored. Prices and availability are
 * always resolved from the database when the cart is rendered and at checkout.
 */
final class Cart
{
    public const SESSION_KEY = 'portal.shop.cart';

    public const MAX_QUANTITY = 99;

    /**
     * @return array<string, int>
     */
    public function items(): array
    {
        $items = session(self::SESSION_KEY, []);

        return is_array($items) ? $items : [];
    }

    /**
     * @return array<string, int>
     */
    public function put(string $productId, int $quantity): array
    {
        $items = $this->items();

        if ($quantity <= 0) {
            unset($items[$productId]);
        } else {
            $items[$productId] = min($quantity, self::MAX_QUANTITY);
        }

        session([self::SESSION_KEY => $items]);

        return $items;
    }

    /**
     * @return array<string, int>
     */
    public function remove(string $productId): array
    {
        $items = $this->items();
        unset($items[$productId]);
        session([self::SESSION_KEY => $items]);

        return $items;
    }

    public function clear(): void
    {
        session()->forget(self::SESSION_KEY);
    }

    public function isEmpty(): bool
    {
        return $this->items() === [];
    }

    public function count(): int
    {
        return array_sum($this->items());
    }
}
