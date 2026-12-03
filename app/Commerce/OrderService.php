<?php

declare(strict_types=1);

namespace App\Commerce;

use App\Commerce\Exceptions\InvalidOrderTransitionException;
use App\Models\ActivityLog;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\MemberReceivable;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Models\User;
use App\Models\UserSavingsAccount;
use App\Notifications\OrderReadyNotification;
use App\Services\AccountingService;
use App\Services\InventoryService;
use App\Services\LoanInterestRateResolver;
use App\Services\LoanIssuanceService;
use App\Services\LoanScoringService;
use App\Services\SavingsService;
use Athrift\Shared\Domain\Money;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The single order writer for POS and the member storefront.
 *
 * Every order creates a `sales` row plus `sale_items`, moves stock through
 * InventoryService, records a `sale_payments` row, and posts revenue/COGS
 * through AccountingService. Callers never touch stock or ledger tables.
 */
class OrderService
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly AccountingService $accounting,
        private readonly LoanScoringService $scoring,
        private readonly SavingsService $savings,
        private readonly LoanIssuanceService $loans,
        private readonly LoanInterestRateResolver $rateResolver,
    ) {}

    /**
     * Staff-operated sale. Payment is captured at the counter.
     *
     * @param  array<int, array{product: Product, quantity: int}>  $cartItems
     * @param  array{payment_method?: string|null, notes?: string|null, customer_name?: string|null, customer_phone?: string|null, loan_product?: LoanProduct, tenure_months?: int, idempotency_key?: string|null, actor?: User|null}  $options
     */
    public function placePosOrder(?User $member, array $cartItems, string $saleType, array $options = []): Sale
    {
        $saleType = strtoupper($saleType);

        if (! in_array($saleType, ['CASH', 'LOAN', 'CREDIT'], true)) {
            throw new DomainException('Invalid sale type. Must be CASH, LOAN or CREDIT.');
        }

        if (in_array($saleType, ['LOAN', 'CREDIT'], true) && $member === null) {
            throw new DomainException('Loan and credit sales can only be issued to registered members.');
        }

        $paymentMethod = match ($saleType) {
            'LOAN' => 'loan',
            'CREDIT' => 'credit',
            default => $options['payment_method'] ?? 'cash',
        };

        if ($saleType === 'CASH' && ! in_array($paymentMethod, ['cash', 'transfer', 'card'], true)) {
            throw new DomainException('Choose a valid payment method: cash, transfer or card.');
        }

        $idempotencyKey = $options['idempotency_key'] ?? null;
        $actor = $options['actor'] ?? null;
        $loanProduct = $options['loan_product'] ?? null;
        $tenure = isset($options['tenure_months']) ? (int) $options['tenure_months'] : null;

        if ($saleType === 'LOAN' && $actor === null) {
            throw new DomainException('A staff approver is required to issue a loan sale.');
        }

        return DB::transaction(function () use ($member, $cartItems, $saleType, $paymentMethod, $idempotencyKey, $actor, $loanProduct, $tenure, $options): Sale {
            $replay = $this->replay($idempotencyKey);
            if ($replay !== null) {
                return $replay;
            }

            $total = $this->totalFor($cartItems);

            if ($saleType === 'LOAN') {
                $this->assertLoanSaleIsAllowed($member, $loanProduct, $tenure, $total);
            }

            $sale = Sale::create([
                'order_no' => OrderNumber::next(),
                'member_id' => $member?->id,
                'customer_name' => $options['customer_name'] ?? null,
                'customer_phone' => $options['customer_phone'] ?? null,
                'sale_type' => $saleType,
                'channel' => 'pos',
                'payment_method' => $paymentMethod,
                'payment_status' => 'unpaid',
                'total_amount' => $total,
                'subtotal' => $total,
                'status' => OrderStatus::PendingPayment->value,
                'sale_date' => now(),
                'placed_at' => now(),
                'notes' => $options['notes'] ?? null,
                'processed_by' => $actor?->id,
            ]);

            $cogs = $this->allocateAndPersistItems($sale, $cartItems);

            if ($saleType === 'LOAN') {
                $loan = $this->createLoanForSale($member, $loanProduct, $tenure, $total, $cartItems);
                $this->loans->activate($loan, $actor);
                $sale->update(['loan_id' => $loan->id]);
            }

            $this->recordPayment(
                $sale,
                $paymentMethod,
                $total,
                $saleType === 'CREDIT' ? 'pending' : 'confirmed',
                $idempotencyKey ?? 'sale:'.$sale->id,
                $actor,
            );

            if ($saleType === 'CREDIT') {
                $sale->update([
                    'status' => OrderStatus::Processing->value,
                    'payment_status' => 'unpaid',
                ]);
            } else {
                $this->transition($sale, OrderStatus::Paid, $actor);
                $sale->update(['payment_status' => 'paid']);
                $this->transition($sale, OrderStatus::Processing, $actor);
            }

            $this->accounting->recordSale($sale, $cogs);
            $this->log($sale, 'order.placed', $actor, [
                'channel' => 'pos',
                'total' => $total,
                'sale_type' => $saleType,
            ]);

            return $sale->refresh();
        });
    }

    /**
     * Member self-service checkout. Savings settles immediately; loan orders wait
     * for staff approval; transfer and cash-at-pickup stay pending until staff
     * confirm payment.
     *
     * @param  array<int, array{product: Product, quantity: int}>  $lines
     * @param  array{payment_method: string, idempotency_key: string, savings_account_id?: string|null, loan_product?: LoanProduct, tenure_months?: int, fulfilment_type?: string|null, delivery_address?: string|null, notes?: string|null}  $options
     */
    public function placePortalOrder(User $member, array $lines, array $options): Sale
    {
        $method = $options['payment_method'];

        if (! in_array($method, ['savings', 'transfer', 'cash', 'loan'], true)) {
            throw new DomainException('Choose a valid payment method.');
        }

        $idempotencyKey = $options['idempotency_key'];

        if (trim($idempotencyKey) === '') {
            throw new DomainException('A checkout idempotency key is required.');
        }

        $fulfilment = $options['fulfilment_type'] ?? 'pickup';
        $address = trim((string) ($options['delivery_address'] ?? ''));

        if (! in_array($fulfilment, ['pickup', 'delivery'], true)) {
            throw new DomainException('Choose pickup or delivery.');
        }

        if ($fulfilment === 'delivery' && $address === '') {
            throw new DomainException('Enter a delivery address for this order.');
        }

        $loanProduct = $options['loan_product'] ?? null;
        $tenure = isset($options['tenure_months']) ? (int) $options['tenure_months'] : null;

        return DB::transaction(function () use ($member, $lines, $method, $idempotencyKey, $fulfilment, $address, $loanProduct, $tenure, $options): Sale {
            $replay = $this->replay($idempotencyKey);
            if ($replay !== null) {
                return $replay;
            }

            $this->assertLinesPurchasable($lines, $method);

            $subtotal = $this->totalFor($lines);
            $deliveryFee = $fulfilment === 'delivery' ? (float) config('commerce.delivery.fee', 0) : 0.0;
            $total = round($subtotal + $deliveryFee, 2);

            if ($method === 'loan') {
                $this->assertLoanSaleIsAllowed($member, $loanProduct, $tenure, $total);
            }

            $sale = Sale::create([
                'order_no' => OrderNumber::next(),
                'member_id' => $member->id,
                'sale_type' => $method === 'loan' ? 'LOAN' : 'CASH',
                'channel' => 'portal',
                'payment_method' => $method,
                'payment_status' => 'unpaid',
                'total_amount' => $total,
                'subtotal' => $subtotal,
                'delivery_fee' => $deliveryFee,
                'fulfilment_type' => $fulfilment,
                'delivery_address' => $fulfilment === 'delivery' ? $address : null,
                'status' => OrderStatus::PendingPayment->value,
                'sale_date' => now(),
                'placed_at' => now(),
                'notes' => $options['notes'] ?? null,
            ]);

            if ($method === 'loan') {
                $this->persistPendingItems($sale, $lines);

                $loan = $this->createLoanForSale($member, $loanProduct, $tenure, $total, $lines);
                $sale->update(['loan_id' => $loan->id]);

                $this->recordPayment($sale, $method, $total, 'pending', $idempotencyKey, null);
                $this->log($sale, 'order.placed', $member, [
                    'channel' => 'portal',
                    'total' => $total,
                    'payment_method' => $method,
                    'awaiting_loan_approval' => true,
                ]);

                return $sale->refresh();
            }

            if ($method !== 'savings') {
                $this->persistPendingItems($sale, $lines);
                $this->recordPayment($sale, $method, $total, 'pending', $idempotencyKey, null);
                $this->log($sale, 'order.placed', $member, [
                    'channel' => 'portal',
                    'total' => $total,
                    'payment_method' => $method,
                ]);

                return $sale->refresh();
            }

            $cogs = $this->allocateAndPersistItems($sale, $lines);

            $account = $this->resolveSavingsAccount($member, $options['savings_account_id'] ?? null);
            $this->savings->withdraw($account, $total, 'shop.checkout:'.$sale->id, $member->id);

            $this->recordPayment($sale, $method, $total, 'confirmed', $idempotencyKey, null);
            $this->transition($sale, OrderStatus::Paid, $member);
            $sale->update(['payment_status' => 'paid']);
            $this->transition($sale, OrderStatus::Processing, $member);
            $this->accounting->recordSale($sale, $cogs);
            $this->log($sale, 'order.placed', $member, [
                'channel' => 'portal',
                'total' => $total,
                'payment_method' => $method,
            ]);

            return $sale->refresh();
        });
    }

    /**
     * Staff confirmation of a transfer or counter payment. Allocates the held
     * stock, records payment, and posts revenue/COGS in one transaction.
     *
     * A credit sale may be settled in part by passing an amount below the
     * outstanding balance; the remainder stays pending for a later confirmation.
     */
    public function confirmPayment(Sale $sale, User $admin, ?string $reference = null, ?float $amount = null, ?string $idempotencyKey = null): Sale
    {
        return DB::transaction(function () use ($sale, $admin, $reference, $amount, $idempotencyKey): Sale {
            $locked = Sale::whereKey($sale->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->payment_method === 'loan') {
                throw new DomainException('Loan orders settle by approving the loan, not by confirming a payment reference.');
            }

            if ($amount !== null && $locked->sale_type !== 'CREDIT') {
                throw new DomainException('Partial payments are only supported for credit sales.');
            }

            $payment = $locked->payments()->where('status', 'pending')->latest()->first();

            if ($payment === null) {
                throw new DomainException('This order has no pending payment to confirm.');
            }

            if ($locked->statusEnum() !== OrderStatus::PendingPayment) {
                if ($locked->sale_type !== 'CREDIT' || $locked->payment_status === 'paid') {
                    throw new DomainException('This order has no pending payment to confirm.');
                }

                $pendingKobo = (int) round((float) $payment->amount * 100);
                $collectKobo = $amount === null ? $pendingKobo : (int) round($amount * 100);

                if ($collectKobo <= 0) {
                    throw new DomainException('Enter a settlement amount greater than zero.');
                }

                if ($collectKobo > $pendingKobo) {
                    throw new DomainException('The settlement cannot exceed the outstanding credit balance.');
                }

                if ($collectKobo < $pendingKobo) {
                    return $this->settleCreditPartially($locked, $payment, $collectKobo, $admin, $reference, $idempotencyKey);
                }

                $payment->update([
                    'status' => 'confirmed',
                    'reference' => $reference,
                    'confirmed_by' => $admin->id,
                    'confirmed_at' => now(),
                ]);

                $locked->update([
                    'payment_method' => $payment->method,
                    'payment_status' => 'paid',
                ]);

                $this->accounting->recordCreditSettlement($payment);
                $this->log($locked, 'order.credit.settled', $admin, [
                    'reference' => $reference,
                    'method' => $payment->method,
                ]);

                return $locked->refresh();
            }

            $this->transition($locked, OrderStatus::Paid, $admin);

            $cogs = $this->allocateHeldItems($locked);
            $locked->update([
                'payment_method' => $payment->method,
                'payment_status' => 'paid',
            ]);

            $payment->update([
                'status' => 'confirmed',
                'reference' => $reference,
                'confirmed_by' => $admin->id,
                'confirmed_at' => now(),
            ]);

            if ($locked->sale_type === 'CREDIT') {
                $this->accounting->recordCreditSettlement($payment);
            }

            $this->transition($locked, OrderStatus::Processing, $admin);
            $this->accounting->recordSale($locked, $cogs);
            $this->log($locked, 'order.payment.confirmed', $admin, [
                'reference' => $reference,
                'method' => $payment->method,
            ]);

            return $locked->refresh();
        });
    }

    /**
     * Record a part payment on a credit sale and leave the rest collectible.
     */
    private function settleCreditPartially(Sale $sale, SalePayment $payment, int $collectKobo, User $admin, ?string $reference, ?string $idempotencyKey): Sale
    {
        $key = 'credit.partial:'.$payment->id.':'.($idempotencyKey ?? (string) Str::ulid());

        if (SalePayment::where('idempotency_key', $key)->exists()) {
            return $sale->refresh();
        }

        $remainingKobo = (int) round((float) $payment->amount * 100) - $collectKobo;

        $payment->update(['amount' => Money::ofKobo($remainingKobo)->toDecimal()]);

        $collected = SalePayment::create([
            'sale_id' => $sale->id,
            'method' => $payment->method,
            'amount' => Money::ofKobo($collectKobo)->toDecimal(),
            'status' => 'confirmed',
            'reference' => $reference,
            'confirmed_by' => $admin->id,
            'confirmed_at' => now(),
            'idempotency_key' => $key,
        ]);

        $sale->update(['payment_status' => 'partial']);

        $this->accounting->recordCreditSettlement($collected);

        $this->log($sale, 'order.credit.partial', $admin, [
            'reference' => $reference,
            'method' => $payment->method,
            'amount' => $collectKobo / 100,
            'outstanding' => $remainingKobo / 100,
        ]);

        return $sale->refresh();
    }

    /**
     * Staff approval of a member's loan order: issues the loan, releases the
     * held stock, records payment, and posts revenue/COGS in one transaction.
     */
    public function approveLoanOrder(Sale $sale, User $admin): Sale
    {
        return DB::transaction(function () use ($sale, $admin): Sale {
            $locked = Sale::with('items.product')->whereKey($sale->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->payment_method !== 'loan') {
                throw new DomainException('This order was not placed on a loan.');
            }

            if ($locked->statusEnum() !== OrderStatus::PendingPayment) {
                throw new DomainException('Only pending loan orders can be approved.');
            }

            $loan = $locked->loan;

            if ($loan === null || $loan->status !== 'pending') {
                throw new DomainException('This order has no pending loan to approve.');
            }

            $payment = $locked->payments()->where('status', 'pending')->latest()->first();

            if ($payment === null) {
                throw new DomainException('This order has no pending payment to confirm.');
            }

            $this->loans->activate($loan, $admin);

            $this->transition($locked, OrderStatus::Paid, $admin);

            $cogs = $this->allocateHeldItems($locked);
            $locked->update(['payment_status' => 'paid']);

            $payment->update([
                'status' => 'confirmed',
                'reference' => 'loan:'.$loan->id,
                'confirmed_by' => $admin->id,
                'confirmed_at' => now(),
            ]);

            $this->transition($locked, OrderStatus::Processing, $admin);
            $this->accounting->recordSale($locked, $cogs);
            $this->log($locked, 'order.loan.approved', $admin, [
                'loan_id' => $loan->id,
                'amount' => (float) $locked->total_amount,
            ]);

            return $locked->refresh();
        });
    }

    /**
     * Reject a member's loan order: mark the loan rejected and cancel the order.
     */
    public function rejectLoanOrder(Sale $sale, User $admin, string $reason): Sale
    {
        return DB::transaction(function () use ($sale, $admin, $reason): Sale {
            $locked = Sale::whereKey($sale->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->payment_method !== 'loan') {
                throw new DomainException('This order was not placed on a loan.');
            }

            if ($locked->statusEnum() !== OrderStatus::PendingPayment) {
                throw new DomainException('Only pending loan orders can be rejected.');
            }

            $loan = $locked->loan;

            if ($loan !== null && $loan->status === 'pending') {
                $loan->update(['status' => 'rejected']);
            }

            return $this->cancel($locked, $admin, $reason);
        });
    }

    /**
     * Cancel an unpaid or paid order: pending orders simply close, settled
     * orders restock the units still out, refund what has not already been
     * refunded through completed returns, then close.
     */
    public function cancel(Sale $sale, User $admin, string $reason): Sale
    {
        if (trim($reason) === '') {
            throw new DomainException('A cancellation reason is required.');
        }

        return DB::transaction(function () use ($sale, $admin, $reason): Sale {
            $locked = Sale::with('items.product')->whereKey($sale->getKey())->lockForUpdate()->firstOrFail();
            $settled = $locked->statusEnum()?->isSettled() ?? false;

            if ($settled && $locked->sale_type === 'LOAN') {
                throw new DomainException('Cancel the linked loan before cancelling this order.');
            }

            $linkedLoan = $locked->loan;

            if (! $settled && $linkedLoan !== null && $linkedLoan->status === 'pending') {
                $linkedLoan->update(['status' => 'rejected']);
            }

            $refundAmount = $settled ? $this->remainingRefundAmount($locked) : 0.0;

            if ($settled && $refundAmount <= 0) {
                throw new DomainException('This order has nothing left to refund.');
            }

            $this->transition($locked, OrderStatus::Cancelled, $admin);

            if ($settled) {
                $cogs = $this->restockItems($locked, 'Order '.$locked->order_no.' cancelled: '.$reason);

                if (! $this->refundPartiallyPaidCreditSale($locked, $refundAmount, $cogs, 'cancel', $admin)) {
                    [$purpose, $delivery] = $this->refundPlan($locked);

                    $this->refundToSource($locked, $refundAmount, 'sale.refund:'.$locked->id.':cancel', $admin);
                    $this->accounting->recordSaleReturn(
                        $locked,
                        $refundAmount,
                        $cogs,
                        $purpose,
                        'cancel:'.$locked->id,
                        $delivery,
                    );
                }

                $locked->update(['payment_status' => 'refunded']);
                $locked->payments()->whereIn('status', ['confirmed', 'pending'])->update(['status' => 'refunded']);
            } else {
                $locked->payments()->where('status', 'pending')->update(['status' => 'failed']);
            }

            $locked->update(['cancelled_at' => now()]);
            $this->log($locked, 'order.cancelled', $admin, ['reason' => $reason], ['status' => $locked->getOriginal('status')]);

            return $locked->refresh();
        });
    }

    /**
     * Full refund of a settled order, honouring returns already completed:
     * only the units still out are restocked and only the unrefunded remainder
     * moves on the ledger.
     */
    public function refund(Sale $sale, User $admin, string $reason): Sale
    {
        if (trim($reason) === '') {
            throw new DomainException('A refund reason is required.');
        }

        return DB::transaction(function () use ($sale, $admin, $reason): Sale {
            $locked = Sale::with('items.product')->whereKey($sale->getKey())->lockForUpdate()->firstOrFail();

            if (! ($locked->statusEnum()?->isSettled() ?? false)) {
                throw new DomainException('Only paid orders can be refunded.');
            }

            if ($locked->sale_type === 'LOAN') {
                throw new DomainException('Settle or reverse the linked loan before refunding this order.');
            }

            if ($locked->returns()->where('status', 'requested')->exists()) {
                throw new DomainException('Approve or reject the pending return before refunding this order.');
            }

            $refundAmount = $this->remainingRefundAmount($locked);

            if ($refundAmount <= 0) {
                throw new DomainException('This order has nothing left to refund.');
            }

            $cogs = $this->restockItems($locked, 'Order '.$locked->order_no.' refunded: '.$reason);

            if (! $this->refundPartiallyPaidCreditSale($locked, $refundAmount, $cogs, 'refund', $admin)) {
                [$purpose, $delivery] = $this->refundPlan($locked);

                $this->refundToSource($locked, $refundAmount, 'sale.refund:'.$locked->id.':refund', $admin);
                $this->accounting->recordSaleReturn(
                    $locked,
                    $refundAmount,
                    $cogs,
                    $purpose,
                    'refund:'.$locked->id,
                    $delivery,
                );
            }

            $locked->payments()->whereIn('status', ['confirmed', 'pending'])->update(['status' => 'refunded']);
            $locked->update(['payment_status' => 'refunded']);
            $this->transition($locked, OrderStatus::Refunded, $admin);
            $this->log($locked, 'order.refunded', $admin, [
                'reason' => $reason,
                'amount' => $refundAmount,
            ]);

            return $locked->refresh();
        });
    }

    /**
     * Mark a paid order as ready for pickup or dispatch. Idempotent.
     */
    public function markReady(Sale $sale, User $admin): Sale
    {
        return DB::transaction(function () use ($sale, $admin): Sale {
            $locked = Sale::whereKey($sale->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->statusEnum() === OrderStatus::Ready) {
                return $locked;
            }

            $this->transition($locked, OrderStatus::Ready, $admin);

            $member = $locked->member;

            if ($member !== null) {
                DB::afterCommit(fn () => $member->notify(new OrderReadyNotification($locked)));
            }

            return $locked->refresh();
        });
    }

    /**
     * Release a ready delivery order to the courier. Pickup orders skip this step.
     */
    public function dispatch(Sale $sale, User $admin): Sale
    {
        return DB::transaction(function () use ($sale, $admin): Sale {
            $locked = Sale::whereKey($sale->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->statusEnum() === OrderStatus::Dispatched) {
                return $locked;
            }

            if ($locked->fulfilment_type !== 'delivery') {
                throw new DomainException('Only delivery orders can be dispatched.');
            }

            $this->transition($locked, OrderStatus::Dispatched, $admin);

            return $locked->refresh();
        });
    }

    /**
     * Close a ready pickup or a dispatched delivery order. Idempotent.
     */
    public function fulfil(Sale $sale, User $admin): Sale
    {
        return DB::transaction(function () use ($sale, $admin): Sale {
            $locked = Sale::whereKey($sale->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->statusEnum() === OrderStatus::Fulfilled) {
                return $locked;
            }

            if ($locked->fulfilment_type === 'delivery' && $locked->statusEnum() !== OrderStatus::Dispatched) {
                throw new DomainException('Dispatch this delivery before marking it fulfilled.');
            }

            if ($locked->fulfilment_type === 'pickup' && $locked->statusEnum() !== OrderStatus::Ready) {
                throw new DomainException('Mark this order ready before fulfilling it.');
            }

            $this->transition($locked, OrderStatus::Fulfilled, $admin);

            return $locked->refresh();
        });
    }

    /**
     * @param  array<int, array{product: Product, quantity: int}>  $cartItems
     */
    private function totalFor(array $cartItems): float
    {
        if ($cartItems === []) {
            throw new DomainException('The order has no items.');
        }

        $total = 0.0;

        foreach ($cartItems as $item) {
            $quantity = $item['quantity'];

            if ($quantity < 1) {
                throw new DomainException('Every order line needs a quantity of at least one.');
            }

            $total += (float) $item['product']->price * $quantity;
        }

        if ($total <= 0) {
            throw new DomainException('The order total must be greater than zero.');
        }

        return round($total, 2);
    }

    /**
     * @param  array<int, array{product: Product, quantity: int}>  $cartItems
     * @return float Cost of goods sold for the allocated lines.
     */
    private function allocateAndPersistItems(Sale $sale, array $cartItems): float
    {
        $totalCogsKobo = 0;

        foreach ($cartItems as $item) {
            $product = $item['product'];
            $quantity = (int) $item['quantity'];
            $unitPrice = (float) $product->price;

            $batchesUsed = $this->inventory->deductStock($product, $quantity, Sale::class, $sale->id);

            if ($batchesUsed === []) {
                SaleItem::create([
                    'sale_id' => $sale->id,
                    'product_id' => $product->id,
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'cost_at_sale' => 0,
                    'subtotal' => $unitPrice * $quantity,
                ]);

                continue;
            }

            foreach ($batchesUsed as $usage) {
                SaleItem::create([
                    'sale_id' => $sale->id,
                    'product_id' => $product->id,
                    'batch_id' => $usage['batch']->id,
                    'quantity' => $usage['quantity'],
                    'unit_price' => $unitPrice,
                    'cost_at_sale' => number_format($usage['cost_kobo'] / $usage['quantity'] / 100, 4, '.', ''),
                    'subtotal' => $unitPrice * $usage['quantity'],
                ]);

                $totalCogsKobo += $usage['cost_kobo'];
            }
        }

        return $totalCogsKobo / 100;
    }

    /**
     * Create one provisional line per product for an unpaid order. Stock is
     * checked now and allocated when the payment is confirmed.
     *
     * @param  array<int, array{product: Product, quantity: int}>  $lines
     */
    private function persistPendingItems(Sale $sale, array $lines): void
    {
        foreach ($lines as $line) {
            $product = $line['product'];
            $quantity = (int) $line['quantity'];

            $this->assertStockAvailable($product, $quantity);

            SaleItem::create([
                'sale_id' => $sale->id,
                'product_id' => $product->id,
                'quantity' => $quantity,
                'unit_price' => (float) $product->price,
                'cost_at_sale' => $this->inventory->estimateFifoUnitCost($product, $quantity),
                'subtotal' => (float) $product->price * $quantity,
            ]);
        }
    }

    /**
     * Replace provisional lines with per-batch lines and return COGS.
     */
    private function allocateHeldItems(Sale $sale): float
    {
        $totalCogsKobo = 0;

        foreach ($sale->items()->with('product')->get() as $item) {
            if ($item->batch_id !== null) {
                continue;
            }

            $product = $item->product;
            $quantity = (int) $item->quantity;
            $unitPrice = (float) $item->unit_price;

            $batchesUsed = $this->inventory->deductStock($product, $quantity, Sale::class, $sale->id);

            if ($batchesUsed === []) {
                continue;
            }

            $item->delete();

            foreach ($batchesUsed as $usage) {
                SaleItem::create([
                    'sale_id' => $sale->id,
                    'product_id' => $product->id,
                    'batch_id' => $usage['batch']->id,
                    'quantity' => $usage['quantity'],
                    'unit_price' => $unitPrice,
                    'cost_at_sale' => number_format($usage['cost_kobo'] / $usage['quantity'] / 100, 4, '.', ''),
                    'subtotal' => $unitPrice * $usage['quantity'],
                ]);

                $totalCogsKobo += $usage['cost_kobo'];
            }
        }

        return $totalCogsKobo / 100;
    }

    /**
     * Return the units still out to their original batches. Units already
     * restocked by a completed return are skipped so a later refund does not
     * double-count stock or COGS.
     */
    private function restockItems(Sale $sale, string $note): float
    {
        $returned = $this->completedReturnedQuantities($sale);
        $cogs = 0.0;

        foreach ($sale->items()->with(['product', 'batch'])->get() as $item) {
            $remaining = (int) $item->quantity - ($returned[$item->id] ?? 0);

            if ($remaining <= 0 || $item->batch_id === null || $item->batch === null) {
                continue;
            }

            $this->inventory->restoreStock(
                $item->batch,
                $remaining,
                Sale::class,
                $sale->id,
                $note,
            );

            $cogs += (float) $item->cost_at_sale * $remaining;
        }

        return $cogs;
    }

    /**
     * Quantity per sale item already restocked through completed returns.
     *
     * @return array<string, int>
     */
    private function completedReturnedQuantities(Sale $sale): array
    {
        return SaleReturnItem::query()
            ->whereIn('sale_return_id', SaleReturn::query()
                ->where('sale_id', $sale->id)
                ->where('status', 'completed')
                ->select('id'))
            ->selectRaw('sale_item_id, SUM(quantity) as returned')
            ->groupBy('sale_item_id')
            ->pluck('returned', 'sale_item_id')
            ->map(fn ($quantity): int => (int) $quantity)
            ->all();
    }

    /**
     * What a full refund can still return: the order total less amounts already
     * credited through completed returns.
     */
    private function remainingRefundAmount(Sale $sale): float
    {
        $alreadyRefunded = (float) SaleReturn::query()
            ->where('sale_id', $sale->id)
            ->where('status', 'completed')
            ->sum('refund_amount');

        return max(0.0, round((float) $sale->total_amount - $alreadyRefunded, 2));
    }

    /**
     * Decide the ledger side of a full refund and how much of it is delivery.
     *
     * @return array{0: string, 1: float}
     */
    private function refundPlan(Sale $sale): array
    {
        $delivery = min((float) $sale->total_amount, max(0.0, (float) $sale->delivery_fee));

        $purpose = $sale->sale_type === 'CREDIT' && $sale->payment_status !== 'paid'
            ? 'receivable.members'
            : 'cash.bank';

        return [$purpose, $delivery];
    }

    /**
     * Refund a credit sale that was only partly collected: the cash the member
     * actually paid goes back, and whatever is still owed on the receivable is
     * cleared instead of being refunded as cash. Returns already completed
     * reduce both sides through the register, so the split reads the live
     * outstanding balance rather than the original order total.
     */
    private function refundPartiallyPaidCreditSale(Sale $sale, float $amount, float $cogs, string $label, User $admin): bool
    {
        if ($sale->sale_type !== 'CREDIT' || $sale->payment_status === 'paid') {
            return false;
        }

        $amountKobo = (int) round($amount * 100);
        $collectedKobo = (int) round((float) $sale->payments()->where('status', 'confirmed')->sum('amount') * 100);
        $receivableKobo = min($amountKobo, $this->receivableOutstandingKobo($sale));
        $cashKobo = min($amountKobo - $receivableKobo, $collectedKobo);

        if ($cashKobo <= 0) {
            return false;
        }

        if ($cashKobo < $amountKobo - $receivableKobo) {
            throw new DomainException('Completed returns already exceed what was collected for this order; adjust the receivable before refunding.');
        }

        $cash = $cashKobo / 100;
        $receivable = $receivableKobo / 100;
        $delivery = min((float) $sale->total_amount, max(0.0, (float) $sale->delivery_fee));
        $cashDelivery = min($delivery, $cash);
        $returnKey = $label.':'.$sale->id;

        $this->refundToSource($sale, $cash, 'sale.refund:'.$sale->id.':'.$label, $admin);

        $this->accounting->recordSaleReturn($sale, $cash, $cogs, 'cash.bank', $returnKey.':cash', $cashDelivery);

        if ($receivable > 0) {
            $this->accounting->recordSaleReturn(
                $sale,
                $receivable,
                0.0,
                'receivable.members',
                $returnKey.':receivable',
                $delivery - $cashDelivery,
            );
        }

        return true;
    }

    /**
     * Outstanding balance on the sale's receivable row, falling back to
     * total less completed returns and confirmed payments for legacy sales.
     */
    private function receivableOutstandingKobo(Sale $sale): int
    {
        $receivable = MemberReceivable::query()
            ->where('type', MemberReceivable::TYPE_CREDIT_SALE)
            ->where('source_id', $sale->id)
            ->first();

        if ($receivable !== null) {
            return $receivable->outstandingKobo();
        }

        $returnedKobo = (int) round((float) SaleReturn::query()
            ->where('sale_id', $sale->id)
            ->where('status', 'completed')
            ->sum('refund_amount') * 100);
        $collectedKobo = (int) round((float) $sale->payments()->where('status', 'confirmed')->sum('amount') * 100);
        $totalKobo = (int) round((float) $sale->total_amount * 100);

        return max(0, $totalKobo - $returnedKobo - $collectedKobo);
    }

    /**
     * Put a refund back where the money came from. Savings-funded orders are
     * credited to the member's savings; the matching cash movement is the
     * refund entry itself, so the two net to a savings-control movement.
     */
    private function refundToSource(Sale $sale, float $amount, string $idempotencyKey, User $admin): void
    {
        if ($sale->payment_method !== 'savings' || $sale->member === null) {
            return;
        }

        $account = UserSavingsAccount::where('user_id', $sale->member->id)
            ->where('status', 'active')
            ->orderByDesc('balance')
            ->first();

        if ($account === null) {
            return;
        }

        $this->savings->deposit($account, $amount, $idempotencyKey, (string) $admin->id);
    }

    /**
     * @param  array<int, array{product: Product, quantity: int}>  $lines
     */
    private function assertLinesPurchasable(array $lines, string $method): void
    {
        foreach ($lines as $line) {
            $product = $line['product'];
            $quantity = (int) $line['quantity'];

            if (! $product->is_active) {
                throw new DomainException("{$product->name} is no longer available.");
            }

            if ($method === 'loan' && ! $product->loan_eligible) {
                throw new DomainException("{$product->name} cannot be bought on loan.");
            }

            $this->assertStockAvailable($product, $quantity);
        }
    }

    private function assertStockAvailable(Product $product, int $quantity): void
    {
        $available = $this->inventory->availableStock($product);

        if ($available !== null && $available < $quantity) {
            throw new DomainException("Only {$available} unit(s) of {$product->name} are available.");
        }
    }

    private function resolveSavingsAccount(User $member, ?string $accountId): UserSavingsAccount
    {
        $query = UserSavingsAccount::where('user_id', $member->id)->where('status', 'active');

        if ($accountId !== null && $accountId !== '') {
            $account = (clone $query)->whereKey($accountId)->first();

            if ($account === null) {
                throw new DomainException('Choose one of your active savings accounts.');
            }

            return $account;
        }

        $account = (clone $query)->orderByDesc('balance')->first();

        if ($account === null) {
            throw new DomainException('You need an active savings account to pay from savings.');
        }

        return $account;
    }

    /**
     * @param  array<int, array{product: Product, quantity: int}>  $cartItems
     */
    private function createLoanForSale(?User $member, ?LoanProduct $loanProduct, ?int $tenure, float $total, array $cartItems): Loan
    {
        $rate = $this->rateResolver->resolve($member, $loanProduct);
        $interestRate = (float) $rate['rate'];
        $totalInterest = round($total * ($interestRate / 100) * (int) $tenure, 2);

        $loan = Loan::create([
            'user_id' => $member->id,
            'loan_product_id' => $loanProduct->id,
            'loan_type' => 'itemized',
            'principal_amount' => $total,
            'interest_rate' => $interestRate,
            'interest_rate_category' => $rate['category'],
            'tenure_months' => $tenure,
            'total_interest' => $totalInterest,
            'total_payable' => $total + $totalInterest,
            'balance' => $total + $totalInterest,
            'status' => 'pending',
            'applied_at' => now(),
        ]);

        $loan->items()->createMany(array_map(fn (array $item): array => [
            'product_id' => $item['product']->id,
            'quantity' => $item['quantity'],
            'unit_price' => $item['product']->price,
            'total_price' => (float) $item['product']->price * (int) $item['quantity'],
        ], $cartItems));

        return $loan;
    }

    private function assertLoanSaleIsAllowed(?User $member, ?LoanProduct $loanProduct, ?int $tenureMonths, float $totalAmount): void
    {
        if ($member === null) {
            throw new DomainException('Loan sales can only be issued to registered members.');
        }

        if ($loanProduct === null) {
            throw new DomainException('Select a loan product for loan purchases.');
        }

        if (! $loanProduct->is_active) {
            throw new DomainException('The selected loan product is not available.');
        }

        if ($tenureMonths === null || $tenureMonths < 1) {
            throw new DomainException('Enter a repayment tenure in months.');
        }

        if ($tenureMonths > $loanProduct->max_tenure_months) {
            throw new DomainException('Tenure exceeds the maximum of '.$loanProduct->max_tenure_months.' months for this product.');
        }

        if ($loanProduct->max_amount !== null && $totalAmount > (float) $loanProduct->max_amount) {
            throw new DomainException('The order total exceeds the maximum amount allowed for this loan product.');
        }

        [$eligible, $message] = $this->scoring->canApplyForLoan($member);

        if (! $eligible) {
            throw new DomainException($message);
        }

        $maxEligible = $this->scoring->calculateMaxEligibleAmount($member);

        if ($totalAmount > $maxEligible) {
            throw new DomainException('The order total exceeds your eligible loan limit of '.number_format($maxEligible, 2).'.');
        }
    }

    private function recordPayment(Sale $sale, string $method, float $amount, string $status, string $idempotencyKey, ?User $confirmedBy): SalePayment
    {
        return SalePayment::firstOrCreate(
            ['idempotency_key' => $idempotencyKey],
            [
                'sale_id' => $sale->id,
                'method' => $method,
                'amount' => $amount,
                'status' => $status,
                'confirmed_by' => $status === 'confirmed' ? $confirmedBy?->id : null,
                'confirmed_at' => $status === 'confirmed' ? now() : null,
            ],
        );
    }

    private function replay(?string $idempotencyKey): ?Sale
    {
        if ($idempotencyKey === null || $idempotencyKey === '') {
            return null;
        }

        return SalePayment::where('idempotency_key', $idempotencyKey)->first()?->sale;
    }

    private function transition(Sale $sale, OrderStatus $next, ?User $actor): void
    {
        $current = $sale->statusEnum();

        if ($current === null) {
            throw new InvalidOrderTransitionException("Unknown order status [{$sale->status}].");
        }

        $current->assertTransitionTo($next);

        $sale->update(array_filter([
            'status' => $next->value,
            'fulfilled_at' => $next === OrderStatus::Fulfilled ? now() : null,
        ], fn ($value): bool => $value !== null));

        $this->log($sale, 'order.status.'.$next->value, $actor, [
            'from' => $current->value,
            'to' => $next->value,
        ]);
    }

    /**
     * @param  array<string, mixed>  $newValues
     * @param  array<string, mixed>  $oldValues
     */
    private function log(Sale $sale, string $action, ?User $actor, array $newValues = [], array $oldValues = []): void
    {
        ActivityLog::create([
            'actor_id' => $actor?->id,
            'actor_type' => match (true) {
                $actor === null => 'system',
                $actor->type === 'admin' => 'admin',
                default => 'member',
            },
            'action' => $action,
            'subject_type' => Sale::class,
            'subject_id' => $sale->id,
            'old_values' => $oldValues === [] ? null : $oldValues,
            'new_values' => $newValues === [] ? null : $newValues,
            'metadata' => app()->bound('audit.context') ? app('audit.context') : null,
            'occurred_at' => now(),
        ]);
    }
}
