<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Models\LedgerLine;
use Inertia\Inertia;
use Inertia\Response;

class LedgerController extends Controller
{
    public function index(): Response
    {
        $lines = LedgerLine::with(['account', 'journalEntry'])->latest('recorded_at')->take(100)->get();

        return Inertia::render('admin/accounting/ledger/index', [
            'lines' => $lines,
        ]);
    }
}
