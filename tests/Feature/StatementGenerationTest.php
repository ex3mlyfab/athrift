<?php

use App\Models\SavingsPlan;
use App\Models\User;
use App\Models\UserSavingsAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('allows member to download their savings statement', function () {
    $user = User::factory()->create();

    $plan = SavingsPlan::create([
        'name' => 'Auto Save',
        'type' => 'regular',
        'interest_rate' => 0,
        'minimum_balance' => 0,
    ]);

    $account = UserSavingsAccount::create([
        'user_id' => $user->id,
        'savings_plan_id' => $plan->id,
        'status' => 'active',
        'balance' => 0,
    ]);

    $response = $this->actingAs($user)->get("/portal/savings/{$account->id}/statement");

    $response->assertOk();
    $response->assertHeader('content-type', 'application/pdf');
});

it('prevents a member from downloading another members statement', function () {
    $user1 = User::factory()->create();
    $user2 = User::factory()->create();

    $plan = SavingsPlan::create([
        'name' => 'Auto Save',
        'type' => 'regular',
        'interest_rate' => 0,
        'minimum_balance' => 0,
    ]);

    $account = UserSavingsAccount::create([
        'user_id' => $user1->id,
        'savings_plan_id' => $plan->id,
        'status' => 'active',
        'balance' => 0,
    ]);

    $response = $this->actingAs($user2)->get("/portal/savings/{$account->id}/statement");

    // 404 rather than 403 so statement ids cannot be enumerated.
    $response->assertNotFound();
});
