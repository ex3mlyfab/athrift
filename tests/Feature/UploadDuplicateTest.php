<?php

use App\Jobs\ProcessTscaUpload;
use App\Jobs\ProcessTsccUpload;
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

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RbacSeeder::class);
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);
});

function dupAdmin(): User
{
    return User::where('email', 'admin@athrift.local')->firstOrFail();
}

function dupDefaultPlan(): SavingsPlan
{
    return SavingsPlan::create([
        'name' => 'Default Plan',
        'type' => 'regular',
        'is_default' => true,
    ]);
}

function dupTscaUpload(): TscaUpload
{
    $admin = dupAdmin();

    return TscaUpload::create([
        'month' => 'January',
        'year' => 2026,
        'file_path' => 'tsca_uploads/dup.csv',
        'uploader_id' => $admin->id,
        'status' => 'approved',
        'approver_id' => $admin->id,
    ]);
}

function dupTsccUpload(): TsccUpload
{
    $admin = dupAdmin();

    return TsccUpload::create([
        'month' => 'January',
        'year' => 2026,
        'file_path' => 'tscc_uploads/dup.csv',
        'uploader_id' => $admin->id,
        'status' => 'approved',
        'approver_id' => $admin->id,
    ]);
}

it('rejects a tsca file that lists the same ippis twice', function () {
    $file = UploadedFile::fake()->createWithContent(
        'tsca.csv',
        "ippis_no,name,amount\n90040,John Doe,5000\n90040,Jane Smith,7000",
    );

    $this->actingAs(dupAdmin(), 'admin')
        ->post(route('admin.uploads.tsca.store'), [
            'month' => 'January',
            'year' => 2026,
            'file' => $file,
        ])
        ->assertSessionHasErrors('file');

    expect(TscaUpload::count())->toBe(0)
        ->and(SavingsContribution::count())->toBe(0);
});

it('rejects a tscc file that lists the same ippis twice', function () {
    $file = UploadedFile::fake()->createWithContent(
        'tscc.csv',
        "ippis_no,name,amount\n90041,John Doe,5000\n90041,John Doe,5000",
    );

    $this->actingAs(dupAdmin(), 'admin')
        ->post(route('admin.uploads.tscc.store'), [
            'month' => 'January',
            'year' => 2026,
            'file' => $file,
        ])
        ->assertSessionHasErrors('file');

    expect(TsccUpload::count())->toBe(0)
        ->and(LoanRepayment::count())->toBe(0);
});

it('still accepts a tsca file whose ippis numbers are distinct', function () {
    dupDefaultPlan();

    $file = UploadedFile::fake()->createWithContent(
        'tsca.csv',
        "ippis_no,name,amount\n90042,John Doe,5000\n90043,Jane Smith,7000",
    );

    $this->actingAs(dupAdmin(), 'admin')
        ->post(route('admin.uploads.tsca.store'), [
            'month' => 'January',
            'year' => 2026,
            'file' => $file,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(TscaUpload::count())->toBe(1)
        ->and(TscaUpload::firstOrFail()->rows()->count())->toBe(2);
});

it('credits only once when a tsca upload already holds duplicate rows', function () {
    $plan = dupDefaultPlan();
    $upload = dupTscaUpload();

    $upload->rows()->create([
        'ippis_no' => '90044',
        'name' => 'Ada Lovelace',
        'amount' => 2500,
        'status' => 'pending',
    ]);

    $upload->rows()->create([
        'ippis_no' => '90044',
        'name' => 'Ada Lovelace',
        'amount' => 2500,
        'status' => 'pending',
    ]);

    (new ProcessTscaUpload($upload))->handle();

    $account = UserSavingsAccount::whereHas(
        'user',
        fn ($query) => $query->where('ippis_no', '90044'),
    )->firstOrFail();

    $rows = $upload->rows()->orderBy('created_at')->orderBy('id')->get();

    expect((float) $account->fresh()->balance)->toBe(2500.0)
        ->and(SavingsContribution::count())->toBe(1)
        ->and($rows[0]->status)->toBe('processed')
        ->and($rows[1]->status)->toBe('failed')
        ->and($rows[1]->error_message)->toContain('Duplicate IPPIS')
        ->and($account->savings_plan_id)->toBe($plan->id);
});

it('repays a loan only once when a tscc upload already holds duplicate rows', function () {
    $member = User::factory()->create([
        'ippis_no' => '90045',
        'type' => 'member',
        'status' => 'active',
    ]);

    $loan = Loan::factory()->create([
        'user_id' => $member->id,
        'loan_product_id' => LoanProduct::factory()->create(['is_active' => true])->id,
        'tenure_months' => 12,
        'total_payable' => 12000,
        'balance' => 10000,
        'status' => 'active',
    ]);

    $upload = dupTsccUpload();

    $upload->rows()->create([
        'ippis_no' => '90045',
        'name' => $member->name,
        'amount' => 1000,
        'status' => 'pending',
    ]);

    $upload->rows()->create([
        'ippis_no' => '90045',
        'name' => $member->name,
        'amount' => 1000,
        'status' => 'pending',
    ]);

    (new ProcessTsccUpload($upload))->handle();

    $rows = $upload->rows()->orderBy('created_at')->orderBy('id')->get();

    expect(LoanRepayment::count())->toBe(1)
        ->and((float) $loan->fresh()->balance)->toBe(9000.0)
        ->and($rows[0]->status)->toBe('processed')
        ->and($rows[1]->status)->toBe('failed')
        ->and($rows[1]->error_message)->toContain('Duplicate IPPIS');
});
