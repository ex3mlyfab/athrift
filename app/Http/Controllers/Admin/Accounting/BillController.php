<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Accounting\Exceptions\ClosedPeriodException;
use App\Accounting\Exceptions\IdempotencyConflictException;
use App\Commerce\Exceptions\InvalidProcurementStateException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Accounting\ApproveBillRequest;
use App\Http\Requests\Admin\Accounting\CancelBillRequest;
use App\Http\Requests\Admin\Accounting\ChangeBillDueDateRequest;
use App\Http\Requests\Admin\Accounting\DisputeBillRequest;
use App\Http\Requests\Admin\Accounting\StoreBillRequest;
use App\Http\Requests\Admin\Accounting\SubmitBillRequest;
use App\Http\Requests\Admin\Accounting\UpdateBillRequest;
use App\Http\Requests\Admin\Accounting\UploadBillAttachmentRequest;
use App\Models\ActivityLog;
use App\Models\GoodsReceivedNoteItem;
use App\Models\Invoice;
use App\Models\InvoiceAttachment;
use App\Models\InvoiceGrnAllocation;
use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierInvoicePayable;
use App\Models\User;
use App\Services\SupplierInvoiceService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class BillController extends Controller
{
    public function index(Request $request): Response
    {
        $query = Invoice::query()
            ->supplierBills()
            ->with('supplier:id,name')
            ->latest('issue_date')
            ->latest('created_at');

        $query
            ->when($request->filled('supplier_id'), fn (Builder $query): Builder => $query->where('supplier_id', $request->string('supplier_id')))
            ->when($request->filled('status'), fn (Builder $query): Builder => $query->where('status', $request->string('status')))
            ->when($request->filled('bill_type'), fn (Builder $query): Builder => $query->where('bill_type', $request->string('bill_type')))
            ->when($request->filled('search'), function (Builder $query) use ($request): Builder {
                $search = '%'.$request->string('search')->trim().'%';

                return $query->where(function (Builder $query) use ($search): Builder {
                    return $query
                        ->where('reference', 'like', $search)
                        ->orWhere('supplier_invoice_number', 'like', $search)
                        ->orWhereHas('supplier', fn (Builder $supplier): Builder => $supplier->where('name', 'like', $search));
                });
            });

        $this->applyPeriod($query, $request->string('period')->toString());

        return Inertia::render('admin/accounting/bills/index', [
            'bills' => $query->paginate(20)->withQueryString(),
            'suppliers' => Supplier::query()->select(['id', 'name'])->orderBy('name')->get(),
            'filters' => [
                'supplier_id' => $request->string('supplier_id')->toString(),
                'status' => $request->string('status')->toString(),
                'bill_type' => $request->string('bill_type')->toString(),
                'period' => $request->string('period')->toString(),
                'search' => $request->string('search')->toString(),
            ],
            'canManage' => $this->can('accounting.bills.manage'),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/accounting/bills/create', $this->formOptions());
    }

    public function store(StoreBillRequest $request, SupplierInvoiceService $service): RedirectResponse
    {
        $bill = $this->execute(
            fn () => $service->create($request->validated(), $this->actor($request)),
            'The supplier bill could not be created.',
        );

        if ($bill instanceof RedirectResponse) {
            return $bill;
        }

        return redirect()->route('admin.accounting.bills.show', $bill)
            ->with('success', 'Supplier bill saved as a draft. No accounting entries were created.');
    }

    public function show(Request $request, Invoice $bill): Response
    {
        abort_unless($bill->supplier_id !== null, 404);

        $bill->load([
            'supplier:id,code,name',
            'items.product:id,name,sku',
            'items.grnAllocations.goodsReceivedNote:id,grn_number,received_date,status,confirmed_by_id',
            'items.grnAllocations.purchaseOrder:id,po_number',
            'payableAllocations.supplierPayable',
            'attachments.uploader:id,first_name,last_name',
            'journalEntry:id,entry_number,status',
        ]);
        $activities = ActivityLog::query()
            ->forSubject(Invoice::class, $bill->id)
            ->with('actor:id,first_name,last_name')
            ->latest('occurred_at')
            ->limit(30)
            ->get();
        $actorIds = collect([
            $bill->prepared_by,
            $bill->submitted_by,
            $bill->approved_by,
            $bill->posted_by,
            $bill->disputed_by,
            $bill->cancelled_by,
            $bill->variance_override_by,
        ])->filter()->unique()->all();
        $actors = User::query()
            ->whereIn('id', $actorIds)
            ->get(['id', 'first_name', 'last_name'])
            ->mapWithKeys(fn (User $user): array => [
                $user->id => trim($user->first_name.' '.$user->last_name),
            ]);

        return Inertia::render('admin/accounting/bills/show', [
            'bill' => $this->billPayload($bill),
            'activities' => $activities,
            'actors' => $actors,
            'authId' => $request->user('admin')?->id,
            'canManage' => $this->can('accounting.bills.manage'),
            'canApprove' => $this->can('accounting.bills.approve'),
            'matchTolerancePercent' => config('procurement.invoice_match_tolerance_percent'),
            'attachmentLimits' => config('procurement.invoice_attachments'),
        ]);
    }

    public function edit(Invoice $bill): Response
    {
        abort_unless($bill->supplier_id !== null, 404);

        $bill->load(['items.grnAllocations', 'supplier:id,default_vat_rate']);

        return Inertia::render('admin/accounting/bills/create', [
            ...$this->formOptions(),
            'bill' => $this->billPayload($bill),
            'defaultVatRate' => $bill->supplier->default_vat_rate,
        ]);
    }

    public function update(UpdateBillRequest $request, Invoice $bill, SupplierInvoiceService $service): RedirectResponse
    {
        $result = $this->execute(
            fn () => $service->update($bill, $request->validated(), $this->actor($request)),
            'The supplier bill could not be updated.',
        );

        if ($result instanceof RedirectResponse) {
            return $result;
        }

        return redirect()->route('admin.accounting.bills.show', $bill)
            ->with('success', 'Draft supplier bill updated.');
    }

    public function submit(SubmitBillRequest $request, Invoice $bill, SupplierInvoiceService $service): RedirectResponse
    {
        $result = $this->execute(
            fn () => $service->submit($bill, $this->actor($request)),
            'The supplier bill could not be submitted for matching.',
        );

        if ($result instanceof RedirectResponse) {
            return $result;
        }

        return redirect()->route('admin.accounting.bills.show', $bill)
            ->with('success', 'Supplier bill submitted. Review the match results before approval.');
    }

    public function approve(ApproveBillRequest $request, Invoice $bill, SupplierInvoiceService $service): RedirectResponse
    {
        $result = $this->execute(
            fn () => $service->approve($bill, $this->actor($request), $request->validated()),
            'The supplier bill could not be approved.',
        );

        if ($result instanceof RedirectResponse) {
            return $result;
        }

        return redirect()->route('admin.accounting.bills.show', $bill)
            ->with('success', 'Supplier bill approved.');
    }

    public function post(Request $request, Invoice $bill, SupplierInvoiceService $service): RedirectResponse
    {
        $result = $this->execute(
            fn () => $service->post($bill, $this->actor($request)),
            'The supplier bill could not be posted.',
        );

        if ($result instanceof RedirectResponse) {
            return $result;
        }

        return redirect()->route('admin.accounting.bills.show', $bill)
            ->with('success', 'Supplier bill posted to the ledger and payables register.');
    }

    public function dispute(DisputeBillRequest $request, Invoice $bill, SupplierInvoiceService $service): RedirectResponse
    {
        $result = $this->execute(
            fn () => $service->dispute($bill, $this->actor($request), (string) $request->validated('reason')),
            'The supplier bill could not be disputed.',
        );

        if ($result instanceof RedirectResponse) {
            return $result;
        }

        return redirect()->route('admin.accounting.bills.show', $bill)
            ->with('success', 'Supplier bill marked as disputed.');
    }

    public function cancel(CancelBillRequest $request, Invoice $bill, SupplierInvoiceService $service): RedirectResponse
    {
        $result = $this->execute(
            fn () => $service->cancel($bill, $this->actor($request), (string) $request->validated('reason')),
            'The supplier bill could not be cancelled.',
        );

        if ($result instanceof RedirectResponse) {
            return $result;
        }

        return redirect()->route('admin.accounting.bills.show', $bill)
            ->with('success', 'Supplier bill cancelled.');
    }

    public function changeDueDate(ChangeBillDueDateRequest $request, Invoice $bill, SupplierInvoiceService $service): RedirectResponse
    {
        $result = $this->execute(
            fn () => $service->changeDueDate(
                $bill,
                (string) $request->validated('due_date'),
                $this->actor($request),
                (string) $request->validated('reason'),
            ),
            'The supplier bill due date could not be changed.',
        );

        if ($result instanceof RedirectResponse) {
            return $result;
        }

        return redirect()->route('admin.accounting.bills.show', $bill)
            ->with('success', 'Supplier bill due date updated and audited.');
    }

    public function attach(UploadBillAttachmentRequest $request, Invoice $bill, SupplierInvoiceService $service): RedirectResponse
    {
        $file = $request->file('file');
        abort_unless($file !== null, 422);
        $result = $this->execute(
            fn () => $service->attach($bill, $file, $this->actor($request)),
            'The supplier bill attachment could not be uploaded.',
        );

        if ($result instanceof RedirectResponse) {
            return $result;
        }

        return redirect()->route('admin.accounting.bills.show', $bill)
            ->with('success', 'Private supplier bill attachment uploaded.');
    }

    public function downloadAttachment(Invoice $bill, InvoiceAttachment $attachment): StreamedResponse
    {
        abort_unless($attachment->invoice_id === $bill->id && $attachment->disk === 'local', 404);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($attachment->path), 404);

        return $disk->download($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime_type,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function grnLines(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'supplier_id' => ['required', 'string', 'exists:suppliers,id'],
        ]);
        $supplierId = (string) $validated['supplier_id'];
        $allocated = InvoiceGrnAllocation::query()
            ->whereHas(
                'goodsReceivedNote',
                fn (Builder $query): Builder => $query->where('supplier_id', $supplierId),
            )
            ->whereHas(
                'invoiceItem.invoice',
                fn (Builder $query): Builder => $query->whereIn('status', SupplierInvoiceService::MATCHED_STATUSES),
            )
            ->get(['goods_received_note_item_id', 'allocated_quantity'])
            ->groupBy('goods_received_note_item_id')
            ->map(fn (Collection $rows): int => (int) $rows->sum('allocated_quantity'));
        $items = GoodsReceivedNoteItem::query()
            ->with([
                'goodsReceivedNote:id,supplier_id,grn_number,received_date,status,purchase_order_id',
                'product:id,name,sku,unit_of_measure_id',
                'product.unitOfMeasure:id,name,abbreviation',
            ])
            ->whereHas(
                'goodsReceivedNote',
                fn (Builder $query): Builder => $query
                    ->where('supplier_id', $supplierId)
                    ->where('status', 'confirmed'),
            )
            ->where('accepted_quantity', '>', 0)
            ->orderBy('goods_received_note_id')
            ->get();
        $lines = $items
            ->map(function (GoodsReceivedNoteItem $item) use ($allocated): array {
                $allocatedQuantity = $allocated->get($item->id, 0);

                return [
                    'id' => $item->id,
                    'grn_id' => $item->goods_received_note_id,
                    'grn_number' => $item->goodsReceivedNote->grn_number,
                    'received_date' => $item->goodsReceivedNote->received_date->toDateString(),
                    'purchase_order_id' => $item->goodsReceivedNote->purchase_order_id,
                    'product_id' => $item->product_id,
                    'product_name' => $item->product->name,
                    'sku' => $item->product->sku ?? ($item->product_snapshot['sku'] ?? null),
                    'uom' => data_get($item->product, 'unitOfMeasure.abbreviation')
                        ?? data_get($item->product, 'unitOfMeasure.name')
                        ?? ($item->product_snapshot['uom'] ?? null)
                        ?? ($item->product_snapshot['unit_of_measure'] ?? null),
                    'unit_cost' => $item->unit_cost,
                    'tax_rate' => $item->tax_rate,
                    'tax_recoverable' => $item->tax_recoverable,
                    'accepted_quantity' => $item->accepted_quantity,
                    'allocated_quantity' => $allocatedQuantity,
                    'remaining_quantity' => $item->accepted_quantity - $allocatedQuantity,
                ];
            })
            ->values();

        return response()->json(['lines' => $lines]);
    }

    /** @param Builder<Invoice> $query */
    private function applyPeriod(Builder $query, string $period): void
    {
        match ($period) {
            'today' => $query->whereDate('issue_date', today()),
            'this_week' => $query->whereBetween('issue_date', [now()->startOfWeek(), now()->endOfWeek()]),
            'this_month' => $query->whereMonth('issue_date', now()->month)->whereYear('issue_date', now()->year),
            'last_month' => $query->whereMonth('issue_date', now()->subMonth()->month)->whereYear('issue_date', now()->subMonth()->year),
            'this_year' => $query->whereYear('issue_date', now()->year),
            'last_year' => $query->whereYear('issue_date', now()->subYear()->year),
            default => null,
        };
    }

    /** @return array<string, mixed> */
    private function formOptions(): array
    {
        return [
            'suppliers' => Supplier::query()
                ->where('status', 'active')
                ->select(['id', 'name', 'payment_terms_days', 'default_vat_rate'])
                ->orderBy('name')
                ->get(),
            'products' => Product::query()
                ->where('is_active', true)
                ->with('unitOfMeasure:id,name,abbreviation')
                ->orderBy('name')
                ->get(['id', 'name', 'sku', 'unit_of_measure_id'])
                ->map(fn (Product $product): array => [
                    'id' => $product->id,
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'uom' => data_get($product, 'unitOfMeasure.abbreviation') ?? data_get($product, 'unitOfMeasure.name'),
                ]),
            'purposes' => (array) config('procurement.invoice_purposes'),
            'allowDirectBills' => (bool) config('procurement.allow_direct_expense_bills'),
            'defaultVatRate' => '0.0000',
        ];
    }

    /** @return array<string, mixed> */
    private function billPayload(Invoice $bill): array
    {
        $bill->loadMissing([
            'items.grnAllocations.goodsReceivedNote:id,grn_number,received_date,status,confirmed_by_id',
            'items.grnAllocations.purchaseOrder:id,po_number',
            'payableAllocations.supplierPayable',
            'attachments.uploader:id,first_name,last_name',
        ]);

        return [
            'id' => $bill->id,
            'reference' => $bill->reference,
            'supplier_id' => $bill->supplier_id,
            'supplier_name' => $bill->supplier?->name,
            'supplier_snapshot' => $bill->supplier_snapshot,
            'supplier_invoice_number' => $bill->supplier_invoice_number,
            'bill_type' => $bill->bill_type,
            'issue_date' => $bill->issue_date->toDateString(),
            'due_date' => $bill->due_date->toDateString(),
            'payment_terms_days' => $bill->payment_terms_days,
            'purpose' => $bill->purpose,
            'notes' => $bill->notes,
            'status' => $bill->status,
            'amount' => $bill->amount,
            'subtotal' => $bill->subtotal,
            'tax_total' => $bill->tax_total,
            'nonrecoverable_tax_amount' => $bill->nonrecoverable_tax_amount,
            'freight_amount' => $bill->freight_amount,
            'landed_cost_total' => $bill->landed_cost_total,
            'matched_grn_amount' => $bill->matched_grn_amount,
            'variance_amount' => $bill->variance_amount,
            'variance_status' => $bill->variance_status,
            'variance_override_reason' => $bill->variance_override_reason,
            'dispute_reason' => $bill->dispute_reason,
            'cancellation_reason' => $bill->cancellation_reason,
            'prepared_by' => $bill->prepared_by,
            'submitted_by' => $bill->submitted_by,
            'approved_by' => $bill->approved_by,
            'posted_by' => $bill->posted_by,
            'disputed_by' => $bill->disputed_by,
            'cancelled_by' => $bill->cancelled_by,
            'variance_override_by' => $bill->variance_override_by,
            'submitted_at' => $bill->submitted_at,
            'approved_at' => $bill->approved_at,
            'posted_at' => $bill->posted_at,
            'disputed_at' => $bill->disputed_at,
            'cancelled_at' => $bill->cancelled_at,
            'journal_entry_id' => $bill->journal_entry_id,
            'items' => $bill->items->map(function (InvoiceItem $item): array {
                /** @var array<int, array<string, mixed>> $allocations */
                $allocations = $item->grnAllocations->map(fn (InvoiceGrnAllocation $allocation): array => [
                    'id' => $allocation->id,
                    'goods_received_note_item_id' => $allocation->goods_received_note_item_id,
                    'goods_received_note_id' => $allocation->goods_received_note_id,
                    'grn_number' => $allocation->goodsReceivedNote->grn_number,
                    'received_date' => $allocation->goodsReceivedNote->received_date->toDateString(),
                    'confirmed_by_id' => $allocation->goodsReceivedNote->confirmed_by_id,
                    'purchase_order_id' => $allocation->purchase_order_id,
                    'po_number' => $allocation->purchaseOrder?->po_number,
                    'allocated_quantity' => $allocation->allocated_quantity,
                    'unit_cost' => $allocation->unit_cost,
                    'tax_rate' => $allocation->tax_rate,
                    'allocated_subtotal' => $allocation->allocated_subtotal,
                    'allocated_tax' => $allocation->allocated_tax,
                    'allocated_nonrecoverable_tax' => $allocation->allocated_nonrecoverable_tax,
                    'allocated_freight' => $allocation->allocated_freight,
                    'matched_amount' => $allocation->matched_amount,
                ])->values()->all();

                return [
                    'id' => $item->id,
                    'product_id' => $item->product_id,
                    'product_name' => data_get($item->product, 'name') ?? $item->description,
                    'description' => $item->description,
                    'sku' => $item->sku,
                    'uom' => $item->uom,
                    'quantity' => $item->quantity,
                    'unit_cost' => $item->unit_cost,
                    'tax_rate' => $item->tax_rate,
                    'tax_recoverable' => $item->tax_recoverable,
                    'line_subtotal' => $item->line_subtotal,
                    'tax_amount' => $item->tax_amount,
                    'nonrecoverable_tax_amount' => $item->nonrecoverable_tax_amount,
                    'freight_amount' => $item->freight_amount,
                    'landed_cost' => $item->landed_cost,
                    'total_amount' => $item->total_amount,
                    'match_status' => $item->match_status,
                    'variance_amount' => $item->variance_amount,
                    'variance_details' => $item->variance_details,
                    'allocations' => $allocations,
                ];
            })->values(),
            'payable_allocations' => $bill->payableAllocations->map(fn (SupplierInvoicePayable $allocation): array => [
                'id' => $allocation->id,
                'matched_amount' => $allocation->matched_amount,
                'allocated_amount' => $allocation->allocated_amount,
                'variance_amount' => $allocation->variance_amount,
                'payable' => [
                    'id' => $allocation->supplierPayable->id,
                    'document_number' => $allocation->supplierPayable->document_number,
                    'due_date' => $allocation->supplierPayable->due_date->toDateString(),
                    'original_amount' => $allocation->supplierPayable->original_amount,
                    'recognized_amount' => $allocation->supplierPayable->recognized_amount,
                    'settled_amount' => $allocation->supplierPayable->settled_amount,
                    'outstanding_amount' => $allocation->supplierPayable->outstanding_amount,
                    'status' => $allocation->supplierPayable->status,
                ],
            ])->values(),
            'attachments' => $bill->attachments->map(fn (InvoiceAttachment $attachment): array => [
                'id' => $attachment->id,
                'original_name' => $attachment->original_name,
                'mime_type' => $attachment->mime_type,
                'size' => $attachment->size,
                'uploaded_at' => $attachment->created_at,
                'uploaded_by' => $attachment->uploaded_by,
                'uploader_name' => trim($attachment->uploader->first_name.' '.$attachment->uploader->last_name),
                'download_url' => route('admin.accounting.bills.attachments.download', [$bill, $attachment]),
            ])->values(),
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
        } catch (ClosedPeriodException|IdempotencyConflictException|InvalidProcurementStateException|InvalidArgumentException $exception) {
            return back()->withErrors(['error' => $exception->getMessage()])->withInput();
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['error' => $failureMessage])->withInput();
        }
    }
}
