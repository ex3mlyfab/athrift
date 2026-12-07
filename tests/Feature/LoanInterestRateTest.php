<?php

declare(strict_types=1);

use App\Enums\BatchStatus;
use App\Models\CooperativeSetting;
use App\Models\Executive;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SavingsPlan;
use App\Models\User;
use App\Models\UserSavingsAccount;
use App\Services\LoanInterestRateResolver;
use Database\Seeders\RbacSeeder;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function lireSetRate(string $key, string|float|null $value): void
{
    CooperativeSetting::updateOrCreate(['key' => $key], ['value' => $value]);
}

function lireMember(float $savings = 1000000): User
{
    $member = User::factory()->create(['type' => 'member', 'status' => 'active']);

    $plan = SavingsPlan::firstOrCreate(
        ['name' => 'Rate Test Savings'],
        ['interest_rate' => 0, 'minimum_balance' => 0, 'type' => 'regular'],
    );

    UserSavingsAccount::create([
        'user_id' => $member->id,
        'savings_plan_id' => $plan->id,
        'balance' => $savings,
        'status' => 'active',
    ]);

    return $member;
}

function lireLoanProduct(float $productRate = 10): LoanProduct
{
    return LoanProduct::factory()->create([
        'type' => 'cash',
        'interest_rate' => $productRate,
        'processing_fee' => 0,
        'max_tenure_months' => 12,
        'max_amount' => null,
        'is_active' => true,
    ]);
}

