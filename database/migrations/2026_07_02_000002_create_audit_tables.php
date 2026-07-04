<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Activity Logs — the immutable audit trail.
 *
 * WHY immutable: Financial audit logs must be append-only. Any UPDATE or DELETE
 * to this table is a compliance violation. The model enforces this at the
 * application layer (no updateOrDelete methods), and ideally, a DB-level
 * trigger or restricted DB user would enforce it at the infrastructure layer.
 *
 * WHY no Eloquent timestamps (created_at / updated_at):
 *   - `occurred_at` is the BUSINESS timestamp — when the event happened in the domain.
 *   - Eloquent's `created_at` would reflect when the DB row was inserted (could differ
 *     under queue processing delays). We use `occurred_at` as the source of truth.
 *
 * SCHEMA DESIGN: The `action` column uses dot-notation (e.g., 'member.created',
 * 'loan.approved') to enable efficient prefix-filtering for per-module audit views.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_logs', function (Blueprint $table): void {
            $table->ulid('id')->primary();

            /** Who performed the action (NULL = system/scheduled job). */
            $table->ulid('actor_id')->nullable();
            $table->enum('actor_type', ['admin', 'member', 'system'])->default('system');

            /** The business action in dot-notation: 'member.created', 'loan.approved'. */
            $table->string('action');

            /** Polymorphic subject — what entity was acted upon. */
            $table->string('subject_type')->nullable();
            $table->ulid('subject_id')->nullable();

            /** Snapshot of state before the action (for diff views). */
            $table->json('old_values')->nullable();

            /** Snapshot of state after the action. */
            $table->json('new_values')->nullable();

            /**
             * Contextual metadata: HTTP context, request ID, etc.
             * Structure: { ip: string, user_agent: string, request_id: string, url: string }
             */
            $table->json('metadata')->nullable();

            /** The canonical business timestamp — immutable once set. */
            $table->timestamp('occurred_at')->useCurrent();

            $table->index('actor_id');
            $table->index('action');
            $table->index(['subject_type', 'subject_id']);
            $table->index('occurred_at');
        });

        Schema::create('impersonation_logs', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->ulid('admin_id');
            $table->ulid('impersonated_user_id');
            $table->timestamp('started_at')->useCurrent();
            $table->timestamp('ended_at')->nullable();
            $table->string('reason')->nullable();

            $table->foreign('admin_id')->references('id')->on('users');
            $table->foreign('impersonated_user_id')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('impersonation_logs');
        Schema::dropIfExists('activity_logs');
    }
};
