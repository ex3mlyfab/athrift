<?php

namespace App\Services;

use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SaleService
{
    protected InventoryService $inventoryService;

    protected AccountingService $accountingService;

    public function __construct(InventoryService $inventoryService, AccountingService $accountingService)
    {
        $this->inventoryService = $inventoryService;
        $this->accountingService = $accountingService;
    }

    /**
     * Process a sale for a member (cash or loan).
     * $cartItems is an array of ['product' => Product, 'quantity' => int]
     *
     * @param  array  $customerData  Array with 'name' and 'phone' for walk-in customers.
     */
    public function processSale(?User $member, array $cartItems, string $saleType, ?string $notes = null, array $customerData = []): Sale
    {
        if (! in_array($saleType, ['CASH', 'LOAN'])) {
            throw new Exception('Invalid sale type. Must be CASH or LOAN.');
        }

        if ($saleType === 'LOAN' && ! $member) {
            throw new Exception('Loans can only be issued to registered members.');
        }

        return DB::transaction(function () use ($member, $cartItems, $saleType, $notes, $customerData) {
            $totalAmount = 0;

            // Pre-calculate total amount
            foreach ($cartItems as $item) {
                $totalAmount += $item['product']->price * $item['quantity'];
            }

            $sale = Sale::create([
                'member_id' => $member?->id,
                'customer_name' => $customerData['name'] ?? null,
                'customer_phone' => $customerData['phone'] ?? null,
                'sale_type' => $saleType,
                'total_amount' => $totalAmount,
                'status' => 'completed',
                'sale_date' => now(),
                'notes' => $notes,
            ]);

            $totalCogs = 0;

            foreach ($cartItems as $item) {
                $product = $item['product'];
                $quantity = $item['quantity'];
                $unitPrice = $product->price;
                $subtotal = $unitPrice * $quantity;

                // Deduct inventory
                $batchesUsed = $this->inventoryService->deductStock($product, $quantity, Sale::class, $sale->id);

                if (empty($batchesUsed)) {
                    // Service product or untracked product
                    SaleItem::create([
                        'sale_id' => $sale->id,
                        'product_id' => $product->id,
                        'quantity' => $quantity,
                        'unit_price' => $unitPrice,
                        'subtotal' => $subtotal,
                    ]);
                } else {
                    // Tracked product
                    foreach ($batchesUsed as $usage) {
                        SaleItem::create([
                            'sale_id' => $sale->id,
                            'product_id' => $product->id,
                            'batch_id' => $usage['batch']->id,
                            'quantity' => $usage['quantity'],
                            'unit_price' => $unitPrice, // Sold price, not cost
                            'subtotal' => $unitPrice * $usage['quantity'],
                        ]);

                        $totalCogs += ($usage['unit_cost'] * $usage['quantity']);
                    }
                }
            }

            // Handle Loan Creation if it's a loan sale
            if ($saleType === 'LOAN') {
                $commodityLoanProduct = LoanProduct::where('name', 'Commodity Loan')->first();
                if (! $commodityLoanProduct) {
                    // Create a default one if it doesn't exist, though typically handled via seeds
                    $commodityLoanProduct = LoanProduct::create([
                        'name' => 'Commodity Loan',
                        'interest_rate' => 0, // usually commodity loans might be 0% or specific rate
                        'duration_months' => 1,
                    ]);
                }

                Loan::create([
                    'member_id' => $member->id,
                    'loan_product_id' => $commodityLoanProduct->id,
                    'amount' => $totalAmount,
                    'balance' => $totalAmount,
                    'status' => 'active', // Assuming auto-approved for simplicity
                    'reference' => 'LN-COM-'.strtoupper(Str::random(6)),
                ]);
            }

            // Integrate with AccountingService to log Journal Entry for the Sale and COGS
            $this->accountingService->recordSale($sale, $totalCogs);

            return $sale;
        });
    }
}
