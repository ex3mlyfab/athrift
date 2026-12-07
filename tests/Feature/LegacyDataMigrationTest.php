<?php

declare(strict_types=1);

use App\Models\FiscalPeriod;
use App\Models\JournalEntry;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\Role;
use App\Models\SavingsPlan;
use App\Models\User;
use App\Models\UserSavingsAccount;
use App\Services\LoanServicingService;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Http\UploadedFile;

beforeEach(function () {
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);

    FiscalPeriod::create([
        'name' => 'Migration test period',
        'starts_on' => today()->startOfYear()->toDateString(),
        'ends_on' => today()->endOfYear()->toDateString(),
        'status' => 'open',
    ]);

    $this->admin = User::factory()->admin()->create();
    $role = Role::firstOrCreate(['name' => 'super_admin'], ['label' => 'Super Admin']);
    $this->admin->roles()->syncWithoutDetaching([$role->id]);
});

it('imports member details and updates a matched member without replacing credentials or kyc status', function () {
    $existing = User::factory()->create([
        'type' => 'member',
        'email' => 'existing@example.test',
        'ippis_no' => '10001',
        'password' => 'original-password',
    ]);
    $existing->profile()->create([
        'kyc_status' => 'verified',
        'department' => 'Old Department',
    ]);

    $csv = UploadedFile::fake()->createWithContent(
        'members.csv',
        implode("\n", [
            'first_name,last_name,email,ippis_no,status,department,date_of_birth',
            'Alex,Member,existing@example.test,10001,active,Finance,1990-01-02',
            'Jamie,New,,10002,active,Operations,1992-03-04',
        ]),
    );

    $this->actingAs($this->admin, 'admin')
        ->post(route('admin.migrations.members.import'), ['file' => $csv])
        ->assertRedirect()
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Member import complete: 1 created and 1 updated.');

    expect(User::where('email', 'existing@example.test')->count())->toBe(1)
        ->and($existing->fresh()->first_name)->toBe('Alex')
        ->and($existing->fresh()->profile->kyc_status)->toBe('verified')
        ->and($existing->fresh()->profile->department)->toBe('Finance')
        ->and($existing->fresh()->password)->toBe($existing->password);

    $created = User::where('email', '10002@athrift.local')->firstOrFail();
    expect($created->type)->toBe('member')
        ->and($created->requires_password_change)->toBeTrue()
        ->and($created->profile->department)->toBe('Operations');
});

