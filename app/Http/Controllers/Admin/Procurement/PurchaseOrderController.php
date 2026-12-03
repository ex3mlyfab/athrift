<?php

namespace App\Http\Controllers\Admin\Procurement;

use App\Accounting\JournalLine;
use App\Commerce\Exceptions\InvalidProcurementStateException;
use App\Enums\PurchaseOrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Procurement\PurchaseOrderDecisionRequest;
use App\Http\Requests\Admin\Procurement\RevisePurchaseOrderRequest;
use App\Http\Requests\Admin\Procurement\StorePurchaseOrderRequest;
use App\Http\Requests\Admin\Procurement\UpdatePurchaseOrderRequest;
use App\Models\ActivityLog;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use App\Services\PurchaseOrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Throwable;

class PurchaseOrderController extends Controller
{
    public function index(Request $request): Response
    {
        $query = PurchaseOrder::query()
            ->with(['supplier:id,name', 'store:id,name'])
            ->latest('order_date')
            ->latest('created_at');

        $query->when($request->filled('search'), function ($query) use ($request): void {
            $search = trim((string) $request->input('search'));
            $query->where(function ($query) use ($search): void {
                $query->where('po_number', 'like', "%{$search}%")
                    ->orWhereHas('supplier', fn ($query) => $query->where('name', 'like', "%{$search}%"));
            });
        });
        $query->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')));
        $query->when($request->filled('supplier_id'), fn ($query) => $query->where('supplier_id', $request->input('supplier_id')));
        $query->when($request->filled('store_id'), fn ($query) => $query->where('store_id', $request->input('store_id')));

        return Inertia::render('admin/procurement/orders/index', [
            'orders' => $query->paginate(15)->withQueryString(),
            'filters' => [
                'search' => (string) $request->input('search', ''),
                'status' => (string) $request->input('status', ''),
                'supplier_id' => (string) $request->input('supplier_id', ''),
                'store_id' => (string) $request->input('store_id', ''),
            ],
            'suppliers' => Supplier::query()->select(['id', 'name'])->orderBy('name')->get(),
            'stores' => Store::query()->select(['id', 'name'])->orderBy('name')->get(),
            'statuses' => array_map(fn (PurchaseOrderStatus $status): array => ['value' => $status->value, 'label' => $status->label()], PurchaseOrderStatus::cases()),
            'canManage' => $this->can('procurement.orders.manage'),
            'snapshots' => [
                'total' => PurchaseOrder::count(),
                'awaiting_approval' => PurchaseOrder::where('status', 'pending_approval')->count(),
                'open_commitment_kobo' => JournalLine::toKobo((string) PurchaseOrder::whereIn('status', ['approved', 'partially_received'])->sum('total')),
            ],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/procurement/orders/create', [
            ...$this->formOptions(),
            'defaultVatRate' => '0.0000',
        ]);
    }

    public function store(StorePurchaseOrderRequest $request, PurchaseOrderService $service): RedirectResponse
    {
        $actor = $this->actor($request);
        $order = $this->execute(fn () => $service->create($request->validated(), $actor), 'The purchase order could not be created.');
        if ($order instanceof RedirectResponse) {
            return $order;
        }

        return redirect()->route('admin.procurement.orders.show', $order)->with('success', 'Purchase order created as a draft.');
    }

    public function show(PurchaseOrder $order, PurchaseOrderService $service): Response
    {
        $order->load($this->showRelations());

        return Inertia::render('admin/procurement/orders/show', [
            'order' => $this->orderPayload($order),
            'progress' => $service->receiptProgress($order),
            'creditExposure' => $service->creditExposure($order->supplier, $order->totalKobo(), $order),
            'activities' => ActivityLog::query()->forSubject(PurchaseOrder::class, $order->id)->with('actor:id,first_name,last_name')->latest('occurred_at')->limit(20)->get(),
            'canManage' => $this->can('procurement.orders.manage'),
            'canApprove' => $this->can('procurement.orders.approve'),
            'canCancel' => $this->can('procurement.orders.cancel'),
        ]);
    }

