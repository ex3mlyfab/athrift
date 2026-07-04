<?php

namespace App\Http\Controllers\Commerce;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\SaleService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class POSController extends Controller
{
    public function index()
    {
        $products = Product::where('is_active', true)
            ->with(['category'])
            ->get()
            ->map(function ($product) {
                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'price' => $product->price,
                    'category' => $product->category?->name,
                    'stock' => $product->batches()->sum('quantity_current'), // Dynamically calculated
                ];
            });

        return Inertia::render('Commerce/POS', [
            'products' => $products
        ]);
    }

    public function checkout(Request $request, SaleService $saleService)
    {
        $validated = $request->validate([
            'member_id' => 'required|exists:users,id',
            'sale_type' => 'required|in:CASH,LOAN',
            'payment_method' => 'required_if:sale_type,CASH|in:cash,transfer,wallet',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|integer|min:1',
            'notes' => 'nullable|string',
        ]);

        $cartItems = collect($validated['items'])->map(function ($item) {
            return [
                'product' => Product::findOrFail($item['product_id']),
                'quantity' => $item['quantity'],
            ];
        })->toArray();

        $sale = $saleService->processSale(
            \App\Models\User::findOrFail($validated['member_id']),
            $cartItems,
            $validated['sale_type'],
            $validated['notes'] ?? null
        );

        if ($validated['sale_type'] === 'CASH') {
            // If the schema was updated, save payment method
            // $sale->payment_method = $validated['payment_method'];
            // $sale->save();
        }

        return redirect()->back()->with('success', 'Sale completed successfully. Ref: ' . $sale->id);
    }
}
