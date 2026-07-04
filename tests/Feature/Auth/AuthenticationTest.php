<?php

declare(strict_types=1);

use App\Models\User;

/**
 * Auth Feature Tests — Phase 0
 *
 * Tests the complete dual-guard authentication flow:
 *   - Admin guard: login, logout, type enforcement, status enforcement
 *   - Portal guard: login, logout, type enforcement, suspension
 *   - Guard isolation: admin cannot bleed into portal and vice versa
 */

// ─────────────────────────────────────────────────────────────────────────────
// Admin Authentication
// ─────────────────────────────────────────────────────────────────────────────

describe('Admin Authentication', function (): void {

    it('renders the admin login page', function (): void {
        $this->get(route('admin.login'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('admin/auth/login'));
    });

    it('authenticates a valid admin and redirects to dashboard', function (): void {
        $admin = User::factory()->admin()->create([
            'email' => 'admin@test.com',
            'password' => bcrypt('Admin@12345!'),
        ]);

        $this->post(route('admin.login.attempt'), [
            'email' => 'admin@test.com',
            'password' => 'Admin@12345!',
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($admin, 'admin');
    });

    it('rejects invalid admin credentials', function (): void {
        User::factory()->admin()->create(['email' => 'admin@test.com']);

        $this->post(route('admin.login.attempt'), [
            'email' => 'admin@test.com',
            'password' => 'wrongpassword',
        ])->assertSessionHasErrors('email');
    });

    it('prevents member accounts from logging in through the admin guard', function (): void {
        User::factory()->create([
            'email' => 'member@test.com',
            'password' => bcrypt('password'),
            'type' => 'member',
            'status' => 'active',
        ]);

        $this->post(route('admin.login.attempt'), [
            'email' => 'member@test.com',
            'password' => 'password',
        ])->assertSessionHasErrors('email');
    });

    it('prevents suspended admins from logging in', function (): void {
        User::factory()->admin()->suspended()->create([
            'email' => 'suspended@test.com',
            'password' => bcrypt('Admin@12345!'),
        ]);

        $this->post(route('admin.login.attempt'), [
            'email' => 'suspended@test.com',
            'password' => 'Admin@12345!',
        ])->assertSessionHasErrors('email');
    });

    it('redirects unauthenticated users away from admin routes', function (): void {
        $this->get(route('admin.dashboard'))
            ->assertRedirect(route('admin.login'));
    });

    it('logs the admin out and invalidates their session', function (): void {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin, 'admin');

        $this->post(route('admin.logout'))
            ->assertRedirect(route('admin.login'));

        $this->assertGuest('admin');
    });

});

// ─────────────────────────────────────────────────────────────────────────────
// Member Portal Authentication
// ─────────────────────────────────────────────────────────────────────────────

describe('Member Portal Authentication', function (): void {

    it('renders the portal login page', function (): void {
        $this->get(route('portal.login'))
            ->assertOk();
    });

    it('authenticates an active member and redirects to dashboard', function (): void {
        $member = User::factory()->create([
            'email' => 'member@test.com',
            'password' => bcrypt('password'),
            'type' => 'member',
            'status' => 'active',
        ]);

        $this->post(route('portal.login.attempt'), [
            'email' => 'member@test.com',
            'password' => 'password',
        ])->assertRedirect(route('portal.dashboard'));

        $this->assertAuthenticatedAs($member, 'web');
    });

    it('prevents admin accounts from logging in through the portal guard', function (): void {
        User::factory()->admin()->create([
            'email' => 'admin@test.com',
            'password' => bcrypt('Admin@12345!'),
        ]);

        $this->post(route('portal.login.attempt'), [
            'email' => 'admin@test.com',
            'password' => 'Admin@12345!',
        ])->assertSessionHasErrors('email');
    });

    it('redirects suspended members away from the dashboard', function (): void {
        $member = User::factory()->suspended()->create([
            'type' => 'member',
        ]);

        $this->actingAs($member, 'web')
            ->get(route('portal.dashboard'))
            ->assertRedirect(route('portal.login'));
    });

    it('redirects pending members to the pending page instead of dashboard', function (): void {
        $member = User::factory()->pending()->create(['type' => 'member']);

        $this->actingAs($member, 'web')
            ->get(route('portal.dashboard'))
            ->assertRedirect(route('portal.pending'));
    });

    it('logs the member out', function (): void {
        $member = User::factory()->create(['type' => 'member', 'status' => 'active']);
        $this->actingAs($member, 'web');

        $this->post(route('portal.logout'))
            ->assertRedirect(route('portal.login'));

        $this->assertGuest('web');
    });

});

// ─────────────────────────────────────────────────────────────────────────────
// Guard Isolation
// ─────────────────────────────────────────────────────────────────────────────

describe('Guard Isolation', function (): void {

    it('admin session does not grant access to portal dashboard', function (): void {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin, 'admin');

        // Admin guard session should not authenticate on the web guard.
        $this->get(route('portal.dashboard'))
            ->assertRedirect(route('portal.login'));
    });

    it('member session does not grant access to admin dashboard', function (): void {
        $member = User::factory()->create(['type' => 'member', 'status' => 'active']);
        $this->actingAs($member, 'web');

        $this->get(route('admin.dashboard'))
            ->assertRedirect(route('admin.login'));
    });

});
