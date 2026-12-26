<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The unit cost frozen when an item was sold (order_item_costs, 1:1 with order_items). */
class OrderItemCost extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['order_item_id', 'unit_cost', 'source', 'created_at'];

    protected $casts = ['unit_cost' => 'decimal:2'];

    public function orderItem()
    {
        return $this->belongsTo(OrderItem::class);
    }
}
