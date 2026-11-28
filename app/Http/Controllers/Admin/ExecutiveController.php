<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Executive;
use App\Models\User;
use App\Services\ExecutiveService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ExecutiveController extends Controller
{
    public function index(Request $request): Response
    {
        $query = Executive::with('user:id,first_name,last_name,email')
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = (string) $request->input('search');

                $query->whereHas('user', function ($query) use ($search): void {
                    $query->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->when($request->filled('post'), fn ($query) => $query->where('post', $request->input('post')))
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
            ->orderByDesc('term_start_date');

        $members = User::query()
            ->where('type', 'member')
            ->orderBy('first_name')
            ->get(['id', 'first_name', 'last_name', 'email'])
            ->map(fn (User $member): array => [
                'id' => $member->id,
                'name' => $member->name,
                'email' => $member->email,
            ])
            ->values();

        return Inertia::render('admin/executives/index', [
            'executives' => $query->paginate(20)->withQueryString(),
            'members' => $members,
            'posts' => Executive::query()->distinct()->orderBy('post')->pluck('post'),
            'filters' => $request->only(['search', 'status', 'post']),
            'summary' => [
                'active' => Executive::where('status', Executive::STATUS_ACTIVE)->count(),
                'current' => Executive::current()->count(),
                'finished' => Executive::where('status', Executive::STATUS_FINISHED)->count(),
            ],
        ]);
    }

    public function store(Request $request, ExecutiveService $service): RedirectResponse
    {
        $validated = $this->validated($request);

        try {
            $service->create(User::findOrFail((string) $validated['user_id']), $validated);
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }

        return back()->with('success', 'Executive post recorded.');
    }

    public function update(Request $request, Executive $executive, ExecutiveService $service): RedirectResponse
    {
        $validated = $this->validated($request);

        try {
            $service->update($executive, $validated);
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }

        return back()->with('success', 'Executive record updated.');
    }

    public function endTerm(Executive $executive, ExecutiveService $service): RedirectResponse
    {
        $service->endTerm($executive);

        return back()->with('success', 'Executive term ended.');
    }

    /**
     * @return array{user_id: string, post: string, term_start_date: string, term_end_date: string|null, notes: string|null}
     */
    private function validated(Request $request): array
    {
        /** @var array{user_id: string, post: string, term_start_date: string, term_end_date: string|null, notes: string|null} $validated */
        $validated = $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'post' => ['required', 'string', 'max:80'],
            'term_start_date' => ['required', 'date'],
            'term_end_date' => ['nullable', 'date', 'after_or_equal:term_start_date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        return $validated;
    }
}
