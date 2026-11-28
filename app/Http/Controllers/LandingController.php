<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\LandingPage;
use Inertia\Inertia;
use Inertia\Response;

class LandingController extends Controller
{
    public function __invoke(): Response
    {
        $landing = LandingPage::current();

        return Inertia::render('landing', [
            'landing' => $landing->only([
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
            ]),
        ]);
    }
}
