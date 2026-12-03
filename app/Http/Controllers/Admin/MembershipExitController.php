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
        $query = MembershipExitRequest::with(['user', 'reviewer', 'payer'])->latest('created_at');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        return Inertia::render('admin/membership-exits/index', [
            'requests' => $query->paginate(20)->withQueryString(),
            'filters' => $request->only('status'),
            'summary' => [
                'pending' => MembershipExitRequest::where('status', 'pending')->count(),
                'approved' => MembershipExitRequest::where('status', 'approved')->count(),
                'paid' => MembershipExitRequest::where('status', 'paid')->count(),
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

        return back()->with('success', 'Membership exit approved and the payout recorded as payable.');
    }

    public function confirm(Request $request, MembershipExitRequest $exitRequest, MembershipExitService $service): RedirectResponse
    {
        $validated = $request->validate([
            'payout_reference' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $service->confirmPayout($exitRequest, $request->user('admin'), $validated['payout_reference'] ?? null);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        $hasCashPayout = (float) $exitRequest->net_payout + (float) $exitRequest->share_refund > 0;

        return back()->with(
            'success',
            $hasCashPayout
                ? 'Payout confirmed and the cash journal posted.'
                : 'Zero-value payout confirmed. No cash journal was required.',
        );
    }

    public function reversePayout(Request $request, MembershipExitRequest $exitRequest, MembershipExitService $service): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        try {
            $service->reversePayout($exitRequest, $request->user('admin'), $validated['reason']);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Payout reversed and the cash entry corrected. The exit is awaiting payout again.');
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
