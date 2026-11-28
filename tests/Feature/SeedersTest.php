<?php

declare(strict_types=1);

use App\Models\GoodsReceivedNote;
use App\Models\JournalEntry;
use App\Models\LedgerLine;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Sale;
use App\Models\SavingsPlan;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use App\Services\ReconciliationService;
use Database\Seeders\DemoSeeder;
use Database\Seeders\ProductionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function () {
    Notification::fake();
});

it('seeds a coherent demo dataset with a balanced ledger', function () {
    $this->seed();

    expect(User::where('email', 'like', 'demo.member%@athrift.local')->count())->toBe(20)
        ->and(SavingsPlan::count())->toBe(3)
        ->and(LoanProduct::count())->toBe(5)
        ->and(Loan::where('loan_type', 'cash')->count())->toBe(10)
        ->and(Loan::count())->toBe(12) // + 2 itemized loans from loan-funded POS sales
        ->and(Store::count())->toBe(2)
        ->and(Supplier::count())->toBe(3)
        ->and(Product::where('sku', 'like', 'DEMO-%')->count())->toBe(20)
        ->and(ProductBatch::where('batch_number', 'like', 'DEMO-%')->count())->toBe(40)
        ->and(GoodsReceivedNote::where('grn_number', 'like', 'GRN-DEMO-%')->count())->toBe(5)
        ->and(Sale::where('channel', 'pos')->count())->toBe(10)
        ->and(Sale::where('channel', 'portal')->count())->toBe(5);

    foreach (JournalEntry::query()->with('lines')->get() as $entry) {
        $debits = (float) $entry->lines->where('type', 'debit')->sum(fn (LedgerLine $line): float => (float) $line->amount);
        $credits = (float) $entry->lines->where('type', 'credit')->sum(fn (LedgerLine $line): float => (float) $line->amount);

        expect(round($debits, 4))->toBe(round($credits, 4));
    }

    expect(app(ReconciliationService::class)->check())->toBe([]);
});

it('skips the demo seeder outside local and testing environments', function () {
    app()->detectEnvironment(fn (): string => 'production');

    (new DemoSeeder)->run();

    expect(User::where('email', 'like', 'demo.member%@athrift.local')->count())->toBe(0);
});

it('refuses a weak production administrator password', function () {
    config([
        'seed.admin.email' => 'ops@athrift.example',
        'seed.admin.password' => 'password',
    ]);

    expect(fn () => $this->seed(ProductionSeeder::class))
        ->toThrow(RuntimeException::class);
});

it('creates the production super admin from a strong environment password', function () {
    config([
        'seed.admin.email' => 'ops@athrift.example',
        'seed.admin.password' => 'Str0ng!Passw0rd#2026',
    ]);

    $this->seed(ProductionSeeder::class);

    expect(User::where('email', 'ops@athrift.example')->where('type', 'admin')->exists())->toBeTrue();
});
