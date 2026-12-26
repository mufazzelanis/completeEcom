<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pre-computed daily totals (App\Reports\Support\Summary), so the sales, product and P&L
 * reports read a few small rows per day instead of scanning every order and order item.
 * Grain = one shop-calendar day × the dimensions the reports filter by. Rebuilt for a day
 * whenever an order of that day changes, and nightly by `reports:rebuild`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_sales_daily', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->string('channel', 20);
            $table->string('payment_method', 40)->default('');
            $table->string('district', 80)->default('');
            $table->unsignedInteger('orders')->default(0);
            $table->unsignedInteger('items')->default(0);
            $table->decimal('gross', 14, 2)->default(0);
            $table->decimal('discount', 14, 2)->default(0);
            $table->decimal('shipping', 14, 2)->default(0);
            $table->decimal('tax', 14, 2)->default(0);
            $table->decimal('net', 14, 2)->default(0);
            $table->decimal('cogs', 14, 2)->default(0);
            $table->unsignedInteger('items_without_cost')->default(0);
            $table->timestamp('updated_at')->nullable();

            $table->unique(['date', 'channel', 'payment_method', 'district'], 'report_sales_daily_grain');
        });

        Schema::create('report_product_sales_daily', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('brand_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('orders')->default(0);
            $table->unsignedInteger('quantity')->default(0);
            $table->decimal('revenue', 14, 2)->default(0);
            $table->decimal('cost', 14, 2)->default(0);
            $table->timestamp('updated_at')->nullable();

            $table->unique(['date', 'product_id'], 'report_product_sales_daily_grain');
            $table->index(['category_id', 'date']);
            $table->index(['brand_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_product_sales_daily');
        Schema::dropIfExists('report_sales_daily');
    }
};
