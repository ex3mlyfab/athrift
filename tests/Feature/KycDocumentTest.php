<?php

declare(strict_types=1);

use App\Models\MemberProfile;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function sec05KycPayload(array $overrides = []): array
{
    return array_merge([
        'date_of_birth' => '1990-01-01',
        'gender' => 'male',
        'residential_address' => '1 Test Street',
        'identification_type' => 'nin',
        'identification_number' => '12345678901',
        'identification_document' => UploadedFile::fake()->create('id.pdf', 100, 'application/pdf'),
        'next_of_kin_name' => 'Jane Doe',
        'next_of_kin_phone' => '08012345678',
        'department' => 'Finance',
        'position' => 'Officer',
        'cadre' => 'Officer',
        'level' => 'Level 8',
        'grade' => 'Grade I',
        'guarantors' => [
            ['name' => 'Guarantor One', 'department' => 'Finance', 'position' => 'Officer', 'telephone' => '08011111111'],
            ['name' => 'Guarantor Two', 'department' => 'Finance', 'position' => 'Officer', 'telephone' => '08022222222'],
            ['name' => 'Guarantor Three', 'department' => 'Finance', 'position' => 'Officer', 'telephone' => '08033333333'],
        ],
        'guarantors_document' => UploadedFile::fake()->create('guarantors.pdf', 100, 'application/pdf'),
    ], $overrides);
}

/**
 * @param  list<string>  $permissions
 */
function sec05AdminWith(array $permissions): User
{
    $admin = User::factory()->admin()->create();

    $role = Role::create([
        'name' => 'sec05_'.Str::lower(Str::random(10)),
        'label' => 'SEC-05 test role',
        'guard' => 'admin',
        'is_system' => false,
    ]);

    foreach ($permissions as $name) {
        $permission = Permission::firstOrCreate(
            ['name' => $name],
            ['module' => Str::before($name, '.'), 'label' => $name],
        );

        $role->permissions()->syncWithoutDetaching([$permission->id]);
    }

    $admin->roles()->attach($role->id, ['assigned_at' => now()]);
    $admin->load('roles.permissions');

    return $admin;
}

it('stores uploaded KYC documents on the private disk only', function () {
    Storage::fake('kyc');
    Storage::fake('public');

    $member = User::factory()->create();

    $this->actingAs($member)
        ->post(route('portal.kyc.update'), sec05KycPayload())
        ->assertRedirect(route('portal.dashboard'));

    $profile = MemberProfile::where('user_id', $member->id)->sole();

    expect($profile->identification_document_path)->not->toBeNull()
        ->and($profile->guarantors_document_path)->not->toBeNull();

    Storage::disk('kyc')->assertExists($profile->identification_document_path);
    Storage::disk('kyc')->assertExists($profile->guarantors_document_path);
    Storage::disk('public')->assertMissing($profile->identification_document_path);
    Storage::disk('public')->assertMissing($profile->guarantors_document_path);
});

it('does not expose KYC documents through the public storage path', function () {
    Storage::fake('kyc');
    Storage::fake('public');

    $member = User::factory()->create();

    $this->actingAs($member)->post(route('portal.kyc.update'), sec05KycPayload());

    $path = MemberProfile::where('user_id', $member->id)->sole()->identification_document_path;

    // Not 200: the private disk has no URL and the local-disk serve route refuses unsigned paths.
    expect($this->get('/storage/'.$path)->getStatusCode())->toBeIn([403, 404]);
});

it('keeps member documents away from other members and unprivileged admins', function () {
    Storage::fake('kyc');

    $member = User::factory()->create();
    $otherMember = User::factory()->create();

    MemberProfile::create([
        'user_id' => $member->id,
        'kyc_status' => 'submitted',
        'identification_document_path' => 'kyc-documents/id.pdf',
    ]);

    Storage::disk('kyc')->put('kyc-documents/id.pdf', 'identity-document');

    $this->actingAs($otherMember)
        ->get(route('admin.members.documents.show', ['member' => $member, 'type' => 'identification']))
        ->assertRedirect(route('admin.login'));

    $viewer = sec05AdminWith(['members.view']);

    $this->actingAs($viewer, 'admin')
        ->get(route('admin.members.documents.show', ['member' => $member, 'type' => 'identification']))
        ->assertForbidden();
});

