<?php

namespace App\Http\Controllers\Commerce;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\User;
use App\Services\SaleService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class POSController extends Controller
{
    public function index()
    {
        $members = User::whereHas('roles', function ($q) {
            $q->where('name', 'member');
        })->orWhereDoesntHave('roles')->get(['id', 'first_name', 'last_name', 'email'])->map(function ($user) {
            return [
                'id' => $user->id,
                'name' => trim($user->first_name.' '.$user->last_name),
            ];
        });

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
            'products' => $products,
            'members' => $members,
        ]);
    }

    public function checkout(Request $request, SaleService $saleService)
    {
        $validated = $request->validate([
            'is_walk_in' => 'required|boolean',
            'member_id' => 'required_if:is_walk_in,false|nullable|exists:users,id',
            'customer_name' => 'nullable|string|max:255',
            'customer_phone' => 'nullable|string|max:255',
            'sale_type' => 'required|in:CASH,LOAN',
            'payment_method' => 'required_if:sale_type,CASH|in:cash,transfer,wallet',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|integer|min:1',
            'notes' => 'nullable|string',
        ]);

        if ($validated['sale_type'] === 'LOAN' && $validated['is_walk_in']) {
            return redirect()->back()->withErrors(['sale_type' => 'Loans can only be issued to registered members.']);
        }

        $cartItems = collect($validated['items'])->map(function ($item) {
            return [
                'product' => Product::findOrFail($item['product_id']),
                'quantity' => $item['quantity'],
            ];
        })->toArray();

        $member = ! $validated['is_walk_in'] ? User::find($validated['member_id']) : null;

        $customerData = [];
        if ($validated['is_walk_in']) {
            $customerData['name'] = $validated['customer_name'] ?? null;
            $customerData['phone'] = $validated['customer_phone'] ?? null;
        }

        $sale = $saleService->processSale(
            $member,
            $cartItems,
            $validated['sale_type'],
            $validated['notes'] ?? null,
            $customerData
        );

        if ($validated['sale_type'] === 'CASH') {
            // If the schema was updated, save payment method
            // $sale->payment_method = $validated['payment_method'];
            // $sale->save();
        }

        return redirect()->back()->with('success', 'Sale completed successfully. Ref: '.$sale->id);
    }
}
