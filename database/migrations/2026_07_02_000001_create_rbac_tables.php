<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * RBAC Schema — Roles, Permissions, and pivot tables.
 *
 * WHY custom RBAC (not spatie/laravel-permission):
 *   1. Roles can be scoped to a specific guard (admin vs portal).
 *   2. Module-level permission grouping for building permission matrix UIs.
 *   3. Full domain event integration when roles are assigned/revoked.
 *   4. No external package constraints on how we model authorization.
 *
 * The role → permission relationship is many-to-many.
 * The user → role relationship is many-to-many (a user can have multiple roles).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table): void {
            $table->ulid('id')->primary();

            /** Canonical machine name, e.g. 'super_admin', 'loan_officer', 'auditor'. */
            $table->string('name')->unique();

            /** Human-readable label shown in the RBAC UI. */
            $table->string('label');

            /**
             * Guard this role belongs to. Admin roles cannot be assigned to member accounts
             * and vice versa — enforced at the application layer.
             */
            $table->enum('guard', ['admin', 'portal'])->default('portal');

            $table->text('description')->nullable();

            /** System roles cannot be deleted or renamed by admins. */
            $table->boolean('is_system')->default(false);

            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table): void {
            $table->ulid('id')->primary();

            /** Machine name in dot notation: 'members.view', 'loans.approve'. */
            $table->string('name')->unique();

            /** Groups permissions for the UI permission matrix (e.g., 'members', 'savings', 'loans'). */
            $table->string('module');

            /** Human-readable label. */
            $table->string('label');

            $table->text('description')->nullable();

            $table->timestamps();

            $table->index('module');
        });

        Schema::create('role_permissions', function (Blueprint $table): void {
            $table->ulid('role_id');
            $table->ulid('permission_id');

            $table->primary(['role_id', 'permission_id']);

            $table->foreign('role_id')->references('id')->on('roles')->cascadeOnDelete();
            $table->foreign('permission_id')->references('id')->on('permissions')->cascadeOnDelete();
        });

        Schema::create('user_roles', function (Blueprint $table): void {
            $table->ulid('user_id');
            $table->ulid('role_id');

            $table->primary(['user_id', 'role_id']);

            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('role_id')->references('id')->on('roles')->cascadeOnDelete();

            $table->timestamp('assigned_at')->useCurrent();
            $table->ulid('assigned_by')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_roles');
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
    }
};
