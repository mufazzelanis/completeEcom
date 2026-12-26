<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Buying cost, for Profit & Loss — in their own tables, not on products / order_items:
 *  - product_costs (1:1 product): the current cost price an admin enters.
 *  - order_item_costs (1:1 order item): the unit cost frozen at the moment of sale, so later
 *    cost changes never rewrite past profit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_costs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('cost_price', 12, 2);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('order_item_costs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_item_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('unit_cost', 12, 2);
            $table->string('source', 20)->default('product'); // product | purchase_avg
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_item_costs');
        Schema::dropIfExists('product_costs');
    }
};
