<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cancel / refund / un-cancel bookkeeping.
 *
 * - orders.inventory_released_at: set while an order's stock, points, coupon and flash-sale
 *   units are handed back (cancelled/refunded). Cleared when an admin moves the order back to
 *   an active status and they are taken again — so cancel → un-cancel → cancel stays exact.
 * - order_items.flash_sale_product_id / flash_units: which flash-sale row this line counted
 *   against and how many units, so a cancel can give exactly those units back.
 * - stock_adjustments.type 'order_out' and point_transactions.type 'refunded' / 'reversed'
 *   for the ledger rows those moves write.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('orders', 'inventory_released_at')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->timestamp('inventory_released_at')->nullable()->after('points_discount_value');
            });
        }

        if (! Schema::hasColumn('order_items', 'flash_sale_product_id')) {
            Schema::table('order_items', function (Blueprint $table) {
                $table->unsignedBigInteger('flash_sale_product_id')->nullable()->after('product_variant_combination_id');
                $table->unsignedInteger('flash_units')->default(0)->after('flash_sale_product_id');
            });
        }

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE stock_adjustments MODIFY type ENUM('return_in','damage_out','manual_in','manual_out','purchase_in','order_out') NOT NULL");
            DB::statement("ALTER TABLE point_transactions MODIFY type ENUM('purchase_earned','referral_earned','redeemed','refunded','reversed') NOT NULL");
        }

        // Orders already cancelled/refunded whose stock the old code gave back (it wrote a
        // return_in row referencing the order number) count as released, so un-cancelling
        // one of them now takes that stock again instead of leaving it double-counted.
        DB::table('orders')
            ->whereIn('status', ['cancelled', 'refunded'])
            ->whereNull('inventory_released_at')
            ->whereExists(function ($q) {
                $q->select(DB::raw(1))->from('stock_adjustments')
                    ->whereColumn('stock_adjustments.order_id', 'orders.id')
                    ->whereColumn('stock_adjustments.reference', 'orders.order_number')
                    ->where('stock_adjustments.type', 'return_in');
            })
            ->update(['inventory_released_at' => now()]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('order_items', 'flash_sale_product_id')) {
            Schema::table('order_items', function (Blueprint $table) {
                $table->dropColumn(['flash_sale_product_id', 'flash_units']);
            });
        }
        if (Schema::hasColumn('orders', 'inventory_released_at')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropColumn('inventory_released_at');
            });
        }
    }
};
