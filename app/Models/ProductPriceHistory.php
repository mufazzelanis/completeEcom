<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A product's price / sale price before and after one edit (written by Product::booted). */
class ProductPriceHistory extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['product_id', 'old_price', 'new_price', 'old_sale_price', 'new_sale_price', 'changed_by', 'created_at'];

    protected $casts = ['created_at' => 'datetime'];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function changedBy()
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
