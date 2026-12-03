<?php

use App\Models\GoodsReceivedNote;
use App\Models\InventoryTransaction;
use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Role;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RbacSeeder::class);
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);
});

function sec07Admin(): User
{
    return User::where('email', 'admin@athrift.local')->firstOrFail();
}

/**
 * Authenticate only the admin guard. `actingAs($admin, 'admin')` would also make
 * `admin` the default guard, which masks `$request->user()` bugs in production.
 */
function sec07LoginAdmin(): User
{
    $admin = sec07Admin();

    app('auth')->guard('admin')->setUser($admin);

    return $admin;
}

function sec08LoginAdminWithRole(string $role): User
{
    $admin = User::factory()->admin()->create();
    $admin->roles()->attach(Role::where('name', $role)->firstOrFail());
    app('auth')->guard('admin')->setUser($admin);

    return $admin;
}

function sec07GrnPayload(Product $product): array
{
    return [
        'supplier_id' => Supplier::create(['name' => 'Acme Supplies', 'status' => 'active'])->id,
        'store_id' => Store::create(['name' => 'Main Store', 'is_active' => true])->id,
        'received_date' => today()->toDateString(),
        'notes' => 'January delivery',
        'items' => [
            [
                'product_id' => $product->id,
                'accepted_quantity' => 10,
                'rejected_quantity' => 0,
                'unit_cost' => '500.0000',
                'expiry_date' => '2027-01-15',
            ],
        ],
    ];
}

it('records the acting admin when a GRN is created and confirmed', function () {
    $admin = sec07LoginAdmin();
    $product = Product::factory()->create();

    expect(auth()->check())->toBeFalse();

    $this->post(route('admin.commerce.grn.store'), sec07GrnPayload($product))
        ->assertRedirect(route('admin.commerce.grn.index'));

    $grn = GoodsReceivedNote::firstOrFail();

    expect($grn->received_by_id)->toBe($admin->id)
        ->and($grn->confirmed_by_id)->toBeNull()
        ->and($grn->status)->toBe('draft');

    $checker = sec08LoginAdminWithRole('admin');
    $this->post(route('admin.commerce.grn.confirm', $grn->id))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $grn->refresh();

    expect($grn->status)->toBe('confirmed')
        ->and($grn->received_by_id)->toBe($admin->id)
        ->and($grn->confirmed_by_id)->toBe($checker->id)
        ->and(ProductBatch::where('supplier_id', $grn->supplier_id)->count())->toBe(1)
        ->and(InventoryTransaction::where('reference_id', $grn->id)->count())->toBe(1)
        ->and(JournalEntry::where('idempotency_key', 'grn.received:'.$grn->id)->count())->toBe(1);

    $journal = JournalEntry::where('idempotency_key', 'grn.received:'.$grn->id)->sole();

    expect($journal->transaction_date->toDateString())->toBe(today()->toDateString())
        ->and($journal->lines->pluck('supplier_id')->unique()->all())->toBe([$grn->supplier_id]);
});

it('lets an admin holding commerce.grn.confirm confirm another admins GRN', function () {
    sec07LoginAdmin();
    $product = Product::factory()->create();

    $this->post(route('admin.commerce.grn.store'), sec07GrnPayload($product))
        ->assertRedirect();

    $grn = GoodsReceivedNote::firstOrFail();
    $checker = sec08LoginAdminWithRole('admin');

    $this->post(route('admin.commerce.grn.confirm', $grn->id))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($grn->fresh()->status)->toBe('confirmed')
        ->and($grn->fresh()->confirmed_by_id)->toBe($checker->id);
});

it('forbids admins without commerce.grn.confirm from confirming a GRN', function () {
    $officer = sec08LoginAdminWithRole('loan_officer');

    $grn = GoodsReceivedNote::create([
        'supplier_id' => Supplier::create(['name' => 'Acme Supplies'])->id,
        'store_id' => Store::create(['name' => 'Main Store'])->id,
        'status' => 'received',
        'received_by_id' => $officer->id,
        'received_date' => now(),
    ]);

    $this->post(route('admin.commerce.grn.confirm', $grn->id))
        ->assertForbidden();

    expect($grn->fresh()->status)->toBe('received')
        ->and($grn->fresh()->confirmed_by_id)->toBeNull();
});
