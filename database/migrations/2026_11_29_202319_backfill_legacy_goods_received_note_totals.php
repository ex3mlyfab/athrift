<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('goods_received_note_items')->update([
            'accepted_quantity' => DB::raw('quantity'),
            'ordered_quantity' => DB::raw('quantity'),
            'line_subtotal' => DB::raw('quantity * unit_cost'),
            'landed_cost' => DB::raw('quantity * unit_cost'),
            'total_amount' => DB::raw('quantity * unit_cost'),
        ]);

        DB::table('goods_received_notes')->update([
            'subtotal' => DB::raw('(SELECT COALESCE(SUM(goods_received_note_items.line_subtotal), 0) FROM goods_received_note_items WHERE goods_received_note_items.goods_received_note_id = goods_received_notes.id)'),
            'tax_total' => DB::raw('(SELECT COALESCE(SUM(goods_received_note_items.tax_amount), 0) FROM goods_received_note_items WHERE goods_received_note_items.goods_received_note_id = goods_received_notes.id)'),
            'freight_amount' => DB::raw('(SELECT COALESCE(SUM(goods_received_note_items.freight_amount), 0) FROM goods_received_note_items WHERE goods_received_note_items.goods_received_note_id = goods_received_notes.id)'),
            'nonrecoverable_tax_amount' => DB::raw('(SELECT COALESCE(SUM(goods_received_note_items.nonrecoverable_tax_amount), 0) FROM goods_received_note_items WHERE goods_received_note_items.goods_received_note_id = goods_received_notes.id)'),
            'landed_cost_total' => DB::raw('(SELECT COALESCE(SUM(goods_received_note_items.landed_cost), 0) FROM goods_received_note_items WHERE goods_received_note_items.goods_received_note_id = goods_received_notes.id)'),
            'total' => DB::raw('(SELECT COALESCE(SUM(goods_received_note_items.total_amount), 0) FROM goods_received_note_items WHERE goods_received_note_items.goods_received_note_id = goods_received_notes.id)'),
        ]);
    }

    public function down(): void {}
};
