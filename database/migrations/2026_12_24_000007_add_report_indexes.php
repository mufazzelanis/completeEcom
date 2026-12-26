<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Indexes the live report queries filter and group by (no new columns). */
return new class extends Migration
{
    private array $indexes = [
        'orders' => ['orders_rpt_created_status' => ['created_at', 'status'], 'orders_rpt_phone' => ['shipping_phone'], 'orders_rpt_delivered' => ['delivered_at']],
        'payments' => ['payments_rpt_created_status' => ['created_at', 'status']],
        'visitor_sessions' => ['visitor_sessions_rpt_started' => ['started_at', 'source']],
        'product_views' => ['product_views_rpt_viewed' => ['viewed_at', 'product_id']],
        'search_queries' => ['search_queries_rpt_searched' => ['searched_at']],
        'stock_adjustments' => ['stock_adjustments_rpt_type' => ['type', 'created_at']],
        'returns' => ['returns_rpt_created' => ['created_at', 'status']],
    ];

    public function up(): void
    {
        foreach ($this->indexes as $table => $list) {
            foreach ($list as $name => $cols) {
                if (Schema::hasTable($table) && ! Schema::hasIndex($table, $name)) {
                    Schema::table($table, fn (Blueprint $t) => $t->index($cols, $name));
                }
            }
        }
    }

    public function down(): void
    {
        foreach ($this->indexes as $table => $list) {
            foreach (array_keys($list) as $name) {
                if (Schema::hasTable($table) && Schema::hasIndex($table, $name)) {
                    Schema::table($table, fn (Blueprint $t) => $t->dropIndex($name));
                }
            }
        }
    }
};
