<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Models\PaymentVoucher;
use Inertia\Inertia;
use Inertia\Response;

class PaymentVoucherController extends Controller
{
    public function index(): Response
    {
        $vouchers = PaymentVoucher::with(['supplier', 'account'])->latest()->get();

        return Inertia::render('admin/accounting/vouchers/index', [
            'vouchers' => $vouchers,
        ]);
    }
}
