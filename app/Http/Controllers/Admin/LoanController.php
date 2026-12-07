<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\LoanRepayment;
use App\Models\User;
use App\Notifications\LoanApprovedNotification;
use App\Services\LoanDisbursementService;
use App\Services\LoanInterestRateResolver;
use App\Services\LoanRepaymentService;
use App\Services\LoanServicingService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class LoanController extends Controller
{
    public function index(Request $request): Response
    {
        $products = LoanProduct::all();

        $query = Loan::with(['user:id,first_name,last_name,email', 'product', 'items.product', 'guarantors:id,first_name,last_name,ippis_no', 'sale:id,loan_id,order_no,status']);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->whereHas('user', function ($q) use ($search) {
                $q->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $sortField = $request->input('sortField', 'created_at');
        $sortDirection = $request->input('sortDirection', 'desc');

        $allowedSorts = ['principal_amount', 'status', 'created_at', 'tenure_months'];
        if (in_array($sortField, $allowedSorts)) {
            $query->orderBy($sortField, $sortDirection);
        } else {
            $query->latest();
        }

        $loans = $query->paginate($request->input('perPage', 20))->withQueryString();

        $stats = [
            'total_active' => Loan::where('status', 'active')->count(),
            'total_disbursed' => Loan::where('status', 'active')->sum('principal_amount'),
            'total_interest' => Loan::where('status', 'active')->sum('total_interest'),
            'pending_count' => Loan::where('status', 'pending')->count(),
        ];

        $admin = $request->user('admin');

        return Inertia::render('admin/loans/index', [
            'products' => $products,
            'loans' => $loans,
            'stats' => $stats,
            'filters' => $request->only(['search', 'status', 'sortField', 'sortDirection', 'perPage']),
            'can' => [
                'payoff' => $admin !== null && Gate::forUser($admin)->allows('loans.repayments.record'),
            ],
        ]);
    }

    public function import(Request $request, LoanInterestRateResolver $rateResolver): RedirectResponse
    {
        $request->validate([
            'file' => 'required|file|mimes:csv,txt|max:10240',
        ]);

        $file = $request->file('file');

        $handle = fopen($file->getPathname(), 'r');

        if ($handle === false) {
            return back()->with('error', 'The uploaded file could not be opened.');
        }

        $header = fgetcsv($handle, 1000, ',');

        if (! $header) {
            fclose($handle);

            return back()->with('error', 'Invalid CSV file format.');
        }

        $header = array_map(fn (?string $value): string => strtolower((string) $value), $header);
        $header = array_map(trim(...), $header);

        $emailIndex = array_search('email', $header);
        $productIndex = array_search('product', $header);
        $principalIndex = array_search('amount', $header);
        $tenureIndex = array_search('tenure', $header);

        if ($emailIndex === false || $productIndex === false || $principalIndex === false || $tenureIndex === false) {
            fclose($handle);

            return back()->with('error', 'CSV must contain "Email", "Product", "Amount", and "Tenure" columns.');
        }

        $imported = 0;

        while (($row = fgetcsv($handle, 1000, ',')) !== false) {
            $email = trim($row[$emailIndex] ?? '');
            $productName = trim($row[$productIndex] ?? '');
            $amount = floatval(trim($row[$principalIndex] ?? '0'));
            $tenure = intval(trim($row[$tenureIndex] ?? '0'));

            if (! $email || ! $productName || $amount <= 0 || $tenure <= 0) {
                continue;
            }

            $user = User::where('email', $email)->first();
            $product = LoanProduct::where('name', $productName)->first();

            if (! $user || ! $product) {
                continue;
            }

            $rate = $rateResolver->resolve($user, $product);
            $interestRate = (float) $rate['rate'];
            $totalInterest = $amount * ($interestRate / 100);
            $totalPayable = $amount + $totalInterest;

            Loan::create([
                'user_id' => $user->id,
                'loan_product_id' => $product->id,
                'loan_type' => 'cash',
                'principal_amount' => $amount,
                'interest_rate' => $interestRate,
                'interest_rate_category' => $rate['category'],
                'tenure_months' => $tenure,
                'total_interest' => $totalInterest,
                'total_payable' => $totalPayable,
                'balance' => $totalPayable,
                'status' => 'active',
                'applied_at' => now(),
                'approved_at' => now(),
                'disbursed_at' => now(),
            ]);

            $imported++;
        }

        fclose($handle);

        return back()->with('success', "Successfully imported {$imported} active loans.");
    }

    public function storeProduct(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', 'in:cash,itemized'],
            'interest_rate' => ['required', 'numeric', 'min:0'],
            'processing_fee' => ['nullable', 'numeric', 'min:0'],
            'max_tenure_months' => ['required', 'integer', 'min:1'],
            'max_amount' => ['nullable', 'numeric', 'min:0'],
        ]);

        LoanProduct::create($validated);

        return back()->with('success', 'Loan product created successfully.');
    }

    public function approve(Request $request, Loan $loan, LoanDisbursementService $disbursements): RedirectResponse
    {
        /** @var User $admin */
        $admin = auth('admin')->user();

        try {
            $message = DB::transaction(function () use ($loan, $admin, $disbursements): string {
                $locked = Loan::query()->whereKey($loan->id)->lockForUpdate()->firstOrFail();

                if ($locked->status !== 'pending') {
                    throw new DomainException('Only pending loans can be approved.');
                }

                if ($locked->items()->exists()) {
                    throw new DomainException('This loan is tied to an order; approve it from the order screen.');
                }

                $locked->update([
                    'status' => 'approved',
                    'approved_at' => now(),
                    'approved_by_id' => $admin->id,
                ]);

                $disbursement = $disbursements->prepareForApproval($locked, $admin);

                return $disbursement === null
                    ? 'Loan approved successfully. Ready for disbursement.'
                    : 'Loan approved. A bank disbursement of ₦'.number_format((float) $disbursement->net_amount, 2).' is prepared.';
            });
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }

        $loan->refresh()->user->notify(new LoanApprovedNotification($loan));

        return back()->with('success', $message);
    }

    public function reject(Loan $loan): RedirectResponse
    {
        if ($loan->status !== 'pending') {
            return back()->withErrors(['error' => 'Only pending loans can be rejected.']);
        }

        $loan->update(['status' => 'rejected']);

        return back()->with('success', 'Loan rejected.');
    }

    public function disburse(Request $request, Loan $loan, LoanDisbursementService $service): RedirectResponse
    {
        /** @var User $actor */
        $actor = auth('admin')->user();

        try {
            $service->disburse($loan, $actor);

            return back()->with('success', 'Loan disbursed successfully.');
        } catch (\Exception $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    /**
     * Record a confirmed repayment. This is the only path that may mark a
     * repayment paid; the member portal merely records an intent.
     */
    public function recordRepayment(Request $request, LoanRepayment $repayment, LoanRepaymentService $service): RedirectResponse
    {
        $validated = $request->validate([
            'payment_method' => ['required', 'string', 'in:bank_transfer,cash,savings,tscc'],
        ]);

        /** @var User $actor */
        $actor = auth('admin')->user();

        try {
            $service->repay($repayment, $actor, $validated['payment_method']);
        } catch (\Throwable $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }

        return back()->with('success', 'Repayment recorded and posted to the ledger.');
    }

    /**
     * Confirm an early payoff and settle the whole outstanding balance.
     */
    public function payOff(Request $request, Loan $loan, LoanRepaymentService $service): RedirectResponse
    {
        $validated = $request->validate([
            'payment_method' => ['required', 'string', 'in:bank_transfer,cash,savings,tscc'],
        ]);

        /** @var User $actor */
        $actor = auth('admin')->user();

        try {
            $service->payOff($loan, $actor, $validated['payment_method']);
        } catch (\Throwable $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }

        return back()->with('success', 'Loan settled in full and posted to the ledger.');
    }

    public function chargePenalty(Request $request, Loan $loan, LoanServicingService $service): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'collected' => ['nullable', 'boolean'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);

        /** @var User $actor */
        $actor = auth('admin')->user();

        try {
            $service->chargePenalty(
                $loan,
                (float) $validated['amount'],
                $validated['idempotency_key'] ?? (string) Str::ulid(),
                $actor,
                (bool) ($validated['collected'] ?? false),
            );
        } catch (\Throwable $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }

        return back()->with('success', 'Penalty charged and posted to the ledger.');
    }

    public function writeOff(Request $request, Loan $loan, LoanServicingService $service): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        /** @var User $actor */
        $actor = auth('admin')->user();

        try {
            $service->writeOff($loan, $validated['reason'], $actor);
        } catch (\Throwable $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }

        return back()->with('success', 'Loan written off and posted to the ledger.');
    }

    public function recordRecovery(Request $request, Loan $loan, LoanServicingService $service): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);

        /** @var User $actor */
        $actor = auth('admin')->user();

        try {
            $service->recordRecovery(
                $loan,
                (float) $validated['amount'],
                $validated['idempotency_key'] ?? (string) Str::ulid(),
                $actor,
            );
        } catch (\Throwable $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }

        return back()->with('success', 'Recovery recorded and posted to the ledger.');
    }
}
