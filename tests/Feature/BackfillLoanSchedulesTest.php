<?php

use App\Models\Loan;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('generates a schedule for an active loan that has none', function () {
    $loan = Loan::factory()->create([
        'principal_amount' => 6000,
        'interest_rate' => 0,
        'tenure_months' => 6,
        'total_interest' => 0,
        'total_payable' => 6000,
        'balance' => 6000,
        'status' => 'active',
        'disbursed_at' => now(),
    ]);

    $this->artisan('athrift:backfill-loan-schedules')
        ->expectsOutput('Generated repayment schedules for 1 loans.')
        ->assertSuccessful();

    expect($loan->repayments()->count())->toBe(6)
        ->and((float) $loan->repayments()->sum('amount'))->toBe(6000.0);
});

it('leaves loans that already have a schedule untouched', function () {
    $loan = Loan::factory()->create([
        'principal_amount' => 6000,
        'interest_rate' => 0,
        'tenure_months' => 6,
        'total_interest' => 0,
        'total_payable' => 6000,
        'balance' => 6000,
        'status' => 'active',
    ]);

    $this->artisan('athrift:backfill-loan-schedules')->assertSuccessful();
    $this->artisan('athrift:backfill-loan-schedules')
        ->expectsOutput('Generated repayment schedules for 0 loans.')
        ->assertSuccessful();

    expect($loan->repayments()->count())->toBe(6);
});

it('skips loans without a tenure instead of failing the run', function () {
    $skipped = Loan::factory()->create([
        'principal_amount' => 6000,
        'interest_rate' => 0,
        'tenure_months' => 0,
        'total_interest' => 0,
        'total_payable' => 6000,
        'balance' => 6000,
        'status' => 'active',
    ]);

    $this->artisan('athrift:backfill-loan-schedules')
        ->expectsOutput('Skipped loan '.$skipped->id.': tenure is not set.')
        ->assertSuccessful();

    expect($skipped->repayments()->count())->toBe(0);
});