it('streams the document to an admin holding members.kyc.verify', function () {
    Storage::fake('kyc');

    $member = User::factory()->create();

    MemberProfile::create([
        'user_id' => $member->id,
        'kyc_status' => 'submitted',
        'identification_document_path' => 'kyc-documents/id.pdf',
    ]);

    Storage::disk('kyc')->put('kyc-documents/id.pdf', 'identity-document');

    $admin = sec05AdminWith(['members.view', 'members.kyc.verify']);

    $response = $this->actingAs($admin, 'admin')
        ->get(route('admin.members.documents.show', ['member' => $member, 'type' => 'identification']))
        ->assertOk();

    expect($response->streamedContent())->toBe('identity-document');
});

it('never sends KYC paths to the admin but exposes gated download routes', function () {
    Storage::fake('kyc');

    $member = User::factory()->create();

    MemberProfile::create([
        'user_id' => $member->id,
        'kyc_status' => 'submitted',
        'identification_document_path' => 'kyc-documents/id.pdf',
        'guarantors_document_path' => 'kyc-guarantors/guarantors.pdf',
    ]);

    $admin = sec05AdminWith(['members.view']);

    $this->actingAs($admin, 'admin')
        ->get(route('admin.members.show', $member))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->missing('member.profile.identification_document_path')
            ->missing('member.profile.guarantors_document_path')
            ->where('documents.identification', route('admin.members.documents.show', ['member' => $member, 'type' => 'identification']))
            ->where('documents.guarantors', route('admin.members.documents.show', ['member' => $member, 'type' => 'guarantors'])));
});

it('hides stored document paths from the member KYC screen', function () {
    $member = User::factory()->create();

    MemberProfile::create([
        'user_id' => $member->id,
        'kyc_status' => 'submitted',
        'identification_document_path' => 'kyc-documents/id.pdf',
        'guarantors_document_path' => 'kyc-guarantors/guarantors.pdf',
    ]);

    $this->actingAs($member)
        ->get(route('portal.kyc.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->missing('profile.identification_document_path')
            ->missing('profile.guarantors_document_path'));
});

it('moves legacy public documents onto the private disk', function () {
    Storage::fake('public');
    Storage::fake('kyc');

    $member = User::factory()->create();

    $profile = MemberProfile::create([
        'user_id' => $member->id,
        'kyc_status' => 'submitted',
        'identification_document_path' => 'kyc-documents/legacy.pdf',
    ]);

    Storage::disk('public')->put('kyc-documents/legacy.pdf', 'legacy-document');

    $this->artisan('athrift:kyc:privatise')->assertSuccessful();

    Storage::disk('kyc')->assertExists('kyc-documents/legacy.pdf');
    Storage::disk('public')->assertMissing('kyc-documents/legacy.pdf');

    expect(Storage::disk('kyc')->get('kyc-documents/legacy.pdf'))->toBe('legacy-document')
        ->and($profile->fresh()->identification_document_path)->toBe('kyc-documents/legacy.pdf');
});

it('supports a dry run of the privatisation command', function () {
    Storage::fake('public');
    Storage::fake('kyc');

    $member = User::factory()->create();

    MemberProfile::create([
        'user_id' => $member->id,
        'kyc_status' => 'submitted',
        'identification_document_path' => 'kyc-documents/legacy.pdf',
    ]);

    Storage::disk('public')->put('kyc-documents/legacy.pdf', 'legacy-document');

    $this->artisan('athrift:kyc:privatise', ['--dry-run' => true])->assertSuccessful();

    Storage::disk('public')->assertExists('kyc-documents/legacy.pdf');
    Storage::disk('kyc')->assertMissing('kyc-documents/legacy.pdf');
});
