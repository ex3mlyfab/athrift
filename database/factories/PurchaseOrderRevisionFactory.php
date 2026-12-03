<?php

namespace Database\Factories;

use App\Enums\PurchaseOrderRevisionStatus;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderRevision;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PurchaseOrderRevision>
 */
class PurchaseOrderRevisionFactory extends Factory
{
    protected $model = PurchaseOrderRevision::class;

    public function definition(): array
    {
        return [
            'purchase_order_id' => PurchaseOrder::factory(),
            'revision_number' => 1,
            'status' => PurchaseOrderRevisionStatus::Pending->value,
            'reason' => fake()->sentence(),
            'before_snapshot' => ['total' => '1000.0000'],
            'after_snapshot' => ['total' => '1200.0000'],
            'created_by' => User::factory()->admin()->create()->id,
        ];
    }
}
