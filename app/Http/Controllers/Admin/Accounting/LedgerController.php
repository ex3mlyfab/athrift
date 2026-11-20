<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Services\AccountingReportService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LedgerController extends Controller
{
    public function __construct(private readonly AccountingReportService $reports) {}

    public function index(Request $request): Response
    {
        $lines = $this->reports->ledger([
            'account_id' => $request->query('account_id') ?: null,
            'member_id' => $request->query('member_id') ?: null,
            'start_date' => $request->query('start_date') ?: null,
            'end_date' => $request->query('end_date') ?: null,
            'limit' => (int) ($request->query('limit') ?: 200),
        ]);

        return Inertia::render('admin/accounting/ledger/index', [
            'lines' => $lines,
            'accounts' => Account::query()->orderBy('code')->get(['id', 'code', 'name']),
            'filters' => [
                'account_id' => $request->query('account_id', ''),
                'member_id' => $request->query('member_id', ''),
                'start_date' => $request->query('start_date', ''),
                'end_date' => $request->query('end_date', ''),
            ],
        ]);
    }
}
