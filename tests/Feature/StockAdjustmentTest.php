<?php

use App\Enums\BatchStatus;
use App\Models\Account;
use App\Models\InventoryTransaction;
use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Role;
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

function mkt08Admin(): User
{
    $admin = User::factory()->admin()->create();
    $admin->roles()->attach(Role::where('name', 'admin')->firstOrFail());
    app('auth')->guard('admin')->setUser($admin);

    return $admin;
}

function mkt08Actor(string $role): User
{
    $user = User::factory()->admin()->create();
    $user->roles()->attach(Role::where('name', $role)->firstOrFail());
    app('auth')->guard('admin')->setUser($user);

    return $user;
}

/**
 * @param  array<int, array{quantity: int, unit_cost: float}>  $batches
 */
function mkt08Product(array $batches = [['quantity' => 5, 'unit_cost' => 1500.0]]): Product
{
    $product = Product::factory()->create([
        'price' => 2000,
        'is_inventory_tracked' => true,
    ]);

    foreach ($batches as $batch) {
        ProductBatch::create([
            'product_id' => $product->id,
            'quantity_received' => $batch['quantity'],
            'quantity_current' => $batch['quantity'],
            'unit_cost' => $batch['unit_cost'],
            'status' => BatchStatus::Active,
        ]);
    }

    return $product;
}

function mkt08Stock(Product $product): int
{
    return (int) $product->fresh()->batches()->sum('quantity_current');
}

function mkt08Line(JournalEntry $journal, string $code): float
{
    $accountId = Account::where('code', $code)->value('id');
    $line = $journal->lines->firstWhere('account_id', $accountId);

    return $line === null ? 0.0 : (float) $line->amount;
}

it('adjusts stock for permitted staff and blocks everyone else', function () {
    $product = mkt08Product();
    mkt08Admin();

    $this->post(route('admin.commerce.inventory.adjust'), [
        'product_id' => $product->id,
        'quantity' => 2,
        'reason' => 'count_correction',
    ])->assertSessionHasNoErrors();

    expect(mkt08Stock($product))->toBe(7);

    mkt08Actor('auditor');
    $this->post(route('admin.commerce.inventory.adjust'), [
        'product_id' => $product->id,
        'quantity' => 1,
        'reason' => 'count_correction',
    ])->assertForbidden();

    $outsider = User::factory()->admin()->create();
    app('auth')->guard('admin')->setUser($outsider);
    $this->post(route('admin.commerce.inventory.adjust'), [
        'product_id' => $product->id,
        'quantity' => 1,
        'reason' => 'count_correction',
    ])->assertForbidden();

    expect(mkt08Stock($product))->toBe(7);
});

it('posts an inventory gain when stock is increased', function () {
    $product = mkt08Product([['quantity' => 5, 'unit_cost' => 1500.0]]);
    $admin = mkt08Admin();

    $this->post(route('admin.commerce.inventory.adjust'), [
        'product_id' => $product->id,
        'quantity' => 3,
        'reason' => 'count_correction',
        'note' => 'Physical count found extra units',
        'unit_cost' => 1000,
    ])->assertSessionHasNoErrors();

    $transaction = InventoryTransaction::where('type', 'ADJUSTMENT')->sole();
    $journal = JournalEntry::where('idempotency_key', 'stock.adjustment:'.$transaction->id)->sole();

    expect(mkt08Stock($product))->toBe(8)
        ->and((int) $transaction->quantity)->toBe(3)
        ->and($transaction->reason)->toBe('count_correction')
        ->and($transaction->actor_id)->toBe($admin->id)
        ->and($transaction->notes)->toBe('Physical count found extra units')
        ->and($journal->lines)->toHaveCount(2)
        ->and(mkt08Line($journal, '1400'))->toBe(3000.0)
        ->and(mkt08Line($journal, '4500'))->toBe(3000.0);
});

