<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MembershipExitRequest;
use App\Services\MembershipExitService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MembershipExitController extends Controller
{
    public function index(Request $request): Response
    {
        $query = MembershipExitRequest::with(['user', 'reviewer'])->latest('created_at');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        return Inertia::render('admin/membership-exits/index', [
            'requests' => $query->paginate(20)->withQueryString(),
            'filters' => $request->only('status'),
            'summary' => [
                'pending' => MembershipExitRequest::where('status', 'pending')->count(),
                'approved' => MembershipExitRequest::where('status', 'approved')->count(),
                'rejected' => MembershipExitRequest::where('status', 'rejected')->count(),
            ],
        ]);
    }

    public function approve(Request $request, MembershipExitRequest $exitRequest, MembershipExitService $service): RedirectResponse
    {
        try {
            $service->approve($exitRequest, $request->user('admin'));
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Membership exit approved, accounts closed, and payout posted.');
    }

    public function reject(Request $request, MembershipExitRequest $exitRequest, MembershipExitService $service): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        try {
            $service->reject($exitRequest, $request->user('admin'), $validated['reason']);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Exit application rejected.');
    }
}
