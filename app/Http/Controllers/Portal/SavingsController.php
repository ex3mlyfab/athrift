<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\PaymentTransaction;
use App\Models\RecurringDebit;
use App\Models\SavingsContribution;
use App\Models\SavingsPlan;
use App\Models\UserSavingsAccount;
use App\Payments\Contracts\PaymentGateway;
use App\Services\SavingsService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class SavingsController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        $accounts = UserSavingsAccount::with(['savingsPlan', 'recurringDebits'])
            ->where('user_id', $user->id)
            ->get();

        $plans = SavingsPlan::all();

        $declarations = SavingsContribution::with('userSavingsAccount.savingsPlan')
            ->whereHas('userSavingsAccount', fn ($query) => $query->where('user_id', $user->id))
            ->where('type', 'deposit')
            ->where('status', 'pending')
            ->latest('declared_at')
            ->get()
            ->map(fn (SavingsContribution $contribution): array => [
                'id' => $contribution->id,
                'account' => $contribution->userSavingsAccount->savingsPlan->name,
                'amount' => (float) $contribution->amount,
                'channel' => $contribution->channel,
                'reference' => $contribution->reference,
                'external_reference' => $contribution->external_reference,
                'declared_at' => $contribution->declared_at?->toIso8601String(),
            ])
            ->values();

        return Inertia::render('portal/savings/index', [
            'accounts' => $accounts,
            'plans' => $plans,
            'declarations' => $declarations,
            'channels' => SavingsService::DEPOSIT_CHANNELS,
        ]);
    }

    public function storeAccount(Request $request): RedirectResponse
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

    public function deposit(
        Request $request,
        UserSavingsAccount $account,
        SavingsService $savings,
        PaymentGateway $gateway
    ): RedirectResponse|SymfonyResponse {
        abort_unless($account->user_id === $request->user()->id, 404);

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:1'],
            'channel' => ['nullable', Rule::in(SavingsService::DEPOSIT_CHANNELS)],
            'external_reference' => ['nullable', 'string', 'max:100'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $contribution = $savings->declareDeposit(
                $account,
                (float) $validated['amount'],
                $validated['channel'] ?? 'bank_transfer',
                $validated['external_reference'] ?? null,
                $validated['idempotency_key'] ?? null,
                $request->user()->id,
            );
        } catch (DomainException $e) {
            return redirect()->back()->withErrors(['amount' => $e->getMessage()]);
        }

        if (config('payments.driver') !== 'paystack') {
            return redirect()->back()->with('success', 'Deposit declared — finance will credit it once your payment is confirmed.');
        }

        return $this->startCheckout($request, $contribution, $gateway);
    }

    private function startCheckout(
        Request $request,
        SavingsContribution $contribution,
        PaymentGateway $gateway
    ): RedirectResponse|SymfonyResponse {
        $pending = PaymentTransaction::query()
            ->where('savings_contribution_id', $contribution->id)
            ->where('provider', 'paystack')
            ->where('status', 'pending')
            ->latest('created_at')
            ->first();

        if ($pending !== null) {
            $url = $pending->payload['authorization_url'] ?? null;

            if (is_string($url) && $url !== '') {
                return Inertia::location($url);
            }

            return redirect()->back()->with('success', 'A Paystack payment for this deposit is already in progress.');
        }

        try {
            $initialized = $gateway->initialize($contribution);
        } catch (DomainException|RuntimeException $e) {
            return redirect()->back()->withErrors(['amount' => $e->getMessage()]);
        }

        PaymentTransaction::create([
            'user_id' => $request->user()->id,
            'savings_contribution_id' => $contribution->id,
            'provider' => 'paystack',
            'reference' => $initialized['reference'],
            'amount' => (float) $contribution->amount,
            'currency' => (string) config('payments.paystack.currency', 'NGN'),
            'status' => 'pending',
            'payload' => ['authorization_url' => $initialized['authorization_url']],
        ]);

        return Inertia::location($initialized['authorization_url']);
    }

    public function withdraw(Request $request, UserSavingsAccount $account, SavingsService $savings): RedirectResponse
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

    public function updateCommitment(Request $request, UserSavingsAccount $account): RedirectResponse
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

    public function show(Request $request, UserSavingsAccount $account): Response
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

        $totalWithdrawn = abs((float) $account->contributions()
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
