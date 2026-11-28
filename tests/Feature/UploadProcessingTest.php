<?php

use App\Jobs\ProcessTscaUpload;
use App\Jobs\ProcessTsccUpload;
use App\Models\JournalEntry;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\LoanRepayment;
use App\Models\SavingsContribution;
use App\Models\SavingsPlan;
use App\Models\TscaUpload;
use App\Models\TsccUpload;
use App\Models\User;
use App\Models\UserSavingsAccount;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RbacSeeder::class);
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);
});

function sec16Admin(): User
{
    return User::where('email', 'admin@athrift.local')->firstOrFail();
}

function sec16DefaultPlan(): SavingsPlan
{
    return SavingsPlan::create([
        'name' => 'Default Plan',
        'type' => 'regular',
        'is_default' => true,
    ]);
}

function sec16TscaUpload(string $status = 'approved'): TscaUpload
{
    $admin = sec16Admin();

    return TscaUpload::create([
        'month' => 'January',
        'year' => 2026,
        'file_path' => 'tsca_uploads/sec16.csv',
        'uploader_id' => $admin->id,
        'status' => $status,
        'approver_id' => $admin->id,
    ]);
}

function sec16TsccUpload(string $status = 'approved'): TsccUpload
{
    $admin = sec16Admin();

    return TsccUpload::create([
        'month' => 'January',
        'year' => 2026,
        'file_path' => 'tscc_uploads/sec16.csv',
        'uploader_id' => $admin->id,
        'status' => $status,
        'approver_id' => $admin->id,
    ]);
}

it('never applies uploaded money to a non-member account', function () {
    sec16DefaultPlan();

    $admin = sec16Admin();
    $admin->update(['ippis_no' => 'ADMIN-01']);

    $upload = sec16TscaUpload();
    $row = $upload->rows()->create([
        'ippis_no' => 'ADMIN-01',
        'name' => 'Root Admin',
        'amount' => 5000,
        'status' => 'pending',
    ]);

    (new ProcessTscaUpload($upload))->handle();

    expect($row->fresh()->status)->toBe('failed')
        ->and($row->fresh()->error_message)->toContain('non-member')
        ->and(SavingsContribution::count())->toBe(0)
        ->and(User::where('ippis_no', 'ADMIN-01')->count())->toBe(1);
});

it('records row-level errors without aborting the rest of the file', function () {
    sec16DefaultPlan();

    $upload = sec16TscaUpload();

    $valid = $upload->rows()->create(['ippis_no' => '90010', 'name' => 'Ada Lovelace', 'amount' => 5000, 'status' => 'pending']);
    $missingIppis = $upload->rows()->create(['ippis_no' => '', 'name' => 'No Ippis', 'amount' => 1000, 'status' => 'pending']);
    $zeroAmount = $upload->rows()->create(['ippis_no' => '90011', 'name' => 'Zero Amount', 'amount' => 0, 'status' => 'pending']);
    $singleName = $upload->rows()->create(['ippis_no' => '90012', 'name' => 'Cher', 'amount' => 1000, 'status' => 'pending']);

    (new ProcessTscaUpload($upload))->handle();

    expect($valid->fresh()->status)->toBe('processed')
        ->and($missingIppis->fresh()->status)->toBe('failed')
        ->and($missingIppis->fresh()->error_message)->toContain('IPPIS')
        ->and($zeroAmount->fresh()->status)->toBe('failed')
        ->and($zeroAmount->fresh()->error_message)->toContain('greater than zero')
        ->and($singleName->fresh()->status)->toBe('failed')
        ->and($singleName->fresh()->error_message)->toContain('first and last name')
        ->and(SavingsContribution::count())->toBe(1)
        ->and($upload->fresh()->status)->toBe('completed');
});

it('does not duplicate savings contributions when a tsca upload is replayed', function () {
    sec16DefaultPlan();

    $upload = sec16TscaUpload();
    $row = $upload->rows()->create([
        'ippis_no' => '90020',
        'name' => 'Grace Hopper',
        'amount' => 2500,
        'status' => 'pending',
    ]);

    (new ProcessTscaUpload($upload))->handle();

    $account = UserSavingsAccount::whereHas('user', fn ($query) => $query->where('ippis_no', '90020'))->firstOrFail();

    expect((float) $account->fresh()->balance)->toBe(2500.0)
        ->and(SavingsContribution::count())->toBe(1)
        ->and(JournalEntry::where('idempotency_key', 'like', 'savings.deposit:%')->count())->toBe(1);

    // Simulate a worker replay: the row is pending again but the contribution was already posted.
    $row->update(['status' => 'pending', 'error_message' => null]);
    $upload->update(['status' => 'approved']);

    (new ProcessTscaUpload($upload->fresh()))->handle();

    expect($row->fresh()->status)->toBe('processed')
        ->and((float) $account->fresh()->balance)->toBe(2500.0)
        ->and(SavingsContribution::count())->toBe(1)
        ->and(JournalEntry::where('idempotency_key', 'like', 'savings.deposit:%')->count())->toBe(1);
});

