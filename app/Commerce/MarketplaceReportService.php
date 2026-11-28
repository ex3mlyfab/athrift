<?php

declare(strict_types=1);

namespace App\Commerce;

use App\Enums\BatchStatus;
use App\Models\AccountMapping;
use App\Models\JournalEntry;
use App\Models\LedgerLine;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Read-only marketplace analytics over posted sales.
 *
 * Fully refunded and cancelled orders are excluded so the revenue side never
 * counts goods that were returned; partially returned orders stay in scope.
 */
class MarketplaceReportService
{
    private const SETTLED_STATUSES = ['paid', 'processing', 'ready', 'dispatched', 'fulfilled'];

    /**
     * @return array<string, mixed>
     */
    public function overview(?string $startDate = null, ?string $endDate = null): array
    {
        $end = $endDate !== null ? CarbonImmutable::parse($endDate)->endOfDay() : CarbonImmutable::now()->endOfDay();
        $start = $startDate !== null ? CarbonImmutable::parse($startDate)->startOfDay() : $end->subDays(29)->startOfDay();

        $sales = Sale::query()
            ->with(['items.product.category', 'member:id,first_name,last_name'])
            ->whereIn('status', self::SETTLED_STATUSES)
            ->whereBetween('placed_at', [$start, $end])
            ->orderBy('placed_at')
            ->get();

        $rows = $sales->flatMap(fn (Sale $sale) => $sale->items->map(fn (SaleItem $item): array => [
            'sale' => $sale,
            'item' => $item,
            'revenue' => (float) $item->subtotal,
            'cogs' => (float) $item->cost_at_sale * (int) $item->quantity,
        ]));

        $revenue = round((float) $rows->sum('revenue'), 2);
        $cogs = round((float) $rows->sum('cogs'), 2);
        $margin = round($revenue - $cogs, 2);

        return [
            'period' => [
                'start' => $start->toDateString(),
                'end' => $end->toDateString(),
            ],
            'totals' => [
                'orders' => $sales->count(),
                'units' => (int) $rows->sum(fn (array $row): int => (int) $row['item']->quantity),
                'revenue' => $revenue,
                'cogs' => $cogs,
                'margin' => $margin,
                'margin_rate' => $this->rate($margin, $revenue),
            ],
            'by_day' => $this->byDay($sales),
            'by_channel' => $this->byChannel($sales),
            'by_member' => $this->byMember($sales),
            'by_category' => $this->byCategory($rows),
            'by_product' => $this->byProduct($rows),
            'returns' => $this->returns($start, $end, $revenue),
            'stock' => $this->stockPosition(),
            'slow_movers' => $this->slowMovers(),
            'low_stock' => $this->lowStock(),
        ];
    }

