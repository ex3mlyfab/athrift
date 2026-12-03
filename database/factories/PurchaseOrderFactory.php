<?php

namespace Database\Factories;

use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PurchaseOrder>
 */
class PurchaseOrderFactory extends Factory
{
    protected $model = PurchaseOrder::class;

    public function definition(): array
    {
        $supplier = Supplier::factory()->create();
        $store = Store::create(['name' => fake()->company(), 'is_active' => true]);
        $actor = User::factory()->admin()->create();

        return [
            'po_number' => 'PO-'.strtoupper(Str::ulid()),
            'supplier_id' => $supplier->id,
            'store_id' => $store->id,
            'status' => PurchaseOrderStatus::Draft->value,
            'revision_number' => 0,
            'order_date' => today(),
            'expected_date' => today()->addDays(14),
            'payment_terms_days' => $supplier->payment_terms_days,
            'currency' => 'NGN',
            'supplier_snapshot' => [
                'id' => $supplier->id,
                'code' => $supplier->code,
                'name' => $supplier->name,
                'payment_terms_days' => $supplier->payment_terms_days,
                'default_vat_rate' => $supplier->default_vat_rate,
            ],
            'store_snapshot' => [
                'id' => $store->id,
                'name' => $store->name,
                'location' => $store->location,
                'is_active' => true,
            ],
            'subtotal' => '1000.0000',
            'tax_total' => '0.0000',
            'total' => '1000.0000',
            'created_by' => $actor->id,
        ];
    }

    public function pendingApproval(): static
    {
        return $this->state(fn (array $attributes): array => [
            ...$attributes,
            'status' => PurchaseOrderStatus::PendingApproval->value,
            'submitted_by' => $attributes['created_by'],
            'submitted_at' => now(),
        ]);
    }

    public function approved(): static
    {
        return $this->state(fn (array $attributes): array => [
            ...$attributes,
            'status' => PurchaseOrderStatus::Approved->value,
            'submitted_by' => $attributes['created_by'],
            'submitted_at' => now(),
            'approved_by' => User::factory()->admin()->create()->id,
            'approved_at' => now(),
        ]);
    }
}
