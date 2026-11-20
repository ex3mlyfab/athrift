<?php

declare(strict_types=1);

namespace App\Commerce;

use App\Models\ActivityLog;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Models\User;
use App\Models\UserSavingsAccount;
use App\Services\AccountingService;
use App\Services\InventoryService;
use App\Services\SavingsService;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Partial and full returns for fulfilled orders.
 *
 * A return is requested first, then approved by a staff member holding
 * `commerce.orders.approve`. Approval restocks the original batches and posts
 * the proportional revenue reversal with matching COGS.
 */
class ReturnService
{
    private const REFUND_METHODS = ['cash', 'bank', 'savings', 'credit_note'];

    public function __construct(
        private readonly InventoryService $inventory,
        private readonly AccountingService $accounting,
        private readonly SavingsService $savings,
    ) {}

    /**
     * @param  array<int, array{sale_item_id: string, quantity: int, restock?: bool}>  $lines
     */
    public function request(Sale $sale, array $lines, string $reason, ?User $actor = null, ?string $refundMethod = null): SaleReturn
    {
        if (trim($reason) === '') {
            throw new DomainException('A return reason is required.');
        }

        if ($refundMethod !== null && ! in_array($refundMethod, self::REFUND_METHODS, true)) {
            throw new DomainException('Choose a valid refund method.');
        }

        if ($lines === []) {
            throw new DomainException('Select at least one item to return.');
        }

        return DB::transaction(function () use ($sale, $lines, $reason, $actor, $refundMethod): SaleReturn {
            $locked = Sale::with('items')->whereKey($sale->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->statusEnum() !== OrderStatus::Fulfilled) {
                throw new DomainException('Only fulfilled orders can be returned.');
            }

            $this->assertWithinWindow($locked);

            $return = SaleReturn::create([
                'sale_id' => $locked->id,
                'return_no' => ReturnNumber::next(),
                'reason' => $reason,
                'status' => 'requested',
                'refund_method' => $refundMethod,
                'refund_amount' => 0,
                'requested_by' => $actor?->id,
            ]);

            $amount = 0.0;
            $requestedBefore = $this->returnedQuantities($locked);
            $requestedThisTime = [];

            foreach ($lines as $line) {
                $item = $locked->items->firstWhere('id', $line['sale_item_id']);

                if ($item === null) {
                    throw new DomainException('A return line does not belong to this order.');
                }

                $quantity = (int) ($line['quantity'] ?? 0);

                if ($quantity < 1) {
                    throw new DomainException('Every return line needs a quantity of at least one.');
                }

                $alreadyRequested = ($requestedBefore[$item->id] ?? 0) + ($requestedThisTime[$item->id] ?? 0);

                if ($alreadyRequested + $quantity > (int) $item->quantity) {
                    $remaining = (int) $item->quantity - $alreadyRequested;
                    throw new DomainException("Only {$remaining} unit(s) of {$item->product?->name} remain returnable.");
                }

                $requestedThisTime[$item->id] = ($requestedThisTime[$item->id] ?? 0) + $quantity;
                $amount += (float) $item->unit_price * $quantity;

                SaleReturnItem::create([
                    'sale_return_id' => $return->id,
                    'sale_item_id' => $item->id,
                    'quantity' => $quantity,
                    'unit_price' => (float) $item->unit_price,
                    'restock' => (bool) ($line['restock'] ?? true),
                ]);
            }

            $this->assertRefundable($locked, $amount);

            $return->update(['refund_amount' => round($amount, 2)]);

            $this->log($return, 'sale_return.requested', $actor, [
                'amount' => round($amount, 2),
                'order_no' => $locked->order_no,
            ]);

            return $return->refresh();
        });
    }

    public function approve(SaleReturn $return, User $approver, ?string $refundMethod = null): SaleReturn
    {
        return DB::transaction(function () use ($return, $approver, $refundMethod): SaleReturn {
            $locked = SaleReturn::with(['items.saleItem.batch', 'sale.items.product'])
                ->whereKey($return->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === 'completed') {
                return $locked;
            }

            if ($locked->status !== 'requested') {
                throw new DomainException('Only requested returns can be approved.');
            }

            $sale = Sale::with('items')->whereKey($locked->sale_id)->lockForUpdate()->firstOrFail();

            if ($sale->statusEnum() !== OrderStatus::Fulfilled) {
                throw new DomainException('Only fulfilled orders can be returned.');
            }

            $this->assertWithinWindow($sale);

            $method = $refundMethod ?? $locked->refund_method ?? ($sale->sale_type === 'CREDIT' ? 'credit_note' : 'cash');

            if (! in_array($method, self::REFUND_METHODS, true)) {
                throw new DomainException('Choose a valid refund method.');
            }

            if ($sale->sale_type === 'CREDIT' && ! in_array($method, ['credit_note', 'savings'], true)) {
                throw new DomainException('Credit sale returns must be a credit note or savings credit.');
            }

            $amount = 0.0;
            $cogs = 0.0;

            foreach ($locked->items as $line) {
                $item = $line->saleItem;

                if ($item === null) {
                    continue;
                }

                $amount += (float) $line->unit_price * (int) $line->quantity;

                if (! $line->restock) {
                    continue;
                }

                if ($item->batch !== null) {
                    $this->inventory->restoreStock(
                        $item->batch,
                        (int) $line->quantity,
                        SaleReturn::class,
                        $locked->id,
                        'Return '.$locked->return_no.': '.$locked->reason,
                    );
                }

                $cogs += (float) $item->cost_at_sale * (int) $line->quantity;
            }

            $this->assertRefundable($sale, round($amount, 2), $locked->id);

            if ($method === 'savings') {
                $account = $this->resolveSavingsAccount($sale);

                $this->savings->deposit(
                    $account,
                    round($amount, 2),
                    'sale.return:'.$locked->id,
                    $approver->id,
                );
            }

            $purpose = $sale->sale_type === 'CREDIT' || $method === 'credit_note'
                ? 'receivable.members'
                : 'cash.bank';

            $this->accounting->recordSaleReturn(
                $sale,
                round($amount, 2),
                round($cogs, 2),
                $purpose,
                'return:'.$locked->id,
            );

            $locked->update([
                'status' => 'completed',
                'refund_method' => $method,
                'refund_amount' => round($amount, 2),
                'approved_by' => $approver->id,
            ]);

            if ($this->isFullyReturned($sale)) {
                $sale->update([
                    'status' => OrderStatus::Refunded->value,
                    'payment_status' => 'refunded',
                ]);
                $sale->payments()->whereIn('status', ['confirmed', 'pending'])->update(['status' => 'refunded']);

                $this->log($locked, 'order.refunded', $approver, [
                    'order_no' => $sale->order_no,
                    'return_no' => $locked->return_no,
                ]);
            }

            $this->log($locked, 'sale_return.completed', $approver, [
                'amount' => round($amount, 2),
                'method' => $method,
            ]);

            return $locked->refresh();
        });
    }

