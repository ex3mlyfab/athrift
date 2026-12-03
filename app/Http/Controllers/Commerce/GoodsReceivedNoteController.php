<?php

namespace App\Http\Controllers\Commerce;

use App\Accounting\Exceptions\ClosedPeriodException;
use App\Commerce\Exceptions\InvalidProcurementStateException;
use App\Enums\PurchaseOrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Procurement\GoodsReceiptDecisionRequest;
use App\Http\Requests\Admin\Procurement\StoreGoodsReceivedNoteRequest;
use App\Http\Requests\Admin\Procurement\UpdateGoodsReceivedNoteRequest;
use App\Models\ActivityLog;
use App\Models\GoodsReceivedNote;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\SupplierPayable;
use App\Models\User;
use App\Services\GoodsReceiptService;
use App\Services\PurchaseOrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Throwable;

class GoodsReceivedNoteController extends Controller
{
    public function index(Request $request): Response
    {
        $query = GoodsReceivedNote::query()
            ->with(['supplier:id,name', 'store:id,name', 'receivedBy:id,first_name,last_name', 'confirmedBy:id,first_name,last_name'])
            ->latest('received_date')
            ->latest('created_at');

        $query->when($request->filled('search'), function ($query) use ($request): void {
            $search = trim((string) $request->input('search'));
            $query->where(function ($query) use ($search): void {
                $query->where('grn_number', 'like', "%{$search}%")
                    ->orWhereHas('supplier', fn ($query) => $query->where('name', 'like', "%{$search}%"));
            });
        });
        $query->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')));
        $query->when($request->filled('supplier_id'), fn ($query) => $query->where('supplier_id', $request->input('supplier_id')));
        $query->when($request->filled('store_id'), fn ($query) => $query->where('store_id', $request->input('store_id')));

        $grns = $query->paginate(15)->withQueryString();
        $grns->getCollection()->transform(fn (GoodsReceivedNote $grn): array => $this->payload($grn, false));

        return Inertia::render('admin/commerce/grn/index', [
            'grns' => $grns,
            'filters' => [
                'search' => (string) $request->input('search', ''),
                'status' => (string) $request->input('status', ''),
                'supplier_id' => (string) $request->input('supplier_id', ''),
                'store_id' => (string) $request->input('store_id', ''),
            ],
            'suppliers' => Supplier::query()->select(['id', 'name'])->orderBy('name')->get(),
            'stores' => Store::query()->select(['id', 'name'])->orderBy('name')->get(),
            'statuses' => ['draft', 'received', 'confirmed', 'cancelled', 'reversed'],
            'canManage' => $this->can('commerce.grn.manage'),
            'canConfirm' => $this->can('commerce.grn.confirm'),
            'canReverse' => $this->can('commerce.grn.reverse'),
        ]);
    }

    public function create(PurchaseOrderService $orders): Response
    {
        return Inertia::render('admin/commerce/grn/create', [
            ...$this->formOptions(null, $orders),
            'canReceiveNonPo' => $this->can('commerce.grn.non-po'),
        ]);
    }

    public function store(StoreGoodsReceivedNoteRequest $request, GoodsReceiptService $service): RedirectResponse
    {
        $actor = $this->actor($request);
        $grn = $this->execute(fn () => $service->create($request->validated(), $actor), 'The goods received note could not be created.');

        if ($grn instanceof RedirectResponse) {
            return $grn;
        }

        return redirect()->route('admin.commerce.grn.index')->with('success', 'Goods received note saved as a draft. A different administrator must confirm it.');
    }

    public function show(GoodsReceivedNote $grn, GoodsReceiptService $service): Response
    {
        $grn->load($this->showRelations());
        $actor = $this->actor(request());
        $blockers = $service->reversalBlockers($grn);

        return Inertia::render('admin/commerce/grn/show', [
            'grn' => $this->payload($grn),
            'activities' => ActivityLog::query()->forSubject(GoodsReceivedNote::class, $grn->id)
                ->with('actor:id,first_name,last_name')
                ->latest('occurred_at')
                ->limit(30)
                ->get(),
            'canManage' => $this->can('commerce.grn.manage'),
            'canConfirm' => $this->can('commerce.grn.confirm') && $grn->isPrepared() && $grn->received_by_id !== $actor->id,
            'canCancel' => $this->can('commerce.grn.manage') && $grn->isPrepared(),
            'canReverse' => $this->can('commerce.grn.reverse') && $grn->isConfirmed() && $grn->confirmed_by_id !== $actor->id && $blockers === [],
            'reversalBlockers' => $blockers,
        ]);
    }

    public function edit(GoodsReceivedNote $grn, PurchaseOrderService $orders): Response
    {
        $grn->load(['items', 'purchaseOrder']);

        return Inertia::render('admin/commerce/grn/edit', [
            ...$this->formOptions($grn->purchaseOrder, $orders),
            'grn' => $this->payload($grn),
            'canReceiveNonPo' => $this->can('commerce.grn.non-po'),
        ]);
    }

    public function update(UpdateGoodsReceivedNoteRequest $request, GoodsReceivedNote $grn, GoodsReceiptService $service): RedirectResponse
    {
        $actor = $this->actor($request);
        $result = $this->execute(fn () => $service->update($grn, $request->validated(), $actor), 'The goods received note could not be updated.');

        if ($result instanceof RedirectResponse) {
            return $result;
        }

        return redirect()->route('admin.commerce.grn.show', $grn)->with('success', 'Goods received note updated.');
    }

