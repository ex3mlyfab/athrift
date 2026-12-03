<?php

use App\Accounting\Exceptions\ClosedPeriodException;
use App\Accounting\Exceptions\IdempotencyConflictException;
use App\Accounting\JournalLine;
use App\Commerce\Exceptions\InvalidProcurementStateException;
use App\Models\Account;
use App\Models\FiscalPeriod;
use App\Models\JournalEntry;
use App\Models\PaymentVoucher;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierPayable;
use App\Models\SupplierPayableAdjustment;
use App\Models\SupplierPaymentAllocation;
use App\Models\SupplierPaymentAttempt;
use App\Models\SupplierWhtRemittance;
use App\Models\User;
use App\Services\SupplierPaymentService;
use App\Services\SupplierWhtService;
use Athrift\Shared\Domain\Money;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\SupplierPaymentConcurrency;

beforeEach(function () {
    $this->withoutVite();
    $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);
});

/**
 * @param  list<string>  $permissions
 */
function proc08Admin(array $permissions = [
    'accounting.supplier-payments.view',
    'accounting.supplier-payments.prepare',
    'accounting.supplier-payments.approve',
    'accounting.supplier-payments.confirm',
    'accounting.supplier-payments.reverse',
    'accounting.supplier-wht.view',
    'accounting.supplier-wht.remit',
]): User
{
    $admin = User::factory()->admin()->create();
    $role = Role::create([
        'name' => 'proc08_'.Str::lower(Str::random(10)),
        'label' => 'PROC-08 test role',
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
    app('auth')->guard('admin')->setUser($admin);

    return $admin;
}

function proc08SuperAdmin(): User
{
    $admin = User::factory()->admin()->create();
    $role = Role::firstOrCreate(
        ['name' => 'super_admin'],
        ['label' => 'Super Admin', 'guard' => 'admin', 'is_system' => true],
    );
    $admin->roles()->attach($role->id, ['assigned_at' => now()]);
    $admin->load('roles.permissions');
    app('auth')->guard('admin')->setUser($admin);

    return $admin;
}

function proc08Payable(Supplier $supplier, int $amountKobo, string $number): SupplierPayable
{
    $amount = Money::ofKobo($amountKobo)->toDecimal();

    return SupplierPayable::factory()->create([
        'supplier_id' => $supplier->id,
        'document_number' => $number,
        'original_amount' => $amount,
        'recognized_amount' => $amount,
        'outstanding_amount' => $amount,
    ]);
}

/**
 * @param  array<int, array{supplier_payable_id: string, amount: string}>  $allocations
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function proc08PaymentData(Supplier $supplier, Account $account, array $allocations, array $overrides = []): array
{
    $amountKobo = array_sum(array_map(
        fn (array $line): int => JournalLine::toKobo($line['amount']),
        $allocations,
    ));

    return [
        'idempotency_key' => (string) Str::uuid(),
        'supplier_id' => $supplier->id,
        'account_id' => $account->id,
        'payment_method' => 'bank_transfer',
        'payment_reference' => '',
        'payment_date' => today()->toDateString(),
        'amount' => Money::ofKobo($amountKobo)->toDecimal(),
        'wht_rate' => '0.0500',
        'description' => 'PROC-08 supplier settlement',
        'allocations' => $allocations,
        ...$overrides,
    ];
}

/**
 * @param  array<int, array{supplier_payable_id: string, amount: string}>  $allocations
 */
function proc08ApprovedPayment(User $maker, User $approver, Supplier $supplier, Account $account, array $allocations, array $overrides = []): PaymentVoucher
{
    $service = app(SupplierPaymentService::class);
    $payment = $service->create(proc08PaymentData($supplier, $account, $allocations, $overrides), $maker);
    $service->submit($payment, $maker);

    return $service->approve($payment->fresh(), $approver);
}

/**
 * @return array<string, mixed>
 */
function proc08Confirmation(array $overrides = []): array
{
    return [
        'idempotency_key' => (string) Str::uuid(),
        'payment_reference' => 'BANK-PROC08',
        'paid_at' => today()->toDateString(),
        ...$overrides,
    ];
}

/**
 * @return array<string, array{type: string, amount: string, supplier_id: string}>
 */
function proc08JournalLines(JournalEntry $journal): array
{
    return $journal->lines()->with('account:id,code')->get()->mapWithKeys(fn ($line): array => [
        $line->account->code => [
            'type' => $line->type,
            'amount' => $line->amount,
            'supplier_id' => $line->supplier_id,
        ],
    ])->all();
}

it('prepares, approves and confirms an exact multi-bill payment without moving cash at approval', function () {
    $maker = proc08Admin();
    $approver = proc08Admin();
    $confirmer = proc08Admin();
    $supplier = Supplier::factory()->create();
    $account = Account::where('code', '1000')->firstOrFail();
    $first = proc08Payable($supplier, 100_000, 'PROC08-FIRST');
    $second = proc08Payable($supplier, 50_000, 'PROC08-SECOND');
    $service = app(SupplierPaymentService::class);
    $payment = $service->create(proc08PaymentData($supplier, $account, [
        ['supplier_payable_id' => $first->id, 'amount' => '600.0000'],
        ['supplier_payable_id' => $second->id, 'amount' => '400.0000'],
    ]), $maker);

    expect($payment->status)->toBe('draft')
        ->and($payment->amount)->toBe('1000.0000')
        ->and($payment->wht_total)->toBe('50.0000')
        ->and($payment->net_total)->toBe('950.0000')
        ->and($payment->paymentAllocations()->count())->toBe(2)
        ->and(JournalEntry::count())->toBe(0)
        ->and($first->fresh()->outstandingKobo())->toBe(100_000);

    $service->submit($payment, $maker);
    $submitted = $payment->fresh();

    expect(fn () => $service->approve($submitted, $maker))->toThrow(InvalidProcurementStateException::class);
    $approved = $service->approve($submitted, $approver);

    expect($approved->status)->toBe('approved')
        ->and(JournalEntry::count())->toBe(0)
        ->and($first->fresh()->outstandingKobo())->toBe(100_000)
        ->and($second->fresh()->outstandingKobo())->toBe(50_000);

    expect(fn () => $service->confirm($approved, proc08Confirmation(), $approver))->toThrow(InvalidProcurementStateException::class);
    $confirmation = proc08Confirmation();
    $paid = $service->confirm($approved, $confirmation, $confirmer);
    $journal = JournalEntry::query()->findOrFail($paid->journal_entry_id);

    expect($paid->status)->toBe('paid')
        ->and($paid->confirmed_by)->toBe($confirmer->id)
        ->and($first->fresh()->status)->toBe('partially_settled')
        ->and($first->fresh()->outstandingKobo())->toBe(40_000)
        ->and($second->fresh()->status)->toBe('partially_settled')
        ->and($second->fresh()->outstandingKobo())->toBe(10_000)
        ->and(proc08JournalLines($journal))->toBe([
            '2000' => ['type' => 'debit', 'amount' => '1000.0000', 'supplier_id' => $supplier->id],
            '1000' => ['type' => 'credit', 'amount' => '950.0000', 'supplier_id' => $supplier->id],
            '2600' => ['type' => 'credit', 'amount' => '50.0000', 'supplier_id' => $supplier->id],
        ]);

    $replay = $service->confirm($paid, $confirmation, $confirmer);

    expect($replay->id)->toBe($paid->id)
        ->and($replay->journal_entry_id)->toBe($journal->id)
        ->and(JournalEntry::count())->toBe(1)
        ->and(SupplierPaymentAttempt::where('payment_voucher_id', $paid->id)->count())->toBe(1);

    expect(fn () => $service->confirm($paid, proc08Confirmation(), $confirmer))->toThrow(InvalidProcurementStateException::class);
    expect(JournalEntry::count())->toBe(1);
});

it('keeps maker-checker separation in force for super admins', function () {
    $maker = proc08SuperAdmin();
    $approver = proc08SuperAdmin();
    $confirmer = proc08SuperAdmin();
    $supplier = Supplier::factory()->create();
    $account = Account::where('code', '1000')->firstOrFail();
    $payable = proc08Payable($supplier, 100_000, 'PROC08-SUPER-ADMIN');
    $service = app(SupplierPaymentService::class);
    $payment = $service->create(proc08PaymentData($supplier, $account, [
        ['supplier_payable_id' => $payable->id, 'amount' => '100.0000'],
    ]), $maker);
    $submitted = $service->submit($payment, $maker);

    expect(fn () => $service->approve($submitted, $maker))->toThrow(InvalidProcurementStateException::class);
    $approved = $service->approve($submitted, $approver);

    expect(fn () => $service->confirm($approved, proc08Confirmation(), $maker))->toThrow(InvalidProcurementStateException::class)
        ->and(fn () => $service->confirm($approved, proc08Confirmation(), $approver))->toThrow(InvalidProcurementStateException::class);

    $paid = $service->confirm($approved, proc08Confirmation(), $confirmer);

    expect($paid->status)->toBe('paid')
        ->and($paid->prepared_by)->toBe($maker->id)
        ->and($paid->approved_by)->toBe($approver->id)
        ->and($paid->confirmed_by)->toBe($confirmer->id);
});

it('records failed bank attempts without financial movement and permits an independent retry', function () {
    $maker = proc08Admin();
    $approver = proc08Admin();
    $confirmer = proc08Admin();
    $supplier = Supplier::factory()->create();
    $account = Account::where('code', '1000')->firstOrFail();
    $payable = proc08Payable($supplier, 100_000, 'PROC08-RETRY');
    $payment = proc08ApprovedPayment($maker, $approver, $supplier, $account, [
        ['supplier_payable_id' => $payable->id, 'amount' => '100.0000'],
    ]);
    $service = app(SupplierPaymentService::class);
    $failure = [
        'idempotency_key' => (string) Str::uuid(),
        'payment_reference' => 'FAILED-TRANSFER-1',
        'failure_reason' => 'Beneficiary bank rejected the transfer',
    ];

    $failed = $service->fail($payment, $failure, $confirmer);
    $replay = $service->fail($failed, $failure, $confirmer);

    expect($failed->status)->toBe('failed')
        ->and($replay->id)->toBe($failed->id)
        ->and(JournalEntry::count())->toBe(0)
        ->and($payable->fresh()->outstandingKobo())->toBe(100_000)
        ->and(SupplierPaymentAttempt::sole()->status)->toBe('failed')
        ->and(SupplierPaymentAttempt::sole()->failure_reason)->toBe('Beneficiary bank rejected the transfer');

    $paid = $service->confirm($failed->fresh(), proc08Confirmation(['payment_reference' => 'SUCCESSFUL-TRANSFER-2']), $confirmer);
    $attempts = SupplierPaymentAttempt::where('payment_voucher_id', $paid->id)->orderBy('attempt_number')->get();

    expect($paid->status)->toBe('paid')
        ->and($paid->payment_reference)->toBe('SUCCESSFUL-TRANSFER-2')
        ->and($attempts->pluck('status')->all())->toBe(['failed', 'successful'])
        ->and($attempts->pluck('attempt_number')->all())->toBe([1, 2])
        ->and(JournalEntry::count())->toBe(1)
        ->and($payable->fresh()->outstandingKobo())->toBe(90_000);
});

it('rejects duplicate, mismatched, unreconciled and excessive allocation requests', function () {
    $maker = proc08Admin();
    $supplier = Supplier::factory()->create();
    $otherSupplier = Supplier::factory()->create();
    $account = Account::where('code', '1000')->firstOrFail();
    $payable = proc08Payable($supplier, 100_000, 'PROC08-CAPACITY');
    $otherPayable = proc08Payable($otherSupplier, 100_000, 'PROC08-OTHER');
    $service = app(SupplierPaymentService::class);
    $line = ['supplier_payable_id' => $payable->id, 'amount' => '100.0000'];

    expect(fn () => $service->create(proc08PaymentData($supplier, $account, [$line, $line]), $maker))->toThrow(InvalidProcurementStateException::class)
        ->and(fn () => $service->create(proc08PaymentData($supplier, $account, [$line], ['amount' => '90.0000']), $maker))->toThrow(InvalidProcurementStateException::class)
        ->and(fn () => $service->create(proc08PaymentData($supplier, $account, [['supplier_payable_id' => $payable->id, 'amount' => '1001.0000']]), $maker))->toThrow(InvalidProcurementStateException::class)
        ->and(fn () => $service->create(proc08PaymentData($supplier, $account, [['supplier_payable_id' => $otherPayable->id, 'amount' => '100.0000']]), $maker))->toThrow(InvalidProcurementStateException::class);

    expect(PaymentVoucher::count())->toBe(0)
        ->and(SupplierPaymentAllocation::count())->toBe(0)
        ->and(JournalEntry::count())->toBe(0);
});

it('snapshots the supplier default withholding rate and replays preparation idempotently', function () {
    $maker = proc08Admin();
    $supplier = Supplier::factory()->create(['default_wht_rate' => '0.0750']);
    $account = Account::where('code', '1000')->firstOrFail();
    $payable = proc08Payable($supplier, 10_010, 'PROC08-DEFAULT-WHT');
    $data = proc08PaymentData($supplier, $account, [
        ['supplier_payable_id' => $payable->id, 'amount' => '100.1000'],
    ], ['payment_reference' => 'PREPARED-REFERENCE']);
    unset($data['wht_rate']);
    $service = app(SupplierPaymentService::class);

    $payment = $service->create($data, $maker);
    $supplier->update(['default_wht_rate' => '0.1000']);
    $replay = $service->create($data, $maker);

    expect($replay->id)->toBe($payment->id)
        ->and($payment->wht_rate)->toBe('0.0750')
        ->and($payment->wht_total)->toBe('7.5100')
        ->and($payment->net_total)->toBe('92.5900')
        ->and(PaymentVoucher::count())->toBe(1);

    expect(fn () => $service->create([...$data, 'description' => 'Changed request'], $maker))->toThrow(IdempotencyConflictException::class)
        ->and(fn () => $service->create([...$data, 'payment_reference' => 'CHANGED-REFERENCE'], $maker))->toThrow(IdempotencyConflictException::class);
});

it('confirms a fully withheld payment without creating a zero-value cash line', function () {
    $maker = proc08Admin();
    $approver = proc08Admin();
    $confirmer = proc08Admin();
    $supplier = Supplier::factory()->create();
    $account = Account::where('code', '1000')->firstOrFail();
    $payable = proc08Payable($supplier, 10_000, 'PROC08-ZERO-NET');
    $payment = proc08ApprovedPayment($maker, $approver, $supplier, $account, [
        ['supplier_payable_id' => $payable->id, 'amount' => '100.0000'],
    ], ['wht_rate' => '1.0000']);

    $paid = app(SupplierPaymentService::class)->confirm($payment, proc08Confirmation(), $confirmer);
    $journal = JournalEntry::findOrFail($paid->journal_entry_id);

    expect($paid->net_total)->toBe('0.0000')
        ->and($paid->wht_total)->toBe('100.0000')
        ->and(proc08JournalLines($journal))->toBe([
            '2000' => ['type' => 'debit', 'amount' => '100.0000', 'supplier_id' => $supplier->id],
            '2600' => ['type' => 'credit', 'amount' => '100.0000', 'supplier_id' => $supplier->id],
        ])
        ->and($payable->fresh()->outstandingKobo())->toBe(0);
});

it('serializes concurrent confirmations competing for the last payable balance', function () {
    $databasePath = (string) tempnam(sys_get_temp_dir(), 'proc08-race-');
    $webpushConnection = config('webpush.database_connection');

    try {
        config([
            'database.default' => 'proc08_race',
            'webpush.database_connection' => 'proc08_race',
            'database.connections.proc08_race' => [
                ...config('database.connections.sqlite'),
                'database' => $databasePath,
                'busy_timeout' => 10_000,
                'transaction_mode' => 'IMMEDIATE',
            ],
        ]);
        DB::setDefaultConnection('proc08_race');
        DB::purge('proc08_race');
        $this->artisan('migrate:fresh', ['--force' => true])->assertSuccessful();
        $this->seed([ChartOfAccountsSeeder::class, AccountMappingSeeder::class]);

        $maker = proc08Admin();
        $approver = proc08Admin();
        $confirmer = proc08Admin();
        $supplier = Supplier::factory()->create();
        $account = Account::where('code', '1000')->firstOrFail();
        $payable = proc08Payable($supplier, 10_000, 'PROC08-LAST-PAYABLE');
        $allocations = [['supplier_payable_id' => $payable->id, 'amount' => '100.0000']];
        $first = proc08ApprovedPayment($maker, $approver, $supplier, $account, $allocations);
        $second = proc08ApprovedPayment($maker, $approver, $supplier, $account, $allocations);
        $firstId = $first->id;
        $secondId = $second->id;
        $confirmerId = $confirmer->id;
        $firstKey = (string) Str::uuid();
        $secondKey = (string) Str::uuid();
        $paidAt = today()->toDateString();

        $outcomes = Concurrency::run([
            'first' => SupplierPaymentConcurrency::task($databasePath, $firstId, $confirmerId, $firstKey, 'RACE-FIRST', $paidAt),
            'second' => SupplierPaymentConcurrency::task($databasePath, $secondId, $confirmerId, $secondKey, 'RACE-SECOND', $paidAt),
        ], timeout: 30);

        expect(collect($outcomes)->pluck('result')->sort()->values()->all())->toBe(['blocked', 'paid'])
            ->and(PaymentVoucher::whereKey([$first->id, $second->id])->where('status', 'paid')->count())->toBe(1)
            ->and(PaymentVoucher::whereKey([$first->id, $second->id])->where('status', 'approved')->count())->toBe(1)
            ->and($payable->fresh()->outstandingKobo())->toBe(0)
            ->and(JournalEntry::count())->toBe(1)
            ->and(SupplierPaymentAttempt::count())->toBe(1);
    } finally {
        DB::purge('proc08_race');
        DB::setDefaultConnection('sqlite');
        config(['database.default' => 'sqlite', 'webpush.database_connection' => $webpushConnection]);

        foreach ([$databasePath, $databasePath.'-wal', $databasePath.'-shm'] as $file) {
            if (file_exists($file)) {
                unlink($file);
            }
        }
    }
});

it('reverses a paid payment with an inverse journal and restores its payables exactly once', function () {
    $maker = proc08Admin();
    $approver = proc08Admin();
    $confirmer = proc08Admin();
    $reverser = proc08Admin();
    $supplier = Supplier::factory()->create();
    $account = Account::where('code', '1000')->firstOrFail();
    $first = proc08Payable($supplier, 100_000, 'PROC08-REV-FIRST');
    $second = proc08Payable($supplier, 50_000, 'PROC08-REV-SECOND');
    $payment = proc08ApprovedPayment($maker, $approver, $supplier, $account, [
        ['supplier_payable_id' => $first->id, 'amount' => '60.0000'],
        ['supplier_payable_id' => $second->id, 'amount' => '40.0000'],
    ]);
    $service = app(SupplierPaymentService::class);
    $paid = $service->confirm($payment, proc08Confirmation(), $confirmer);
    $reversal = ['idempotency_key' => (string) Str::uuid(), 'reason' => 'Duplicate bank transfer'];

    expect(fn () => $service->reverse($paid, $reversal, $confirmer))->toThrow(InvalidProcurementStateException::class);
    $reversed = $service->reverse($paid, $reversal, $reverser);
    $replay = $service->reverse($reversed, $reversal, $reverser);
    $journal = JournalEntry::findOrFail($reversed->reversal_journal_entry_id);

    expect($reversed->status)->toBe('reversed')
        ->and($replay->reversal_journal_entry_id)->toBe($journal->id)
        ->and($first->fresh()->outstandingKobo())->toBe(100_000)
        ->and($second->fresh()->outstandingKobo())->toBe(50_000)
        ->and($first->fresh()->status)->toBe('open')
        ->and($second->fresh()->status)->toBe('open')
        ->and($reversed->paymentAllocations()->whereNull('reversal_of_id')->count())->toBe(2)
        ->and($reversed->paymentAllocations()->whereNotNull('reversal_of_id')->get()->sum(fn (SupplierPaymentAllocation $allocation): int => $allocation->amountKobo()))->toBe(-10_000)
        ->and(proc08JournalLines($journal))->toBe([
            '2000' => ['type' => 'credit', 'amount' => '100.0000', 'supplier_id' => $supplier->id],
            '1000' => ['type' => 'debit', 'amount' => '95.0000', 'supplier_id' => $supplier->id],
            '2600' => ['type' => 'debit', 'amount' => '5.0000', 'supplier_id' => $supplier->id],
        ])
        ->and(JournalEntry::count())->toBe(2)
        ->and(SupplierPaymentAttempt::where('attempt_type', 'reverse')->count())->toBe(1);
});

it('partially remits withholding tax and blocks payment reversal after any remittance', function () {
    $maker = proc08Admin();
    $approver = proc08Admin();
    $confirmer = proc08Admin();
    $reverser = proc08Admin();
    $supplier = Supplier::factory()->create();
    $account = Account::where('code', '1000')->firstOrFail();
    $payable = proc08Payable($supplier, 100_000, 'PROC08-WHT');
    $payment = proc08ApprovedPayment($maker, $approver, $supplier, $account, [
        ['supplier_payable_id' => $payable->id, 'amount' => '100.0000'],
    ]);
    $paid = app(SupplierPaymentService::class)->confirm($payment, proc08Confirmation(), $confirmer);
    $allocation = $paid->paymentAllocations()->sole();
    $service = app(SupplierWhtService::class);
    $data = [
        'idempotency_key' => (string) Str::uuid(),
        'supplier_id' => $supplier->id,
        'account_id' => $account->id,
        'reference' => 'WHT-PROC08-01',
        'remitted_at' => today()->toDateString(),
        'items' => [['supplier_payment_allocation_id' => $allocation->id, 'amount' => '3.0000']],
    ];

    $remittance = $service->remit($data, $confirmer);
    $replay = $service->remit($data, $confirmer);
    $outstanding = $service->outstandingItems($supplier->id);

    expect($replay->id)->toBe($remittance->id)
        ->and($remittance->amount)->toBe('3.0000')
        ->and(SupplierWhtRemittance::count())->toBe(1)
        ->and($outstanding)->toHaveCount(1)
        ->and($outstanding[0]['remaining'])->toBe('2.00')
        ->and(proc08JournalLines(JournalEntry::findOrFail($remittance->journal_entry_id)))->toBe([
            '2600' => ['type' => 'debit', 'amount' => '3.0000', 'supplier_id' => $supplier->id],
            '1000' => ['type' => 'credit', 'amount' => '3.0000', 'supplier_id' => $supplier->id],
        ]);

    expect(fn () => app(SupplierPaymentService::class)->reverse($paid, [
        'idempotency_key' => (string) Str::uuid(),
        'reason' => 'Must not reverse remitted withholding',
    ], $reverser))->toThrow(InvalidProcurementStateException::class)
        ->and($paid->fresh()->status)->toBe('paid')
        ->and(JournalEntry::count())->toBe(2);

    $service->remit([
        ...$data,
        'idempotency_key' => (string) Str::uuid(),
        'reference' => 'WHT-PROC08-02',
        'items' => [['supplier_payment_allocation_id' => $allocation->id, 'amount' => '2.0000']],
    ], $confirmer);

    expect($service->outstandingItems($supplier->id))->toBeEmpty()
        ->and(fn () => $service->remit([...$data, 'idempotency_key' => (string) Str::uuid(), 'reference' => 'WHT-PROC08-03'], $confirmer))->toThrow(InvalidProcurementStateException::class);
});

it('rolls back confirmation completely when the accounting period is closed', function () {
    $maker = proc08Admin();
    $approver = proc08Admin();
    $confirmer = proc08Admin();
    $supplier = Supplier::factory()->create();
    $account = Account::where('code', '1000')->firstOrFail();
    $payable = proc08Payable($supplier, 100_000, 'PROC08-CLOSED');
    $payment = proc08ApprovedPayment($maker, $approver, $supplier, $account, [
        ['supplier_payable_id' => $payable->id, 'amount' => '100.0000'],
    ]);
    FiscalPeriod::query()->update(['status' => 'closed']);

    expect(fn () => app(SupplierPaymentService::class)->confirm($payment, proc08Confirmation(), $confirmer))->toThrow(ClosedPeriodException::class)
        ->and($payment->fresh()->status)->toBe('approved')
        ->and($payment->fresh()->journal_entry_id)->toBeNull()
        ->and($payable->fresh()->outstandingKobo())->toBe(100_000)
        ->and(JournalEntry::count())->toBe(0)
        ->and(SupplierPaymentAttempt::count())->toBe(0);
});

it('enforces exact screen capabilities and does not treat manage as view', function () {
    $manageOnly = proc08Admin(['accounting.supplier-payments.manage']);
    $this->actingAs($manageOnly, 'admin')->get(route('admin.accounting.supplier-payments.index'))->assertForbidden();

    $maker = proc08Admin(['accounting.supplier-payments.prepare']);
    $supplier = Supplier::factory()->create();
    $account = Account::where('code', '1000')->firstOrFail();
    $payable = proc08Payable($supplier, 100_000, 'PROC08-HTTP');
    $data = proc08PaymentData($supplier, $account, [
        ['supplier_payable_id' => $payable->id, 'amount' => '100.0000'],
    ]);

    $this->actingAs($maker, 'admin')->get(route('admin.accounting.supplier-payments.create'))->assertOk();
    $this->actingAs($maker, 'admin')->post(route('admin.accounting.supplier-payments.store'), $data)->assertRedirect();
    $payment = PaymentVoucher::sole();
    $this->actingAs($maker, 'admin')->get(route('admin.accounting.supplier-payments.show', $payment))->assertForbidden();

    $viewer = proc08Admin(['accounting.supplier-payments.view', 'accounting.supplier-wht.view']);
    $this->actingAs($viewer, 'admin')->get(route('admin.accounting.supplier-payments.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/accounting/supplier-payments/index'));
    $this->actingAs($viewer, 'admin')->get(route('admin.accounting.supplier-payments.show', $payment))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/accounting/supplier-payments/show')
            ->where('canPrepare', false)
            ->where('canConfirm', false));
    $this->actingAs($viewer, 'admin')->get(route('admin.accounting.supplier-payments.print', $payment))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/accounting/supplier-payments/print'));
    $this->actingAs($viewer, 'admin')->get(route('admin.accounting.supplier-payments.wht.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/accounting/supplier-payments/wht/index'));
});

it('requires exact mutation capabilities and the admin guard on every supplier payment route', function () {
    $supplier = Supplier::factory()->create();
    $account = Account::where('code', '1000')->firstOrFail();
    $payable = proc08Payable($supplier, 100_000, 'PROC08-ROUTE-GUARDS');
    $payment = PaymentVoucher::factory()->create([
        'supplier_id' => $supplier->id,
        'account_id' => $account->id,
        'amount' => '100.0000',
        'wht_rate' => '0.0500',
        'wht_total' => '5.0000',
        'net_total' => '95.0000',
        'payment_method' => 'bank_transfer',
        'payment_reference' => 'ROUTE-GUARD-REFERENCE',
        'status' => 'paid',
    ]);
    $allocation = SupplierPaymentAllocation::factory()->create([
        'payment_voucher_id' => $payment->id,
        'supplier_payable_id' => $payable->id,
        'amount' => '100.0000',
        'wht_amount' => '5.0000',
    ]);
    $paymentData = proc08PaymentData($supplier, $account, [
        ['supplier_payable_id' => $payable->id, 'amount' => '100.0000'],
    ]);
    $remittanceData = [
        'idempotency_key' => (string) Str::uuid(),
        'supplier_id' => $supplier->id,
        'account_id' => $account->id,
        'reference' => 'ROUTE-GUARD-WHT',
        'remitted_at' => today()->toDateString(),
        'items' => [['supplier_payment_allocation_id' => $allocation->id, 'amount' => '1.0000']],
    ];
    $routes = [
        'index' => ['GET', route('admin.accounting.supplier-payments.index'), []],
        'create' => ['GET', route('admin.accounting.supplier-payments.create'), []],
        'store' => ['POST', route('admin.accounting.supplier-payments.store'), $paymentData],
        'show' => ['GET', route('admin.accounting.supplier-payments.show', $payment), []],
        'print' => ['GET', route('admin.accounting.supplier-payments.print', $payment), []],
        'submit' => ['POST', route('admin.accounting.supplier-payments.submit', $payment), []],
        'approve' => ['POST', route('admin.accounting.supplier-payments.approve', $payment), []],
        'confirm' => ['POST', route('admin.accounting.supplier-payments.confirm', $payment), proc08Confirmation()],
        'fail' => ['POST', route('admin.accounting.supplier-payments.fail', $payment), [
            'idempotency_key' => (string) Str::uuid(),
            'payment_reference' => 'FAILED-ROUTE-GUARD',
            'failure_reason' => 'Beneficiary rejected the transfer',
        ]],
        'reverse' => ['POST', route('admin.accounting.supplier-payments.reverse', $payment), [
            'idempotency_key' => (string) Str::uuid(),
            'reason' => 'Duplicate transfer',
        ]],
        'wht.index' => ['GET', route('admin.accounting.supplier-payments.wht.index'), []],
        'wht.create' => ['GET', route('admin.accounting.supplier-payments.wht.create', ['supplier_id' => $supplier->id]), []],
        'wht.store' => ['POST', route('admin.accounting.supplier-payments.wht.store'), $remittanceData],
    ];
    $viewOnly = proc08Admin(['accounting.supplier-payments.view', 'accounting.supplier-wht.view']);
    $this->actingAs($viewOnly, 'admin');

    foreach ($routes as $name => [$method, $url, $payload]) {
        $response = $method === 'GET' ? $this->get($url) : $this->post($url, $payload);

        if (in_array($name, ['index', 'show', 'print', 'wht.index'], true)) {
            $response->assertOk();
        } else {
            $response->assertForbidden();
        }
    }

    expect($payment->fresh()->status)->toBe('paid')
        ->and(JournalEntry::count())->toBe(0)
        ->and(SupplierWhtRemittance::count())->toBe(0);

    $this->app['auth']->guard('admin')->logout();

    foreach ($routes as [$method, $url, $payload]) {
        $response = $method === 'GET' ? $this->get($url) : $this->post($url, $payload);
        $response->assertRedirect(route('admin.login'));
    }

    $member = User::factory()->create();
    $this->actingAs($member, 'web');

    foreach ($routes as [$method, $url, $payload]) {
        $response = $method === 'GET' ? $this->get($url) : $this->post($url, $payload);
        $response->assertRedirect(route('admin.login'));
    }
});

it('does not bind an expense voucher through supplier payment routes', function () {
    $viewer = proc08Admin(['accounting.supplier-payments.view']);
    $supplier = Supplier::factory()->create();
    $voucher = PaymentVoucher::factory()->create([
        'supplier_id' => $supplier->id,
        'expense_purpose' => 'expense.admin',
    ]);

    $this->actingAs($viewer, 'admin')->get(route('admin.accounting.supplier-payments.show', $voucher))->assertNotFound();
    $this->actingAs($viewer, 'admin')->get(route('admin.accounting.supplier-payments.print', $voucher))->assertNotFound();
});

it('keeps payment allocations, attempts and payable adjustments append-only', function () {
    $allocation = SupplierPaymentAllocation::factory()->create();
    $attempt = SupplierPaymentAttempt::factory()->successful()->create();
    $adjustment = SupplierPayableAdjustment::factory()->create();

    expect(fn () => $allocation->update(['amount' => '1.0000']))->toThrow(InvalidProcurementStateException::class)
        ->and(fn () => $allocation->delete())->toThrow(InvalidProcurementStateException::class)
        ->and(fn () => $attempt->update(['status' => 'failed']))->toThrow(InvalidProcurementStateException::class)
        ->and(fn () => $attempt->delete())->toThrow(InvalidProcurementStateException::class)
        ->and(fn () => $adjustment->update(['amount' => '1.0000']))->toThrow(InvalidProcurementStateException::class)
        ->and(fn () => $adjustment->delete())->toThrow(InvalidProcurementStateException::class);
});
