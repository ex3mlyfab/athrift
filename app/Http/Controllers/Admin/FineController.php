<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MemberFine;
use App\Models\User;
use App\Services\FineService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class FineController extends Controller
{
    public function index(Request $request): Response
    {
        $query = MemberFine::query()
            ->with(['user:id,first_name,last_name,email', 'chargedBy:id,first_name,last_name'])
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = (string) $request->input('search');

                $query->whereHas('user', function ($query) use ($search): void {
                    $query->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->when(
                in_array($request->input('channel'), [MemberFine::CHANNEL_CASH, MemberFine::CHANNEL_SAVINGS], true),
                fn ($query) => $query->where('collected_via', $request->input('channel')),
            )
            ->latest('created_at');

        $members = User::query()
            ->where('type', 'member')
            ->withSum(['savingsAccounts as savings_balance' => fn ($query) => $query->where('status', 'active')], 'balance')
            ->orderBy('first_name')
            ->get(['id', 'first_name', 'last_name', 'email'])
            ->map(fn (User $member): array => [
                'id' => $member->id,
                'name' => $member->name,
                'email' => $member->email,
                'savings_balance' => (float) ($member->getAttribute('savings_balance') ?? 0),
            ])
            ->values();

        $admin = auth('admin')->user();

        return Inertia::render('admin/equity/fines', [
            'fines' => $query->paginate(20)->withQueryString(),
            'members' => $members,
            'filters' => $request->only(['search', 'channel']),
            'summary' => [
                'total' => (float) MemberFine::sum('amount'),
                'this_month' => (float) MemberFine::whereYear('created_at', now()->year)
                    ->whereMonth('created_at', now()->month)
                    ->sum('amount'),
                'cash' => (float) MemberFine::where('collected_via', MemberFine::CHANNEL_CASH)->sum('amount'),
                'savings' => (float) MemberFine::where('collected_via', MemberFine::CHANNEL_SAVINGS)->sum('amount'),
            ],
            'can' => [
                'manage' => $admin !== null && Gate::forUser($admin)->allows('equity.fines.manage'),
            ],
        ]);
    }

    public function store(Request $request, FineService $fines): RedirectResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:1000000000'],
            'reason' => ['required', 'string', 'max:255'],
            'channel' => ['required', 'in:cash,savings'],
        ]);

        /** @var User $admin */
        $admin = auth('admin')->user();

        try {
            $fines->record(
                User::findOrFail((string) $validated['user_id']),
                (float) $validated['amount'],
                (string) $validated['reason'],
                (string) $validated['channel'],
                $admin,
            );
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }

        return back()->with('success', 'Fine recorded.');
    }
}
