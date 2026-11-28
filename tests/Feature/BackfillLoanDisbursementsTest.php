<?php

declare(strict_types=1);

use App\Models\Loan;
use App\Models\LoanDisbursement;
use App\Models\LoanProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function ldHistoricalCashLoan(User $admin): Loan
{
    $product = LoanProduct::factory()->create(['type' => 'cash', 'processing_fee' => 500]);

    return Loan::factory()->create([
        'user_id' => User::factory()->create(['type' => 'member'])->id,
        'loan_product_id' => $product->id,
        'loan_type' => 'cash',
        'interest_upfront' => false,
        'principal_amount' => 12000,
        'total_interest' => 1200,
        'total_payable' => 13200,
        'balance' => 13200,
        'status' => 'active',
        'approved_by_id' => $admin->id,
        'approved_at' => now()->subMonth(),
        'disbursed_at' => now()->subMonth(),
    ]);
}

it('creates completed disbursement records for historical cash loans', function () {
    $admin = User::factory()->admin()->create();
    $loan = ldHistoricalCashLoan($admin);

    $this->artisan('loans:backfill-disbursements')
        ->expectsOutputToContain('Created 1 disbursement record(s)')
        ->assertExitCode(0);

    $disbursement = LoanDisbursement::where('loan_id', $loan->id)->sole();

    expect($disbursement->status)->toBe(LoanDisbursement::STATUS_COMPLETED)
        ->and((float) $disbursement->gross_amount)->toBe(12000.0)
        ->and((float) $disbursement->flat_interest)->toBe(0.0)
        ->and((float) $disbursement->processing_fee)->toBe(500.0)
        ->and((float) $disbursement->net_amount)->toBe(11500.0)
        ->and($disbursement->prepared_by_id)->toBe($admin->id)
        ->and($disbursement->completed_by_id)->toBe($admin->id);
});

it('is idempotent when run more than once', function () {
    $admin = User::factory()->admin()->create();
    ldHistoricalCashLoan($admin);

    $this->artisan('loans:backfill-disbursements')->assertExitCode(0);

    $this->artisan('loans:backfill-disbursements')
        ->expectsOutputToContain('Created 0 disbursement record(s)')
        ->assertExitCode(0);

    expect(LoanDisbursement::count())->toBe(1);
});

it('writes nothing during a dry run', function () {
    $admin = User::factory()->admin()->create();
    ldHistoricalCashLoan($admin);

    $this->artisan('loans:backfill-disbursements', ['--dry-run' => true])
        ->expectsOutputToContain('Would create 1 disbursement record(s)')
        ->assertExitCode(0);

    expect(LoanDisbursement::count())->toBe(0);
});

it('skips itemized loans', function () {
    $admin = User::factory()->admin()->create();

    Loan::factory()->create([
        'loan_type' => 'itemized',
        'status' => 'active',
        'approved_by_id' => $admin->id,
        'approved_at' => now()->subMonth(),
        'disbursed_at' => now()->subMonth(),
    ]);

    $this->artisan('loans:backfill-disbursements')->assertExitCode(0);

    expect(LoanDisbursement::count())->toBe(0);
});