    /**
     * @param  Collection<int, Sale>  $sales
     * @return array<int, array<string, mixed>>
     */
    private function byDay($sales): array
    {
        return $sales
            ->groupBy(fn (Sale $sale): string => $sale->placed_at?->toDateString() ?? $sale->sale_date->toDateString())
            ->sortKeys()
            ->map(function ($daySales, string $date): array {
                $revenue = round((float) $daySales->sum(fn (Sale $sale): float => (float) $sale->items->sum('subtotal')), 2);
                $cogs = round((float) $daySales->sum(fn (Sale $sale): float => $sale->items->sum(
                    fn (SaleItem $item): float => (float) $item->cost_at_sale * (int) $item->quantity,
                )), 2);

                return [
                    'date' => $date,
                    'orders' => $daySales->count(),
                    'revenue' => $revenue,
                    'margin' => round($revenue - $cogs, 2),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, Sale>  $sales
     * @return array<int, array<string, mixed>>
     */
    private function byChannel($sales): array
    {
        return $sales
            ->groupBy('channel')
            ->map(function ($channelSales, string $channel): array {
                $revenue = round((float) $channelSales->sum(fn (Sale $sale): float => (float) $sale->items->sum('subtotal')), 2);
                $cogs = round((float) $channelSales->sum(fn (Sale $sale): float => $sale->items->sum(
                    fn (SaleItem $item): float => (float) $item->cost_at_sale * (int) $item->quantity,
                )), 2);

                return [
                    'channel' => $channel,
                    'orders' => $channelSales->count(),
                    'revenue' => $revenue,
                    'margin' => round($revenue - $cogs, 2),
                ];
            })
            ->sortByDesc('revenue')
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, Sale>  $sales
     * @return array<int, array<string, mixed>>
     */
    private function byMember($sales): array
    {
        return $sales
            ->groupBy(fn (Sale $sale): string => $sale->member_id ?? 'walk-in')
            ->map(function ($memberSales, string $key): array {
                $member = $memberSales->first()->member;

                return [
                    'member' => $member === null ? 'Walk-in customer' : trim($member->first_name.' '.$member->last_name),
                    'orders' => $memberSales->count(),
                    'revenue' => round((float) $memberSales->sum(fn (Sale $sale): float => (float) $sale->items->sum('subtotal')), 2),
                ];
            })
            ->sortByDesc('revenue')
            ->take(10)
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, array{sale: Sale, item: SaleItem, revenue: float, cogs: float}>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function byCategory($rows): array
    {
        return $rows
            ->groupBy(fn (array $row): string => $row['item']->product->category->name ?? 'Uncategorised')
            ->map(function ($categoryRows, string $category): array {
                $revenue = round((float) $categoryRows->sum('revenue'), 2);
                $cogs = round((float) $categoryRows->sum('cogs'), 2);

                return [
                    'category' => $category,
                    'units' => (int) $categoryRows->sum(fn (array $row): int => (int) $row['item']->quantity),
                    'revenue' => $revenue,
                    'margin' => round($revenue - $cogs, 2),
                ];
            })
            ->sortByDesc('revenue')
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, array{sale: Sale, item: SaleItem, revenue: float, cogs: float}>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function byProduct($rows): array
    {
        return $rows
            ->groupBy(fn (array $row): string => $row['item']->product_id)
            ->map(function ($productRows, string $productId): array {
                $product = $productRows->first()['item']->product;
                $revenue = round((float) $productRows->sum('revenue'), 2);
                $cogs = round((float) $productRows->sum('cogs'), 2);
                $margin = round($revenue - $cogs, 2);

                return [
                    'product_id' => $productId,
                    'product' => $product->name,
                    'sku' => $product->sku,
                    'units' => (int) $productRows->sum(fn (array $row): int => (int) $row['item']->quantity),
                    'revenue' => $revenue,
                    'cogs' => $cogs,
                    'margin' => $margin,
                    'margin_rate' => $this->rate($margin, $revenue),
                ];
            })
            ->sortByDesc('revenue')
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function returns(CarbonImmutable $start, CarbonImmutable $end, float $revenue): array
    {
        $returns = SaleReturn::query()
            ->with('items.saleItem.product')
            ->where('status', 'completed')
            ->whereBetween('created_at', [$start, $end])
            ->get();

        $amount = round((float) $returns->sum('refund_amount'), 2);

        $byProduct = SaleReturnItem::query()
            ->whereIn('sale_return_id', $returns->pluck('id'))
            ->with('saleItem.product')
            ->get()
            ->groupBy(fn (SaleReturnItem $item): string => $item->saleItem->product_id)
            ->map(fn ($lines): array => [
                'product' => $lines->first()->saleItem->product->name,
                'quantity' => (int) $lines->sum('quantity'),
                'amount' => round((float) $lines->sum(fn (SaleReturnItem $line): float => (float) $line->quantity * (float) $line->unit_price), 2),
            ])
            ->sortByDesc('amount')
            ->values()
            ->all();

        $byReason = $returns
            ->groupBy('reason')
            ->map(fn ($reasonReturns, string $reason): array => [
                'reason' => $reason,
                'count' => $reasonReturns->count(),
                'amount' => round((float) $reasonReturns->sum('refund_amount'), 2),
            ])
            ->sortByDesc('amount')
            ->values()
            ->all();

        return [
            'count' => $returns->count(),
            'amount' => $amount,
            'rate' => $this->rate($amount, $revenue),
            'by_product' => $byProduct,
            'by_reason' => $byReason,
        ];
    }

    /**
     * @return array{valuation: float, ledger: float, variance: float}
     */
    private function stockPosition(): array
    {
        $valuation = (float) ProductBatch::query()
            ->where('status', BatchStatus::Active->value)
            ->get()
            ->sum(fn (ProductBatch $batch): float => (int) $batch->quantity_current * (float) $batch->unit_cost);

        $inventoryAccountId = AccountMapping::query()->where('purpose', 'inventory')->value('account_id');
        $ledger = 0.0;

        if ($inventoryAccountId !== null) {
            $ledger = (float) LedgerLine::query()
                ->where('account_id', $inventoryAccountId)
                ->whereHas('journalEntry', fn (Builder $query) => $query->whereIn('status', JournalEntry::LEDGER_STATUSES))
                ->get()
                ->sum(fn (LedgerLine $line): float => $line->type === 'debit' ? (float) $line->amount : -(float) $line->amount);
        }

        return [
            'valuation' => round($valuation, 2),
            'ledger' => round($ledger, 2),
            'variance' => round($valuation - $ledger, 2),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function slowMovers(): array
    {
        $days = max(1, (int) config('commerce.reports.slow_mover_days', 30));
        $cutoff = CarbonImmutable::now()->subDays($days)->startOfDay();

        $recentProductIds = SaleItem::query()
            ->whereHas('sale', fn (Builder $query) => $query
                ->whereIn('status', self::SETTLED_STATUSES)
                ->where('placed_at', '>=', $cutoff))
            ->pluck('product_id')
            ->unique()
            ->all();

        return $this->trackedProducts()
            ->reject(fn (Product $product): bool => in_array($product->id, $recentProductIds, true))
            ->filter(fn (Product $product): bool => (int) $product->stock > 0)
            ->take(10)
            ->map(fn (Product $product): array => [
                'product' => $product->name,
                'sku' => $product->sku,
                'stock' => (int) $product->stock,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function lowStock(): array
    {
        $threshold = max(1, (int) config('commerce.reports.low_stock_threshold', 5));

        return $this->trackedProducts()
            ->filter(fn (Product $product): bool => (int) $product->stock <= $threshold)
            ->sortBy('stock')
            ->take(10)
            ->map(fn (Product $product): array => [
                'product' => $product->name,
                'sku' => $product->sku,
                'stock' => (int) $product->stock,
                'threshold' => $threshold,
            ])
            ->values()
            ->all();
    }

    /**
     * @return Collection<int, Product>
     */
    private function trackedProducts()
    {
        return Product::query()
            ->where('is_inventory_tracked', true)
            ->withSum('batches as stock', 'quantity_current')
            ->orderBy('name')
            ->get();
    }

    private function rate(float $amount, float $base): float
    {
        return $base > 0 ? round(($amount / $base) * 100, 2) : 0.0;
    }
}
