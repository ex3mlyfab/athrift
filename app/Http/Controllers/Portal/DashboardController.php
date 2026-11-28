<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\LoanRepayment;
use App\Models\SavingsContribution;
use App\Reporting\DashboardMetrics;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Member Portal Dashboard Controller.
 */
final class DashboardController extends Controller
{
    public function __construct(private readonly DashboardMetrics $metrics) {}

    public function index(): Response
    {
        $member = Auth::user();

        $recentSavings = SavingsContribution::whereHas('userSavingsAccount', function ($q) use ($member) {
            $q->where('user_id', $member->id);
        })->where('status', 'completed')->latest()->take(3)->get()->map(function ($c) {
            return [
                'id' => $c->id,
                'type' => 'savings',
                'amount' => $c->amount,
                'date' => $c->created_at->format('M d, Y'),
                'status' => 'completed',
                'description' => 'Savings Deposit',
            ];
        });

        $recentRepayments = LoanRepayment::whereHas('loan', function ($q) use ($member) {
            $q->where('user_id', $member->id);
        })->where('status', 'paid')->latest('paid_at')->take(3)->get()->map(function ($r) {
            return [
                'id' => $r->id,
                'type' => 'loan',
                'amount' => $r->amount,
                'date' => $r->paid_at->format('M d, Y'),
                'status' => 'completed',
                'description' => 'Loan Repayment',
            ];
        });

        $transactions = $recentSavings->concat($recentRepayments)->sortByDesc('date')->take(5)->values();

        return Inertia::render('portal/dashboard', [
            'member' => [
                'name' => $member?->name,
                'email' => $member?->email,
                'status' => $member?->status,
                'profile' => $member?->profile,
            ],
            'stats' => $this->metrics->forMember($member),
            'transactions' => $transactions,
        ]);
    }
}
