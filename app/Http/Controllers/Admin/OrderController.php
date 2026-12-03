<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Commerce\OrderService;
use App\Commerce\ReturnService;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\MemberReceivable;
use App\Models\MemberReceivableAllocation;
use App\Models\Sale;
use App\Models\SaleReturn;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class OrderController extends Controller
{
    public function __construct(
        private readonly OrderService $orders,
        private readonly ReturnService $returnsService,
    ) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'channel' => ['nullable', 'in:pos,portal'],
            'status' => ['nullable', 'in:draft,pending_payment,paid,processing,ready,fulfilled,cancelled,refunded'],
            'payment_status' => ['nullable', 'in:unpaid,partial,paid,refunded'],
            'q' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'member_id' => ['nullable', 'string', 'exists:users,id'],
        ]);

        $orders = Sale::query()
            ->with('member:id,first_name,last_name,email')
            ->when($filters['channel'] ?? null, fn ($query, string $channel) => $query->where('channel', $channel))
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when($filters['payment_status'] ?? null, fn ($query, string $status) => $query->where('payment_status', $status))
            ->when($filters['member_id'] ?? null, fn ($query, string $memberId) => $query->where('member_id', $memberId))
            ->when($filters['q'] ?? null, function ($query, string $search) {
                $query->where(function ($inner) use ($search): void {
                    $inner->where('order_no', 'like', "%{$search}%")
                        ->orWhere('customer_name', 'like', "%{$search}%")
                        ->orWhere('customer_phone', 'like', "%{$search}%");
                });
            })
            ->when($filters['from'] ?? null, fn ($query, string $from) => $query->whereDate('placed_at', '>=', $from))
            ->when($filters['to'] ?? null, fn ($query, string $to) => $query->whereDate('placed_at', '<=', $to))
            ->orderByDesc('placed_at')
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Sale $sale): array => $this->summary($sale));

        $counts = Sale::query()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        return Inertia::render('admin/commerce/orders/index', [
            'orders' => $orders,
            'filters' => $filters,
            'counts' => $counts,
        ]);
    }

    public function show(Request $request, Sale $sale): Response
    {
        $sale->load([
            'member',
            'processor',
            'loan',
            'items.product',
            'payments.confirmer',
            'returns.items.saleItem.product',
        ]);

        $admin = $request->user('admin');
        $canManage = $admin !== null && Gate::forUser($admin)->allows('commerce.orders.manage');

        $receivable = MemberReceivable::query()
            ->where('type', MemberReceivable::TYPE_CREDIT_SALE)
            ->where('source_id', $sale->id)
            ->with('allocations')
            ->first();

        return Inertia::render('admin/commerce/orders/show', [
            'order' => [
                ...$this->summary($sale),
                'id' => $sale->id,
                'subtotal' => (float) $sale->subtotal,
                'discount_total' => (float) $sale->discount_total,
                'delivery_fee' => (float) $sale->delivery_fee,
                'delivery_address' => $sale->delivery_address,
                'notes' => $sale->notes,
                'customer_phone' => $sale->customer_phone,
                'member' => $sale->member === null ? null : [
                    'id' => $sale->member->id,
                    'name' => trim($sale->member->first_name.' '.$sale->member->last_name),
                    'email' => $sale->member->email,
                ],
                'processor' => $sale->processor === null ? null : [
                    'name' => trim($sale->processor->first_name.' '.$sale->processor->last_name),
                ],
                'loan' => $sale->loan === null ? null : [
                    'id' => $sale->loan->id,
                    'total_payable' => (float) $sale->loan->total_payable,
                    'balance' => (float) $sale->loan->balance,
                    'status' => $sale->loan->status,
                ],
                'items' => $sale->items->map(fn ($item): array => [
                    'id' => $item->id,
                    'product' => $item->product->name,
                    'sku' => $item->product->sku,
                    'quantity' => (int) $item->quantity,
                    'unit_price' => (float) $item->unit_price,
                    'subtotal' => (float) $item->subtotal,
                    'batch_id' => $item->batch_id,
                ])->values(),
                'payments' => $sale->payments->map(fn ($payment): array => [
                    'id' => $payment->id,
                    'method' => $payment->method,
                    'amount' => (float) $payment->amount,
                    'status' => $payment->status,
                    'reference' => $payment->reference,
                    'confirmed_by' => $payment->confirmer?->first_name,
                    'confirmed_at' => $payment->confirmed_at?->toIso8601String(),
                ])->values(),
                'returns' => $sale->returns->map(fn (SaleReturn $return): array => $this->presentReturn($return))->values(),
                'receivable' => $receivable === null ? null : [
                    'reference' => $receivable->reference,
                    'amount' => (float) $receivable->amount,
                    'settled_amount' => (float) $receivable->settled_amount,
                    'outstanding' => $receivable->outstandingKobo() / 100,
                    'status' => $receivable->status,
                    'allocations' => $receivable->allocations
                        ->sortBy('created_at')
                        ->map(fn (MemberReceivableAllocation $allocation): array => [
                            'id' => $allocation->id,
                            'type' => $allocation->type,
                            'amount' => (float) $allocation->amount,
                            'created_at' => $allocation->created_at?->toIso8601String(),
                        ])->values(),
                ],
                'returnable' => $this->returnsService->returnableQuantities($sale),
                'timeline' => ActivityLog::forSubject(Sale::class, $sale->id)
                    ->orderBy('occurred_at')
                    ->get()
                    ->map(fn (ActivityLog $log): array => [
                        'id' => $log->id,
                        'action' => $log->action,
                        'actor_type' => $log->actor_type,
                        'new_values' => $log->new_values,
                        'occurred_at' => $log->occurred_at->toIso8601String(),
                    ])->values(),
            ],
            'can' => [
                'manage' => $canManage,
                'approve' => $admin !== null && Gate::forUser($admin)->allows('commerce.orders.approve'),
                'approve_loan' => $admin !== null && Gate::forUser($admin)->allows('loans.approve'),
                'request_return' => $canManage && $sale->statusEnum()?->value === 'fulfilled',
            ],
        ]);
    }

    public function confirmPayment(Request $request, Sale $sale): RedirectResponse
    {
        $data = $request->validate([
            'reference' => ['nullable', 'string', 'max:100'],
            'amount' => ['nullable', 'numeric', 'gt:0'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);

        $admin = $request->user('admin');

        try {
            $this->orders->confirmPayment(
                $sale,
                $admin,
                $data['reference'] ?? null,
                isset($data['amount']) ? (float) $data['amount'] : null,
                $data['idempotency_key'] ?? null,
            );
        } catch (DomainException $exception) {
            return back()->withErrors(['order' => $exception->getMessage()]);
        }

        return to_route('admin.commerce.orders.show', $sale)
            ->with('success', 'Payment confirmed for '.$sale->order_no.'.');
    }

    public function approveLoan(Request $request, Sale $sale): RedirectResponse
    {
        $admin = $request->user('admin');

        try {
            $this->orders->approveLoanOrder($sale, $admin);
        } catch (DomainException $exception) {
            return back()->withErrors(['order' => $exception->getMessage()]);
        }

        return to_route('admin.commerce.orders.show', $sale)
            ->with('success', 'Loan approved and order '.$sale->order_no.' settled.');
    }

    public function rejectLoan(Request $request, Sale $sale): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $admin = $request->user('admin');

        try {
            $this->orders->rejectLoanOrder($sale, $admin, $data['reason']);
        } catch (DomainException $exception) {
            return back()->withErrors(['order' => $exception->getMessage()]);
        }

        return to_route('admin.commerce.orders.show', $sale)
            ->with('success', 'Loan order '.$sale->order_no.' rejected.');
    }

    public function cancel(Request $request, Sale $sale): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $admin = $request->user('admin');

        try {
            $this->orders->cancel($sale, $admin, $data['reason']);
        } catch (DomainException $exception) {
            return back()->withErrors(['order' => $exception->getMessage()]);
        }

        return to_route('admin.commerce.orders.show', $sale)
            ->with('success', 'Order '.$sale->order_no.' cancelled.');
    }

    public function refund(Request $request, Sale $sale): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $admin = $request->user('admin');

        try {
            $this->orders->refund($sale, $admin, $data['reason']);
        } catch (DomainException $exception) {
            return back()->withErrors(['order' => $exception->getMessage()]);
        }

        return to_route('admin.commerce.orders.show', $sale)
            ->with('success', 'Order '.$sale->order_no.' refunded.');
    }

    public function markReady(Request $request, Sale $sale): RedirectResponse
    {
        return $this->runFulfilment(
            $request,
            $sale,
            fn (Sale $order, $admin) => $this->orders->markReady($order, $admin),
            'Order '.$sale->order_no.' is ready for '.($sale->fulfilment_type === 'delivery' ? 'dispatch.' : 'pickup.'),
        );
    }

    public function dispatch(Request $request, Sale $sale): RedirectResponse
    {
        return $this->runFulfilment(
            $request,
            $sale,
            fn (Sale $order, $admin) => $this->orders->dispatch($order, $admin),
            'Order '.$sale->order_no.' dispatched.',
        );
    }

    public function fulfil(Request $request, Sale $sale): RedirectResponse
    {
        return $this->runFulfilment(
            $request,
            $sale,
            fn (Sale $order, $admin) => $this->orders->fulfil($order, $admin),
            'Order '.$sale->order_no.' fulfilled.',
        );
    }

    private function runFulfilment(Request $request, Sale $sale, callable $action, string $message): RedirectResponse
    {
        $admin = $request->user('admin');

        try {
            $action($sale, $admin);
        } catch (DomainException $exception) {
            return back()->withErrors(['order' => $exception->getMessage()]);
        }

        return to_route('admin.commerce.orders.show', $sale)->with('success', $message);
    }

    public function requestReturn(Request $request, Sale $sale): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
            'refund_method' => ['nullable', 'in:cash,bank,savings,credit_note,loan'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sale_item_id' => ['required', 'string', 'exists:sale_items,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.restock' => ['nullable', 'boolean'],
        ]);

        $admin = $request->user('admin');

        try {
            $return = $this->returnsService->request(
                $sale,
                $data['items'],
                $data['reason'],
                $admin,
                $data['refund_method'] ?? null,
            );
        } catch (DomainException $exception) {
            return back()->withErrors(['order' => $exception->getMessage()]);
        }

        return to_route('admin.commerce.orders.show', $sale)
            ->with('success', 'Return '.$return->return_no.' requested.');
    }

    public function approveReturn(Request $request, SaleReturn $saleReturn): RedirectResponse
    {
        $data = $request->validate([
            'refund_method' => ['nullable', 'in:cash,bank,savings,credit_note,loan'],
        ]);

        try {
            $this->returnsService->approve($saleReturn, $request->user('admin'), $data['refund_method'] ?? null);
        } catch (DomainException $exception) {
            return back()->withErrors(['return' => $exception->getMessage()]);
        }

        return to_route('admin.commerce.returns.index')
            ->with('success', 'Return '.$saleReturn->return_no.' approved.');
    }

    public function rejectReturn(Request $request, SaleReturn $saleReturn): RedirectResponse
    {
        $data = $request->validate([
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $this->returnsService->reject($saleReturn, $request->user('admin'), $data['note'] ?? null);
        } catch (DomainException $exception) {
            return back()->withErrors(['return' => $exception->getMessage()]);
        }

        return to_route('admin.commerce.returns.index')
            ->with('success', 'Return '.$saleReturn->return_no.' rejected.');
    }

    public function returns(Request $request): Response
    {
        $returns = SaleReturn::query()
            ->with(['sale.member', 'items.saleItem.product'])
            ->latest()
            ->paginate(20)
            ->through(fn (SaleReturn $return): array => [
                ...$this->presentReturn($return),
                'created_at' => $return->created_at?->toIso8601String(),
                'sale' => [
                    'id' => $return->sale->id,
                    'order_no' => $return->sale->order_no,
                    'sale_type' => $return->sale->sale_type,
                    'payment_status' => $return->sale->payment_status,
                    'member' => $return->sale->member === null ? null : [
                        'first_name' => $return->sale->member->first_name,
                        'last_name' => $return->sale->member->last_name,
                    ],
                ],
            ]);

        $admin = $request->user('admin');

        return Inertia::render('admin/commerce/returns/index', [
            'returns' => $returns,
            'can' => [
                'approve' => $admin !== null && Gate::forUser($admin)->allows('commerce.orders.approve'),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(Sale $sale): array
    {
        return [
            'id' => $sale->id,
            'order_no' => $sale->order_no,
            'channel' => $sale->channel,
            'sale_type' => $sale->sale_type,
            'status' => $sale->status,
            'payment_status' => $sale->payment_status,
            'payment_method' => $sale->payment_method,
            'total_amount' => (float) $sale->total_amount,
            'fulfilment_type' => $sale->fulfilment_type,
            'placed_at' => $sale->placed_at?->toIso8601String(),
            'member' => $sale->member === null ? null : [
                'id' => $sale->member->id,
                'name' => trim($sale->member->first_name.' '.$sale->member->last_name),
                'email' => $sale->member->email,
            ],
            'customer_name' => $sale->customer_name,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentReturn(SaleReturn $return): array
    {
        return [
            'id' => $return->id,
            'return_no' => $return->return_no,
            'reason' => $return->reason,
            'status' => $return->status,
            'refund_method' => $return->refund_method,
            'refund_amount' => (float) $return->refund_amount,
            'items' => $return->items->map(fn ($item): array => [
                'id' => $item->id,
                'product' => $item->saleItem->product->name,
                'quantity' => (int) $item->quantity,
                'unit_price' => (float) $item->unit_price,
                'restock' => (bool) $item->restock,
            ])->values(),
        ];
    }
}