it('does not duplicate loan repayments when a tscc upload is replayed', function () {
    $member = User::factory()->create([
        'ippis_no' => '90030',
        'type' => 'member',
        'status' => 'active',
    ]);

    $loan = Loan::factory()->create([
        'user_id' => $member->id,
        'loan_product_id' => LoanProduct::factory()->create(['is_active' => true])->id,
        'tenure_months' => 1,
        'total_payable' => 2000,
        'balance' => 2000,
        'status' => 'active',
    ]);

    $upload = sec16TsccUpload();
    $row = $upload->rows()->create([
        'ippis_no' => '90030',
        'name' => $member->name,
        'amount' => 2000,
        'status' => 'pending',
    ]);

    (new ProcessTsccUpload($upload))->handle();

    $repayment = LoanRepayment::sole();

    expect(LoanRepayment::count())->toBe(1)
        ->and((float) $loan->fresh()->balance)->toBe(0.0)
        ->and(JournalEntry::where('idempotency_key', 'loan.repayment:'.$repayment->id)->exists())->toBeTrue();

    $row->update(['status' => 'pending', 'error_message' => null]);
    $upload->update(['status' => 'approved']);

    (new ProcessTsccUpload($upload->fresh()))->handle();

    expect(LoanRepayment::count())->toBe(1)
        ->and((float) $loan->fresh()->balance)->toBe(0.0)
        ->and($row->fresh()->status)->toBe('processed');
});

it('settles a matching instalment with its interest split when TSCC money arrives', function () {
    $member = User::factory()->create([
        'ippis_no' => '90031',
        'type' => 'member',
        'status' => 'active',
    ]);

    $loan = Loan::factory()->create([
        'user_id' => $member->id,
        'loan_product_id' => LoanProduct::factory()->create(['is_active' => true])->id,
        'principal_amount' => 12000,
        'interest_rate' => 10,
        'tenure_months' => 12,
        'total_interest' => 1200,
        'total_payable' => 13200,
        'balance' => 13200,
        'status' => 'active',
    ]);

    $instalment = $loan->repayments()->create([
        'amount' => 1100,
        'principal_portion' => 1000,
        'interest_portion' => 100,
        'due_date' => now()->addMonth(),
        'status' => 'pending',
    ]);

    $upload = sec16TsccUpload();
    $row = $upload->rows()->create([
        'ippis_no' => '90031',
        'name' => $member->name,
        'amount' => 1100,
        'status' => 'pending',
    ]);

    (new ProcessTsccUpload($upload))->handle();

    $instalment->refresh();
    $journal = JournalEntry::where('idempotency_key', 'loan.repayment:'.$instalment->id)->firstOrFail();

    expect($instalment->status)->toBe('paid')
        ->and(LoanRepayment::count())->toBe(1)
        ->and((float) $loan->fresh()->balance)->toBe(12100.0)
        ->and((string) $journal->lines->firstWhere('type', 'credit')?->amount)->toBe('1000.0000')
        ->and((float) $journal->lines->sum(fn ($line) => $line->type === 'credit' ? (float) $line->amount : 0))->toBe(1100.0);
});

it('queues processing on approval and creates members with unique random passwords', function () {
    sec16DefaultPlan();
    Storage::fake('local');
    Queue::fake();

    $admin = sec16Admin();

    $file = UploadedFile::fake()->createWithContent(
        'tsca.csv',
        "ippis_no,name,amount\n90040,Ada Lovelace,5000\n90041,Alan Turing,7000"
    );

    $this->actingAs($admin, 'admin')->post(route('admin.uploads.tsca.store'), [
        'month' => 'January',
        'year' => 2026,
        'file' => $file,
    ])->assertRedirect();

    $upload = TscaUpload::firstOrFail();

    $this->actingAs($admin, 'admin')->post(route('admin.uploads.tsca.approve', $upload->id));

    Queue::assertPushed(ProcessTscaUpload::class);

    // The queue is faked, so run the job directly the way a worker would.
    (new ProcessTscaUpload($upload->fresh()))->handle();

    $ada = User::where('ippis_no', '90040')->firstOrFail();
    $alan = User::where('ippis_no', '90041')->firstOrFail();

    expect($ada->type)->toBe('member')
        ->and($alan->type)->toBe('member')
        ->and($ada->requires_password_change)->toBeTrue()
        ->and($alan->requires_password_change)->toBeTrue()
        ->and($ada->password)->not->toBe($alan->password)
        ->and(Hash::check('Master1234', $ada->password))->toBeFalse()
        ->and(Hash::check('Master1234', $alan->password))->toBeFalse();
});