it('credits a savings starting balance once and posts it to the ledger', function () {
    $member = User::factory()->create([
        'type' => 'member',
        'email' => 'saver@example.test',
        'ippis_no' => '20001',
    ]);
    $plan = SavingsPlan::create([
        'name' => 'Regular Savings',
        'type' => 'regular',
        'interest_rate' => 0,
        'minimum_balance' => 0,
        'is_default' => true,
    ]);
    $account = UserSavingsAccount::create([
        'user_id' => $member->id,
        'savings_plan_id' => $plan->id,
        'balance' => 0,
        'status' => 'active',
    ]);
    $csvContent = implode("\n", [
        'ippis_no,email,savings_plan,starting_balance',
        '20001,saver@example.test,Regular Savings,1250.75',
    ]);

    $this->actingAs($this->admin, 'admin')
        ->post(route('admin.migrations.savings.import'), [
            'file' => UploadedFile::fake()->createWithContent('balances.csv', $csvContent),
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $this->actingAs($this->admin, 'admin')
        ->post(route('admin.migrations.savings.import'), [
            'file' => UploadedFile::fake()->createWithContent('balances.csv', $csvContent),
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Starting balances complete: 0 credited and 1 already imported.');

    $this->actingAs($this->admin, 'admin')
        ->post(route('admin.migrations.savings.import'), [
            'file' => UploadedFile::fake()->createWithContent(
                'different-balance.csv',
                str_replace('1250.75', '1300.00', $csvContent),
            ),
        ])
        ->assertSessionHasErrors('file');

    expect((float) $account->fresh()->balance)->toBe(1250.75)
        ->and($account->contributions()->count())->toBe(1);

    $contribution = $account->contributions()->sole();
    $journal = JournalEntry::query()
        ->where('source_type', $contribution->getMorphClass())
        ->where('source_id', $contribution->id)
        ->sole();

    expect($journal->lines()->count())->toBe(2)
        ->and($journal->lines()->where('type', 'debit')->value('amount'))->toBe('1250.7500')
        ->and($journal->lines()->where('type', 'credit')->value('amount'))->toBe('1250.7500');
});

it('creates an active legacy loan and remaining repayments from the supplied monthly amount', function () {
    $member = User::factory()->create([
        'type' => 'member',
        'email' => 'borrower@example.test',
        'ippis_no' => '30001',
    ]);
    $product = LoanProduct::factory()->create([
        'name' => 'Legacy Cash Loan',
        'type' => 'cash',
        'interest_rate' => 10,
        'max_tenure_months' => 24,
        'is_active' => true,
    ]);
    $csvContent = implode("\n", [
        'legacy_loan_reference,ippis_no,email,loan_product,initial_loan_amount,months_remaining,monthly_repayment_amount',
        'OLD-LOAN-001,30001,borrower@example.test,Legacy Cash Loan,1000.00,4,300.00',
    ]);

    $this->actingAs($this->admin, 'admin')
        ->post(route('admin.migrations.loans.import'), [
            'file' => UploadedFile::fake()->createWithContent('loans.csv', $csvContent),
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $this->actingAs($this->admin, 'admin')
        ->post(route('admin.migrations.loans.import'), [
            'file' => UploadedFile::fake()->createWithContent('loans.csv', $csvContent),
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Loan migration complete: 0 created and 1 already imported.');

    $loan = Loan::query()->where('legacy_reference', 'OLD-LOAN-001')->sole();
    $repayments = $loan->repayments;

    expect($loan->status)->toBe('active')
        ->and((float) $loan->principal_amount)->toBe(1000.0)
        ->and((float) $loan->opening_principal_amount)->toBe(1000.0)
        ->and((float) $loan->balance)->toBe(1200.0)
        ->and($repayments)->toHaveCount(4)
        ->and((float) $repayments->sum('amount'))->toBe(1200.0)
        ->and((float) $repayments->sum('principal_portion'))->toBe(1000.0)
        ->and((float) $repayments->sum('interest_portion'))->toBe(200.0)
        ->and(app(LoanServicingService::class)->outstandingPrincipal($loan))->toBe(1000.0);

    expect(Loan::where('user_id', $member->id)->count())->toBe(1)
        ->and(JournalEntry::where('idempotency_key', 'legacy-loan-opening:OLD-LOAN-001')->count())->toBe(1);

    $openingJournal = JournalEntry::where('idempotency_key', 'legacy-loan-opening:OLD-LOAN-001')->sole();
    expect($openingJournal->lines()->where('type', 'debit')->value('amount'))->toBe('1000.0000')
        ->and($openingJournal->lines()->where('type', 'credit')->value('amount'))->toBe('1000.0000');
});

it('rolls back every savings credit when a later row does not match a member', function () {
    $member = User::factory()->create([
        'type' => 'member',
        'email' => 'valid@example.test',
        'ippis_no' => '40001',
    ]);
    $plan = SavingsPlan::create([
        'name' => 'Atomic Savings',
        'type' => 'regular',
        'interest_rate' => 0,
        'minimum_balance' => 0,
        'is_default' => true,
    ]);
    $account = UserSavingsAccount::create([
        'user_id' => $member->id,
        'savings_plan_id' => $plan->id,
        'balance' => 0,
        'status' => 'active',
    ]);
    $csv = UploadedFile::fake()->createWithContent(
        'balances.csv',
        implode("\n", [
            'ippis_no,email,savings_plan,starting_balance',
            '40001,valid@example.test,Atomic Savings,500.00',
            '49999,missing@example.test,Atomic Savings,200.00',
        ]),
    );

    $this->actingAs($this->admin, 'admin')
        ->post(route('admin.migrations.savings.import'), ['file' => $csv])
        ->assertSessionHasErrors('file');

    expect((float) $account->fresh()->balance)->toBe(0.0)
        ->and($account->contributions()->count())->toBe(0)
        ->and(JournalEntry::count())->toBe(0);
});

it('provides a downloadable template for each import type', function () {
    $this->actingAs($this->admin, 'admin');

    $this->get(route('admin.migrations.members.template'))
        ->assertDownload('member_details_template.csv');
    $this->get(route('admin.migrations.savings.template'))
        ->assertDownload('savings_starting_balances_template.csv');
    $this->get(route('admin.migrations.loans.template'))
        ->assertDownload('legacy_loan_repayments_template.csv');
});
