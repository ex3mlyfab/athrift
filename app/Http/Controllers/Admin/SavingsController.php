<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SavingsContribution;
use App\Models\SavingsPlan;
use App\Models\UserSavingsAccount;
use App\Services\SavingsService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SavingsController extends Controller
{
    public function index(): Response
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

    public function storePlan(Request $request): RedirectResponse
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

    public function pending(Request $request): Response
    {
        $admin = $request->user('admin');

        $contributions = SavingsContribution::with(['userSavingsAccount.user', 'userSavingsAccount.savingsPlan', 'paymentTransaction'])
            ->where('type', 'deposit')
            ->where('status', 'pending')
            ->latest('declared_at')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (SavingsContribution $contribution): array => [
                'id' => $contribution->id,
                'amount' => (float) $contribution->amount,
                'channel' => $contribution->channel,
                'reference' => $contribution->reference,
                'external_reference' => $contribution->external_reference,
                'declared_at' => $contribution->declared_at?->toIso8601String(),
                'member' => trim($contribution->userSavingsAccount->user->first_name.' '.$contribution->userSavingsAccount->user->last_name),
                'account' => $contribution->userSavingsAccount->savingsPlan->name,
                'payment' => $contribution->paymentTransaction === null ? null : [
                    'provider' => $contribution->paymentTransaction->provider,
                    'reference' => $contribution->paymentTransaction->reference,
                    'status' => $contribution->paymentTransaction->status,
                ],
            ]);

        return Inertia::render('admin/savings/pending', [
            'contributions' => $contributions,
            'can' => [
                'approve' => $admin !== null && Gate::forUser($admin)->allows('savings.contributions.approve'),
            ],
        ]);
    }

    public function confirmContribution(Request $request, SavingsContribution $contribution, SavingsService $savings): RedirectResponse
    {
        $admin = $request->user('admin');

        try {
            $savings->confirmDeposit($contribution, $admin?->id);
        } catch (DomainException $exception) {
            return back()->withErrors(['contribution' => $exception->getMessage()]);
        }

        return back()->with('success', 'Deposit confirmed and posted to the ledger.');
    }

    public function rejectContribution(Request $request, SavingsContribution $contribution, SavingsService $savings): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $admin = $request->user('admin');

        try {
            $savings->rejectDeposit($contribution, $data['reason'], $admin?->id);
        } catch (DomainException $exception) {
            return back()->withErrors(['contribution' => $exception->getMessage()]);
        }

        return back()->with('success', 'Deposit declaration rejected.');
    }

    public function show(Request $request, UserSavingsAccount $account): Response
    {
        $account->load(['user', 'savingsPlan', 'recurringDebits']);

        $contributions = $account->contributions()
            ->orderBy('created_at', 'desc')
            ->paginate(20)
            ->withQueryString();

        $totalDeposited = $account->contributions()
            ->where('type', 'deposit')
            ->where('status', 'completed')
            ->sum('amount');

        $totalWithdrawn = abs((float) $account->contributions()
            ->whereIn('type', ['withdrawal', 'fee'])
            ->where('status', 'completed')
            ->sum('amount'));

        return Inertia::render('admin/savings/show', [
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
