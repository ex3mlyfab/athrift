<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\RecurringDebit;
use App\Models\SavingsContribution;
use App\Models\SavingsPlan;
use App\Models\UserSavingsAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;

class SavingsController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        $accounts = UserSavingsAccount::with(['savingsPlan', 'recurringDebits'])
            ->where('user_id', $user->id)
            ->get();

        $plans = SavingsPlan::all();

        return Inertia::render('portal/savings/index', [
            'accounts' => $accounts,
            'plans' => $plans,
        ]);
    }

    public function storeAccount(Request $request)
    {
        $validated = $request->validate([
            'savings_plan_id' => 'required|exists:savings_plans,id',
            'target_amount' => 'nullable|numeric|min:0',
            'maturity_date' => 'nullable|date|after:today',
            'recurring_amount' => 'nullable|numeric|min:0',
            'recurring_frequency' => 'nullable|in:daily,weekly,monthly',
        ]);

        $account = UserSavingsAccount::create([
            'user_id' => $request->user()->id,
            'savings_plan_id' => $validated['savings_plan_id'],
            'target_amount' => $validated['target_amount'] ?? null,
            'maturity_date' => $validated['maturity_date'] ?? null,
            'status' => 'active',
            'balance' => 0,
        ]);

        if (! empty($validated['recurring_amount']) && ! empty($validated['recurring_frequency'])) {
            RecurringDebit::create([
                'user_savings_account_id' => $account->id,
                'amount' => $validated['recurring_amount'],
                'frequency' => $validated['recurring_frequency'],
                'next_run_date' => now()->addDay(),
                'status' => 'active',
            ]);
        }

        return redirect()->back()->with('success', 'Savings account created successfully.');
    }

    public function deposit(Request $request, UserSavingsAccount $account)
    {
        if ($account->user_id !== $request->user()->id) {
            abort(403);
        }

        $validated = $request->validate([
            'amount' => 'required|numeric|min:1',
        ]);

        // Note: In a real app, this would involve a payment gateway or internal wallet deduction.
        // We'll simulate a direct successful deposit for now.

        SavingsContribution::create([
            'user_savings_account_id' => $account->id,
            'amount' => $validated['amount'],
            'type' => 'deposit',
            'status' => 'completed',
            'reference' => 'DEP-'.strtoupper(Str::random(8)),
        ]);

        $account->increment('balance', $validated['amount']);

        return redirect()->back()->with('success', 'Deposit successful.');
    }

    public function withdraw(Request $request, UserSavingsAccount $account)
    {
        if ($account->user_id !== $request->user()->id) {
            abort(403);
        }

        $validated = $request->validate([
            'amount' => 'required|numeric|min:1',
        ]);

        if ($account->maturity_date && $account->maturity_date->isFuture()) {
            return redirect()->back()->withErrors(['amount' => 'Account has not yet matured.']);
        }

        $minBalance = $account->savingsPlan->minimum_balance;
        if (($account->balance - $validated['amount']) < $minBalance) {
            return redirect()->back()->withErrors(['amount' => 'Withdrawal exceeds minimum balance requirement.']);
        }

        SavingsContribution::create([
            'user_savings_account_id' => $account->id,
            'amount' => -$validated['amount'],
            'type' => 'withdrawal',
            'status' => 'completed',
            'reference' => 'WD-'.strtoupper(Str::random(8)),
        ]);

        $account->decrement('balance', $validated['amount']);

        return redirect()->back()->with('success', 'Withdrawal successful.');
    }

    public function updateCommitment(Request $request, UserSavingsAccount $account)
    {
        if ($account->user_id !== $request->user()->id) {
            abort(403);
        }

        $validated = $request->validate([
            'amount' => 'required|numeric|min:0',
        ]);

        $debit = $account->recurringDebits()->firstOrCreate(
            ['frequency' => 'monthly'],
            ['status' => 'active', 'next_run_date' => now()->addMonth()]
        );

        $debit->update([
            'amount' => $validated['amount'],
            'status' => $validated['amount'] > 0 ? 'active' : 'paused'
        ]);

        return redirect()->back()->with('success', 'Monthly commitment updated successfully.');
    }

    public function show(Request $request, UserSavingsAccount $account)
    {
        if ($account->user_id !== $request->user()->id) {
            abort(403);
        }

        $account->load(['savingsPlan', 'recurringDebits']);
        
        $contributions = $account->contributions()
            ->orderBy('created_at', 'desc')
            ->paginate(20)
            ->withQueryString();

        $totalDeposited = $account->contributions()
            ->where('type', 'deposit')
            ->where('status', 'completed')
            ->sum('amount');

        $totalWithdrawn = abs($account->contributions()
            ->where('type', 'withdrawal')
            ->where('status', 'completed')
            ->sum('amount'));

        return Inertia::render('portal/savings/show', [
            'account' => $account,
            'contributions' => $contributions,
            'snapshots' => [
                'total_deposited' => $totalDeposited,
                'total_withdrawn' => $totalWithdrawn,
                'current_balance' => $account->balance,
            ]
        ]);
    }
}
