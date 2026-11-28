<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Loan;
use App\Models\MembershipExitRequest;
use App\Services\MembershipExitService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MembershipExitController extends Controller
{
    public function index(Request $request, MembershipExitService $service): Response
    {
        $member = $request->user();
        $preview = $service->preview($member);

        return Inertia::render('portal/membership/exit', [
            'accounts' => $preview['accounts'],
            'total_savings' => $preview['total_savings'],
            'fee_percentage' => $preview['fee_percentage'],
            'fee_amount' => $preview['fee_amount'],
            'net_payout' => $preview['net_payout'],
            'share_quantity' => $preview['share_quantity'],
            'share_refund' => $preview['share_refund'],
            'total_payout' => $preview['total_payout'],
            'pending_request' => $this->presentRequest($preview['pending_request']),
            'blocking_loans' => $preview['blocking_loans']
                ->map(fn (Loan $loan): array => [
                    'id' => $loan->id,
                    'status' => $loan->status,
                    'balance' => (float) $loan->balance,
                ])
                ->values(),
        ]);
    }

    public function store(Request $request, MembershipExitService $service): RedirectResponse
    {
        $validated = $request->validate([
            'payout_bank_name' => ['required', 'string', 'max:100'],
            'payout_account_name' => ['required', 'string', 'max:120'],
            'payout_account_number' => ['required', 'digits:10'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $service->submit($request->user(), [
                'bank_name' => $validated['payout_bank_name'],
                'account_name' => $validated['payout_account_name'],
                'account_number' => $validated['payout_account_number'],
            ], $validated['reason'] ?? null);
        } catch (DomainException $e) {
            return back()->withErrors(['reason' => $e->getMessage()]);
        }

        return back()->with('success', 'Your exit application has been submitted for review.');
    }

    public function destroy(Request $request, MembershipExitService $service): RedirectResponse
    {
        $pending = $service->pendingRequestFor($request->user());

        if ($pending === null) {
            return back()->with('error', 'You do not have a pending exit application.');
        }

        try {
            $service->cancel($pending, $request->user());
        } catch (DomainException $e) {
            return back()->withErrors(['reason' => $e->getMessage()]);
        }

        return back()->with('success', 'Your exit application has been cancelled.');
    }

    /**
     * @return array<string, mixed>|null
     */
    private function presentRequest(?MembershipExitRequest $exitRequest): ?array
    {
        if ($exitRequest === null) {
            return null;
        }

        return [
            'id' => $exitRequest->id,
            'status' => $exitRequest->status,
            'reason' => $exitRequest->reason,
            'payout_bank_name' => $exitRequest->payout_bank_name,
            'payout_account_name' => $exitRequest->payout_account_name,
            'payout_account_number' => $exitRequest->payout_account_number,
            'total_savings' => (float) $exitRequest->total_savings,
            'fee_percentage' => (float) $exitRequest->fee_percentage,
            'fee_amount' => (float) $exitRequest->fee_amount,
            'net_payout' => (float) $exitRequest->net_payout,
            'share_quantity' => (int) $exitRequest->share_quantity,
            'share_refund' => (float) $exitRequest->share_refund,
            'total_payout' => (float) $exitRequest->net_payout + (float) $exitRequest->share_refund,
            'submitted_at' => $exitRequest->created_at?->toIso8601String(),
        ];
    }
}
