<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->superAdmin = User::factory()->admin()->create();

    $role = Role::firstOrCreate(
        ['name' => 'super_admin'],
        ['label' => 'Super Admin', 'is_system' => true]
    );

    $perms = ['accounting.dashboard', 'accounting.journals.view', 'accounting.journals.create', 'accounting.petty-cash.view', 'accounting.bills.view', 'accounting.bills.create'];
    foreach ($perms as $p) {
        $perm = Permission::firstOrCreate(['name' => $p], ['label' => $p, 'module' => 'accounting']);
        $role->permissions()->syncWithoutDetaching([$perm->id]);
    }

    $role->users()->syncWithoutDetaching([$this->superAdmin->id]);

    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);

    $this->assetAcc = Account::where('code', '1000')->firstOrFail();
    $this->expenseAcc = Account::where('code', '5000')->firstOrFail();
    $this->pettyCashAcc = Account::where('code', '1100')->firstOrFail();
});

it('can view accounting dashboard', function () {
    $this->actingAs($this->superAdmin, 'admin')
        ->get(route('admin.accounting.dashboard'))
        ->assertOk();
});

it('can view journals index', function () {
    $this->actingAs($this->superAdmin, 'admin')
        ->get(route('admin.accounting.journals.index'))
        ->assertOk();
});

it('can create a journal entry with balanced debits and credits', function () {
    $this->actingAs($this->superAdmin, 'admin')
        ->post(route('admin.accounting.journals.store'), [
            'description' => 'Test entry',
            'transaction_date' => now()->toDateString(),
            'lines' => [
                ['account_id' => $this->assetAcc->id, 'type' => 'debit', 'amount' => '1000.00'],
                ['account_id' => $this->expenseAcc->id, 'type' => 'credit', 'amount' => '1000.00'],
            ],
        ])
        ->assertRedirect(route('admin.accounting.journals.index'));

    $this->assertDatabaseHas('journal_entries', ['description' => 'Test entry']);
    $this->assertDatabaseCount('ledger_lines', 2);
});

it('fails to create journal entry with unbalanced lines', function () {
    $this->actingAs($this->superAdmin, 'admin')
        ->post(route('admin.accounting.journals.store'), [
            'description' => 'Test entry 2',
            'transaction_date' => now()->toDateString(),
            'lines' => [
                ['account_id' => $this->assetAcc->id, 'type' => 'debit', 'amount' => '1000.00'],
                ['account_id' => $this->expenseAcc->id, 'type' => 'credit', 'amount' => '500.00'],
            ],
        ])
        ->assertSessionHasErrors(['lines']);
});

it('can view petty cash ledger', function () {
    $this->actingAs($this->superAdmin, 'admin')
        ->get(route('admin.accounting.petty-cash.index'))
        ->assertOk();
});

it('can create a bill', function () {
    $supplier = Supplier::create(['name' => 'Test Supplier', 'email' => 'supplier@test.com', 'phone' => '123456789']);

    $this->actingAs($this->superAdmin, 'admin')
        ->post(route('admin.accounting.bills.store'), [
            'supplier_id' => $supplier->id,
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(7)->toDateString(),
            'amount' => '5000.00',
            'purpose' => 'expense.admin',
            'notes' => 'Office Supplies',
        ])
        ->assertRedirect(route('admin.accounting.bills.index'));

    $this->assertDatabaseHas('invoices', [
        'supplier_id' => $supplier->id,
        'amount' => 5000,
        'notes' => 'Office Supplies',
    ]);
});
