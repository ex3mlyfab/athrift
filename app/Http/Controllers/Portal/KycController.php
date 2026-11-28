<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\MemberProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class KycController extends Controller
{
    public function edit(Request $request): Response
    {
        $user = $request->user();
        $user->load(['profile.guarantors']);

        return Inertia::render('portal/kyc/edit', [
            'profile' => $this->withoutDocumentPaths($user->profile),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'date_of_birth' => 'required|date|before:-18 years',
            'gender' => 'required|string|in:male,female,other',
            'residential_address' => 'required|string|max:500',
            'identification_type' => 'required|string|in:nin,passport,drivers_license,voters_card',
            'identification_number' => 'required|string|max:255',
            'identification_document' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'next_of_kin_name' => 'required|string|max:255',
            'next_of_kin_phone' => 'required|string|max:255',
            'department' => 'required|string|max:255',
            'position' => 'required|string|max:255',
            'cadre' => 'required|string|max:255',
            'level' => 'required|string|max:255',
            'grade' => 'required|string|max:255',
            'guarantors' => 'required|array|size:3',
            'guarantors.*.name' => 'required|string|max:255',
            'guarantors.*.department' => 'required|string|max:255',
            'guarantors.*.position' => 'required|string|max:255',
            'guarantors.*.telephone' => 'required|string|max:255',
            'guarantors_document' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
        ]);

        $profile = $user->profile()->firstOrCreate(['user_id' => $user->id]);

        if ($request->hasFile('identification_document')) {
            $path = $request->file('identification_document')->store('kyc-documents', 'kyc');

            if ($path !== false) {
                $this->forgetDocument($profile->identification_document_path);
                $profile->identification_document_path = $path;
            }
        }

        if ($request->hasFile('guarantors_document')) {
            $path = $request->file('guarantors_document')->store('kyc-guarantors', 'kyc');

            if ($path !== false) {
                $this->forgetDocument($profile->guarantors_document_path);
                $profile->guarantors_document_path = $path;
            }
        }

        $profile->fill([
            'date_of_birth' => $validated['date_of_birth'],
            'gender' => $validated['gender'],
            'residential_address' => $validated['residential_address'],
            'identification_type' => $validated['identification_type'],
            'identification_number' => $validated['identification_number'],
            'next_of_kin_name' => $validated['next_of_kin_name'],
            'next_of_kin_phone' => $validated['next_of_kin_phone'],
            'department' => $validated['department'],
            'position' => $validated['position'],
            'cadre' => $validated['cadre'],
            'level' => $validated['level'],
            'grade' => $validated['grade'],
            'kyc_status' => 'submitted',
        ]);

        $profile->save();

        $profile->guarantors()->delete();
        foreach ($validated['guarantors'] as $guarantor) {
            $profile->guarantors()->create($guarantor);
        }

        return redirect()->route('portal.dashboard')->with('success', 'KYC submitted successfully. Awaiting verification.');
    }

    public function printGuarantors(Request $request): Response
    {
        $user = $request->user();
        $user->load(['profile.guarantors']);

        return Inertia::render('portal/kyc/print-guarantors', [
            'user' => $user,
            'profile' => $this->withoutDocumentPaths($user->profile),
        ]);
    }

    private function withoutDocumentPaths(?MemberProfile $profile): ?MemberProfile
    {
        return $profile?->makeHidden([
            'identification_document_path',
            'guarantors_document_path',
        ]);
    }

    /**
     * Delete a superseded upload from the private disk (and the legacy public
     * disk, in case the one-time privatisation command has not run yet).
     */
    private function forgetDocument(?string $path): void
    {
        if (! $path) {
            return;
        }

        foreach (['kyc', 'public'] as $disk) {
            if (Storage::disk($disk)->exists($path)) {
                Storage::disk($disk)->delete($path);
            }
        }
    }
}
