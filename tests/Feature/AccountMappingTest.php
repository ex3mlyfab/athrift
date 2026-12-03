<?php

use App\Accounting\AccountMappingResolver;
use App\Accounting\Exceptions\NonPostableAccountException;
use App\Accounting\Exceptions\UnmappedPurposeException;
use App\Models\AccountMapping;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

dataset('account purposes', [
    ['cash.bank', '1000'],
    ['cash.petty', '1100'],
    ['receivable.members', '1200'],
    ['loan.receivable', '1300'],
    ['inventory', '1400'],
    ['tax.input_vat', '1150'],
    ['advance.suppliers', '1500'],
    ['payable.suppliers', '2000'],
    ['savings.control', '2100'],
    ['revenue.advance', '2200'],
    ['dividend.payable', '2300'],
    ['payable.members', '2400'],
    ['dividend.wht_payable', '2500'],
    ['tax.supplier_wht_payable', '2600'],
    ['equity.share_capital', '3000'],
    ['equity.retained', '3100'],
    ['equity.reserve', '3200'],
    ['revenue.loan_interest', '4000'],
    ['revenue.fees', '4100'],
    ['revenue.fines', '4200'],
    ['revenue.sales', '4300'],
    ['revenue.investment', '4400'],
    ['revenue.inventory_adjustment', '4500'],
    ['expense.admin', '5000'],
    ['expense.bank_charges', '5100'],
    ['expense.interest', '5200'],
    ['expense.cogs', '5300'],
    ['expense.bad_debt', '5400'],
    ['expense.software', '5500'],
    ['expense.inventory_shrinkage', '5600'],
    ['expense.purchase_variance', '5700'],
]);

beforeEach(function () {
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);
});

it('maps every accounting purpose to its canonical postable account', function (string $purpose, string $code) {
    $account = app(AccountMappingResolver::class)->resolve($purpose);

    expect($account->code)->toBe($code)
        ->and($account->is_active)->toBeTrue()
        ->and($account->is_postable)->toBeTrue();
})->with('account purposes');

it('resolves the purpose for an account', function () {
    $resolver = app(AccountMappingResolver::class);
    $cash = $resolver->resolve('cash.bank');

    expect($resolver->purposeForAccount($cash->id))->toBe('cash.bank');
});

it('fails closed for an unmapped purpose', function () {
    expect(fn () => (new AccountMappingResolver)->resolve('purpose.not_seeded'))
        ->toThrow(UnmappedPurposeException::class);

    expect(AccountMapping::where('purpose', 'purpose.not_seeded')->exists())->toBeFalse();
});

it('refuses to resolve an inactive or control account', function () {
    $mapping = AccountMapping::where('purpose', 'cash.bank')->firstOrFail();

    $mapping->account->update(['is_postable' => false]);

    expect(fn () => (new AccountMappingResolver)->resolve('cash.bank'))
        ->toThrow(NonPostableAccountException::class);

    $mapping->account->update(['is_postable' => true, 'is_active' => false]);

    expect(fn () => (new AccountMappingResolver)->resolve('cash.bank'))
        ->toThrow(NonPostableAccountException::class);
});

it('seeds every purpose from the database seeder', function () {
    $this->seed(DatabaseSeeder::class);

    expect(AccountMapping::count())->toBe(32)
        ->and(AccountMapping::query()->whereDoesntHave('account')->count())->toBe(0);
});
