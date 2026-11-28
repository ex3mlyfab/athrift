<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ShareTransaction;
use App\Models\User;
use App\Services\ShareService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ShareController extends Controller
{
    public function index(Request $request, ShareService $shares): Response
    {
        $query = ShareTransaction::query()
            ->with('user:id,first_name,last_name,email')
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = (string) $request->input('search');

                $query->whereHas('user', function ($query) use ($search): void {
                    $query->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->when(
                in_array($request->input('type'), [ShareTransaction::TYPE_PURCHASE, ShareTransaction::TYPE_REFUND], true),
                fn ($query) => $query->where('type', $request->input('type')),
            )
            ->latest('created_at');

        $holdings = $shares->holdingsByMember();
        $admin = auth('admin')->user();

        return Inertia::render('admin/equity/shares', [
            'transactions' => $query->paginate(20)->withQueryString(),
            'members' => $this->members(),
            'filters' => $request->only(['search', 'type']),
            'parValue' => $shares->parValue(),
            'summary' => [
                'total_shares' => array_sum($holdings),
                'holders' => count($holdings),
                'purchased' => (float) ShareTransaction::where('type', ShareTransaction::TYPE_PURCHASE)->sum('amount'),
                'refunded' => (float) ShareTransaction::where('type', ShareTransaction::TYPE_REFUND)->sum('amount'),
            ],
            'can' => [
                'manage' => $admin !== null && Gate::forUser($admin)->allows('equity.shares.manage'),
            ],
        ]);
    }

    public function store(Request $request, ShareService $shares): RedirectResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        /** @var User $admin */
        $admin = auth('admin')->user();

        try {
            $shares->purchase(
                User::findOrFail((string) $validated['user_id']),
                (int) $validated['quantity'],
                $admin,
                $validated['note'] ?? null,
            );
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }

        return back()->with('success', 'Share purchase recorded.');
    }

    /**
     * @return Collection<int, array{id: string, name: string, email: string}>
     */
    private function members(): Collection
    {
        return User::query()
            ->where('type', 'member')
            ->orderBy('first_name')
            ->get(['id', 'first_name', 'last_name', 'email'])
            ->map(fn (User $member): array => [
                'id' => $member->id,
                'name' => $member->name,
                'email' => $member->email,
            ])
            ->values();
    }
}
