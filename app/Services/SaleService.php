<?php

namespace App\Services;

use App\Commerce\OrderService;
use App\Models\LoanProduct;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;

/**
 * Thin adapter over OrderService.
 *
 * All POS and storefront orders go through OrderService; this class only keeps
 * the legacy method signature for callers that still inject it.
 */
class SaleService
{
    public function __construct(private readonly OrderService $orders) {}

    /**
     * @param  array<int, array{product: Product, quantity: int}>  $cartItems
     * @param  array{name?: string, phone?: string}  $customerData
     */
    public function processSale(
        ?User $member,
        array $cartItems,
        string $saleType,
        ?string $notes = null,
        array $customerData = [],
        ?LoanProduct $loanProduct = null,
        ?int $tenureMonths = null
    ): Sale {
        return $this->orders->placePosOrder($member, $cartItems, $saleType, [
            'notes' => $notes,
            'customer_name' => $customerData['name'] ?? null,
            'customer_phone' => $customerData['phone'] ?? null,
            'loan_product' => $loanProduct,
            'tenure_months' => $tenureMonths,
        ]);
    }
}
