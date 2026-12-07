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
            'member_interest_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'executive_interest_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'share_par_value' => ['nullable', 'numeric', 'min:1', 'max:1000000'],
            'dividend_wht_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        $withdrawalFee = $data['withdrawal_fee_percentage'] ?? 0;
        $memberInterestRate = $data['member_interest_rate'] ?? null;
        $executiveInterestRate = $data['executive_interest_rate'] ?? null;
        $shareParValue = $data['share_par_value'] ?? null;
        $dividendWhtRate = $data['dividend_wht_rate'] ?? null;
        unset(
            $data['withdrawal_fee_percentage'],
            $data['member_interest_rate'],
            $data['executive_interest_rate'],
            $data['share_par_value'],
            $data['dividend_wht_rate'],
        );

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

        CooperativeSetting::updateOrCreate(
            ['key' => 'loans.member_interest_rate'],
            [
                'value' => $memberInterestRate,
                'description' => 'Flat one-time interest rate applied to members who are not current executives. Blank uses the loan product rate.',
            ]
        );

        CooperativeSetting::updateOrCreate(
            ['key' => 'loans.executive_interest_rate'],
            [
                'value' => $executiveInterestRate,
                'description' => 'Flat one-time interest rate applied to current executives. Blank falls back to the member rate or product rate.',
            ]
        );

        CooperativeSetting::updateOrCreate(
            ['key' => 'equity.share_par_value'],
            [
                'value' => $shareParValue,
                'description' => 'Naira value of one whole share. Blank uses the default of ₦100.',
            ]
        );

        CooperativeSetting::updateOrCreate(
            ['key' => 'equity.dividend_wht_rate'],
            [
                'value' => $dividendWhtRate,
                'description' => 'Withholding tax percentage deducted from each dividend payout. Blank or 0 disables withholding.',
            ]
        );

        return back()->with('success', 'Settings updated successfully.');
    }
}
