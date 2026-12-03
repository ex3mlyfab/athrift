<?php

namespace Database\Factories;

use App\Models\Supplier;
use App\Models\SupplierPayable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupplierPayable>
 */
class SupplierPayableFactory extends Factory
{
    protected $model = SupplierPayable::class;

    public function definition(): array
    {
        $amount = fake()->randomFloat(4, 100, 100000);
        $documentDate = today()->subDays(fake()->numberBetween(0, 60));

        return [
            'supplier_id' => Supplier::factory(),
            'document_type' => 'invoice',
            'document_number' => 'PAY-'.fake()->unique()->numerify('######'),
            'document_date' => $documentDate,
            'due_date' => $documentDate->copy()->addDays(30),
            'original_amount' => number_format($amount, 4, '.', ''),
            'recognized_amount' => number_format($amount, 4, '.', ''),
            'settled_amount' => '0.0000',
            'outstanding_amount' => number_format($amount, 4, '.', ''),
            'status' => 'open',
        ];
    }

    public function settled(): static
    {
        return $this->state(function (array $attributes): array {
            $amount = $attributes['recognized_amount'];

            return [
                'settled_amount' => $amount,
                'outstanding_amount' => '0.0000',
                'status' => 'settled',
            ];
        });
    }
}
