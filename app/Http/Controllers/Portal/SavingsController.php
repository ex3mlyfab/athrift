<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\RecurringDebit;
use App\Models\SavingsPlan;
use App\Models\UserSavingsAccount;
use App\Services\SavingsService;
use DomainException;
use Illuminate\Http\Request;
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

    public function deposit(Request $request, UserSavingsAccount $account, SavingsService $savings)
    {
        abort_unless($account->user_id === $request->user()->id, 404);

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:1'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $savings->deposit(
                $account,
                (float) $validated['amount'],
                $validated['idempotency_key'] ?? null,
                $request->user()->id,
            );
        } catch (DomainException $e) {
            return redirect()->back()->withErrors(['amount' => $e->getMessage()]);
        }

        return redirect()->back()->with('success', 'Deposit recorded and posted to the ledger.');
    }

    public function withdraw(Request $request, UserSavingsAccount $account, SavingsService $savings)
    {
        abort_unless($account->user_id === $request->user()->id, 404);

        abort_unless(
            (bool) config('savings.member_withdrawals_enabled'),
            403,
            'Member withdrawals are temporarily disabled while accounting controls are finalised.',
        );

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:1'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $savings->withdraw(
                $account,
                (float) $validated['amount'],
                $validated['idempotency_key'] ?? null,
                $request->user()->id,
            );
        } catch (DomainException $e) {
            return redirect()->back()->withErrors(['amount' => $e->getMessage()]);
        }

        return redirect()->back()->with('success', 'Withdrawal recorded and posted to the ledger.');
    }

    public function updateCommitment(Request $request, UserSavingsAccount $account)
    {
        abort_unless($account->user_id === $request->user()->id, 404);

        $validated = $request->validate([
            'amount' => 'required|numeric|min:0',
        ]);

        $debit = $account->recurringDebits()->firstOrCreate(
            ['frequency' => 'monthly'],
            ['status' => 'active', 'next_run_date' => now()->addMonth()]
        );

        $debit->update([
            'amount' => $validated['amount'],
            'status' => $validated['amount'] > 0 ? 'active' : 'paused',
        ]);

        return redirect()->back()->with('success', 'Monthly commitment updated successfully.');
    }

    public function show(Request $request, UserSavingsAccount $account)
    {
        abort_unless($account->user_id === $request->user()->id, 404);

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
            ],
        ]);
    }
}
