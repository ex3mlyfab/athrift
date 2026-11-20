<?php

namespace App\Http\Controllers\Commerce;

use App\Commerce\OrderService;
use App\Http\Controllers\Controller;
use App\Models\LoanProduct;
use App\Models\Product;
use App\Models\User;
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
                    'stock' => $product->is_inventory_tracked
                        ? $product->batches()->where('status', 'active')->sum('quantity_current')
                        : null,
                ];
            });

        return Inertia::render('Commerce/POS', [
            'products' => $products,
            'members' => $members,
            'loanProducts' => LoanProduct::where('is_active', true)
                ->get(['id', 'name', 'interest_rate', 'max_tenure_months', 'max_amount']),
        ]);
    }

    public function checkout(Request $request, OrderService $orders)
    {
        $validated = $request->validate([
            'is_walk_in' => 'required|boolean',
            'member_id' => 'required_if:is_walk_in,false|nullable|exists:users,id',
            'customer_name' => 'nullable|string|max:255',
            'customer_phone' => 'nullable|string|max:255',
            'sale_type' => 'required|in:CASH,LOAN,CREDIT',
            'payment_method' => 'nullable|required_if:sale_type,CASH|in:cash,transfer,card',
            'loan_product_id' => 'required_if:sale_type,LOAN|nullable|exists:loan_products,id',
            'tenure_months' => 'required_if:sale_type,LOAN|nullable|integer|min:1',
            'idempotency_key' => 'nullable|string|max:100',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|integer|min:1',
            'notes' => 'nullable|string',
        ]);

        if (in_array($validated['sale_type'], ['LOAN', 'CREDIT'], true) && $validated['is_walk_in']) {
            return redirect()->back()->withErrors(['sale_type' => 'Loan and credit sales can only be issued to registered members.']);
        }

        $cartItems = collect($validated['items'])->map(function ($item) {
            return [
                'product' => Product::findOrFail($item['product_id']),
                'quantity' => $item['quantity'],
            ];
        })->toArray();

        $member = ! $validated['is_walk_in'] ? User::find($validated['member_id']) : null;

        $options = [
            'payment_method' => $validated['payment_method'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'customer_name' => $validated['is_walk_in'] ? ($validated['customer_name'] ?? null) : null,
            'customer_phone' => $validated['is_walk_in'] ? ($validated['customer_phone'] ?? null) : null,
            'idempotency_key' => $validated['idempotency_key'] ?? null,
            'actor' => $request->user('admin'),
        ];

        if (! empty($validated['loan_product_id'])) {
            $options['loan_product'] = LoanProduct::find($validated['loan_product_id']);
            $options['tenure_months'] = (int) $validated['tenure_months'];
        }

        try {
            $sale = $orders->placePosOrder($member, $cartItems, $validated['sale_type'], $options);
        } catch (\DomainException|\Exception $e) {
            return redirect()->back()->withErrors(['sale' => $e->getMessage()]);
        }

        return redirect()->back()->with('success', 'Sale completed successfully. Order '.$sale->order_no.'.');
    }
}
