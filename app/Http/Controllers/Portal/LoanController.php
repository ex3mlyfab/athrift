<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\LoanRepayment;
use App\Models\Product;
use App\Services\LoanScoringService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class LoanController extends Controller
{
    public function index(Request $request, LoanScoringService $scoring)
    {
        $user = $request->user();

        $products = LoanProduct::where('is_active', true)->get();
        $catalogProducts = Product::where('is_active', true)->get();

        $loans = Loan::with('product')
            ->where('user_id', $user->id)
            ->latest()
            ->get();

        [$isEligible, $eligibilityMessage] = $scoring->canApplyForLoan($user);
        $maxAmount = $scoring->calculateMaxEligibleAmount($user);

        return Inertia::render('portal/loans/index', [
            'products' => $products,
            'catalogProducts' => $catalogProducts,
            'loans' => $loans,
            'eligibility' => [
                'is_eligible' => $isEligible,
                'message' => $eligibilityMessage,
                'max_amount' => $maxAmount,
            ],
        ]);
    }

    public function store(Request $request, LoanScoringService $scoring)
    {
        $user = $request->user();

        [$isEligible, $message] = $scoring->canApplyForLoan($user);

        if (! $isEligible) {
            return back()->withErrors(['error' => $message]);
        }

        $maxAmount = $scoring->calculateMaxEligibleAmount($user);

        $validated = $request->validate([
            'loan_product_id' => ['required', 'exists:loan_products,id'],
            'tenure_months' => ['required', 'integer', 'min:1'],
            'principal_amount' => ['nullable', 'numeric', 'min:1000'],
            'items' => ['nullable', 'array'],
            'items.*.product_id' => ['required_with:items', 'exists:products,id'],
            'items.*.quantity' => ['required_with:items', 'integer', 'min:1'],
        ]);

        $product = LoanProduct::findOrFail($validated['loan_product_id']);

        $principalAmount = 0;
        $loanItems = [];

        if ($product->type === 'itemized') {
            if (empty($validated['items'])) {
                return back()->withErrors(['error' => 'Items are required for an itemized loan.']);
            }
            foreach ($validated['items'] as $item) {
                $catalogProduct = Product::findOrFail($item['product_id']);
                $totalPrice = $catalogProduct->price * $item['quantity'];
                $principalAmount += $totalPrice;

                $loanItems[] = [
                    'product_id' => $catalogProduct->id,
                    'quantity' => $item['quantity'],
                    'unit_price' => $catalogProduct->price,
                    'total_price' => $totalPrice,
                ];
            }
        } else {
            if (empty($validated['principal_amount'])) {
                return back()->withErrors(['error' => 'Principal amount is required for a cash loan.']);
            }
            $principalAmount = $validated['principal_amount'];
        }

        if ($principalAmount > $maxAmount) {
            return back()->withErrors(['error' => 'Total loan amount ('.number_format($principalAmount, 2).') exceeds your eligible limit of '.number_format($maxAmount, 2)]);
        }

        if ($product->max_amount && $principalAmount > $product->max_amount) {
            return back()->withErrors(['error' => 'Exceeds product maximum amount.']);
        }

        if ($validated['tenure_months'] > $product->max_tenure_months) {
            return back()->withErrors(['error' => 'Exceeds product maximum tenure.']);
        }

        // Calculate total interest (Flat Rate)
        // Interest = Principal * Rate * (Tenure/12) if rate is annual, or just Rate * Tenure if rate is monthly?
        // Let's assume rate is monthly for simplicity in thrifts, or annual. Let's do Monthly Rate = interest_rate%.
        // Total Interest = Principal * (interest_rate / 100) * tenure_months
        $interestRate = $product->interest_rate;
        $totalInterest = $principalAmount * ($interestRate / 100) * $validated['tenure_months'];
        $totalPayable = $principalAmount + $totalInterest;

        DB::transaction(function () use ($user, $product, $validated, $principalAmount, $interestRate, $totalInterest, $totalPayable, $loanItems) {
            $loan = Loan::create([
                'user_id' => $user->id,
                'loan_product_id' => $product->id,
                'loan_type' => $product->type,
                'principal_amount' => $principalAmount,
                'interest_rate' => $interestRate,
                'tenure_months' => $validated['tenure_months'],
                'total_interest' => $totalInterest,
                'total_payable' => $totalPayable,
                'balance' => $totalPayable,
                'status' => 'pending',
            ]);

            if ($product->type === 'itemized' && count($loanItems) > 0) {
                $loan->items()->createMany($loanItems);
            }
        });

        return back()->with('success', 'Loan application submitted successfully.');
    }

    public function show(Request $request, Loan $loan)
    {
        abort_unless($loan->user_id === $request->user()->id, 404);

        $loan->load(['product', 'items.product', 'repayments' => function ($query) {
            $query->orderBy('due_date');
        }]);

        return Inertia::render('portal/loans/show', [
            'loan' => $loan,
        ]);
    }

    /**
     * Record a member's intent to pay an installment.
     *
     * Members cannot mark a repayment paid: only an authorised admin may do that
     * once the money is confirmed (admin.loans.repayments.record). This endpoint
     * leaves the repayment and loan balance untouched.
     */
    public function pay(Request $request, LoanRepayment $repayment): RedirectResponse
    {
        $loan = $repayment->loan;

        abort_unless($loan !== null && $loan->user_id === $request->user()->id, 404);

        if ($repayment->status === 'paid') {
            return back()->withErrors(['error' => 'This repayment has already been paid.']);
        }

        ActivityLog::create([
            'actor_id' => $request->user()->id,
            'actor_type' => 'member',
            'action' => 'loan.repayment.intent',
            'subject_type' => LoanRepayment::class,
            'subject_id' => $repayment->id,
            'new_values' => [
                'loan_id' => $loan->id,
                'amount' => (float) $repayment->amount,
                'due_date' => $repayment->due_date?->toDateString(),
            ],
            'metadata' => [
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ],
            'occurred_at' => now(),
        ]);

        return back()->with(
            'success',
            'Payment request recorded. Pay by bank transfer or salary deduction; an admin will confirm and record it once received.',
        );
    }
}
