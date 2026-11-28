<?php

use App\Models\MemberProfile;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->admin = User::factory()->create(['type' => 'admin']);
    $role = Role::firstOrCreate(['name' => 'super_admin'], ['label' => 'Super Admin']);
    $this->admin->roles()->attach($role);

    $this->member = User::factory()->create(['type' => 'member']);
});

it('allows member to submit kyc details', function () {
    Storage::fake('kyc');

    $response = $this->actingAs($this->member)->post('/portal/kyc', [
        'date_of_birth' => '1990-01-01',
        'gender' => 'male',
        'residential_address' => '123 Fake Street',
        'identification_type' => 'nin',
        'identification_number' => '12345678901',
        'identification_document' => UploadedFile::fake()->image('id.jpg'),
        'next_of_kin_name' => 'John Doe',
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
    ]);

    $response->assertRedirect(route('portal.dashboard'));

    $profile = MemberProfile::where('user_id', $this->member->id)->first();
    expect($profile)->not->toBeNull();
    expect($profile->kyc_status)->toBe('submitted');
    expect($profile->identification_document_path)->not->toBeNull();
    Storage::disk('kyc')->assertExists($profile->identification_document_path);
});

it('allows admin to verify kyc', function () {
    $profile = MemberProfile::create([
        'user_id' => $this->member->id,
        'kyc_status' => 'submitted',
    ]);

    $response = $this->actingAs($this->admin, 'admin')->post("/admin/members/{$this->member->id}/kyc", [
        'status' => 'verified',
    ]);

    $response->assertSessionHasNoErrors();
    expect($profile->fresh()->kyc_status)->toBe('verified');
});
