<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Loan;
use App\Models\SavingsContribution;
use App\Models\UserSavingsAccount;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Auth;

class StatementController extends Controller
{
    public function savingsStatement(UserSavingsAccount $account)
    {
        if ($account->user_id !== Auth::id()) {
            abort(403, 'Unauthorized');
        }

        $account->load('savingsPlan');
        $transactions = SavingsContribution::where('user_savings_account_id', $account->id)
            ->orderBy('created_at', 'asc')
            ->get();

        $pdf = Pdf::loadView('pdf.savings-statement', [
            'account' => $account,
            'transactions' => $transactions,
        ]);

        return $pdf->download('savings_statement_'.$account->id.'.pdf');
    }

    public function loanStatement(Loan $loan)
    {
        if ($loan->user_id !== Auth::id()) {
            abort(403, 'Unauthorized');
        }

        $loan->load(['product', 'repayments']);

        $pdf = Pdf::loadView('pdf.loan-statement', [
            'loan' => $loan,
        ]);

        return $pdf->download('loan_statement_'.$loan->id.'.pdf');
    }
}