    public function edit(PurchaseOrder $order): Response
    {
        $order->load(['items', 'supplier']);

        return Inertia::render('admin/procurement/orders/edit', [
            ...$this->formOptions($order),
            'defaultVatRate' => $order->supplier->default_vat_rate,
            'order' => $this->orderPayload($order),
        ]);
    }

    public function update(UpdatePurchaseOrderRequest $request, PurchaseOrder $order, PurchaseOrderService $service): RedirectResponse
    {
        $actor = $this->actor($request);
        $result = $this->execute(fn () => $service->update($order, $request->validated(), $actor), 'The purchase order could not be updated.');
        if ($result instanceof RedirectResponse) {
            return $result;
        }

        return redirect()->route('admin.procurement.orders.show', $order)->with('success', 'Draft purchase order updated.');
    }

    public function submit(PurchaseOrder $order, PurchaseOrderService $service): RedirectResponse
    {
        $actor = $this->actor(request());
        $result = $this->execute(fn () => $service->submit($order, $actor), 'The purchase order could not be submitted.');
        if ($result instanceof RedirectResponse) {
            return $result;
        }

        return redirect()->route('admin.procurement.orders.show', $order)->with('success', 'Purchase order submitted for approval.');
    }

    public function approve(PurchaseOrder $order, PurchaseOrderService $service): RedirectResponse
    {
        $actor = $this->actor(request());
        $result = $this->execute(fn () => $service->approve($order, $actor), 'The purchase order could not be approved.');
        if ($result instanceof RedirectResponse) {
            return $result;
        }

        return redirect()->route('admin.procurement.orders.show', $order)->with('success', 'Purchase order approved. No stock or accounting entries were created.');
    }

    public function reject(PurchaseOrderDecisionRequest $request, PurchaseOrder $order, PurchaseOrderService $service): RedirectResponse
    {
        $actor = $this->actor($request);
        $result = $this->execute(fn () => $service->reject($order, $actor, (string) $request->validated('reason')), 'The purchase order could not be rejected.');
        if ($result instanceof RedirectResponse) {
            return $result;
        }

        return redirect()->route('admin.procurement.orders.show', $order)->with('success', 'Purchase order rejected.');
    }

    public function revisionCreate(PurchaseOrder $order, PurchaseOrderService $service): Response
    {
        $order->load(['items', 'supplier']);

        return Inertia::render('admin/procurement/orders/revision', [
            ...$this->formOptions($order),
            'defaultVatRate' => $order->supplier->default_vat_rate,
            'order' => $this->orderPayload($order),
            'progress' => $service->receiptProgress($order),
        ]);
    }

    public function revisionStore(RevisePurchaseOrderRequest $request, PurchaseOrder $order, PurchaseOrderService $service): RedirectResponse
    {
        $actor = $this->actor($request);
        $revision = $this->execute(fn () => $service->revise($order, $request->validated(), $actor), 'The purchase order revision could not be created.');
        if ($revision instanceof RedirectResponse) {
            return $revision;
        }

        return redirect()->route('admin.procurement.orders.show', $order)->with('success', "Revision {$revision->revision_number} submitted for a separate approval.");
    }

    public function approveRevision(PurchaseOrder $order, PurchaseOrderService $service): RedirectResponse
    {
        $actor = $this->actor(request());
        $result = $this->execute(fn () => $service->approveRevision($order, $actor), 'The purchase order revision could not be approved.');
        if ($result instanceof RedirectResponse) {
            return $result;
        }

        return redirect()->route('admin.procurement.orders.show', $order)->with('success', 'Revision approved and applied to the purchase order.');
    }

    public function rejectRevision(PurchaseOrderDecisionRequest $request, PurchaseOrder $order, PurchaseOrderService $service): RedirectResponse
    {
        $actor = $this->actor($request);
        $result = $this->execute(fn () => $service->rejectRevision($order, $actor, (string) $request->validated('reason')), 'The purchase order revision could not be rejected.');
        if ($result instanceof RedirectResponse) {
            return $result;
        }

        return redirect()->route('admin.procurement.orders.show', $order)->with('success', 'Revision rejected. The approved purchase order values are unchanged.');
    }

