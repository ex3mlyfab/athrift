<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Master Database Seeder.
 *
 * Seeders run in order. RBAC must run first to establish roles before
 * any user-facing seeders that assign roles.
 */
final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Seed roles, permissions, and the initial super admin account.
        $this->call(RbacSeeder::class);

        // 2. Seed manual test users
        $this->call(ManualTestSeeder::class);

        // Future seeders (Phase 1+):
        // $this->call(CooperativeSeeder::class);
        // $this->call(MemberSeeder::class);
    }
}
