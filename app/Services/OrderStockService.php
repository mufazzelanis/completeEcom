<?php

namespace App\Services;

use App\Models\Coupon;
use App\Models\FlashSaleProduct;
use App\Models\Order;
use App\Models\PointTransaction;
use App\Models\PromoCode;
use App\Models\ReturnItem;
use App\Models\StockAdjustment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Everything an order "holds" while it is live — stock, redeemed points, earned points, the
 * coupon / promo-code use and flash-sale units — and handing it back when the order is
 * cancelled or refunded, then taking it again if an admin moves the order back to an active
 * status.
 *
 * orders.inventory_released_at is the single switch: release() only runs while it is null and
 * sets it; reclaim() only runs while it is set and clears it. So cancel → un-cancel → cancel,
 * cancelled → refunded, or the same click sent twice never double-counts anything.
 */
class OrderStockService
{
    public const TERMINAL = ['cancelled', 'refunded'];

    /** Old name kept for the callers: releases when $newStatus is cancelled/refunded. */
    public static function restoreIfNeeded(Order $order, string $newStatus, ?int $adjustedBy): void
    {
        if (in_array($newStatus, self::TERMINAL, true)) {
            self::release($order, $newStatus, $adjustedBy);
        }
    }

    /** Called on every admin status change: releases on the way into cancelled/refunded, reclaims on the way out. */
    public static function syncStatus(Order $order, string $oldStatus, string $newStatus, ?int $adjustedBy): void
    {
        $wasTerminal = in_array($oldStatus, self::TERMINAL, true);
        $isTerminal = in_array($newStatus, self::TERMINAL, true);

        if ($isTerminal) {
            self::release($order, $newStatus, $adjustedBy);
        } elseif ($wasTerminal) {
            self::reclaim($order, $newStatus, $adjustedBy);
        }
    }

