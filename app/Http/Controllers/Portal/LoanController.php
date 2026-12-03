<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\LoanRepayment;
use App\Models\Product;
use App\Services\LoanInterestRateResolver;
use App\Services\LoanScoringService;
use Athrift\Shared\Domain\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class LoanController extends Controller
{
    public function index(Request $request, LoanScoringService $scoring, LoanInterestRateResolver $rateResolver): Response
    {
        $user = $request->user();

        $products = LoanProduct::where('is_active', true)->get()
            ->map(function (LoanProduct $product) use ($user, $rateResolver): array {
                $rate = $rateResolver->resolve($user, $product);

                return array_merge($product->toArray(), [
                    'effective_interest_rate' => $rate['rate'],
                    'interest_rate_category' => $rate['category'],
                ]);
            })
            ->all();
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

    public function store(Request $request, LoanScoringService $scoring, LoanInterestRateResolver $rateResolver): RedirectResponse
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
            'payout_bank_name' => ['nullable', 'string', 'max:100'],
            'payout_account_name' => ['nullable', 'string', 'max:120'],
            'payout_account_number' => ['nullable', 'digits:10'],
        ]);

        $product = LoanProduct::findOrFail((string) $validated['loan_product_id']);
        $isCash = $product->type !== 'itemized';

        if ($isCash) {
            $request->validate([
                'payout_bank_name' => ['required', 'string', 'max:100'],
                'payout_account_name' => ['required', 'string', 'max:120'],
                'payout_account_number' => ['required', 'digits:10'],
            ]);
        }

        $loanItems = [];

        /** @var array<int, array{product_id: string, quantity: int}> $items */
        $items = $validated['items'] ?? [];

        if ($isCash) {
            if (empty($validated['principal_amount'])) {
                return back()->withErrors(['error' => 'Principal amount is required for a cash loan.']);
            }

            $principal = Money::ofNaira((string) $validated['principal_amount']);
        } else {
            if ($items === []) {
                return back()->withErrors(['error' => 'Items are required for an itemized loan.']);
            }

            $principalKobo = 0;

            foreach ($items as $item) {
                $catalogProduct = Product::findOrFail($item['product_id']);
                $totalPrice = Money::ofNaira(round((float) $catalogProduct->price * $item['quantity'], 2));
                $principalKobo += $totalPrice->amountInKobo;

                $loanItems[] = [
                    'product_id' => $catalogProduct->id,
                    'quantity' => $item['quantity'],
                    'unit_price' => $catalogProduct->price,
                    'total_price' => $totalPrice->toDecimal(),
                ];
            }

            $principal = Money::ofKobo($principalKobo);
        }

        $principalAmount = (float) $principal->toDecimal();

        if ($principalAmount > $maxAmount) {
            return back()->withErrors(['error' => 'Total loan amount ('.number_format($principalAmount, 2).') exceeds your eligible limit of '.number_format($maxAmount, 2)]);
        }

        if ($product->max_amount && $principalAmount > $product->max_amount) {
            return back()->withErrors(['error' => 'Exceeds product maximum amount.']);
        }

        if ($validated['tenure_months'] > $product->max_tenure_months) {
            return back()->withErrors(['error' => 'Exceeds product maximum tenure.']);
        }

        $rate = $rateResolver->resolve($user, $product);
        $interestRate = (float) $rate['rate'];
        $tenure = (int) $validated['tenure_months'];

        $flatInterestKobo = (int) round($principal->amountInKobo * $interestRate * $tenure / 100);
        $processingFeeKobo = Money::ofNaira((float) $product->processing_fee)->amountInKobo;

        if ($isCash && $flatInterestKobo + $processingFeeKobo >= $principal->amountInKobo) {
            return back()->withErrors(['error' => 'Interest and fees must be less than the principal amount.']);
        }

        $flatInterest = Money::ofKobo($flatInterestKobo);

        $totalPayable = $isCash
            ? $principal
            : $principal->add($flatInterest);

        DB::transaction(function () use ($user, $product, $validated, $principal, $isCash, $interestRate, $rate, $flatInterest, $totalPayable, $loanItems): void {
            $loan = Loan::create([
                'user_id' => $user->id,
                'loan_product_id' => $product->id,
                'loan_type' => $product->type,
                'principal_amount' => $principal->toDecimal(),
                'interest_rate' => $interestRate,
                'interest_rate_category' => $rate['category'],
                'interest_upfront' => $isCash,
                'tenure_months' => $validated['tenure_months'],
                'total_interest' => $flatInterest->toDecimal(),
                'total_payable' => $totalPayable->toDecimal(),
                'balance' => $totalPayable->toDecimal(),
                'payout_bank_name' => $isCash ? $validated['payout_bank_name'] : null,
                'payout_account_name' => $isCash ? $validated['payout_account_name'] : null,
                'payout_account_number' => $isCash ? $validated['payout_account_number'] : null,
                'status' => 'pending',
            ]);

            if (! $isCash) {
                $loan->items()->createMany($loanItems);
            }
        });

        return back()->with('success', 'Loan application submitted successfully.');
    }

    public function show(Request $request, Loan $loan): Response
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

        abort_unless($loan->user_id === $request->user()->id, 404);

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
                'due_date' => $repayment->due_date->toDateString(),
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

    /**
     * Record a member's request to settle the whole outstanding balance early.
     *
     * Like an instalment request this is only an intent; an admin confirms the
     * funds and settles the loan (admin.loans.payoff).
     */
    public function requestPayoff(Request $request, Loan $loan): RedirectResponse
    {
        abort_unless($loan->user_id === $request->user()->id, 404);

        if ($loan->status !== 'active') {
            return back()->withErrors(['error' => 'Only an active loan can be paid off early.']);
        }

        $balance = (float) $loan->balance;

        if ($balance <= 0) {
            return back()->withErrors(['error' => 'This loan has already been settled.']);
        }

        ActivityLog::create([
            'actor_id' => $request->user()->id,
            'actor_type' => 'member',
            'action' => 'loan.payoff.intent',
            'subject_type' => Loan::class,
            'subject_id' => $loan->id,
            'new_values' => [
                'loan_id' => $loan->id,
                'amount' => $balance,
                'pending_instalments' => $loan->repayments()->where('status', '!=', 'paid')->count(),
            ],
            'metadata' => [
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ],
            'occurred_at' => now(),
        ]);

        return back()->with(
            'success',
            'Early payoff request recorded for NGN '.number_format($balance, 2).'. No early-settlement rebate applies. Pay by bank transfer or salary deduction; an admin will confirm and settle the loan once received.',
        );
    }
}
