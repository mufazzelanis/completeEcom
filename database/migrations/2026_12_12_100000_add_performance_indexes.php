<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for queries that scanned whole tables (EXPLAIN type=ALL):
 * - carts by session_id: the guest cart count on every page and the live-visitor ping
 * - orders by date / status+date: dashboard, reports, live visitors
 * - orders by phone+date: the landing page's duplicate-order check, checkout-lead reminders
 * - product_views / search_queries / carts by date: the hourly Trending score and the prunes
 */
return new class extends Migration
{
    private const INDEXES = [
        'carts' => ['carts_session_id_index' => ['session_id'], 'carts_created_at_product_id_index' => ['created_at', 'product_id']],
        'orders' => ['orders_created_at_index' => ['created_at'], 'orders_status_created_at_index' => ['status', 'created_at'], 'orders_shipping_phone_created_at_index' => ['shipping_phone', 'created_at']],
        'product_views' => ['product_views_viewed_at_product_id_index' => ['viewed_at', 'product_id']],
        'search_queries' => ['search_queries_searched_at_index' => ['searched_at']],
    ];

    private function has(string $table, string $index): bool
    {
        return collect(DB::select("SHOW INDEX FROM `{$table}`"))->contains(fn ($r) => $r->Key_name === $index);
    }

    public function up(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($indexes as $name => $columns) {
                if (! $this->has($table, $name) && Schema::hasColumns($table, $columns)) {
                    Schema::table($table, fn ($t) => $t->index($columns, $name));
                }
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            foreach (array_keys($indexes) as $name) {
                if (Schema::hasTable($table) && $this->has($table, $name)) {
                    Schema::table($table, fn ($t) => $t->dropIndex($name));
                }
            }
        }
    }
};
