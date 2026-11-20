<?php

use App\Models\LoanRepayment;
use App\Models\Role;
use App\Models\TsccUpload;
use App\Models\TsccUploadRow;
use App\Models\User;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RbacSeeder::class);
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);
});

it('uploads and processes a TSCC repayment file end to end', function () {
    $admin = User::where('email', 'admin@athrift.local')->firstOrFail();

    Storage::fake('local');

    $file = UploadedFile::fake()->createWithContent(
        'tscc.csv',
        "ippis_no,name,amount\n12345,John Doe,5000\n67890,Jane Smith,7000"
    );

    $response = $this->actingAs($admin, 'admin')->post(route('admin.uploads.tscc.store'), [
        'month' => 'January',
        'year' => 2026,
        'file' => $file,
    ]);

    $response->assertRedirect();

    expect(TsccUpload::count())->toBe(1)
        ->and(TsccUpload::first()->status)->toBe('pending')
        ->and(TsccUploadRow::count())->toBe(2);

    $this->assertDatabaseHas('tscc_upload_rows', [
        'ippis_no' => '12345',
        'name' => 'John Doe',
        'amount' => 5000,
    ]);

    $upload = TsccUpload::first();

    // Approval dispatches ProcessTsccUpload, which runs synchronously in tests.
    $this->actingAs($admin, 'admin')->post(route('admin.uploads.tscc.approve', $upload->id));

    $upload->refresh();

    expect($upload->status)->toBe('completed')
        ->and($upload->approver_id)->toBe($admin->id);

    // New members are created from the uploaded rows.
    $john = User::where('ippis_no', '12345')->first();
    expect($john)->not->toBeNull()
        ->and($john->first_name)->toBe('John')
        ->and($john->last_name)->toBe('Doe');

    // A TSCC repayment is recorded for each processed row.
    expect(LoanRepayment::where('payment_method', 'TSCC Upload')->count())->toBe(2)
        ->and(TsccUploadRow::where('status', 'processed')->count())->toBe(2);

    Storage::disk('local')->assertExists('tscc_uploads');
});

it('denies access to TSCC uploads to users without the uploads.tscc.manage permission', function () {
    $officer = User::factory()->admin()->create();
    $officer->roles()->attach(Role::where('name', 'loan_officer')->first());

    expect($officer->hasPermission('uploads.tscc.manage'))->toBeFalse();

    $this->actingAs($officer, 'admin')
        ->get(route('admin.uploads.tscc.index'))
        ->assertForbidden();
});

it('grants access to TSCC uploads to users holding the uploads.tscc.manage permission', function () {
    $admin = User::where('email', 'admin@athrift.local')->firstOrFail();

    expect($admin->hasPermission('uploads.tscc.manage'))->toBeTrue();

    $this->actingAs($admin, 'admin')
        ->get(route('admin.uploads.tscc.index'))
        ->assertOk();
});