it('posts weighted shrinkage and burns batches FIFO when stock is reduced', function () {
    $product = mkt08Product([
        ['quantity' => 2, 'unit_cost' => 1000.0],
        ['quantity' => 3, 'unit_cost' => 1500.0],
    ]);
    mkt08Admin();

    $this->post(route('admin.commerce.inventory.adjust'), [
        'product_id' => $product->id,
        'quantity' => -4,
        'reason' => 'damage',
    ])->assertSessionHasNoErrors();

    $product->refresh();
    $transaction = InventoryTransaction::where('type', 'ADJUSTMENT')->sole();
    $journal = JournalEntry::where('idempotency_key', 'stock.adjustment:'.$transaction->id)->sole();

    expect(mkt08Stock($product))->toBe(1)
        ->and((int) $transaction->quantity)->toBe(-4)
        ->and((float) $transaction->unit_cost)->toBe(1250.0)
        ->and($product->batches()->where('status', BatchStatus::Active->value)->sum('quantity_current'))->toBe(1)
        ->and(mkt08Line($journal, '5600'))->toBe(5000.0)
        ->and(mkt08Line($journal, '1400'))->toBe(5000.0);
});

it('refuses to take stock below zero', function () {
    $product = mkt08Product([['quantity' => 5, 'unit_cost' => 1500.0]]);
    mkt08Admin();

    $this->post(route('admin.commerce.inventory.adjust'), [
        'product_id' => $product->id,
        'quantity' => -6,
        'reason' => 'theft',
    ])->assertSessionHasErrors('stock');

    expect(mkt08Stock($product))->toBe(5)
        ->and(InventoryTransaction::where('type', 'ADJUSTMENT')->exists())->toBeFalse()
        ->and(JournalEntry::where('idempotency_key', 'like', 'stock.adjustment:%')->exists())->toBeFalse();
});

it('rejects zero quantities and untracked products', function () {
    $tracked = mkt08Product();
    $service = Product::factory()->create(['is_inventory_tracked' => false]);
    mkt08Admin();

    $this->post(route('admin.commerce.inventory.adjust'), [
        'product_id' => $tracked->id,
        'quantity' => 0,
        'reason' => 'count_correction',
    ])->assertSessionHasErrors('quantity');

    $this->post(route('admin.commerce.inventory.adjust'), [
        'product_id' => $service->id,
        'quantity' => 2,
        'reason' => 'count_correction',
    ])->assertSessionHasErrors('stock');

    expect(InventoryTransaction::where('type', 'ADJUSTMENT')->exists())->toBeFalse();
});

it('reconciles the inventory ledger with batch valuation after adjustments', function () {
    $product = mkt08Product([['quantity' => 5, 'unit_cost' => 1500.0]]);
    mkt08Admin();

    $valuation = fn (): float => (float) $product->fresh()->batches()
        ->get()
        ->sum(fn (ProductBatch $batch): float => (float) $batch->quantity_current * (float) $batch->unit_cost);

    $before = $valuation();

    $this->post(route('admin.commerce.inventory.adjust'), [
        'product_id' => $product->id,
        'quantity' => 3,
        'reason' => 'count_correction',
        'unit_cost' => 1000,
    ])->assertSessionHasNoErrors();

    $this->post(route('admin.commerce.inventory.adjust'), [
        'product_id' => $product->id,
        'quantity' => -2,
        'reason' => 'damage',
    ])->assertSessionHasNoErrors();

    $inventoryAccount = Account::where('code', '1400')->sole();

    $ledgerNet = (float) $inventoryAccount->ledgerLines()
        ->whereHas('journalEntry', fn ($query) => $query->onLedger())
        ->get()
        ->sum(fn ($line): float => $line->type === 'debit' ? (float) $line->amount : -(float) $line->amount);

    expect(round($valuation() - $before, 4))->toBe(round($ledgerNet, 4))
        ->and(mkt08Stock($product))->toBe(6);
});
