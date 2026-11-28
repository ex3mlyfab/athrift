<?php

namespace App\Http\Controllers\Admin;

use App\Commerce\StockAdjustmentService;
use App\Http\Controllers\Controller;
use App\Models\InventoryTransaction;
use App\Models\Product;
use App\Models\Sale;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CommerceController extends Controller
{
    public function sales(): Response
    {
        $sales = Sale::with('member')->orderBy('sale_date', 'desc')->get();

        $metrics = [
            'total_sales' => $sales->count(),
            'total_revenue' => $sales->sum('total_amount'),
            'cash_revenue' => $sales->where('sale_type', 'CASH')->sum('total_amount'),
            'loan_revenue' => $sales->where('sale_type', 'LOAN')->sum('total_amount'),
        ];

        return Inertia::render('admin/commerce/sales', [
            'sales' => $sales,
            'metrics' => $metrics,
        ]);
    }

    public function inventory(Request $request): Response
    {
        $products = Product::where('is_inventory_tracked', true)
            ->with(['category', 'unitOfMeasure'])
            ->withSum('batches as total_stock', 'quantity_current')
            ->paginate(15);

        $admin = $request->user('admin');

        return Inertia::render('admin/commerce/inventory', [
            'products' => $products,
            'adjustments' => InventoryTransaction::query()
                ->where('type', 'ADJUSTMENT')
                ->with(['product:id,name,sku', 'actor:id,first_name,last_name'])
                ->latest()
                ->limit(10)
                ->get()
                ->map(fn (InventoryTransaction $transaction): array => [
                    'id' => $transaction->id,
                    'product' => $transaction->product->name,
                    'sku' => $transaction->product->sku,
                    'quantity' => (int) $transaction->quantity,
                    'reason' => $transaction->reason,
                    'notes' => $transaction->notes,
                    'actor' => $transaction->actor === null
                        ? null
                        : trim($transaction->actor->first_name.' '.$transaction->actor->last_name),
                    'created_at' => $transaction->created_at?->toIso8601String(),
                ])
                ->values(),
            'can' => [
                'adjust' => $admin !== null && Gate::forUser($admin)->allows('commerce.stock.adjust'),
            ],
        ]);
    }

    public function adjustStock(Request $request, StockAdjustmentService $adjustments): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'string', 'exists:products,id'],
            'quantity' => ['required', 'integer', 'not_in:0', 'between:-100000,100000'],
            'reason' => ['required', 'string', 'max:50'],
            'note' => ['nullable', 'string', 'max:500'],
            'unit_cost' => ['nullable', 'numeric', 'min:0'],
        ]);

        $product = Product::findOrFail((string) $data['product_id']);
        $admin = $request->user('admin');

        try {
            $adjustments->adjust(
                $product,
                (int) $data['quantity'],
                $data['reason'],
                $admin,
                $data['note'] ?? null,
                isset($data['unit_cost']) ? (float) $data['unit_cost'] : null,
            );
        } catch (DomainException $exception) {
            return back()->withErrors(['stock' => $exception->getMessage()]);
        }

        return back()->with('success', 'Stock adjusted for '.$product->name.'.');
    }
}