    public function confirm(GoodsReceiptDecisionRequest $request, GoodsReceivedNote $grn, GoodsReceiptService $service): RedirectResponse
    {
        $actor = $this->actor($request);
        $result = $this->execute(fn () => $service->confirm($grn, $actor), 'The goods received note could not be confirmed.');

        if ($result instanceof RedirectResponse) {
            return $result;
        }

        return back()->with('success', 'Goods received note confirmed. Inventory and the supplier payable were posted atomically.');
    }

    public function cancel(GoodsReceiptDecisionRequest $request, GoodsReceivedNote $grn, GoodsReceiptService $service): RedirectResponse
    {
        $actor = $this->actor($request);
        $result = $this->execute(fn () => $service->cancel($grn, $actor, (string) $request->validated('reason')), 'The goods received note could not be cancelled.');

        if ($result instanceof RedirectResponse) {
            return $result;
        }

        return back()->with('success', 'Goods received note cancelled. Its reserved purchase-order quantity was released.');
    }

    public function reverse(GoodsReceiptDecisionRequest $request, GoodsReceivedNote $grn, GoodsReceiptService $service): RedirectResponse
    {
        $actor = $this->actor($request);
        $result = $this->execute(fn () => $service->reverse($grn, $actor, (string) $request->validated('reason')), 'The goods received note could not be reversed.');

        if ($result instanceof RedirectResponse) {
            return $result;
        }

        return back()->with('success', 'Goods received note reversed and the receipt progress updated.');
    }

    public function print(GoodsReceivedNote $grn): Response
    {
        $grn->load($this->showRelations());

        return Inertia::render('admin/commerce/grn/print', [
            'grn' => $this->payload($grn),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(?PurchaseOrder $currentOrder, PurchaseOrderService $orders): array
    {
        $query = PurchaseOrder::query()
            ->whereNull('pending_revision_id')
            ->whereIn('status', [PurchaseOrderStatus::Approved->value, PurchaseOrderStatus::PartiallyReceived->value, PurchaseOrderStatus::Received->value])
            ->with(['supplier:id,name', 'store:id,name', 'items.product:id,name,sku,type,is_inventory_tracked'])
            ->latest('order_date');

        if ($currentOrder !== null) {
            $query->orWhere('id', $currentOrder->id);
        }

        $purchaseOrders = $query->get()->map(function (PurchaseOrder $order) use ($orders): array {
            $progress = $orders->receiptProgress($order);
            $remaining = collect($progress['items'])->keyBy('id');

            return [
                'id' => $order->id,
                'po_number' => $order->po_number,
                'status' => $order->status,
                'supplier_id' => $order->supplier_id,
                'supplier_name' => $order->supplier->name,
                'store_id' => $order->store_id,
                'store_name' => $order->store->name,
                'payment_terms_days' => $order->payment_terms_days,
                'items' => $order->items->map(fn ($item): array => [
                    ...$item->toArray(),
                    'product_name' => $item->product->name,
                    'remaining_quantity' => (int) ($remaining[$item->id]['remaining_quantity'] ?? $item->quantity),
                ])->all(),
            ];
        });

        return [
            'purchaseOrders' => $purchaseOrders,
            'suppliers' => Supplier::query()->select(['id', 'code', 'name', 'payment_terms_days', 'default_vat_rate'])->orderBy('name')->get(),
            'stores' => Store::query()->select(['id', 'name', 'location'])->orderBy('name')->get(),
            'products' => Product::query()->where('is_inventory_tracked', true)
                ->select(['id', 'name', 'sku', 'type', 'is_inventory_tracked'])
                ->orderBy('name')
                ->get(),
        ];
    }

    /**
     * @return list<string>
     */
    private function showRelations(): array
    {
        return [
            'supplier:id,name',
            'store:id,name',
            'purchaseOrder:id,po_number,status',
            'receivedBy:id,first_name,last_name',
            'confirmedBy:id,first_name,last_name',
            'cancelledBy:id,first_name,last_name',
            'reversedBy:id,first_name,last_name',
            'items.product:id,name,sku',
            'items.batch',
            'journalEntry.lines.account:id,code,name,type',
            'reversalJournalEntry.lines.account:id,code,name,type',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(GoodsReceivedNote $grn, bool $details = true): array
    {
        $payable = null;

        if ($details) {
            $grn->loadMissing($this->showRelations());
            $payable = SupplierPayable::query()
                ->where('source_type', $grn->getMorphClass())
                ->where('source_id', $grn->id)
                ->first();
        }

        return [
            ...$grn->toArray(),
            'items' => $details ? $grn->items->toArray() : [],
            'total_kobo' => $grn->totalKobo(),
            'landed_cost_kobo' => $grn->landedCostKobo(),
            'payable' => $payable?->only(['id', 'document_number', 'document_date', 'due_date', 'original_amount', 'recognized_amount', 'settled_amount', 'outstanding_amount', 'status', 'journal_entry_id']),
        ];
    }

    private function actor(Request $request): User
    {
        $actor = $request->user('admin');
        abort_unless($actor instanceof User, 403);

        return $actor;
    }

    private function can(string $permission): bool
    {
        return request()->user('admin')?->can($permission) ?? false;
    }

    /**
     * @template TReturn
     *
     * @param  callable(): TReturn  $operation
     * @return TReturn|RedirectResponse
     */
    private function execute(callable $operation, string $failureMessage): mixed
    {
        try {
            return $operation();
        } catch (InvalidProcurementStateException|InvalidArgumentException|ClosedPeriodException $exception) {
            return back()->withErrors(['error' => $exception->getMessage()])->withInput();
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['error' => $failureMessage])->withInput();
        }
    }
}
