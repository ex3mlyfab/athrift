<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CommerceController extends Controller
{
    public function pos()
    {
        $products = \App\Models\Product::where('is_active', true)
            ->with(['category'])
            ->get()
            ->map(function ($product) {
                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'price' => $product->price,
                    'category' => $product->category?->name,
                    'stock' => $product->batches()->sum('quantity_current'), // Dynamically calculated
                ];
            });

        return Inertia::render('admin/commerce/pos', [
            'products' => $products
        ]);
    }

    public function sales()
    {
        $sales = \App\Models\Sale::with('member')->orderBy('sale_date', 'desc')->get();
        
        $metrics = [
            'total_sales' => $sales->count(),
            'total_revenue' => $sales->sum('total_amount'),
            'cash_revenue' => $sales->where('sale_type', 'CASH')->sum('total_amount'),
            'loan_revenue' => $sales->where('sale_type', 'LOAN')->sum('total_amount'),
        ];

        return Inertia::render('admin/commerce/sales', [
            'sales' => $sales,
            'metrics' => $metrics,
        ]);
    }

    public function inventory()
    {
        $products = \App\Models\Product::where('is_inventory_tracked', true)
            ->with(['category', 'unitOfMeasure'])
            ->withSum('batches as total_stock', 'quantity_current')
            ->paginate(15);

        return Inertia::render('admin/commerce/inventory', [
            'products' => $products
        ]);
    }
}
