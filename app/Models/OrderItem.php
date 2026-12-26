<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderItem extends Model
{
    protected $fillable = [
        'order_id', 'product_id', 'product_variant_combination_id', 'variant_label',
        'product_name', 'price', 'quantity', 'subtotal',
        'download_expires_at', 'download_count', 'last_downloaded_at',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'subtotal' => 'decimal:2',
        'download_expires_at' => 'datetime',
        'last_downloaded_at' => 'datetime',
    ];

    // Snapshot the buying cost at sale time, so Profit & Loss stays right after later cost changes.
    protected static function booted(): void
    {
        static::created(function (OrderItem $item) {
            if ($item->product_id && ($cost = Product::unitCostFor($item->product_id))) {
                OrderItemCost::create(['order_item_id' => $item->id, 'unit_cost' => $cost['cost'], 'source' => $cost['source'], 'created_at' => now()]);
            }
            \App\Reports\Support\Summary::touch($item->order?->created_at);
        });
        static::updated(fn (OrderItem $item) => \App\Reports\Support\Summary::touch($item->order?->created_at));
        static::deleted(fn (OrderItem $item) => \App\Reports\Support\Summary::touch($item->order?->created_at));
    }

    public function cost()
    {
        return $this->hasOne(OrderItemCost::class);
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function combination()
    {
        return $this->belongsTo(ProductVariantCombination::class, 'product_variant_combination_id');
    }
}
