<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Keyword pages (/collections/{slug}): one page per search phrase people type into Google —
 * "best sunscreen for oily skin", "chul porar vitamin" — that no single product or category
 * answers. Products are filled from rules (search words, categories, brands, price) plus pinned
 * picks, ordered by trending. See App\Models\SeoCollection.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seo_collections', function (Blueprint $table) {
            $table->id();
            $table->string('title');                       // the H1
            $table->string('slug', 150)->unique();
            $table->string('focus_keyword')->nullable();
            $table->string('meta_title')->nullable();
            $table->string('meta_description', 500)->nullable();
            $table->text('intro')->nullable();             // above the products
            $table->longText('content')->nullable();       // buying guide below the products
            $table->string('rule_search', 500)->nullable(); // comma-separated search phrases
            $table->json('rule_category_ids')->nullable();
            $table->json('rule_brand_ids')->nullable();
            $table->json('pinned_product_ids')->nullable();
            $table->decimal('min_price', 10, 2)->nullable();
            $table->decimal('max_price', 10, 2)->nullable();
            $table->boolean('in_stock_only')->default(false);
            $table->unsignedSmallInteger('product_limit')->default(24);
            $table->json('faqs')->nullable();              // [{q, a}]
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('views')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_collections');
    }
};