    public function reject(SaleReturn $return, User $approver, ?string $note = null): SaleReturn
    {
        return DB::transaction(function () use ($return, $approver, $note): SaleReturn {
            $locked = SaleReturn::whereKey($return->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === 'rejected') {
                return $locked;
            }

            if ($locked->status !== 'requested') {
                throw new DomainException('Only requested returns can be rejected.');
            }

            $locked->update([
                'status' => 'rejected',
                'approved_by' => $approver->id,
            ]);

            $this->log($locked, 'sale_return.rejected', $approver, array_filter([
                'note' => $note,
            ]));

            return $locked->refresh();
        });
    }

    /**
     * Remaining returnable quantity per sale item.
     *
     * @return array<string, int>
     */
    public function returnableQuantities(Sale $sale): array
    {
        $returned = $this->returnedQuantities($sale);
        $quantities = [];

        foreach ($sale->items()->get() as $item) {
            $quantities[$item->id] = max(0, (int) $item->quantity - ($returned[$item->id] ?? 0));
        }

        return $quantities;
    }

    /**
     * @return array<string, int>
     */
    private function returnedQuantities(Sale $sale): array
    {
        return SaleReturnItem::query()
            ->whereIn('sale_return_id', SaleReturn::query()
                ->where('sale_id', $sale->id)
                ->whereIn('status', ['requested', 'completed'])
                ->select('id'))
            ->selectRaw('sale_item_id, SUM(quantity) as returned')
            ->groupBy('sale_item_id')
            ->pluck('returned', 'sale_item_id')
            ->map(fn ($quantity): int => (int) $quantity)
            ->all();
    }

    private function assertWithinWindow(Sale $sale): void
    {
        $days = max(1, (int) config('commerce.returns.window_days', 7));
        $startedAt = $sale->fulfilled_at ?? $sale->placed_at ?? $sale->sale_date;

        if ($startedAt !== null && $startedAt->copy()->addDays($days)->isPast()) {
            throw new DomainException("The {$days}-day return window for this order has closed.");
        }
    }

    private function assertRefundable(Sale $sale, float $amount, ?string $excludeReturnId = null): void
    {
        $alreadyRefunded = (float) SaleReturn::query()
            ->where('sale_id', $sale->id)
            ->whereIn('status', ['requested', 'completed'])
            ->when($excludeReturnId !== null, fn ($query) => $query->whereKeyNot($excludeReturnId))
            ->sum('refund_amount');

        $paid = (float) $sale->total_amount;

        if (round($alreadyRefunded + $amount, 2) > round($paid, 2)) {
            throw new DomainException('The refund cannot exceed the amount paid for this order.');
        }
    }

    private function isFullyReturned(Sale $sale): bool
    {
        $remaining = $this->returnableQuantities($sale);

        return $remaining !== [] && collect($remaining)->every(fn (int $quantity): bool => $quantity === 0);
    }

    private function resolveSavingsAccount(Sale $sale): UserSavingsAccount
    {
        if ($sale->member_id === null) {
            throw new DomainException('Savings refunds require an order linked to a member.');
        }

        $account = UserSavingsAccount::where('user_id', $sale->member_id)
            ->where('status', 'active')
            ->orderByDesc('balance')
            ->first();

        if ($account === null) {
            throw new DomainException('This member has no active savings account for the refund.');
        }

        return $account;
    }

    /**
     * @param  array<string, mixed>  $newValues
     */
    private function log(SaleReturn $return, string $action, ?User $actor, array $newValues = []): void
    {
        ActivityLog::create([
            'actor_id' => $actor?->id,
            'actor_type' => match (true) {
                $actor === null => 'system',
                $actor->type === 'admin' => 'admin',
                default => 'member',
            },
            'action' => $action,
            'subject_type' => SaleReturn::class,
            'subject_id' => $return->id,
            'new_values' => $newValues === [] ? null : $newValues,
            'metadata' => app()->bound('audit.context') ? app('audit.context') : null,
            'occurred_at' => now(),
        ]);
    }
}