    public function cancel(PurchaseOrderDecisionRequest $request, PurchaseOrder $order, PurchaseOrderService $service): RedirectResponse
    {
        $actor = $this->actor($request);
        $result = $this->execute(fn () => $service->cancel($order, $actor, (string) $request->validated('reason')), 'The purchase order could not be cancelled.');
        if ($result instanceof RedirectResponse) {
            return $result;
        }

        return redirect()->route('admin.procurement.orders.show', $order)->with('success', 'Purchase order cancelled.');
    }

    public function close(PurchaseOrderDecisionRequest $request, PurchaseOrder $order, PurchaseOrderService $service): RedirectResponse
    {
        $actor = $this->actor($request);
        $result = $this->execute(fn () => $service->close($order, $actor, (string) $request->validated('reason')), 'The purchase order could not be closed.');
        if ($result instanceof RedirectResponse) {
            return $result;
        }

        return redirect()->route('admin.procurement.orders.show', $order)->with('success', 'Purchase order remainder closed.');
    }

    public function print(PurchaseOrder $order, PurchaseOrderService $service): Response
    {
        $order->load($this->showRelations());

        return Inertia::render('admin/procurement/orders/print', [
            'order' => $this->orderPayload($order),
            'progress' => $service->receiptProgress($order),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(?PurchaseOrder $order = null): array
    {
        $existingProductIds = $order?->items->pluck('product_id')->all() ?? [];
        $products = Product::query()
            ->where(function ($query) use ($existingProductIds): void {
                $query->where('is_active', true);

                if ($existingProductIds !== []) {
                    $query->orWhereIn('id', $existingProductIds);
                }
            })
            ->with(['category:id,name', 'unitOfMeasure:id,name,abbreviation'])
            ->select(['id', 'name', 'description', 'sku', 'type', 'category_id', 'unit_of_measure_id', 'is_inventory_tracked'])
            ->orderBy('name')
            ->get();

        return [
            'suppliers' => Supplier::query()
                ->where(function ($query) use ($order): void {
                    $query->where('status', 'active');

                    if ($order !== null) {
                        $query->orWhere('id', $order->supplier_id);
                    }
                })
                ->select(['id', 'code', 'name', 'payment_terms_days', 'credit_limit', 'default_vat_rate'])
                ->orderBy('name')
                ->get(),
            'stores' => Store::query()
                ->where(function ($query) use ($order): void {
                    $query->where('is_active', true);

                    if ($order !== null) {
                        $query->orWhere('id', $order->store_id);
                    }
                })
                ->select(['id', 'name', 'location'])
                ->orderBy('name')
                ->get(),
            'products' => $products,
        ];
    }

    /**
     * @return array<int|string, string|\Closure>
     */
    private function showRelations(): array
    {
        return [
            'items',
            'revisions' => fn ($query) => $query->with(['creator:id,first_name,last_name', 'decider:id,first_name,last_name']),
            'pendingRevision.creator:id,first_name,last_name',
            'goodsReceivedNotes' => fn ($query) => $query->latest('received_date')->limit(20),
            'creator:id,first_name,last_name',
            'submitter:id,first_name,last_name',
            'approver:id,first_name,last_name',
            'rejector:id,first_name,last_name',
            'canceller:id,first_name,last_name',
            'closer:id,first_name,last_name',
            'supplier:id,name',
            'store:id,name',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function orderPayload(PurchaseOrder $order): array
    {
        return [
            ...$order->toArray(),
            'total_kobo' => $order->totalKobo(),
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
        } catch (InvalidProcurementStateException|InvalidArgumentException $exception) {
            return back()->withErrors(['error' => $exception->getMessage()])->withInput();
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['error' => $failureMessage])->withInput();
        }
    }
}
