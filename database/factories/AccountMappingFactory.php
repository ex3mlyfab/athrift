<?php

namespace Database\Factories;

use App\Models\Account;
use App\Models\AccountMapping;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AccountMapping>
 */
class AccountMappingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'purpose' => 'factory.'.fake()->unique()->slug(2),
            'account_id' => Account::factory(),
        ];
    }
}
