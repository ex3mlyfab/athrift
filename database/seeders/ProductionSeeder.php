<?php

declare(strict_types=1);

namespace Database\Seeders;

use Database\Seeders\Concerns\ReportsProgress;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Idempotent production bootstrap.
 *
 * Seeds the chart of accounts, purpose mappings, fiscal periods, and RBAC, then
 * creates the super admin from SEED_ADMIN_EMAIL / SEED_ADMIN_PASSWORD. Refuses to
 * run when the password is missing or weak so production never ships with a
 * guessable administrator account.
 */
final class ProductionSeeder extends Seeder
{
    use ReportsProgress;

    public function run(): void
    {
        $email = (string) config('seed.admin.email', '');
        $password = (string) config('seed.admin.password', '');

        if (trim($email) === '') {
            throw new RuntimeException('SEED_ADMIN_EMAIL must be set before running ProductionSeeder.');
        }

        $this->assertStrongPassword($password);

        // The RBAC seeder reads the same environment variables for the super admin.
        $this->call([
            ChartOfAccountsSeeder::class,
            AccountMappingSeeder::class,
            FiscalPeriodSeeder::class,
            RbacSeeder::class,
            LandingPageSeeder::class,
        ]);

        $this->consoleCommand()?->info('Production base data seeded. Super admin: '.$email);
    }

    private function assertStrongPassword(string $password): void
    {
        if (strlen($password) < 12) {
            throw new RuntimeException('SEED_ADMIN_PASSWORD must be at least 12 characters long.');
        }

        foreach (['preg_match' => '/[a-z]/', 'uppercase' => '/[A-Z]/', 'digit' => '/[0-9]/', 'symbol' => '/[^A-Za-z0-9]/'] as $label => $pattern) {
            if (preg_match($pattern, $password) !== 1) {
                throw new RuntimeException("SEED_ADMIN_PASSWORD must contain a {$label} character.");
            }
        }

        $weak = ['password', 'admin', 'athrift', '123456', 'qwerty'];

        foreach ($weak as $fragment) {
            if (str_contains(strtolower($password), $fragment)) {
                throw new RuntimeException('SEED_ADMIN_PASSWORD is too predictable. Choose a unique password.');
            }
        }
    }
}
