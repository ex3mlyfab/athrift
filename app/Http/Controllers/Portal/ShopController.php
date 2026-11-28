<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Commerce\Cart;
use App\Commerce\OrderService;
use App\Commerce\ReturnService;
use App\Http\Controllers\Controller;
use App\Models\LoanProduct;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Sale;
use App\Models\User;
use App\Models\UserSavingsAccount;
use App\Services\InventoryService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ShopController extends Controller
{
    public function __construct(
        private readonly Cart $cart,
        private readonly OrderService $orders,
        private readonly ReturnService $returns,
        private readonly InventoryService $inventory,
    ) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'q' => 'nullable|string|max:100',
            'category' => 'nullable|exists:product_categories,id',
            'max_price' => 'nullable|numeric|min:0',
        ]);

        $products = Product::query()
            ->where('is_active', true)
            ->with('category')
            ->when($filters['q'] ?? null, function ($query, string $term): void {
                $query->where(function ($inner) use ($term): void {
                    $inner->where('name', 'like', '%'.$term.'%')
                        ->orWhere('sku', 'like', '%'.$term.'%');
                });
            })
            ->when($filters['category'] ?? null, fn ($query, string $category) => $query->where('category_id', $category))
            ->when($filters['max_price'] ?? null, fn ($query, $price) => $query->where('price', '<=', $price))
            ->orderBy('name')
            ->get()
            ->map(fn (Product $product): array => $this->present($product))
            ->filter(fn (array $product): bool => $product['stock'] === null || $product['stock'] > 0)
            ->values();

        return Inertia::render('portal/shop/index', [
            'products' => $products,
            'categories' => ProductCategory::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'filters' => [
                'q' => $filters['q'] ?? '',
                'category' => $filters['category'] ?? '',
                'max_price' => $filters['max_price'] ?? '',
            ],
            'cartCount' => $this->cart->count(),
        ]);
    }

    public function show(Product $product): Response
    {
        abort_unless($product->is_active, 404);

        $presented = $this->present($product);
        abort_if($presented['stock'] !== null && $presented['stock'] < 1, 404);

        return Inertia::render('portal/shop/show', [
            'product' => $presented,
            'cartCount' => $this->cart->count(),
        ]);
    }

    public function cart(Request $request): Response
    {
        $items = $this->resolveCartItems();

        return Inertia::render('portal/shop/cart', [
            'items' => $items,
            'subtotal' => round(collect($items)->sum('subtotal'), 2),
            'deliveryFee' => (float) config('commerce.delivery.fee', 0),
            'cartCount' => $this->cart->count(),
            'savingsAccounts' => $this->savingsAccounts($request->user()),
            'loanProducts' => LoanProduct::where('is_active', true)
                ->get(['id', 'name', 'interest_rate', 'max_tenure_months', 'max_amount']),
        ]);
    }

    public function updateCart(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'product_id' => 'required|exists:products,id',
            'quantity' => 'required|integer|min:0|max:'.Cart::MAX_QUANTITY,
        ]);

        $product = Product::findOrFail((string) $validated['product_id']);

        if (! $product->is_active) {
            return back()->withErrors(['cart' => $product->name.' is no longer available.']);
        }

        $quantity = (int) $validated['quantity'];
        $available = $this->inventory->availableStock($product);

        if ($quantity > 0 && $available !== null && $available < $quantity) {
            return back()->withErrors([
                'cart' => "Only {$available} unit(s) of {$product->name} are available.",
            ]);
        }

        $this->cart->put($product->id, $quantity);

        return back();
    }

    public function removeFromCart(Product $product): RedirectResponse
    {
        $this->cart->remove($product->id);

        return back();
    }

    public function checkout(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'payment_method' => 'required|in:savings,transfer,cash,loan,card',
            'idempotency_key' => 'required|string|max:100',
            'savings_account_id' => 'nullable|exists:user_savings_accounts,id',
            'loan_product_id' => 'nullable|required_if:payment_method,loan|exists:loan_products,id',
            'tenure_months' => 'nullable|required_if:payment_method,loan|integer|min:1',
            'fulfilment_type' => 'required|in:pickup,delivery',
            'delivery_address' => 'nullable|required_if:fulfilment_type,delivery|string|max:500',
            'notes' => 'nullable|string|max:500',
        ]);

        if ($validated['payment_method'] === 'card') {
            return back()->withErrors(['payment_method' => 'Card payment is not available yet.']);
        }

        $items = $this->resolveCartItems();

        if ($items === []) {
            return back()->withErrors(['cart' => 'Your cart is empty.']);
        }

        $options = [
            'payment_method' => (string) $validated['payment_method'],
            'idempotency_key' => (string) $validated['idempotency_key'],
            'savings_account_id' => isset($validated['savings_account_id']) ? (string) $validated['savings_account_id'] : null,
            'fulfilment_type' => (string) $validated['fulfilment_type'],
            'delivery_address' => isset($validated['delivery_address']) ? (string) $validated['delivery_address'] : null,
            'notes' => isset($validated['notes']) ? (string) $validated['notes'] : null,
        ];

        if ($validated['payment_method'] === 'loan') {
            $options['loan_product'] = LoanProduct::findOrFail((string) $validated['loan_product_id']);
            $options['tenure_months'] = (int) $validated['tenure_months'];
        }

        try {
            $sale = $this->orders->placePortalOrder(
                $request->user(),
                array_map(fn (array $item): array => [
                    'product' => $item['product'],
                    'quantity' => $item['quantity'],
                ], $items),
                $options,
            );
        } catch (DomainException $exception) {
            return back()->withErrors(['checkout' => $exception->getMessage()]);
        }

        $this->cart->clear();

        return redirect()
            ->route('portal.orders.show', $sale)
            ->with('success', 'Order '.$sale->order_no.' placed successfully.');
    }

    public function orders(Request $request): Response
    {
        $orders = Sale::where('member_id', $request->user()->id)
            ->where('channel', 'portal')
            ->withCount('items')
            ->latest('placed_at')
            ->paginate(10);

        return Inertia::render('portal/orders/index', [
            'orders' => $orders,
            'cartCount' => $this->cart->count(),
        ]);
    }

    public function order(Request $request, Sale $sale): Response
    {
        abort_unless($sale->member_id === $request->user()->id, 403);

        $sale->load(['items.product', 'payments', 'returns.items']);

        return Inertia::render('portal/orders/show', [
            'order' => $this->presentOrder($sale),
            'returnable' => $this->returns->returnableQuantities($sale),
            'cartCount' => $this->cart->count(),
        ]);
    }

    public function requestReturn(Request $request, Sale $sale): RedirectResponse
    {
        abort_unless($sale->member_id === $request->user()->id, 403);

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sale_item_id' => ['required', 'string', 'exists:sale_items,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ]);

        try {
            $return = $this->returns->request($sale, $data['items'], $data['reason'], $request->user());
        } catch (DomainException $exception) {
            return back()->withErrors(['return' => $exception->getMessage()]);
        }

        return to_route('portal.orders.show', $sale)
            ->with('success', 'Return request '.$return->return_no.' submitted.');
    }

    /**
     * @return array<int, array{product: Product, quantity: int, unit_price: float, subtotal: float, stock: int|null}>
     */
    private function resolveCartItems(): array
    {
        $items = [];

        foreach ($this->cart->items() as $productId => $quantity) {
            $product = Product::with('category')->find($productId);

            if ($product === null || ! $product->is_active) {
                $this->cart->remove((string) $productId);

                continue;
            }

            $stock = $this->inventory->availableStock($product);

            if ($stock !== null && $stock < 1) {
                $this->cart->remove((string) $productId);

                continue;
            }

            $quantity = $stock === null ? (int) $quantity : min((int) $quantity, $stock);
            $unitPrice = (float) $product->price;

            $items[] = [
                'product' => $product,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'subtotal' => round($unitPrice * $quantity, 2),
                'stock' => $stock,
            ];
        }

        return $items;
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Product $product): array
    {
        return [
            'id' => $product->id,
            'name' => $product->name,
            'description' => $product->description,
            'sku' => $product->sku,
            'price' => (float) $product->price,
            'category' => $product->category?->name,
            'stock' => $this->inventory->availableStock($product),
            'loan_eligible' => (bool) $product->loan_eligible,
            'is_inventory_tracked' => (bool) $product->is_inventory_tracked,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function savingsAccounts(User $member): array
    {
        return UserSavingsAccount::with('savingsPlan')
            ->where('user_id', $member->id)
            ->where('status', 'active')
            ->get()
            ->map(fn (UserSavingsAccount $account): array => [
                'id' => $account->id,
                'plan' => $account->savingsPlan->name,
                'balance' => (float) $account->balance,
            ])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function presentOrder(Sale $sale): array
    {
        return [
            'id' => $sale->id,
            'order_no' => $sale->order_no,
            'status' => $sale->status,
            'payment_status' => $sale->payment_status,
            'payment_method' => $sale->payment_method,
            'sale_type' => $sale->sale_type,
            'fulfilment_type' => $sale->fulfilment_type,
            'delivery_address' => $sale->delivery_address,
            'total_amount' => (float) $sale->total_amount,
            'delivery_fee' => (float) $sale->delivery_fee,
            'placed_at' => $sale->placed_at?->toIso8601String(),
            'fulfilled_at' => $sale->fulfilled_at?->toIso8601String(),
            'notes' => $sale->notes,
            'items' => $sale->items->map(fn ($item): array => [
                'id' => $item->id,
                'name' => $item->product->name,
                'quantity' => (int) $item->quantity,
                'unit_price' => (float) $item->unit_price,
                'subtotal' => (float) $item->subtotal,
            ])->values(),
            'payments' => $sale->payments->map(fn ($payment): array => [
                'method' => $payment->method,
                'amount' => (float) $payment->amount,
                'status' => $payment->status,
                'reference' => $payment->reference,
                'confirmed_at' => $payment->confirmed_at?->toIso8601String(),
            ])->values(),
            'returns' => $sale->returns->map(fn ($return): array => [
                'return_no' => $return->return_no,
                'status' => $return->status,
                'refund_amount' => (float) $return->refund_amount,
                'reason' => $return->reason,
            ])->values(),
        ];
    }
}
