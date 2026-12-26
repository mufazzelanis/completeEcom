<?php

namespace App\Models;

use App\Services\PointsService;
use App\Services\ReferralService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Order extends Model
{
    protected $fillable = [
        'user_id', 'crm_contact_id', 'guest_email', 'guest_token', 'payment_id', 'order_number', 'status', 'subtotal', 'discount', 'shipping', 'tax', 'total',
        'coupon_code', 'payment_method', 'payment_status', 'payment_charge',
        'shipping_name', 'shipping_phone', 'shipping_address', 'shipping_city',
        'shipping_state', 'shipping_zip', 'shipping_country', 'shipping_zone', 'notes', 'admin_note',
        'fraud_score', 'fraud_flags', 'is_fraud_flagged', 'fraud_checked_at',
        'points_awarded_at', 'points_redeemed', 'points_discount_value',
        'landing_page_id', 'landing_page_data',
        'source', 'created_by',
        'delivered_at', 'review_requested_at', 'review_token',
        'is_preorder', 'advance_amount',
    ];


    protected $casts = [
        'subtotal'               => 'decimal:2',
        'discount'               => 'decimal:2',
        'shipping'               => 'decimal:2',
        'total'                  => 'decimal:2',
        'tax'                    => 'decimal:2',
        'points_discount_value'  => 'decimal:2',
        'fraud_flags'            => 'array',
        'is_fraud_flagged'       => 'boolean',
        'is_preorder'            => 'boolean',
        'advance_amount'         => 'decimal:2',
        'fraud_checked_at'       => 'datetime',
        'points_awarded_at'      => 'datetime',
        'landing_page_data'      => 'array',
        'delivered_at'           => 'datetime',
        'inventory_released_at'  => 'datetime',
        'review_requested_at'    => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();
        static::creating(function ($order) {
            if (empty($order->guest_token) && !$order->user_id) {
                $order->guest_token = Str::random(64);
            }
            // Which phone/browser a customer's own order came from (order page → Device box, Block
            // Center). Not for a phone order: that would be the admin's own computer.
            $request = request();
            if (! $order->created_by && $order->source !== 'phone' && $request->attributes->has(\App\Http\Middleware\VisitorId::COOKIE)
                && \App\Services\AccessGuard::ready()) {
                $who = \App\Services\AccessGuard::identify($request);
                $order->forceFill([
                    'ip_address' => $who['ip'], 'visitor_id' => $who['visitor_id'], 'device_key' => $who['device_key'], 'device_fp' => $who['device_fp'],
                    'user_agent' => mb_scrub(mb_substr((string) $request->userAgent(), 0, 255)),
                ]);
            }
        });
        // Stamped the first time an order reaches "delivered", whatever path changes the status
        // — the post-delivery review request (reviews:send-requests) is timed from this.
        static::saving(function ($order) {
            if ($order->isDirty('status') && in_array($order->status, ['delivered', 'completed'], true) && !$order->delivered_at) {
                $order->delivered_at = now();
            }
        });
        // Report Center bookkeeping, in its own tables: status history, fulfillment stage times,
        // and the daily summary of the order's day (rebuilt once, after the response).
        static::created(function ($order) {
            OrderFulfillment::recordStatus($order, null);
            \App\Services\OrderPaymentSync::statusChanged($order, null);
            \App\Reports\Support\Summary::touch($order->created_at);
        });
        static::updated(function ($order) {
            // staff picked a payment status themselves: a later re-open must not undo it
            if ($order->wasChanged('payment_status') && $order->payment_before_cancel) {
                \App\Services\OrderPaymentSync::forget($order);
            }
            if ($order->wasChanged('status')) {
                OrderFulfillment::recordStatus($order, $order->getOriginal('status'));
                // cancelled → the unpaid payment fails; re-opened → it is pending again
                \App\Services\OrderPaymentSync::statusChanged($order, $order->getOriginal('status'));
            }
            if ($order->wasChanged(['status', 'payment_status', 'total', 'subtotal', 'discount', 'shipping', 'tax', 'payment_method', 'shipping_state', 'shipping_city', 'source', 'landing_page_id'])) {
                \App\Reports\Support\Summary::touch($order->created_at);
            }
        });
        static::deleted(fn ($order) => \App\Reports\Support\Summary::touch($order->created_at));
        static::updated(function ($order) {
            if ($order->wasChanged('payment_status') && $order->payment_status === 'paid') {
                PointsService::awardPurchasePoints($order);
                // Moved here from CheckoutController::store() — it used to fire the
                // instant an order was placed, before any payment was confirmed. A
                // throwaway-phone-number account could place one unpaid/COD order using
                // someone else's referral code, collect the referrer's reward
                // immediately, then cancel/abandon the order with nothing clawing the
                // points back — repeatable with a fresh number each time. Gating on
                // payment_status actually reaching "paid" (same trigger as the
                // purchase-points reward above) closes that farming loop.
                ReferralService::maybeReward($order);
            }
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Short, unguessable link to this order's review page (/r/{token}) — works without an
     * account, so a customer who ordered with only a phone number can still review. The token
     * is created on first use and kept, so every message about this order carries the same link.
     */
    public function reviewUrl(): string
    {
        if (!$this->review_token) {
            do {
                $token = Str::random(12);
            } while (static::where('review_token', $token)->exists());
            $this->forceFill(['review_token' => $token])->saveQuietly();
        }

        return route('reviews.request', $this->review_token);
    }

    public function crmContact()
    {
        return $this->belongsTo(\App\Models\Crm\CrmContact::class, 'crm_contact_id');
    }

    public function landingPage()
    {
        return $this->belongsTo(LandingPage::class);
    }

    // Which admin typed this order in by hand (source === 'phone') — null for every
    // customer-placed order (web checkout, guest checkout, landing pages).
    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Staff remarks (call outcomes, courier notes…), newest first. */
    public function remarks()
    {
        return $this->hasMany(OrderRemark::class)->latest();
    }

    public function latestRemark()
    {
        return $this->hasOne(OrderRemark::class)->latestOfMany();
    }

    /** Courier, stage times and cancel reason (order_fulfillments, 1:1). */
    public function fulfillment()
    {
        return $this->hasOne(OrderFulfillment::class);
    }

    /** Every status change, oldest first (order_status_histories). */
    public function statusHistories()
    {
        return $this->hasMany(OrderStatusHistory::class)->orderBy('created_at')->orderBy('id');
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payment()
    {
        return $this->belongsTo(Payment::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function returns()
    {
        return $this->hasMany(\App\Models\ProductReturn::class);
    }

    /**
     * Open orders whose latest remark is a "call later" due by the end of today (store time),
     * overdue ones included — the morning call list.
     */
    public function scopeCallBackDue($query)
    {
        return $query->whereNotIn('status', ['delivered', 'cancelled', 'refunded'])
            ->whereHas('latestRemark', fn ($r) => $r->where('outcome', 'call_later')->where('follow_up_at', '<=', site_now()->endOfDay()->utc()));
    }

    /** Cancelled, but the customer's money is still with the shop. */
    public function refundDue(): bool
    {
        return $this->status === 'cancelled' && $this->payment_status === 'paid';
    }

    public function isGuest(): bool
    {
        return is_null($this->user_id);
    }

    public function accessibleBy(?int $userId, ?string $token = null): bool
    {
        if ($this->user_id && $userId === $this->user_id) {
            return true;
        }
        if ($this->guest_token && $token === $this->guest_token) {
            return true;
        }
        return false;
    }

    public static function generateOrderNumber(): string
    {
        return 'ORD-' . strtoupper(uniqid());
    }

    public static function generateGuestToken(): string
    {
        return Str::random(64);
    }

    public function getStatusBadgeAttribute(): string
    {
        return match($this->status) {
            'pending'    => 'bg-yellow-100 text-yellow-800 dark:bg-yellow-500/15 dark:text-yellow-400',
            'processing' => 'bg-blue-100 text-blue-800 dark:bg-blue-500/15 dark:text-blue-400',
            'shipped'    => 'bg-purple-100 text-purple-800 dark:bg-purple-500/15 dark:text-purple-400',
            'delivered'  => 'bg-green-100 text-green-800 dark:bg-green-500/15 dark:text-green-400',
            'cancelled'  => 'bg-red-100 text-red-800 dark:bg-red-500/15 dark:text-red-400',
            'refunded'   => 'bg-gray-100 text-gray-800 dark:bg-gray-500/15 dark:text-gray-400',
            default      => 'bg-gray-100 text-gray-800 dark:bg-gray-500/15 dark:text-gray-400',
        };
    }

    public function getPaymentStatusBadgeAttribute(): string
    {
        return match($this->payment_status) {
            'paid'    => 'bg-green-100 text-green-800 dark:bg-green-500/15 dark:text-green-400',
            'pending' => 'bg-yellow-100 text-yellow-800 dark:bg-yellow-500/15 dark:text-yellow-400',
            'failed'  => 'bg-red-100 text-red-800 dark:bg-red-500/15 dark:text-red-400',
            'refunded'=> 'bg-gray-100 text-gray-800 dark:bg-gray-500/15 dark:text-gray-400',
            default   => 'bg-gray-100 text-gray-800 dark:bg-gray-500/15 dark:text-gray-400',
        };
    }
}
