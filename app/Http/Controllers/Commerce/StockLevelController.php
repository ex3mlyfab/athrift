<?php

namespace App\Http\Controllers\Commerce;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Inertia\Inertia;

class StockLevelController extends Controller
{
    public function index()
    {
        // Dynamic stock calculation from ProductBatch
        $products = Product::where('is_inventory_tracked', true)
            ->with(['category', 'unitOfMeasure'])
            ->withSum('batches as total_stock', 'quantity_current')
            ->paginate(15);

        return Inertia::render('Commerce/StockLevels', [
            'products' => $products,
        ]);
    }
}
