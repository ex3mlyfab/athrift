<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table): void {
            $table->string('order_no')->nullable()->unique()->after('id');
            $table->string('channel')->default('pos')->after('sale_type');
            $table->string('payment_method')->nullable()->after('channel');
            $table->string('payment_status')->default('unpaid')->after('payment_method');
            $table->decimal('subtotal', 15, 2)->default(0)->after('total_amount');
            $table->decimal('discount_total', 15, 2)->default(0)->after('subtotal');
            $table->decimal('delivery_fee', 15, 2)->default(0)->after('discount_total');
            $table->string('fulfilment_type')->default('pickup')->after('delivery_fee');
            $table->text('delivery_address')->nullable()->after('fulfilment_type');
            $table->timestamp('placed_at')->nullable()->after('sale_date');
            $table->timestamp('fulfilled_at')->nullable()->after('placed_at');
            $table->timestamp('cancelled_at')->nullable()->after('fulfilled_at');
            $table->foreignUlid('processed_by')->nullable()->after('cancelled_at')->constrained('users')->nullOnDelete();
            $table->foreignUlid('loan_id')->nullable()->after('processed_by')->constrained('loans')->nullOnDelete();

            $table->index(['channel', 'status']);
            $table->index(['member_id', 'placed_at']);
        });

        Schema::table('sale_items', function (Blueprint $table): void {
            $table->decimal('cost_at_sale', 15, 4)->default(0)->after('unit_price');
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->boolean('loan_eligible')->default(true)->after('is_active');
        });

        $this->backfillExistingSales();
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table): void {
            $table->dropForeign(['processed_by']);
            $table->dropForeign(['loan_id']);
            $table->dropIndex(['channel', 'status']);
            $table->dropIndex(['member_id', 'placed_at']);
            $table->dropUnique(['order_no']);
            $table->dropColumn([
                'order_no',
                'channel',
                'payment_method',
                'payment_status',
                'subtotal',
                'discount_total',
                'delivery_fee',
                'fulfilment_type',
                'delivery_address',
                'placed_at',
                'fulfilled_at',
                'cancelled_at',
                'processed_by',
                'loan_id',
            ]);
        });

        Schema::table('sale_items', function (Blueprint $table): void {
            $table->dropColumn('cost_at_sale');
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn('loan_eligible');
        });
    }

    /**
     * Existing sales predate orders; give them a stable reference and terminal state.
     */
    private function backfillExistingSales(): void
    {
        $sequenceByPeriod = [];

        foreach (DB::table('sales')->orderBy('sale_date')->orderBy('id')->get() as $sale) {
            $placedAt = $sale->sale_date ?? now();
            $timestamp = strtotime((string) $placedAt);
            $period = date('Ym', $timestamp === false ? time() : $timestamp);
            $sequenceByPeriod[$period] = ($sequenceByPeriod[$period] ?? 0) + 1;

            DB::table('sales')->where('id', $sale->id)->update([
                'order_no' => sprintf('ORD-%s-%04d', $period, $sequenceByPeriod[$period]),
                'payment_status' => 'paid',
                'subtotal' => $sale->total_amount,
                'placed_at' => $placedAt,
                'status' => $sale->status === 'completed' ? 'fulfilled' : $sale->status,
            ]);
        }
    }
};
