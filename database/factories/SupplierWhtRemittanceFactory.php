<?php

namespace Database\Factories;

use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\Supplier;
use App\Models\SupplierWhtRemittance;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SupplierWhtRemittance>
 */
class SupplierWhtRemittanceFactory extends Factory
{
    protected $model = SupplierWhtRemittance::class;

    public function definition(): array
    {
        return [
            'remittance_number' => 'WHT-'.strtoupper(Str::random(8)),
            'supplier_id' => Supplier::factory(),
            'account_id' => Account::factory(),
            'amount' => number_format(fake()->randomFloat(4, 1, 10000), 4, '.', ''),
            'currency' => 'NGN',
            'reference' => 'WHT-TAX-'.fake()->numerify('######'),
            'remitted_at' => today(),
            'remitted_by' => User::factory()->admin(),
            'journal_entry_id' => fn (): string => (string) JournalEntry::query()->create([
                'reference' => 'JE-WHT-'.strtoupper(Str::random(10)),
                'description' => 'Withholding tax remittance fixture',
                'transaction_date' => today(),
                'status' => 'draft',
            ])->id,
            'idempotency_key' => (string) Str::uuid(),
            'request_hash' => hash('sha256', (string) Str::uuid()),
            'created_at' => now(),
        ];
    }
}
