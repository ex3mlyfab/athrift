<?php

namespace App\Http\Controllers\Admin\Commerce;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\UnitOfMeasure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CatalogController extends Controller
{
    public function products(): Response
    {
        $products = Product::with(['category', 'unitOfMeasure'])->latest()->get();

        return Inertia::render('admin/commerce/catalog/products', [
            'products' => $products,
            'categories' => ProductCategory::all(),
            'units' => UnitOfMeasure::all(),
        ]);
    }

    public function storeProduct(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'required|in:physical,service',
            'price' => 'required|numeric|min:0',
            'category_id' => 'nullable|exists:product_categories,id',
            'unit_of_measure_id' => 'nullable|exists:unit_of_measures,id',
            'is_inventory_tracked' => 'boolean',
        ]);

        Product::create([
            'name' => $validated['name'],
            'type' => $validated['type'],
            'price' => $validated['price'],
            'category_id' => $validated['category_id'],
            'unit_of_measure_id' => $validated['unit_of_measure_id'],
            'is_inventory_tracked' => $validated['is_inventory_tracked'] ?? false,
            'is_active' => true,
        ]);

        return back()->with('success', 'Product created successfully.');
    }

    public function updateProduct(Request $request, Product $product): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'required|in:physical,service',
            'price' => 'required|numeric|min:0',
            'category_id' => 'nullable|exists:product_categories,id',
            'unit_of_measure_id' => 'nullable|exists:unit_of_measures,id',
            'is_inventory_tracked' => 'boolean',
            'is_active' => 'boolean',
        ]);

        $product->update([
            'name' => $validated['name'],
            'type' => $validated['type'],
            'price' => $validated['price'],
            'category_id' => $validated['category_id'],
            'unit_of_measure_id' => $validated['unit_of_measure_id'],
            'is_inventory_tracked' => $validated['is_inventory_tracked'] ?? $product->is_inventory_tracked,
            'is_active' => $validated['is_active'] ?? $product->is_active,
        ]);

        return back()->with('success', 'Product updated successfully.');
    }

    public function categories(): Response
    {
        $categories = ProductCategory::with('parent')->latest()->get();

        return Inertia::render('admin/commerce/catalog/categories', [
            'categories' => $categories,
        ]);
    }

    public function units(): Response
    {
        $units = UnitOfMeasure::latest()->get();

        return Inertia::render('admin/commerce/catalog/units', [
            'units' => $units,
        ]);
    }
}
