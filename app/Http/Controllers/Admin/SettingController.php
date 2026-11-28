<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CooperativeSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SettingController extends Controller
{
    public function edit(): Response
    {
        $settings = CooperativeSetting::all()->pluck('value', 'key')->toArray();

        return Inertia::render('admin/settings/edit', [
            'settings' => $settings,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'cooperative_name' => 'nullable|string|max:255',
            'registration_number' => 'nullable|string|max:255',
            'contact_email' => 'nullable|email|max:255',
            'contact_phone' => 'nullable|string|max:255',
            'address' => 'nullable|string',
            'currency' => 'nullable|string|size:3',
            'default_markup_percentage' => 'nullable|numeric|min:0',
            'withdrawal_fee_percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        $withdrawalFee = $data['withdrawal_fee_percentage'] ?? 0;
        unset($data['withdrawal_fee_percentage']);

        foreach ($data as $key => $value) {
            CooperativeSetting::updateOrCreate(
                ['key' => $key],
                ['value' => $value]
            );
        }

        CooperativeSetting::updateOrCreate(
            ['key' => 'savings.withdrawal_fee_percentage'],
            [
                'value' => $withdrawalFee,
                'description' => 'Percentage deducted from total savings when a member exits the cooperative.',
            ]
        );

        return back()->with('success', 'Settings updated successfully.');
    }
}
