<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Account;
use Inertia\Inertia;
use Inertia\Response;

class AccountController extends Controller
{
    public function index(): Response
    {
        $accounts = Account::orderBy('code')->get();

        return Inertia::render('admin/accounting/accounts/index', [
            'accounts' => $accounts,
        ]);
    }
}
