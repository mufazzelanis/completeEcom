<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * An order's fulfillment record (order_fulfillments, 1:1 with orders): when it was confirmed,
 * shipped or cancelled, why it was cancelled, and the courier, tracking number and courier
 * cost. Kept apart from `orders` so that table stays lean for the storefront.
 */
class OrderFulfillment extends Model
{
    /** Couriers offered on the order page (the courier reports group by these). */
    public const COURIERS = ['Steadfast', 'Pathao', 'RedX', 'Paperfly', 'eCourier', 'Sundarban', 'SA Paribahan', 'Own Delivery', 'Other'];

    /** Cancellation reasons offered on the order page. "Customer did not receive" = failed delivery. */
    public const CANCEL_REASONS = [
        'Customer cancelled', 'Customer not reachable', 'Customer did not receive', 'Fake / test order',
        'Out of stock', 'Duplicate order', 'Price / delivery charge issue', 'Delivery delay', 'Other',
    ];

    /** Which stage time a status sets (first time only). */
    private const STAMPS = ['processing' => 'confirmed_at', 'shipped' => 'shipped_at', 'cancelled' => 'cancelled_at', 'refunded' => 'cancelled_at'];

    protected $fillable = ['order_id', 'confirmed_at', 'shipped_at', 'cancelled_at', 'cancel_reason', 'courier', 'tracking_number', 'courier_charge'];

    protected $casts = [
        'confirmed_at' => 'datetime', 'shipped_at' => 'datetime', 'cancelled_at' => 'datetime', 'courier_charge' => 'decimal:2',
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * Called by Order on create and on every status change: writes the status history row
     * and stamps the matching stage time. $from = null for a new order.
     */
    public static function recordStatus(Order $order, ?string $from): void
    {
        $at = $from === null ? ($order->created_at ?? now()) : now();
        OrderStatusHistory::create([
            'order_id' => $order->id, 'from_status' => $from, 'to_status' => $order->status ?: 'pending',
            'user_id' => auth()->id(), 'created_at' => $at,
        ]);

        $stamp = self::STAMPS[$order->status] ?? null;
        $row = static::firstOrNew(['order_id' => $order->id]);
        if ($stamp && ! $row->{$stamp}) {
            $row->{$stamp} = $at;
        }
        // a phone order typed in as "processing" is confirmed on the spot
        if ($stamp === 'shipped_at' && ! $row->confirmed_at) {
            $row->confirmed_at = $at;
        }
        if ($row->isDirty() || ! $row->exists) {
            $row->save();
        }
    }
}
