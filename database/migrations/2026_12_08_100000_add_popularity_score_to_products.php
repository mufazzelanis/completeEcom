<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Trending rank for the shop's default order — filled by App\Support\Popularity. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->unsignedInteger('popularity_score')->default(0)->after('views');
            $table->index(['is_active', 'approval_status', 'popularity_score'], 'products_trending_sort_index');
        });

        // first scores right away, so the shop isn't in "everything 0" order until the next run
        try {
            \App\Support\Popularity::recompute();
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex('products_trending_sort_index');
            $table->dropColumn('popularity_score');
        });
    }
};
