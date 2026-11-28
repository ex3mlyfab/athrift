<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Development/testing bootstrap.
 *
 * Production deployments must run `php artisan db:seed --class=ProductionSeeder`
 * instead so no demo accounts or default passwords are created.
 */
final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Canonical chart of accounts and purpose mappings before anything posts.
        $this->call(ChartOfAccountsSeeder::class);
        $this->call(AccountMappingSeeder::class);

        // 2. Opening periods for the current and next month.
        $this->call(FiscalPeriodSeeder::class);

        // 3. Roles, permissions, and the initial super admin account.
        $this->call(RbacSeeder::class);

        // 4. Editable marketing content for the public landing page.
        $this->call(LandingPageSeeder::class);

        if (app()->environment(['local', 'testing'])) {
            // 5. Predictable accounts for manual testing, then rich demo data.
            $this->call(ManualTestSeeder::class);
            $this->call(DemoSeeder::class);
        }
    }
}
