<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\LoanRepayment;
use App\Models\SavingsContribution;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class TransactionController extends Controller
{
    public function index(): Response
    {
        $member = Auth::user();

        $savings = SavingsContribution::whereHas('userSavingsAccount', function ($q) use ($member) {
            $q->where('user_id', $member->id);
        })->where('status', 'completed')->get()->map(function ($c) {
            return [
                'id' => $c->id,
                'type' => 'savings',
                'amount' => $c->amount,
                'date' => $c->created_at->format('M d, Y h:i A'),
                'timestamp' => $c->created_at->timestamp,
                'status' => 'completed',
                'description' => 'Savings Deposit',
            ];
        });

        $repayments = LoanRepayment::whereHas('loan', function ($q) use ($member) {
            $q->where('user_id', $member->id);
        })->where('status', 'paid')->get()->map(function ($r) {
            return [
                'id' => $r->id,
                'type' => 'loan',
                'amount' => $r->amount,
                'date' => $r->paid_at->format('M d, Y h:i A'),
                'timestamp' => $r->paid_at->timestamp,
                'status' => 'completed',
                'description' => 'Loan Repayment',
            ];
        });

        $transactions = $savings->concat($repayments)->sortByDesc('timestamp')->values();

        return Inertia::render('portal/transactions', [
            'transactions' => $transactions,
        ]);
    }
}
