<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SavingsPlan;
use App\Models\UserSavingsAccount;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SavingsController extends Controller
{
    public function index()
    {
        $plans = SavingsPlan::all();

        $totalSavings = UserSavingsAccount::sum('balance');
        $activeAccounts = UserSavingsAccount::where('status', 'active')->count();

        return Inertia::render('admin/savings/index', [
            'plans' => $plans,
            'totalSavings' => $totalSavings,
            'activeAccounts' => $activeAccounts,
        ]);
    }

    public function storePlan(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'required|in:regular,target,fixed',
            'interest_rate' => 'required|numeric|min:0',
            'minimum_balance' => 'required|numeric|min:0',
            'is_default' => 'boolean',
        ]);

        SavingsPlan::create($validated);

        return redirect()->back()->with('success', 'Savings plan created successfully.');
    }
}
