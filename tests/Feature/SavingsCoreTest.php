<?php

use App\Jobs\ProcessRecurringDebits;
use App\Models\Permission;
use App\Models\RecurringDebit;
use App\Models\Role;
use App\Models\SavingsPlan;
use App\Models\User;
use App\Models\UserSavingsAccount;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Support\Facades\Gate;

beforeEach(function () {
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);
});

it('allows admin to create savings plan', function () {
    $admin = User::factory()->create([
        'type' => 'admin',
        'status' => 'active',
    ]);

    // Quick permission setup for the test
    $permission = Permission::firstOrCreate(['name' => 'savings.manage'], ['module' => 'savings', 'label' => 'Manage Savings']);
    $role = Role::firstOrCreate(['name' => 'Admin'], ['label' => 'Administrator']);
    $role->permissions()->syncWithoutDetaching([$permission->id]);
    $admin->roles()->syncWithoutDetaching([$role->id]);

    Gate::after(fn () => true);

    $this->withoutExceptionHandling();
    $response = $this->actingAs($admin, 'admin')->post('/admin/savings/plans', [
        'name' => 'Test Plan',
        'type' => 'regular',
        'interest_rate' => '5.5',
        'minimum_balance' => '1000',
    ]);

    $response->assertSessionHasNoErrors();

    $response->assertRedirect();
    $this->assertDatabaseHas('savings_plans', [
        'name' => 'Test Plan',
        'type' => 'regular',
    ]);
});

it('allows portal user to create savings account with recurring debit', function () {
    $user = User::factory()->create();
    // Simulate active KYC via MemberActive middleware check if any, but since we didn't add profile logic here directly let's just make sure profile exists
    $user->profile()->create(['kyc_status' => 'verified']);

    $plan = SavingsPlan::create([
        'name' => 'Auto Save',
        'type' => 'regular',
        'interest_rate' => 0,
        'minimum_balance' => 0,
    ]);

    $response = $this->actingAs($user)->post('/portal/savings/accounts', [
        'savings_plan_id' => $plan->id,
        'recurring_amount' => 500,
        'recurring_frequency' => 'daily',
    ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('user_savings_accounts', [
        'user_id' => $user->id,
        'savings_plan_id' => $plan->id,
    ]);

    $this->assertDatabaseHas('recurring_debits', [
        'amount' => 500,
        'frequency' => 'daily',
    ]);
});

it('processes recurring debits correctly', function () {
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

    $debit = RecurringDebit::create([
        'user_savings_account_id' => $account->id,
        'amount' => 1000,
        'frequency' => 'daily',
        'next_run_date' => today(),
        'status' => 'active',
    ]);

    // Run the job
    (new ProcessRecurringDebits)->handle();

    // Check balance updated
    $account->refresh();
    expect($account->balance)->toEqual(1000);

    // Check next run date updated
    $debit->refresh();
    expect($debit->next_run_date->isTomorrow())->toBeTrue();

    // Check contribution record created
    $this->assertDatabaseHas('savings_contributions', [
        'user_savings_account_id' => $account->id,
        'amount' => 1000,
        'type' => 'deposit',
    ]);
});

it('prevents withdrawal if balance is insufficient', function () {
    config(['savings.member_withdrawals_enabled' => true]);

    $user = User::factory()->create();
    $plan = SavingsPlan::create([
        'name' => 'Basic Save',
        'type' => 'regular',
        'interest_rate' => 0,
        'minimum_balance' => 500,
    ]);

    $account = UserSavingsAccount::create([
        'user_id' => $user->id,
        'savings_plan_id' => $plan->id,
        'status' => 'active',
        'balance' => 1000,
    ]);

    // Trying to withdraw 600, which leaves 400 (below min 500)
    $response = $this->actingAs($user)->post("/portal/savings/{$account->id}/withdraw", [
        'amount' => 600,
    ]);

    $response->assertSessionHasErrors(['amount' => 'Insufficient available balance for this withdrawal.']);

    $account->refresh();
    expect((float) $account->balance)->toEqual(1000.0);
});

it('prevents withdrawal if fixed savings maturity date is in the future', function () {
    config(['savings.member_withdrawals_enabled' => true]);

    $user = User::factory()->create();
    $plan = SavingsPlan::create([
        'name' => 'Fixed Save',
        'type' => 'fixed',
        'interest_rate' => 0,
        'minimum_balance' => 0,
    ]);

    $account = UserSavingsAccount::create([
        'user_id' => $user->id,
        'savings_plan_id' => $plan->id,
        'status' => 'active',
        'balance' => 5000,
        'maturity_date' => now()->addDays(30),
    ]);

    $response = $this->actingAs($user)->post("/portal/savings/{$account->id}/withdraw", [
        'amount' => 1000,
    ]);

    $response->assertSessionHasErrors(['amount' => 'This account has not yet matured.']);

    $account->refresh();
    expect((float) $account->balance)->toEqual(5000.0);
});

it('allows withdrawal if maturity date is in the past and sufficient balance', function () {
    config(['savings.member_withdrawals_enabled' => true]);

    $user = User::factory()->create();
    $plan = SavingsPlan::create([
        'name' => 'Fixed Save',
        'type' => 'fixed',
        'interest_rate' => 0,
        'minimum_balance' => 0,
    ]);

    $account = UserSavingsAccount::create([
        'user_id' => $user->id,
        'savings_plan_id' => $plan->id,
        'status' => 'active',
        'balance' => 5000,
        'maturity_date' => now()->subDays(1),
    ]);

    $response = $this->actingAs($user)->post("/portal/savings/{$account->id}/withdraw", [
        'amount' => 1000,
    ]);

    $response->assertSessionHasNoErrors();
    $response->assertRedirect();

    $account->refresh();
    expect((float) $account->balance)->toEqual(4000.0);

    $this->assertDatabaseHas('savings_contributions', [
        'user_savings_account_id' => $account->id,
        'amount' => -1000,
        'type' => 'withdrawal',
    ]);
});
