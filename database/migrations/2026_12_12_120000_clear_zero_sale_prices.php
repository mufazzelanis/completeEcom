<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** A sale price of 0 means "no sale" (see Product::setSalePriceAttribute) — clear any already saved. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('products')->where('sale_price', '<=', 0)->update(['sale_price' => null]);
    }

    public function down(): void
    {
    }
};
