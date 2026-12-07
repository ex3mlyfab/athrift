<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Commerce\OrderService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\LoanApplicationRequest;
use App\Models\ActivityLog;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\LoanRepayment;
use App\Models\Product;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\LoanInterestRateResolver;
use App\Services\LoanScoringService;
use Athrift\Shared\Domain\Money;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class LoanController extends Controller
{
    public function index(Request $request, LoanScoringService $scoring, LoanInterestRateResolver $rateResolver, InventoryService $inventory): Response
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
        $catalogProducts = Product::query()
            ->where('is_active', true)
            ->where('loan_eligible', true)
            ->orderBy('name')
            ->get(['id', 'name', 'description', 'type', 'price', 'is_inventory_tracked'])
            ->map(function (Product $product) use ($inventory): array {
                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'description' => $product->description,
                    'type' => $product->type,
                    'price' => $product->price,
                    'available_stock' => $inventory->availableStock($product),
                ];
            })
            ->filter(fn (array $product): bool => $product['available_stock'] === null || $product['available_stock'] > 0)
            ->values();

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

    public function searchGuarantors(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:100', 'regex:/\S/'],
        ]);
        $terms = preg_split('/\s+/', trim($validated['q'])) ?: [];

        $members = User::query()
            ->select(['id', 'first_name', 'last_name', 'ippis_no'])
            ->where('type', 'member')
            ->where('status', 'active')
            ->where('id', '!=', $request->user()->id)
            ->where(function ($query) use ($terms): void {
                foreach ($terms as $term) {
                    $query->where(function ($query) use ($term): void {
                        $query->where('first_name', 'like', '%'.$term.'%')
                            ->orWhere('last_name', 'like', '%'.$term.'%')
                            ->orWhere('ippis_no', 'like', '%'.$term.'%');
                    });
                }
            })
            ->orderBy('first_name')
            ->limit(10)
            ->get()
            ->map(fn (User $member): array => [
                'id' => $member->id,
                'name' => trim($member->first_name.' '.$member->last_name),
                'ippis_no' => $member->ippis_no,
            ]);

        return response()->json($members);
    }

    public function store(LoanApplicationRequest $request, LoanScoringService $scoring, LoanInterestRateResolver $rateResolver, OrderService $orders): RedirectResponse
    {
        $user = $request->user();

        [$isEligible, $message] = $scoring->canApplyForLoan($user);

        if (! $isEligible) {
            return back()->withErrors(['error' => $message]);
        }

        $validated = $request->validated();

        $product = LoanProduct::query()
            ->where('is_active', true)
            ->findOrFail((string) $validated['loan_product_id']);
        $isCash = $product->type === 'cash';

        if (! $isCash) {
            $selectedProducts = Product::query()
                ->where('is_active', true)
                ->where('loan_eligible', true)
                ->whereIn('id', array_column($validated['items'], 'product_id'))
                ->get()
                ->keyBy('id');
            $orderItems = [];

            foreach ($validated['items'] as $item) {
                $catalogProduct = $selectedProducts->get($item['product_id']);

                if ($catalogProduct === null) {
                    return back()->withErrors(['items' => 'A selected marketplace product is no longer available.']);
                }

                $orderItems[] = [
                    'product' => $catalogProduct,
                    'quantity' => $item['quantity'],
                ];
            }

            try {
                $sale = $orders->placePortalOrder($user, $orderItems, [
                    'payment_method' => 'loan',
                    'idempotency_key' => $validated['idempotency_key'],
                    'loan_product' => $product,
                    'tenure_months' => (int) $validated['tenure_months'],
                    'fulfilment_type' => 'pickup',
                ]);
            } catch (DomainException $exception) {
                return back()->withErrors(['error' => $exception->getMessage()]);
            }

            return redirect()
                ->route('portal.orders.show', $sale)
                ->with('success', 'Product loan application submitted for staff approval.');
        }

        $maxAmount = $scoring->calculateMaxEligibleAmount($user);
        $principal = Money::ofNaira((string) $validated['principal_amount']);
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
        $flatInterestKobo = (int) round($principal->amountInKobo * $interestRate / 100);
        $processingFeeKobo = Money::ofNaira((float) $product->processing_fee)->amountInKobo;

        if ($isCash && $processingFeeKobo >= $principal->amountInKobo) {
            return back()->withErrors(['error' => 'The processing fee must be less than the principal amount.']);
        }

        $flatInterest = Money::ofKobo($flatInterestKobo);

        $totalPayable = $principal->add($flatInterest);

        DB::transaction(function () use ($user, $product, $validated, $principal, $interestRate, $rate, $flatInterest, $totalPayable, $isCash): void {
            $loan = Loan::create([
                'user_id' => $user->id,
                'loan_product_id' => $product->id,
                'loan_type' => $product->type,
                'principal_amount' => $principal->toDecimal(),
                'interest_rate' => $interestRate,
                'interest_rate_category' => $rate['category'],
                'interest_upfront' => false,
                'tenure_months' => $validated['tenure_months'],
                'total_interest' => $flatInterest->toDecimal(),
                'total_payable' => $totalPayable->toDecimal(),
                'balance' => $totalPayable->toDecimal(),
                'payout_bank_name' => $isCash ? $validated['payout_bank_name'] : null,
                'payout_account_name' => $isCash ? $validated['payout_account_name'] : null,
                'payout_account_number' => $isCash ? $validated['payout_account_number'] : null,
                'status' => 'pending',
            ]);

            $loan->guarantors()->sync($validated['guarantor_ids']);
        });

        return back()->with('success', 'Loan application submitted successfully.');
    }

    public function show(Request $request, Loan $loan): Response
    {
        abort_unless($loan->user_id === $request->user()->id, 404);

        $loan->load(['product', 'items.product', 'guarantors:id,first_name,last_name,ippis_no', 'repayments' => function ($query) {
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
