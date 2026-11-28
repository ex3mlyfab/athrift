<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Dividend;
use App\Models\DividendAllocation;
use App\Models\User;
use App\Services\DividendService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DividendController extends Controller
{
    public function index(Request $request): Response
    {
        $query = Dividend::query()
            ->withCount([
                'allocations as pending_count' => fn ($query) => $query->where('status', DividendAllocation::STATUS_PENDING),
                'allocations as paid_count' => fn ($query) => $query->where('status', DividendAllocation::STATUS_PAID),
            ])
            ->when(
                $request->filled('status') && in_array($request->input('status'), [Dividend::STATUS_DECLARED, Dividend::STATUS_COMPLETED], true),
                fn ($query) => $query->where('status', $request->input('status')),
            )
            ->orderByDesc('basis_date');

        $admin = auth('admin')->user();

        return Inertia::render('admin/equity/dividends/index', [
            'dividends' => $query->paginate(20)->withQueryString(),
            'filters' => $request->only(['status']),
            'summary' => [
                'declared_total' => (float) Dividend::sum('total_amount'),
                'pending_amount' => (float) DividendAllocation::where('status', DividendAllocation::STATUS_PENDING)->sum('amount'),
                'pending_count' => DividendAllocation::where('status', DividendAllocation::STATUS_PENDING)->count(),
                'paid_amount' => (float) DividendAllocation::where('status', DividendAllocation::STATUS_PAID)->sum('amount'),
            ],
            'can' => [
                'manage' => $admin !== null && Gate::forUser($admin)->allows('equity.dividends.manage'),
            ],
        ]);
    }

    public function store(Request $request, DividendService $dividends): RedirectResponse
    {
        $validated = $request->validate([
            'financial_year' => ['required', 'regex:/^\d{4}$/'],
            'basis_date' => ['required', 'date', 'before_or_equal:today'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:1000000000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        /** @var User $admin */
        $admin = auth('admin')->user();

        try {
            $dividends->declare(
                (string) $validated['financial_year'],
                Carbon::parse((string) $validated['basis_date']),
                (float) $validated['amount'],
                $admin,
                $validated['notes'] ?? null,
            );
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }

        return back()->with('success', 'Dividend declared and allocated to shareholders.');
    }

    public function show(Dividend $dividend): Response
    {
        $dividend->load([
            'allocations' => fn ($query) => $query->with('user:id,first_name,last_name,email')->orderByDesc('amount'),
            'declaredBy:id,first_name,last_name',
            'journalEntry',
        ]);

        return Inertia::render('admin/equity/dividends/show', [
            'dividend' => $dividend,
            'summary' => [
                'pending_amount' => (float) $dividend->allocations->where('status', DividendAllocation::STATUS_PENDING)->sum('amount'),
                'pending_count' => $dividend->allocations->where('status', DividendAllocation::STATUS_PENDING)->count(),
                'paid_amount' => (float) $dividend->allocations->where('status', DividendAllocation::STATUS_PAID)->sum('amount'),
                'paid_count' => $dividend->allocations->where('status', DividendAllocation::STATUS_PAID)->count(),
            ],
            'can' => [
                'manage' => auth('admin')->user() !== null
                    && Gate::forUser(auth('admin')->user())->allows('equity.dividends.manage'),
            ],
        ]);
    }

    public function payAllocation(
        Dividend $dividend,
        DividendAllocation $allocation,
        DividendService $dividends,
    ): RedirectResponse {
        if ($allocation->dividend_id !== $dividend->id) {
            abort(404);
        }

        /** @var User $admin */
        $admin = auth('admin')->user();

        try {
            $dividends->payAllocation($allocation, $admin);
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }

        return back()->with('success', 'Dividend allocation paid.');
    }

    public function payPending(Dividend $dividend, DividendService $dividends): RedirectResponse
    {
        /** @var User $admin */
        $admin = auth('admin')->user();

        $paid = $dividends->payPending($dividend, $admin);

        return back()->with('success', $paid === 1 ? '1 allocation paid.' : "{$paid} allocations paid.");
    }

    public function remitWht(Dividend $dividend, DividendService $dividends): RedirectResponse
    {
        /** @var User $admin */
        $admin = auth('admin')->user();

        try {
            $dividends->remitWht($dividend, $admin);
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }

        return back()->with('success', 'Dividend withholding tax remitted.');
    }
}
