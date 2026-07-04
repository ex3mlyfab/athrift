<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;

/**
 * NOTE: Two-factor columns (two_factor_secret, two_factor_recovery_codes,
 * two_factor_confirmed_at) are now declared directly in the users table migration.
 * This migration is retained as a no-op to preserve migration history integrity.
 */
return new class extends Migration
{
    public function up(): void
    {
        // No-op: 2FA columns are defined in 0001_01_01_000000_create_users_table.php
    }

    public function down(): void
    {
        // No-op
    }
};
