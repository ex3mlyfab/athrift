<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\LegacyDataImportRequest;
use App\Models\SavingsPlan;
use App\Models\User;
use App\Services\LegacyDataImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MemberController extends Controller
{
    public function index(Request $request): Response
    {
        $query = User::where('type', 'member')
            ->with('profile');

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('ippis_no', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('kyc_status')) {
            $query->whereHas('profile', function ($q) use ($request) {
                $q->where('kyc_status', $request->kyc_status);
            });
        }

        $sortField = $request->input('sortField', 'created_at');
        $sortDirection = $request->input('sortDirection', 'desc');

        $allowedSorts = ['first_name', 'last_name', 'email', 'status', 'created_at', 'ippis_no'];
        if (in_array($sortField, $allowedSorts)) {
            $query->orderBy($sortField, $sortDirection);
        }

        $members = $query->paginate($request->input('perPage', 20))->withQueryString();

        return Inertia::render('admin/members/index', [
            'members' => $members,
            'filters' => $request->only(['search', 'status', 'kyc_status', 'sortField', 'sortDirection', 'perPage']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'first_name' => 'required|string|max:255',
            'middle_name' => 'nullable|string|max:255',
            'last_name' => 'required|string|max:255',
            'ippis_no' => 'nullable|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'status' => 'required|in:active,pending,suspended,inactive',
            'monthly_savings_commitment' => 'required|numeric|min:0',
        ]);

        $user = User::create([
            'first_name' => $request->first_name,
            'middle_name' => $request->middle_name,
            'last_name' => $request->last_name,
            'ippis_no' => $request->ippis_no,
            'email' => $request->email,
            'password' => Hash::make($request->first_name.'1234'),
            'type' => 'member',
            'status' => $request->status,
            'requires_password_change' => true,
        ]);

        $user->profile()->create([
            'kyc_status' => 'pending',
        ]);

        $defaultPlan = SavingsPlan::where('is_default', true)->first();
        if ($defaultPlan) {
            $account = $user->savingsAccounts()->create([
                'savings_plan_id' => $defaultPlan->id,
                'balance' => 0,
                'status' => 'active',
                'maturity_date' => null,
            ]);

            $account->recurringDebits()->create([
                'amount' => $request->monthly_savings_commitment,
                'frequency' => 'monthly',
                'next_run_date' => now()->addMonth(),
                'status' => 'active',
            ]);
        }

        return back()->with('success', 'Member created successfully.');
    }

    public function import(LegacyDataImportRequest $request, LegacyDataImportService $imports): RedirectResponse
    {
        $result = $imports->importMemberDetails($request->uploadedFile());

        return back()->with(
            'success',
            "Member import complete: {$result['created']} created and {$result['updated']} updated.",
        );
    }

    public function show(User $member): Response
    {
        $member->load([
            'profile',
            'loans.product',
            'savingsAccounts.savingsPlan',
        ]);

        $profile = $member->profile;

        // Paths never leave the server; the admin gets gated download routes.
        $profile?->makeHidden([
            'identification_document_path',
            'guarantors_document_path',
        ]);

        return Inertia::render('admin/members/show', [
            'member' => $member,
            'documents' => [
                'identification' => $profile?->identification_document_path
                    ? route('admin.members.documents.show', ['member' => $member, 'type' => 'identification'])
                    : null,
                'guarantors' => $profile?->guarantors_document_path
                    ? route('admin.members.documents.show', ['member' => $member, 'type' => 'guarantors'])
                    : null,
            ],
        ]);
    }

    /**
     * Stream a KYC document from the private disk.
     */
    public function document(User $member, string $type): StreamedResponse
    {
        $profile = $member->profile;

        $path = match ($type) {
            'identification' => $profile?->identification_document_path,
            'guarantors' => $profile?->guarantors_document_path,
            default => null,
        };

        if (! $path || ! Storage::disk('kyc')->exists($path)) {
            abort(404);
        }

        return Storage::disk('kyc')->download($path);
    }

    public function verifyKyc(Request $request, User $member): RedirectResponse
    {
        $request->validate([
            'status' => 'required|in:verified,rejected',
        ]);

        if (! $member->profile) {
            return back()->with('error', 'Member does not have a KYC profile.');
        }

        $member->profile->update([
            'kyc_status' => $request->status,
        ]);

        return back()->with('success', 'KYC status updated successfully.');
    }
}
