<?php

use App\Jobs\ProcessTscaUpload;
use App\Jobs\ProcessTsccUpload;
use App\Models\SavingsPlan;
use App\Models\TscaUpload;
use App\Models\TscaUploadRow;
use App\Models\TsccUpload;
use App\Models\TsccUploadRow;
use App\Models\User;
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
    Storage::fake('local');
});

function sec06Admin(): User
{
    return User::where('email', 'admin@athrift.local')->firstOrFail();
}

function sec06Csv(int $dataRows): string
{
    $lines = ['ippis_no,name,amount'];

    for ($i = 1; $i <= $dataRows; $i++) {
        $lines[] = sprintf('IP%06d,Member %d,1000', $i, $i);
    }

    return implode("\n", $lines);
}

it('rejects uploads whose contents are not a spreadsheet', function (string $route, string $model) {
    // A real PNG renamed to .csv: content sniffing must reject it. A temp file
    // is used because UploadedFile::fake() reports its declared MIME instead of
    // sniffing the bytes.
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'sec06-disguised.csv';
    file_put_contents($path, $png);
    $file = new UploadedFile($path, 'disguised.csv', 'text/csv', null, true);

    $response = $this->actingAs(sec06Admin(), 'admin')->post(route($route), [
        'month' => 'January',
        'year' => 2026,
        'file' => $file,
    ]);

    @unlink($path);

    $response->assertSessionHasErrors('file');

    expect($model::count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBeEmpty();
})->with([
    'tsca' => ['admin.uploads.tsca.store', TscaUpload::class],
    'tscc' => ['admin.uploads.tscc.store', TsccUpload::class],
]);

it('rejects files larger than five megabytes', function () {
    $file = UploadedFile::fake()->create('big.csv', 6000, 'text/csv');

    $response = $this->actingAs(sec06Admin(), 'admin')->post(route('admin.uploads.tsca.store'), [
        'month' => 'January',
        'year' => 2026,
        'file' => $file,
    ]);

    $response->assertSessionHasErrors('file');

    expect(TscaUpload::count())->toBe(0);
});

it('rejects spreadsheets with more than 5000 data rows before storing anything', function () {
    $file = UploadedFile::fake()->createWithContent('oversized.csv', sec06Csv(5001));

    $response = $this->actingAs(sec06Admin(), 'admin')->post(route('admin.uploads.tscc.store'), [
        'month' => 'January',
        'year' => 2026,
        'file' => $file,
    ]);

    $response->assertSessionHasErrors([
        'file' => 'The spreadsheet has more than 5000 rows. Split it into smaller files.',
    ]);

    expect(TsccUpload::count())->toBe(0)
        ->and(TsccUploadRow::count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBeEmpty();
});

it('forbids admins without the upload capability from posting a file', function () {
    $officer = User::factory()->admin()->create();
    $file = UploadedFile::fake()->createWithContent('tsca.csv', sec06Csv(1));

    $this->actingAs($officer, 'admin')
        ->post(route('admin.uploads.tsca.store'), [
            'month' => 'January',
            'year' => 2026,
            'file' => $file,
        ])
        ->assertForbidden();

    expect(TscaUpload::count())->toBe(0);
});

it('stores rows and defers processing until approval', function (string $route, string $approveRoute, string $model, string $rowModel, string $job) {
    Queue::fake();

    $admin = sec06Admin();
    $file = UploadedFile::fake()->createWithContent('upload.csv', sec06Csv(2));

    $response = $this->actingAs($admin, 'admin')
        ->post(route($route), [
            'month' => 'January',
            'year' => 2026,
            'file' => $file,
        ]);

    $response->assertRedirect()->assertSessionHasNoErrors();

    $upload = $model::firstOrFail();

    expect($upload->status)->toBe('pending')
        ->and($upload->uploader_id)->toBe($admin->id)
        ->and($rowModel::count())->toBe(2)
        ->and(Storage::disk('local')->allFiles())->toHaveCount(1);

    Queue::assertNothingPushed();

    $this->actingAs($admin, 'admin')->post(route($approveRoute, $upload->id));

    expect($upload->fresh()->status)->toBe('approved')
        ->and($upload->fresh()->approver_id)->toBe($admin->id);
    Queue::assertPushed($job);
})->with([
    'tsca' => [
        'admin.uploads.tsca.store',
        'admin.uploads.tsca.approve',
        TscaUpload::class,
        TscaUploadRow::class,
        ProcessTscaUpload::class,
    ],
    'tscc' => [
        'admin.uploads.tscc.store',
        'admin.uploads.tscc.approve',
        TsccUpload::class,
        TsccUploadRow::class,
        ProcessTsccUpload::class,
    ],
]);

it('assigns a random first-login password to members created by a tsca upload', function () {
    SavingsPlan::create([
        'name' => 'Default Plan',
        'type' => 'regular',
        'is_default' => true,
    ]);

    $upload = TscaUpload::create([
        'month' => 'January',
        'year' => 2026,
        'file_path' => 'tsca_uploads/seed.csv',
        'uploader_id' => sec06Admin()->id,
        'status' => 'approved',
    ]);

    $upload->rows()->create([
        'ippis_no' => '90001',
        'name' => 'Ada Lovelace',
        'amount' => 5000,
        'status' => 'pending',
    ]);

    (new ProcessTscaUpload($upload))->handle();

    $user = User::where('ippis_no', '90001')->firstOrFail();

    expect($user->requires_password_change)->toBeTrue()
        ->and(Hash::check('Master1234', $user->password))->toBeFalse()
        ->and($upload->fresh()->status)->toBe('completed');
});

it('assigns a random first-login password to members created by a tscc upload', function () {
    $upload = TsccUpload::create([
        'month' => 'January',
        'year' => 2026,
        'file_path' => 'tscc_uploads/seed.csv',
        'uploader_id' => sec06Admin()->id,
        'status' => 'approved',
    ]);

    $upload->rows()->create([
        'ippis_no' => '90002',
        'name' => 'Grace Hopper',
        'amount' => 1500,
        'status' => 'pending',
    ]);

    (new ProcessTsccUpload($upload))->handle();

    $user = User::where('ippis_no', '90002')->firstOrFail();

    expect($user->requires_password_change)->toBeTrue()
        ->and(Hash::check('Master1234', $user->password))->toBeFalse()
        ->and($upload->fresh()->status)->toBe('completed');
});
