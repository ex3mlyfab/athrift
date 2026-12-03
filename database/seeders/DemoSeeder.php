<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Accounting\JournalLine;
use App\Accounting\JournalPayload;
use App\Accounting\LedgerService;
use App\Commerce\OrderService;
use App\Enums\BatchStatus;
use App\Models\FiscalPeriod;
use App\Models\GoodsReceivedNote;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SavingsPlan;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use App\Models\UserSavingsAccount;
use App\Services\LoanDisbursementService;
use App\Services\SavingsService;
use Database\Seeders\Concerns\ReportsProgress;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Rich demo dataset for local development and testing.
 *
 * Never runs in production. All money movements go through the real services so
 * the ledger, subledgers, and reconciliation stay consistent.
 */
final class DemoSeeder extends Seeder
{
    use ReportsProgress;

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->consoleCommand()?->warn('DemoSeeder is disabled outside local/testing environments.');

            return;
        }

        $this->seedFiscalPeriod();

        $admin = User::where('email', config('seed.admin.email') ?? 'admin@athrift.local')->first()
            ?? User::factory()->admin()->create();

        $members = $this->seedMembers();
        $plans = $this->seedPlans();
        $accounts = $this->seedSavingsAccounts($members, $plans[0]);
        $this->seedSavingsDeposits($members, $accounts);

        $loanProducts = $this->seedLoanProducts();
        $this->seedLoans($members, $loanProducts, $admin);

        $stores = $this->seedStores($admin);
        $suppliers = $this->seedSuppliers();
        $products = $this->seedProducts();
        $this->seedBatches($products, $stores[0], $suppliers[0]);
        $this->seedGoodsReceivedNotes($products, $stores, $suppliers, $admin);

        $this->seedPosSales($members, $products, $loanProducts, $admin);
        $this->seedPortalOrders($members, $products);

        $this->consoleCommand()?->info('Demo data seeded: '.count($members).' members, '.count($products).' products, 10 POS sales, 5 portal orders.');
    }

    private function seedFiscalPeriod(): void
    {
        if (! FiscalPeriod::query()->open()->exists()) {
            $this->call(FiscalPeriodSeeder::class);
        }
    }

    /**
     * @return list<User>
     */
    private function seedMembers(): array
    {
        $role = Role::where('name', 'member')->first();
        $members = [];

        for ($i = 1; $i <= 20; $i++) {
            $member = User::firstOrCreate(
                ['email' => "demo.member{$i}@athrift.local"],
                [
                    'first_name' => 'Demo',
                    'last_name' => 'Member '.$i,
                    'password' => Hash::make('password'),
                    'type' => 'member',
                    'status' => 'active',
                    'email_verified_at' => now(),
                ],
            );

            if ($role !== null && ! $member->roles()->where('role_id', $role->id)->exists()) {
                $member->roles()->attach($role->id, ['assigned_at' => now()]);
            }

            $members[] = $member;
        }

        return $members;
    }

    /**
     * @return list<SavingsPlan>
     */
    private function seedPlans(): array
    {
        $definitions = [
            ['name' => 'Regular Savings', 'type' => 'regular', 'interest_rate' => 2.5, 'minimum_balance' => 1000],
            ['name' => 'Target Savings', 'type' => 'target', 'interest_rate' => 4.0, 'minimum_balance' => 5000],
            ['name' => 'Fixed Deposit', 'type' => 'fixed', 'interest_rate' => 7.5, 'minimum_balance' => 50000],
        ];

        return array_map(
            fn (array $definition): SavingsPlan => SavingsPlan::firstOrCreate(
                ['name' => $definition['name']],
                $definition,
            ),
            $definitions,
        );
    }

    /**
     * @param  list<User>  $members
     * @return list<UserSavingsAccount>
     */
    private function seedSavingsAccounts(array $members, SavingsPlan $plan): array
    {
        $accounts = [];

        foreach (array_slice($members, 0, 12) as $member) {
            $accounts[] = UserSavingsAccount::firstOrCreate(
                ['user_id' => $member->id, 'savings_plan_id' => $plan->id],
                ['status' => 'active', 'balance' => 0],
            );
        }

        return $accounts;
    }

    /**
     * @param  list<User>  $members
     * @param  list<UserSavingsAccount>  $accounts
     */
    private function seedSavingsDeposits(array $members, array $accounts): void
    {
        $service = app(SavingsService::class);

        foreach ($accounts as $index => $account) {
            if ($account->contributions()->exists()) {
                continue;
            }

            $amount = 10_000 + ($index * 2_500);
            $service->deposit($account->fresh(), $amount, 'demo:savings:'.$account->user_id, $members[$index]->id);
        }
    }

    /**
     * @return list<LoanProduct>
     */
    private function seedLoanProducts(): array
    {
        $definitions = [
            ['name' => 'Emergency Loan', 'interest_rate' => 8.0, 'max_tenure_months' => 6, 'max_amount' => 200_000],
            ['name' => 'Personal Loan', 'interest_rate' => 10.0, 'max_tenure_months' => 12, 'max_amount' => 500_000],
            ['name' => 'Salary Advance', 'interest_rate' => 9.5, 'max_tenure_months' => 6, 'max_amount' => 150_000],
            ['name' => 'Business Loan', 'interest_rate' => 12.0, 'max_tenure_months' => 24, 'max_amount' => 1_000_000],
            ['name' => 'Asset Finance', 'interest_rate' => 14.0, 'max_tenure_months' => 18, 'max_amount' => 750_000],
        ];

        return array_map(
            fn (array $definition): LoanProduct => LoanProduct::firstOrCreate(
                ['name' => $definition['name']],
                [...$definition, 'processing_fee' => 0, 'is_active' => true],
            ),
            $definitions,
        );
    }

    /**
     * @param  list<User>  $members
     * @param  list<LoanProduct>  $products
     */
    private function seedLoans(array $members, array $products, User $admin): void
    {
        foreach (array_slice($members, 0, 10) as $index => $member) {
            if (Loan::where('user_id', $member->id)->exists()) {
                continue;
            }

            $principal = 50_000 + ($index * 10_000);
            $rate = (float) $products[1]->interest_rate;
            $interest = round($principal * ($rate / 100), 2);
            $disbursed = $index < 6;

            $loan = Loan::create([
                'user_id' => $member->id,
                'loan_product_id' => $products[1]->id,
                'loan_type' => 'cash',
                'principal_amount' => $principal,
                'interest_rate' => $rate,
                'tenure_months' => 12,
                'total_interest' => $interest,
                'total_payable' => $principal + $interest,
                'balance' => $principal + $interest,
                'status' => $disbursed ? 'approved' : 'pending',
                'applied_at' => now()->subDays(20 - $index),
            ]);

            if ($disbursed) {
                app(LoanDisbursementService::class)->disburse($loan, $admin);
            }
        }
    }

    /**
     * @return list<Store>
     */
    private function seedStores(User $admin): array
    {
        return [
            Store::firstOrCreate(['name' => 'Head Office Store'], ['location' => 'Lagos', 'manager_id' => $admin->id, 'is_active' => true]),
            Store::firstOrCreate(['name' => 'Ikeja Branch Store'], ['location' => 'Ikeja', 'manager_id' => $admin->id, 'is_active' => true]),
        ];
    }

    /**
     * @return list<Supplier>
     */
    private function seedSuppliers(): array
    {
        $names = ['Acme Wholesale', 'Greenfield Foods', 'Lagos Hardware'];
        $suppliers = [];

        foreach ($names as $index => $name) {
            $suppliers[] = Supplier::firstOrCreate(
                ['name' => $name],
                [
                    'code' => 'SUP-DEMO-'.str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT),
                    'contact_person' => 'Sales Desk',
                    'phone' => '08000000000',
                    'status' => 'active',
                ],
            );
        }

        return $suppliers;
    }

    /**
     * @return list<Product>
     */
    private function seedProducts(): array
    {
        $products = [];

        for ($i = 1; $i <= 20; $i++) {
            $products[] = Product::firstOrCreate(
                ['sku' => 'DEMO-'.str_pad((string) $i, 3, '0', STR_PAD_LEFT)],
                [
                    'name' => 'Demo Product '.$i,
                    'description' => 'Sample inventory item '.$i,
                    'type' => 'goods',
                    'is_inventory_tracked' => true,
                    'price' => 1_500 + ($i * 250),
                    'is_active' => true,
                    'loan_eligible' => true,
                ],
            );
        }

        return $products;
    }

    /**
     * @param  list<Product>  $products
     */
    private function seedBatches(array $products, Store $store, Supplier $supplier): void
    {
        foreach ($products as $product) {
            foreach ([1, 2] as $sequence) {
                $batch = ProductBatch::firstOrCreate(
                    [
                        'product_id' => $product->id,
                        'batch_number' => 'DEMO-'.$product->sku.'-'.$sequence,
                    ],
                    [
                        'supplier_id' => $supplier->id,
                        'store_id' => $store->id,
                        'quantity_received' => 50,
                        'quantity_current' => 50,
                        'unit_cost' => round((float) $product->price * 0.6, 2),
                        'status' => BatchStatus::Active,
                    ],
                );

                if (! $batch->wasRecentlyCreated) {
                    continue;
                }

                $value = number_format(round((float) $batch->unit_cost * 50, 2), 2, '.', '');

                app(LedgerService::class)->post(new JournalPayload(
                    date: now(),
                    memo: 'Demo stock purchase '.$batch->batch_number,
                    lines: [
                        JournalLine::debit('inventory', $value),
                        JournalLine::credit('cash.bank', $value),
                    ],
                    idempotencyKey: 'demo:inventory:'.$batch->id,
                ));
            }
        }
    }

    /**
     * @param  list<Product>  $products
     * @param  list<Store>  $stores
     * @param  list<Supplier>  $suppliers
     */
    private function seedGoodsReceivedNotes(array $products, array $stores, array $suppliers, User $admin): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $grn = GoodsReceivedNote::firstOrCreate(
                ['grn_number' => 'GRN-DEMO-'.$i],
                [
                    'supplier_id' => $suppliers[$i % count($suppliers)]->id,
                    'store_id' => $stores[$i % count($stores)]->id,
                    'status' => $i <= 2 ? 'confirmed' : 'received',
                    'received_by_id' => $admin->id,
                    'confirmed_by_id' => $i <= 2 ? $admin->id : null,
                    'received_date' => now()->subDays($i)->toDateString(),
                    'notes' => 'Demo GRN '.$i,
                ],
            );

            if ($grn->wasRecentlyCreated) {
                $product = $products[$i];

                $grn->items()->create([
                    'product_id' => $product->id,
                    'quantity' => 10,
                    'unit_cost' => round((float) $product->price * 0.6, 2),
                ]);
            }
        }
    }

    /**
     * @param  list<User>  $members
     * @param  list<Product>  $products
     * @param  list<LoanProduct>  $loanProducts
     */
    private function seedPosSales(array $members, array $products, array $loanProducts, User $admin): void
    {
        $orders = app(OrderService::class);

        for ($i = 1; $i <= 10; $i++) {
            if (Sale::where('notes', 'Demo POS sale '.$i)->exists()) {
                continue;
            }

            // Members 11 and 12 have savings but no existing loans, so they qualify.
            $isLoanSale = $i > 8;
            $member = $isLoanSale ? $members[10 + ($i - 9)] : $members[$i - 1];
            $product = $products[$i - 1];

            $options = [
                'actor' => $admin,
                'idempotency_key' => 'demo:pos:'.$i,
                'notes' => 'Demo POS sale '.$i,
                'payment_method' => 'cash',
            ];

            if ($isLoanSale) {
                $options['loan_product'] = $loanProducts[1];
                $options['tenure_months'] = 6;
            }

            $orders->placePosOrder(
                $member,
                [['product' => $product, 'quantity' => 1 + ($i % 2)]],
                $isLoanSale ? 'LOAN' : 'CASH',
                $options,
            );
        }
    }

    /**
     * @param  list<User>  $members
     * @param  list<Product>  $products
     */
    private function seedPortalOrders(array $members, array $products): void
    {
        $orders = app(OrderService::class);

        for ($i = 1; $i <= 5; $i++) {
            if (Sale::where('notes', 'Demo portal order '.$i)->exists()) {
                continue;
            }

            $orders->placePortalOrder(
                $members[14 + ($i - 1)],
                [['product' => $products[19 - $i], 'quantity' => 1]],
                [
                    'payment_method' => 'transfer',
                    'idempotency_key' => 'demo:portal:'.$i,
                    'fulfilment_type' => 'pickup',
                    'notes' => 'Demo portal order '.$i,
                ],
            );
        }
    }
}
