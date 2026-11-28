<?php

use App\Models\ActivityLog;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RbacSeeder::class);
});

it('throttles portal logins after five attempts and audits each failure', function () {
    $member = User::factory()->create(['email' => 'member@example.test']);

    for ($attempt = 1; $attempt <= 5; $attempt++) {
        $this->post(route('portal.login.attempt'), [
            'email' => $member->email,
            'password' => 'wrong-password',
        ])->assertRedirect();
    }

    $this->post(route('portal.login.attempt'), [
        'email' => $member->email,
        'password' => 'wrong-password',
    ])->assertStatus(429);

    $logs = ActivityLog::where('action', 'auth.login.failed')->get();

    expect($logs)->toHaveCount(5)
        ->and($logs->first()->actor_type)->toBe('system')
        ->and($logs->first()->metadata['guard'])->toBe('web')
        ->and($logs->first()->metadata['email'])->toBe($member->email)
        ->and($logs->first()->metadata['ip'])->toBe('127.0.0.1')
        ->and($logs->first()->metadata['request_id'])->not->toBeEmpty()
        ->and($logs->first()->metadata)->not->toHaveKey('password');

    // Once the one-minute window passes, the correct password works again.
    $this->travel(61)->seconds();

    $this->post(route('portal.login.attempt'), [
        'email' => $member->email,
        'password' => 'password',
    ])->assertRedirect(route('portal.dashboard'));

    expect(Auth::check())->toBeTrue()
        ->and(Auth::id())->toBe($member->id);
});

it('throttles admin logins after five attempts and audits each failure', function () {
    $admin = User::where('email', 'admin@athrift.local')->firstOrFail();

    for ($attempt = 1; $attempt <= 5; $attempt++) {
        $this->post(route('admin.login.attempt'), [
            'email' => $admin->email,
            'password' => 'wrong-password',
        ])->assertRedirect();
    }

    $this->post(route('admin.login.attempt'), [
        'email' => $admin->email,
        'password' => 'wrong-password',
    ])->assertStatus(429);

    $logs = ActivityLog::where('action', 'auth.login.failed')->get();

    expect($logs)->toHaveCount(5)
        ->and($logs->first()->metadata['guard'])->toBe('admin')
        ->and($logs->first()->metadata['email'])->toBe($admin->email)
        ->and($logs->first()->metadata)->not->toHaveKey('password');

    $this->travel(61)->seconds();

    $this->post(route('admin.login.attempt'), [
        'email' => $admin->email,
        'password' => 'Admin@12345!',
    ])->assertRedirect(route('admin.dashboard'));

    expect(Auth::guard('admin')->check())->toBeTrue()
        ->and(Auth::guard('admin')->id())->toBe($admin->id);
});

it('throttles password reset requests', function () {
    Notification::fake();

    $member = User::factory()->create(['email' => 'member@example.test']);

    for ($attempt = 1; $attempt <= 3; $attempt++) {
        $this->post(route('password.email'), ['email' => $member->email])
            ->assertRedirect();
    }

    $this->post(route('password.email'), ['email' => $member->email])
        ->assertStatus(429);
});
