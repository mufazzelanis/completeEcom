<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One order status change and who made it (written by Order::booted, read by the Report Center). */
class OrderStatusHistory extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['order_id', 'from_status', 'to_status', 'user_id', 'note', 'created_at'];

    protected $casts = ['created_at' => 'datetime'];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
