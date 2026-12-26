<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A product's current buying cost (product_costs, 1:1 with products). */
class ProductCost extends Model
{
    protected $fillable = ['product_id', 'cost_price', 'updated_by'];

    protected $casts = ['cost_price' => 'decimal:2'];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
