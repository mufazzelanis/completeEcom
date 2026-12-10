<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WebVital extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['mobile' => 'boolean', 'created_at' => 'datetime'];

    /** Page groups people think in — homepage, product, category… — from the URL path. */
    public static function pageType(string $path): string
    {
        return match (true) {
            $path === '/' => 'home',
            str_starts_with($path, '/products/') => 'product',
            str_starts_with($path, '/shop/category/') => 'category',
            str_starts_with($path, '/shop/brand/'), str_starts_with($path, '/brand/') => 'brand',
            str_starts_with($path, '/shop') => 'shop',
            str_starts_with($path, '/collections') => 'collection',
            str_starts_with($path, '/blog') => 'blog',
            str_starts_with($path, '/cart'), str_starts_with($path, '/checkout') => 'checkout',
            default => 'other',
        };
    }
}
