<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Account;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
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

    public function update(Request $request, Account $account): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'is_active' => ['sometimes', 'boolean'],
            'type' => ['sometimes', 'in:asset,liability,equity,revenue,expense'],
        ]);

        if (array_key_exists('type', $validated) && $validated['type'] !== $account->type) {
            throw ValidationException::withMessages([
                'type' => 'The account type cannot be changed once the account exists.',
            ]);
        }

        if (array_key_exists('is_active', $validated) && ! $request->boolean('is_active') && $account->hasPostedLines()) {
            throw ValidationException::withMessages([
                'is_active' => 'Accounts with posted ledger lines cannot be deactivated.',
            ]);
        }

        $account->update(array_intersect_key($validated, array_flip(['name', 'description', 'is_active'])));

        return back()->with('success', 'Account updated.');
    }
}
