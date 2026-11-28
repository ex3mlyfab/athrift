<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LandingPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LandingPageController extends Controller
{
    /**
     * Content fields exposed to the admin editor.
     *
     * @var list<string>
     */
    private const FIELDS = [
        'meta_title',
        'meta_description',
        'hero_eyebrow',
        'hero_headline',
        'hero_subheadline',
        'primary_cta_label',
        'primary_cta_url',
        'secondary_cta_label',
        'secondary_cta_url',
        'hero_note',
        'stats',
        'features',
        'steps',
        'testimonials',
        'faqs',
        'contact_email',
        'contact_phone',
        'contact_address',
    ];

    public function edit(): Response
    {
        return Inertia::render('admin/landing/edit', [
            'landing' => LandingPage::current()->only(self::FIELDS),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:500'],
            'hero_eyebrow' => ['nullable', 'string', 'max:120'],
            'hero_headline' => ['required', 'string', 'max:255'],
            'hero_subheadline' => ['nullable', 'string', 'max:700'],
            'primary_cta_label' => ['required', 'string', 'max:80'],
            'primary_cta_url' => ['required', 'string', 'max:255', 'regex:/^(\/|https?:\/\/)/'],
            'secondary_cta_label' => ['nullable', 'string', 'max:80'],
            'secondary_cta_url' => ['nullable', 'string', 'max:255', 'regex:/^(\/|https?:\/\/)/'],
            'hero_note' => ['nullable', 'string', 'max:255'],
            'stats' => ['nullable', 'array', 'max:8'],
            'stats.*.value' => ['required', 'string', 'max:60'],
            'stats.*.label' => ['required', 'string', 'max:80'],
            'features' => ['nullable', 'array', 'max:12'],
            'features.*.icon' => ['required', 'string', 'in:piggy-bank,hand-coins,shopping-basket,scale,shield-check,chart-line,users,wallet,sparkles,landmark'],
            'features.*.title' => ['required', 'string', 'max:120'],
            'features.*.description' => ['required', 'string', 'max:400'],
            'steps' => ['nullable', 'array', 'max:6'],
            'steps.*.title' => ['required', 'string', 'max:120'],
            'steps.*.description' => ['required', 'string', 'max:400'],
            'testimonials' => ['nullable', 'array', 'max:9'],
            'testimonials.*.quote' => ['required', 'string', 'max:500'],
            'testimonials.*.name' => ['required', 'string', 'max:120'],
            'testimonials.*.role' => ['required', 'string', 'max:120'],
            'faqs' => ['nullable', 'array', 'max:12'],
            'faqs.*.question' => ['required', 'string', 'max:255'],
            'faqs.*.answer' => ['required', 'string', 'max:1000'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:60'],
            'contact_address' => ['nullable', 'string', 'max:500'],
        ]);

        $landing = LandingPage::query()->oldest('id')->first() ?? new LandingPage;
        $landing->fill($data)->save();

        return back()->with('success', 'Landing page updated successfully.');
    }
}
