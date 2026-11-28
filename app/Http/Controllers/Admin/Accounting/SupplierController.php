<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Supplier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SupplierController extends Controller
{
    public function index(): Response
    {
        $suppliers = Supplier::latest()->get();

        $snapshots = [
            'total' => Supplier::count(),
            'active' => Supplier::where('status', 'active')->count(),
            'inactive' => Supplier::where('status', 'inactive')->count(),
        ];

        return Inertia::render('admin/accounting/suppliers/index', [
            'suppliers' => $suppliers,
            'snapshots' => $snapshots,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/accounting/suppliers/create');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'contact_person' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:20',
            'address' => 'nullable|string',
            'tax_id' => 'nullable|string|max:50',
            'status' => 'required|string|in:active,inactive',
        ]);

        $validated['account_details'] = [];

        Supplier::create($validated);

        return redirect()->route('admin.accounting.suppliers.index')
            ->with('success', 'Supplier created successfully.');
    }
}
