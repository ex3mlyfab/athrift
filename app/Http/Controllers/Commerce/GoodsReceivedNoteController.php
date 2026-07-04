<?php

namespace App\Http\Controllers\Commerce;

use App\Http\Controllers\Controller;
use App\Models\GoodsReceivedNote;
use App\Models\GoodsReceivedNoteItem;
use App\Models\InventoryTransaction;
use App\Models\ProductBatch;
use App\Models\Store;
use App\Models\Supplier;
use Illuminate\Http\Request;
use App\Models\CooperativeSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use App\Services\AccountingService;
use Inertia\Inertia;

class GoodsReceivedNoteController extends Controller
{
    public function index()
    {
        $grns = GoodsReceivedNote::with(['supplier', 'store', 'receivedBy', 'confirmedBy'])
            ->latest()
            ->paginate(15);

        return Inertia::render('admin/commerce/grn/index', [
            'grns' => $grns
        ]);
    }

    public function create()
    {
        return Inertia::render('admin/commerce/grn/create', [
            'suppliers' => \App\Models\Supplier::all(),
            'stores' => \App\Models\Store::all(),
            'products' => \App\Models\Product::all(),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'supplier_id' => 'required|exists:suppliers,id',
            'store_id' => 'required|exists:stores,id',
            'received_date' => 'required|date',
            'notes' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.unit_cost' => 'required|numeric|min:0',
            'items.*.expiry_date' => 'nullable|date',
        ]);

        DB::transaction(function () use ($validated, $request) {
            $grn = GoodsReceivedNote::create([
                'supplier_id' => $validated['supplier_id'],
                'store_id' => $validated['store_id'],
                'status' => 'received',
                'received_by_id' => $request->user()->id,
                'received_date' => $validated['received_date'],
                'notes' => $validated['notes'] ?? null,
            ]);

            foreach ($validated['items'] as $item) {
                $grn->items()->create([
                    'product_id' => $item['product_id'],
                    'quantity' => $item['quantity'],
                    'unit_cost' => $item['unit_cost'],
                    'expiry_date' => $item['expiry_date'] ?? null,
                ]);
            }
        });

        return redirect()->route('admin.commerce.grn.index')->with('success', 'Goods Received Note created successfully.');
    }

    public function show(GoodsReceivedNote $grn)
    {
        $grn->load(['supplier', 'store', 'receivedBy', 'confirmedBy', 'items.product']);

        return Inertia::render('admin/commerce/grn/show', [
            'grn' => $grn
        ]);
    }

    public function confirm(Request $request, GoodsReceivedNote $grn, AccountingService $accountingService)
    {
        Gate::authorize('confirm-grn');

        DB::transaction(function () use ($grn, $request, $accountingService) {
            // Lock the row to prevent race conditions
            $grn = GoodsReceivedNote::where('id', $grn->id)->lockForUpdate()->first();

            if ($grn->status !== 'received') {
                throw ValidationException::withMessages(['status' => 'Only received GRNs can be confirmed.']);
            }

            // Fetch the default markup percentage from settings, default to 50%
            $markupSetting = CooperativeSetting::where('key', 'default_markup_percentage')->first();
            $markupPercentage = $markupSetting && is_numeric($markupSetting->value) ? (float) $markupSetting->value : 50;
            $markupMultiplier = 1 + ($markupPercentage / 100);

            $grn->update([
                'status' => 'confirmed',
                'confirmed_by_id' => $request->user()->id,
            ]);

            foreach ($grn->items as $item) {
                // Generate Product Batch
                $batch = ProductBatch::create([
                    'product_id' => $item->product_id,
                    'supplier_id' => $grn->supplier_id,
                    'store_id' => $grn->store_id,
                    'batch_number' => $grn->grn_number . '-' . strtoupper(substr(uniqid(), -4)),
                    'quantity_received' => $item->quantity,
                    'quantity_current' => $item->quantity,
                    'unit_cost' => $item->unit_cost,
                    'unit_price' => $item->unit_cost * $markupMultiplier,
                    'expiry_date' => $item->expiry_date,
                    'status' => 'active',
                ]);

                // Generate Inventory Transaction
                InventoryTransaction::create([
                    'product_id' => $item->product_id,
                    'batch_id' => $batch->id,
                    'store_id' => $grn->store_id,
                    'type' => 'in',
                    'quantity' => $item->quantity,
                    'unit_cost' => $item->unit_cost,
                    'reference_type' => GoodsReceivedNote::class,
                    'reference_id' => $grn->id,
                    'notes' => 'Goods received from GRN: ' . $grn->grn_number,
                ]);
            }
            
            // Integrate with Accounting Module
            $accountingService->recordGRN($grn);
        });

        return back()->with('success', 'Goods Received Note confirmed and inventory updated.');
    }
}
