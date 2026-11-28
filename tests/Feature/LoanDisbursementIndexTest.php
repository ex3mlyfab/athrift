<?php

declare(strict_types=1);

use App\Models\Loan;
use App\Models\LoanDisbursement;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function ldAdminWith(array $permissions): User
{
    $admin = User::factory()->admin()->create();

    $role = Role::create([
        'name' => 'ld_'.Str::lower(Str::random(10)),
        'label' => 'Loan disbursement test role',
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

it('gates the disbursement index on loans.disbursements.view', function () {
    $this->actingAs(User::factory()->admin()->create(), 'admin')
        ->get(route('admin.loans.disbursements.index'))
        ->assertForbidden();

    $admin = ldAdminWith(['loans.disbursements.view']);

    $this->actingAs($admin, 'admin')
        ->get(route('admin.loans.disbursements.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/loans/disbursements')
            ->has('disbursements.data')
            ->where('can.export', false)
        );
});

it('filters, sorts and paginates the disbursement index', function () {
    $admin = ldAdminWith(['loans.disbursements.view', 'loans.disbursements.export']);

    $prepared = LoanDisbursement::factory()->create([
        'reference' => 'LD-PREPARED-ONE',
        'bank_name' => 'Zenith Bank',
        'net_amount' => 9000,
        'prepared_at' => now()->subDays(2),
    ]);

    LoanDisbursement::factory()->completed()->create([
        'reference' => 'LD-COMPLETED-ONE',
        'bank_name' => 'Access Bank',
        'net_amount' => 5000,
        'prepared_at' => now()->subDay(),
    ]);

    $this->actingAs($admin, 'admin')
        ->get(route('admin.loans.disbursements.index', [
            'search' => 'Zenith',
            'status' => 'prepared',
            'sortField' => 'net_amount',
            'sortDirection' => 'asc',
            'perPage' => 500,
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('disbursements.data', 1)
            ->where('disbursements.data.0.reference', $prepared->reference)
            ->where('disbursements.per_page', 100)
            ->where('filters.status', 'prepared')
            ->where('can.export', true)
        );
});

it('exports a filtered CSV with formula-injection escaping', function () {
    $admin = ldAdminWith(['loans.disbursements.view', 'loans.disbursements.export']);

    $loan = Loan::factory()->create([
        'loan_type' => 'cash',
        'interest_upfront' => true,
        'principal_amount' => 12000,
        'total_interest' => 1200,
        'payout_account_name' => '=HYPERLINK("http://evil.test")',
    ]);

    LoanDisbursement::factory()->create([
        'loan_id' => $loan->id,
        'reference' => 'LD-EXPORT-001',
        'account_name' => '=HYPERLINK("http://evil.test")',
    ]);

    $response = $this->actingAs($admin, 'admin')
        ->get(route('admin.loans.disbursements.export', ['status' => 'prepared']));

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('text/csv');

    $content = $response->streamedContent();

    expect($content)->toContain('LD-EXPORT-001')
        ->and($content)->toContain("'=HYPERLINK")
        ->and($content)->not->toContain(',=HYPERLINK');
});

it('forbids export without the export permission', function () {
    $admin = ldAdminWith(['loans.disbursements.view']);

    $this->actingAs($admin, 'admin')
        ->get(route('admin.loans.disbursements.export'))
        ->assertForbidden();
});

it('updates bank details only while the payout is prepared', function () {
    $admin = ldAdminWith(['loans.disbursements.view', 'loans.disburse']);
    $disbursement = LoanDisbursement::factory()->create();

    $this->actingAs($admin, 'admin')
        ->patch(route('admin.loans.disbursements.bank-details', $disbursement), [
            'bank_name' => 'First Bank',
            'account_name' => 'Corrected Name',
            'account_number' => '1234567890',
        ])
        ->assertSessionHasNoErrors();

    expect($disbursement->fresh())
        ->bank_name->toBe('First Bank')
        ->account_name->toBe('Corrected Name')
        ->account_number->toBe('1234567890');

    $completed = LoanDisbursement::factory()->completed()->create();

    $this->actingAs($admin, 'admin')
        ->patch(route('admin.loans.disbursements.bank-details', $completed), [
            'bank_name' => 'First Bank',
            'account_name' => 'Corrected Name',
            'account_number' => '1234567890',
        ])
        ->assertSessionHasErrors(['error']);
});

it('validates a ten-digit NUBAN when editing bank details', function () {
    $admin = ldAdminWith(['loans.disbursements.view', 'loans.disburse']);
    $disbursement = LoanDisbursement::factory()->create();

    $this->actingAs($admin, 'admin')
        ->patch(route('admin.loans.disbursements.bank-details', $disbursement), [
            'bank_name' => 'First Bank',
            'account_name' => 'Corrected Name',
            'account_number' => '123',
        ])
        ->assertSessionHasErrors(['account_number']);
});
