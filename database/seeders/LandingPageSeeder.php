<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\LandingPage;
use Illuminate\Database\Seeder;

/**
 * Seeds the shipped landing page content when no page has been saved yet.
 */
final class LandingPageSeeder extends Seeder
{
    public function run(): void
    {
        LandingPage::query()->firstOrCreate([], LandingPage::defaults());
    }
}