    public static function release(Order $order, string $reason, ?int $adjustedBy): void
    {
        DB::transaction(function () use ($order, $reason, $adjustedBy) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->first();
            if (! $locked || $locked->inventory_released_at) {
                return;
            }

            if (! $locked->is_preorder) {
                self::moveStock($locked, +1, "Order {$reason}", $adjustedBy);
            }
            self::releaseFlashUnits($locked);
            self::releasePoints($locked);
            self::releaseDiscountCode($locked);

            $locked->forceFill(['inventory_released_at' => now()])->saveQuietly();
            $order->inventory_released_at = $locked->inventory_released_at;
        });
    }

    public static function reclaim(Order $order, string $newStatus, ?int $adjustedBy): void
    {
        DB::transaction(function () use ($order, $newStatus, $adjustedBy) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->first();
            if (! $locked || ! $locked->inventory_released_at) {
                return;
            }

            if (! $locked->is_preorder) {
                self::moveStock($locked, -1, "Order re-opened ({$newStatus})", $adjustedBy);
            }
            self::reclaimPoints($locked);
            self::reclaimDiscountCode($locked);
            // flash-sale units are not taken again: the sale may be over, and its counter only
            // limits how many more people can buy at the flash price.

            $locked->forceFill(['inventory_released_at' => null])->saveQuietly();
            $order->inventory_released_at = null;
        });

        // earned points that release() took back come again if the order is still paid
        $order->refresh();
        if ($order->payment_status === 'paid') {
            PointsService::awardPurchasePoints($order);
        }
    }

    /**
     * $direction +1 gives the order's stock back, -1 takes it again. Mirrors exactly what
     * checkout decremented for each line (bundle → its components, variant → the combination
     * and the product total), minus whatever an approved customer return already put back.
     */
    private static function moveStock(Order $order, int $direction, string $reason, ?int $adjustedBy): void
    {
        $order->load(['items.product.bundleItems.itemProduct', 'items.combination']);

        $returned = ReturnItem::whereIn('order_item_id', $order->items->pluck('id'))
            ->whereHas('productReturn', fn ($q) => $q->where('status', '!=', 'rejected'))
            ->selectRaw('order_item_id, SUM(quantity_approved) AS n')
            ->groupBy('order_item_id')
            ->pluck('n', 'order_item_id');

        $type = $direction > 0 ? 'return_in' : 'order_out';

        foreach ($order->items as $item) {
            $qty = $item->quantity - (int) ($returned[$item->id] ?? 0);
            if ($qty <= 0 || ! $item->product) {
                continue;
            }

            if ($item->product->isBundle()) {
                foreach ($item->product->bundleItems as $bundleItem) {
                    if (! $bundleItem->itemProduct) {
                        continue;
                    }
                    self::adjust($bundleItem->itemProduct, $bundleItem->quantity * $qty * $direction, $type, $order,
                        "{$reason} (bundle: {$item->product->name})", $adjustedBy);
                }
                $item->product->refreshBundleStock();
                continue;
            }

            if ($item->product_variant_combination_id && $item->combination) {
                $item->combination->increment('stock', $qty * $direction);
            }

            self::adjust($item->product, $qty * $direction, $type, $order, $reason, $adjustedBy);
        }
    }

    private static function adjust($product, int $delta, string $type, Order $order, string $reason, ?int $adjustedBy): void
    {
        $product->refresh();
        $before = (int) $product->stock;
        $product->increment('stock', $delta);

        StockAdjustment::create([
            'product_id'   => $product->id,
            'order_id'     => $order->id,
            'type'         => $type,
            'quantity'     => abs($delta),
            'stock_before' => $before,
            'stock_after'  => $before + $delta,
            'reference'    => $order->order_number,
            'reason'       => $reason,
            'adjusted_by'  => $adjustedBy,
        ]);
    }

    private static function releaseFlashUnits(Order $order): void
    {
        foreach ($order->items()->where('flash_units', '>', 0)->whereNotNull('flash_sale_product_id')->get() as $item) {
            $row = FlashSaleProduct::whereKey($item->flash_sale_product_id)->lockForUpdate()->first();
            if ($row) {
                $row->decrement('sold_count', min((int) $row->sold_count, (int) $item->flash_units));
            }
            $item->forceFill(['flash_units' => 0])->saveQuietly();
        }
    }

    private static function releasePoints(Order $order): void
    {
        if (! $order->user_id) {
            return;
        }
        $user = User::whereKey($order->user_id)->lockForUpdate()->first();
        if (! $user) {
            return;
        }

        // points the customer spent on this order come back
        if ((int) $order->points_redeemed > 0) {
            $user->increment('points_balance', (int) $order->points_redeemed);
            PointTransaction::create([
                'user_id'     => $user->id,
                'type'        => 'refunded',
                'points'      => (int) $order->points_redeemed,
                'order_id'    => $order->id,
                'description' => "Returned {$order->points_redeemed} pts — order {$order->order_number} cancelled",
            ]);
        }

        // points earned for paying this order are taken back (never below zero)
        if ($order->points_awarded_at) {
            $earned = (int) PointTransaction::where('order_id', $order->id)->where('type', 'purchase_earned')->sum('points');
            $take = min($earned, max(0, (int) $user->fresh()->points_balance));
            if ($take > 0) {
                $user->decrement('points_balance', $take);
                PointTransaction::create([
                    'user_id'     => $user->id,
                    'type'        => 'reversed',
                    'points'      => -$take,
                    'order_id'    => $order->id,
                    'description' => "Removed {$take} pts — order {$order->order_number} cancelled",
                ]);
            }
            $order->forceFill(['points_awarded_at' => null])->saveQuietly();
        }
    }

    private static function reclaimPoints(Order $order): void
    {
        if (! $order->user_id || (int) $order->points_redeemed <= 0) {
            return;
        }
        $user = User::whereKey($order->user_id)->lockForUpdate()->first();
        if (! $user) {
            return;
        }
        // the order still carries its points discount, so the points are spent again —
        // as many as the customer still has
        $take = min((int) $order->points_redeemed, max(0, (int) $user->points_balance));
        if ($take > 0) {
            $user->decrement('points_balance', $take);
            PointTransaction::create([
                'user_id'     => $user->id,
                'type'        => 'redeemed',
                'points'      => -$take,
                'order_id'    => $order->id,
                'description' => "Redeemed {$take} pts again — order {$order->order_number} re-opened",
            ]);
        }
    }

    private static function releaseDiscountCode(Order $order): void
    {
        if (! $order->coupon_code) {
            return;
        }

        $promo = PromoCode::where('order_id', $order->id)->first();
        if ($promo) {
            $promo->update(['used_at' => null, 'order_id' => null, 'user_id' => null]);
            \App\Models\PromoCodeBatch::whereKey($promo->batch_id)->where('used_count', '>', 0)->decrement('used_count');
            return;
        }

        Coupon::where('code', $order->coupon_code)->where('used_count', '>', 0)->decrement('used_count');
    }

    private static function reclaimDiscountCode(Order $order): void
    {
        if (! $order->coupon_code) {
            return;
        }

        $promo = PromoCode::where('code', $order->coupon_code)->first();
        if ($promo) {
            // only if nobody else has used the code in the meantime
            $claimed = PromoCode::whereKey($promo->id)->whereNull('used_at')
                ->update(['used_at' => now(), 'order_id' => $order->id, 'user_id' => $order->user_id]);
            if ($claimed) {
                $promo->batch?->increment('used_count');
            }
            return;
        }

        Coupon::where('code', $order->coupon_code)->increment('used_count');
    }
}
