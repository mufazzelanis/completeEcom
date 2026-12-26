<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payment;

/**
 * Cancelled order ⇒ failed payment. Called from the Order model, so every way of cancelling
 * (order page, list, bulk, quick view, the customer's own "Cancel") behaves the same.
 *
 * Only money that never arrived is failed: a payment still "pending" or waiting for
 * verification. A paid order keeps "paid" when it is cancelled, because the shop is holding the
 * customer's money — it shows up as "refund due" instead (Order::refundDue()).
 *
 * The updates carry their own "still pending?" condition, so a payment verified a moment
 * earlier in another tab is never overwritten.
 */
class OrderPaymentSync
{
    private const OPEN = ['pending', 'pending_verification'];

    public static function enabled(): bool
    {
        return setting('cancel_fails_payment', '1') == '1';
    }

    public static function statusChanged(Order $order, ?string $from): void
    {
        if ($order->status === 'cancelled') {
            if (self::enabled()) {
                self::fail($order);
            }
        } elseif ($from === 'cancelled') {
            $order->status === 'refunded' ? self::forget($order) : self::putBack($order);
        }
    }

    /** @return bool whether the order's payment was open and is failed now */
    public static function fail(Order $order): bool
    {
        $changed = Order::whereKey($order->id)->where('status', 'cancelled')->where('payment_status', 'pending')
            ->update(['payment_before_cancel' => 'pending', 'payment_status' => 'failed']);
        if (! $changed) {
            return false;
        }
        foreach (self::OPEN as $status) {
            Payment::where('order_id', $order->id)->where('status', $status)
                ->update(['status_before_cancel' => $status, 'status' => 'failed']);
        }
        self::mirror($order, 'failed', 'pending');

        return true;
    }

    /** The order is live again: undo what fail() did, and nothing else. */
    private static function putBack(Order $order): void
    {
        $before = Order::whereKey($order->id)->where('payment_status', 'failed')->value('payment_before_cancel');
        if (! $before) {
            self::forget($order);

            return;
        }
        Order::whereKey($order->id)->where('payment_status', 'failed')
            ->update(['payment_status' => $before, 'payment_before_cancel' => null]);
        foreach (self::OPEN as $status) {
            Payment::where('order_id', $order->id)->where('status', 'failed')->where('status_before_cancel', $status)
                ->update(['status' => $status, 'status_before_cancel' => null]);
        }
        self::mirror($order, $before, null);
    }

    /** Staff chose a payment status by hand (or refunded the order): there is nothing left to undo. */
    public static function forget(Order $order): void
    {
        Order::whereKey($order->id)->whereNotNull('payment_before_cancel')->update(['payment_before_cancel' => null]);
        Payment::where('order_id', $order->id)->whereNotNull('status_before_cancel')->update(['status_before_cancel' => null]);
        $order->setAttribute('payment_before_cancel', null);
        $order->syncOriginalAttribute('payment_before_cancel');
    }

    private static function mirror(Order $order, string $paymentStatus, ?string $before): void
    {
        $order->forceFill(['payment_status' => $paymentStatus, 'payment_before_cancel' => $before]);
        $order->syncOriginalAttributes(['payment_status', 'payment_before_cancel']);
        $order->unsetRelation('payment');
        $order->unsetRelation('payments');
    }
}
