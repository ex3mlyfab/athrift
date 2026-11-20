<?php

use App\Models\Loan;
use App\Models\LoanRepayment;
use App\Models\SavingsPlan;
use App\Models\User;
use App\Models\UserSavingsAccount;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RbacSeeder::class);

    $this->memberA = User::factory()->create();
    $this->memberB = User::factory()->create();

    $plan = SavingsPlan::create([
        'name' => 'Regular Savings',
        'type' => 'regular',
        'is_default' => true,
    ]);

    $this->accountB = UserSavingsAccount::create([
        'user_id' => $this->memberB->id,
        'savings_plan_id' => $plan->id,
        'balance' => 1000,
        'status' => 'active',
    ]);

    $this->loanB = Loan::factory()->create(['user_id' => $this->memberB->id]);
    $this->repaymentB = LoanRepayment::factory()->create(['loan_id' => $this->loanB->id]);
});

it('returns 404 when a member requests another members savings account', function () {
    $this->actingAs($this->memberA)
        ->get(route('portal.savings.show', $this->accountB->id))
        ->assertNotFound();
});

it('returns 404 for another members savings statement', function () {
    $this->actingAs($this->memberA)
        ->get(route('portal.savings.statement', $this->accountB->id))
        ->assertNotFound();
});

it('returns 404 when a member mutates another members savings account', function (string $route) {
    $this->actingAs($this->memberA)
        ->post(route($route, $this->accountB->id), ['amount' => 100])
        ->assertNotFound();
})->with([
    'deposit' => ['portal.savings.deposits.store'],
    'withdraw' => ['portal.savings.withdraw'],
    'commitment' => ['portal.savings.commitment.update'],
]);

it('returns 404 when a member requests another members loan', function () {
    $this->actingAs($this->memberA)
        ->get(route('portal.loans.show', $this->loanB->id))
        ->assertNotFound();
});

it('returns 404 for another members loan statement', function () {
    $this->actingAs($this->memberA)
        ->get(route('portal.loans.statement', $this->loanB->id))
        ->assertNotFound();
});

it('returns 404 when a member pays another members repayment', function () {
    $this->actingAs($this->memberA)
        ->post(route('portal.loans.repayments.pay', $this->repaymentB->id))
        ->assertNotFound();

    expect($this->repaymentB->fresh()->status)->toBe('pending');
});

it('still lets a member open their own savings account', function () {
    $own = UserSavingsAccount::create([
        'user_id' => $this->memberA->id,
        'savings_plan_id' => $this->accountB->savings_plan_id,
        'balance' => 0,
        'status' => 'active',
    ]);

    $this->actingAs($this->memberA)
        ->get(route('portal.savings.show', $own->id))
        ->assertOk();
});
