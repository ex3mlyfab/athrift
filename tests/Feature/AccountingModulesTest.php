<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Invoice;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->superAdmin = User::factory()->admin()->create();

    $role = Role::firstOrCreate(
        ['name' => 'super_admin'],
        ['label' => 'Super Admin', 'is_system' => true]
    );

    $perms = ['accounting.dashboard.view', 'accounting.journals.view', 'accounting.journals.manage', 'accounting.petty-cash.view', 'accounting.bills.view', 'accounting.bills.manage'];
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

it('can create a supplier bill draft without posting it', function () {
    $supplier = Supplier::create(['name' => 'Test Supplier', 'email' => 'supplier@test.com', 'phone' => '123456789']);

    $this->actingAs($this->superAdmin, 'admin')
        ->post(route('admin.accounting.bills.store'), [
            'idempotency_key' => (string) Str::uuid(),
            'supplier_id' => $supplier->id,
            'supplier_invoice_number' => 'TEST-SUPPLIER-001',
            'bill_type' => 'direct',
            'issue_date' => now()->toDateString(),
            'payment_terms_days' => 7,
            'purpose' => 'expense.admin',
            'notes' => 'Office Supplies',
            'items' => [[
                'description' => 'Office Supplies',
                'quantity' => 1,
                'unit_cost' => '5000.00',
                'tax_rate' => '0.0000',
                'tax_recoverable' => true,
                'additional_nonrecoverable_tax' => '0.0000',
                'freight' => '0.0000',
            ]],
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.accounting.bills.show', Invoice::sole()));

    $this->assertDatabaseHas('invoices', [
        'supplier_id' => $supplier->id,
        'amount' => 5000,
        'notes' => 'Office Supplies',
        'status' => 'draft',
        'bill_type' => 'direct',
    ]);
    $this->assertDatabaseCount('journal_entries', 0);
    $this->assertDatabaseCount('supplier_payables', 0);
});
