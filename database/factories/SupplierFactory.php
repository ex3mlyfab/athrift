<?php

namespace Database\Factories;

use App\Models\Supplier;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Supplier>
 */
class SupplierFactory extends Factory
{
    protected $model = Supplier::class;

    public function definition(): array
    {
        return [
            'code' => 'SUP-'.strtoupper(Str::random(10)),
            'name' => fake()->company(),
            'legal_name' => fake()->company(),
            'contact_person' => fake()->name(),
            'email' => fake()->safeEmail(),
            'phone' => fake()->phoneNumber(),
            'address' => fake()->address(),
            'tax_id' => fake()->numerify('TIN########'),
            'payment_terms_days' => 30,
            'credit_limit' => null,
            'default_vat_rate' => '0.0000',
            'default_wht_rate' => '0.0000',
            'status' => 'active',
            'bank_details' => null,
            'bank_details_status' => 'missing',
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['status' => 'inactive']);
    }

    public function blocked(): static
    {
        return $this->state(fn (): array => ['status' => 'blocked']);
    }

    public function withBankDetails(): static
    {
        return $this->state(fn (): array => [
            'bank_details' => [
                'bank_name' => 'Example Bank',
                'account_name' => fake()->company(),
                'account_number' => fake()->numerify('##########'),
            ],
            'bank_details_status' => 'pending',
        ]);
    }
}
