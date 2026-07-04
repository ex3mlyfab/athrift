<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Product::create([
            'name' => 'Solar Inverter 5KVA',
            'description' => 'High quality solar inverter for home use.',
            'type' => 'goods',
            'price' => 250000.00,
        ]);

        Product::create([
            'name' => 'Co-op Rice Bag (50kg)',
            'description' => 'Premium parboiled rice.',
            'type' => 'goods',
            'price' => 75000.00,
        ]);

        Product::create([
            'name' => 'Generator Maintenance Service',
            'description' => 'Annual generator servicing.',
            'type' => 'service',
            'price' => 15000.00,
        ]);
    }
}
