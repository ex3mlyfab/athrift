<?php

namespace App\Http\Controllers\Commerce;

use App\Commerce\OrderService;
use App\Http\Controllers\Controller;
use App\Models\LoanProduct;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class POSController extends Controller
{
    public function index(): Response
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

        return Inertia::render('admin/commerce/pos', [
            'products' => $products,
            'members' => $members,
            'loanProducts' => LoanProduct::where('is_active', true)
                ->get(['id', 'name', 'interest_rate', 'max_tenure_months', 'max_amount']),
        ]);
    }

    public function checkout(Request $request, OrderService $orders): RedirectResponse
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

        /** @var array<int, array{product_id: string, quantity: int}> $rawItems */
        $rawItems = $validated['items'];

        $cartItems = array_map(fn (array $item): array => [
            'product' => Product::findOrFail($item['product_id']),
            'quantity' => $item['quantity'],
        ], $rawItems);

        $isWalkIn = (bool) $validated['is_walk_in'];
        $member = $isWalkIn ? null : User::find((string) $validated['member_id']);

        $options = [
            'payment_method' => isset($validated['payment_method']) ? (string) $validated['payment_method'] : null,
            'notes' => isset($validated['notes']) ? (string) $validated['notes'] : null,
            'customer_name' => $isWalkIn && isset($validated['customer_name']) ? (string) $validated['customer_name'] : null,
            'customer_phone' => $isWalkIn && isset($validated['customer_phone']) ? (string) $validated['customer_phone'] : null,
            'idempotency_key' => isset($validated['idempotency_key']) ? (string) $validated['idempotency_key'] : null,
            'actor' => $request->user('admin'),
        ];

        if (! empty($validated['loan_product_id'])) {
            $options['loan_product'] = LoanProduct::findOrFail((string) $validated['loan_product_id']);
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