function lirePermAdmin(array $permissions): User
{
    $admin = User::factory()->admin()->create();

    $role = Role::create([
        'name' => 'lire_'.Str::lower(Str::random(10)),
        'label' => 'Rate test role',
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

it('resolves executive then member then product rates', function () {
    $resolver = app(LoanInterestRateResolver::class);
    $product = lireLoanProduct(10);
    $member = User::factory()->create(['type' => 'member']);
    $executive = User::factory()->create(['type' => 'member']);

    Executive::factory()->create([
        'user_id' => $executive->id,
        'status' => Executive::STATUS_ACTIVE,
        'term_start_date' => today()->subMonth(),
        'term_end_date' => today()->addMonth(),
    ]);

    lireSetRate('loans.member_interest_rate', '4');

    expect($resolver->resolve($member, $product))
        ->toMatchArray(['rate' => '4', 'category' => LoanInterestRateResolver::CATEGORY_MEMBER]);

    lireSetRate('loans.executive_interest_rate', '2');

    expect($resolver->resolve($executive, $product))
        ->toMatchArray(['rate' => '2', 'category' => LoanInterestRateResolver::CATEGORY_EXECUTIVE]);

    lireSetRate('loans.executive_interest_rate', null);

    expect($resolver->resolve($executive, $product))
        ->toMatchArray(['rate' => '4', 'category' => LoanInterestRateResolver::CATEGORY_MEMBER]);

    lireSetRate('loans.member_interest_rate', null);

    expect($resolver->resolve($member, $product))
        ->toMatchArray(['rate' => '10.00', 'category' => LoanInterestRateResolver::CATEGORY_PRODUCT]);
});

it('gives expired executives the member rate', function () {
    $resolver = app(LoanInterestRateResolver::class);
    $product = lireLoanProduct(10);
    $member = User::factory()->create(['type' => 'member']);

    Executive::factory()->create([
        'user_id' => $member->id,
        'status' => Executive::STATUS_ACTIVE,
        'term_start_date' => today()->subMonths(2),
        'term_end_date' => today()->subDay(),
    ]);

    lireSetRate('loans.member_interest_rate', '4');
    lireSetRate('loans.executive_interest_rate', '2');

    expect($resolver->resolve($member, $product))
        ->toMatchArray(['rate' => '4', 'category' => LoanInterestRateResolver::CATEGORY_MEMBER]);
});

it('stores the executive rate on a portal cash application', function () {
    $member = lireMember();
    $product = lireLoanProduct(10);

    Executive::factory()->create([
        'user_id' => $member->id,
        'status' => Executive::STATUS_ACTIVE,
        'term_start_date' => today()->subMonth(),
        'term_end_date' => today()->addMonth(),
    ]);

    lireSetRate('loans.member_interest_rate', '4');
    lireSetRate('loans.executive_interest_rate', '2');

    $this->actingAs($member)->get('/portal/loans')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('products.0.effective_interest_rate', '2')
            ->where('products.0.interest_rate_category', 'executive')
        );

    $this->actingAs($member)->post('/portal/loans', [
        'loan_product_id' => $product->id,
        'principal_amount' => 12000,
        'tenure_months' => 12,
        'payout_bank_name' => 'GTBank',
        'payout_account_name' => 'Executive Member',
        'payout_account_number' => '0123456789',
        'guarantor_ids' => User::factory()->count(2)->create([
            'type' => 'member',
            'status' => 'active',
        ])->modelKeys(),
    ])->assertSessionHasNoErrors();

    $loan = Loan::sole();

    expect((float) $loan->interest_rate)->toBe(2.0)
        ->and($loan->interest_rate_category)->toBe('executive')
        ->and((float) $loan->total_interest)->toBe(240.0)
        ->and((float) $loan->total_payable)->toBe(12240.0);
});

it('applies the member rate to itemized loans without upfront netting', function () {
    $member = lireMember();
    $product = lireLoanProduct(10);
    $product->update(['type' => 'itemized', 'max_amount' => null]);
    $catalogProduct = Product::factory()->create([
        'price' => 2000,
        'is_active' => true,
        'loan_eligible' => true,
        'is_inventory_tracked' => false,
    ]);

    lireSetRate('loans.member_interest_rate', '4');

    $this->actingAs($member)->post('/portal/loans', [
        'loan_product_id' => $product->id,
        'tenure_months' => 2,
        'idempotency_key' => '1700000000000-fallback-key',
        'items' => [
            ['product_id' => $catalogProduct->id, 'quantity' => 2],
        ],
    ])->assertSessionHasNoErrors();

    $loan = Loan::sole();
    $sale = Sale::sole();

    expect((float) $loan->interest_rate)->toBe(4.0)
        ->and($loan->interest_rate_category)->toBe('member')
        ->and($loan->interest_upfront)->toBeFalse()
        ->and((float) $loan->principal_amount)->toBe(4000.0)
        ->and((float) $loan->total_interest)->toBe(160.0)
        ->and((float) $loan->total_payable)->toBe(4160.0)
        ->and($sale->loan_id)->toBe($loan->id)
        ->and($sale->fulfilment_type)->toBe('pickup');
});

it('uses the resolved rate for CSV imports', function () {
    $this->withoutMiddleware(Authorize::class);

    $admin = User::factory()->admin()->create();
    $member = lireMember();
    $product = lireLoanProduct(10);

    lireSetRate('loans.member_interest_rate', '4');

    $csv = "Email,Product,Amount,Tenure\n{$member->email},\"{$product->name}\",12000,12\n";

    $this->actingAs($admin, 'admin')
        ->post(route('admin.loans.import'), [
            'file' => UploadedFile::fake()->createWithContent('loans.csv', $csv),
        ])
        ->assertSessionHasNoErrors();

    $loan = Loan::sole();

    expect((float) $loan->interest_rate)->toBe(4.0)
        ->and($loan->interest_rate_category)->toBe('member')
        ->and($loan->interest_upfront)->toBeFalse()
        ->and((float) $loan->total_interest)->toBe(480.0);
});

it('uses the resolved rate for POS loan sales', function () {
    $this->seed(RbacSeeder::class);
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);

    $admin = User::factory()->admin()->create();
    $admin->roles()->attach(Role::where('name', 'admin')->firstOrFail());
    app('auth')->guard('admin')->setUser($admin);

    $member = lireMember(10000);
    $loanProduct = LoanProduct::factory()->create([
        'type' => 'itemized',
        'interest_rate' => 10,
        'max_tenure_months' => 12,
        'max_amount' => 50000,
        'is_active' => true,
    ]);

    $product = Product::factory()->create(['price' => 2000, 'is_active' => true, 'is_inventory_tracked' => true]);

    ProductBatch::create([
        'product_id' => $product->id,
        'quantity_received' => 10,
        'quantity_current' => 10,
        'unit_cost' => 1500,
        'status' => BatchStatus::Active,
    ]);

    lireSetRate('loans.member_interest_rate', '4');

    $this->post(route('admin.commerce.pos.checkout'), [
        'is_walk_in' => false,
        'member_id' => $member->id,
        'sale_type' => 'LOAN',
        'loan_product_id' => $loanProduct->id,
        'tenure_months' => 6,
        'items' => [
            ['product_id' => $product->id, 'quantity' => 2],
        ],
    ])->assertSessionHasNoErrors();

    $loan = Loan::sole();

    expect((float) $loan->interest_rate)->toBe(4.0)
        ->and($loan->interest_rate_category)->toBe('member')
        ->and((float) $loan->total_interest)->toBe(160.0);
});

it('validates and persists rate settings', function () {
    $admin = lirePermAdmin(['settings.view', 'settings.edit']);

    $this->actingAs($admin, 'admin')
        ->post(route('admin.settings.update'), [
            'member_interest_rate' => '101',
            'executive_interest_rate' => 'not-a-number',
        ])
        ->assertSessionHasErrors(['member_interest_rate', 'executive_interest_rate']);

    $this->actingAs($admin, 'admin')
        ->post(route('admin.settings.update'), [
            'member_interest_rate' => '4.5',
            'executive_interest_rate' => '2',
        ])
        ->assertSessionHasNoErrors();

    expect(CooperativeSetting::find('loans.member_interest_rate')?->value)->toBe('4.5')
        ->and(CooperativeSetting::find('loans.executive_interest_rate')?->value)->toBe('2');
});
