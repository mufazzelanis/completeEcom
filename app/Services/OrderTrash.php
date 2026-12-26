<?php

namespace App\Services;

use App\Models\Crm\CrmContact;
use App\Models\DeletedOrder;
use App\Models\Order;
use App\Models\ProductReturn;
use App\Models\VendorTransaction;
use App\Services\Crm\CrmMetrics;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

/**
 * Deleting orders, with a way back. delete() copies the order and everything that belongs to it
 * into deleted_orders and then really removes it; restore() writes the same rows back with the
 * same ids; purge() throws the copy away for good. Nothing is ever purged automatically.
 */
class OrderTrash
{
    /** Rows that go with the order: table => [its column, the table that column points at]. Parents first. */
    public const CHILDREN = [
        'order_items' => ['order_id', 'orders'],
        'order_item_costs' => ['order_item_id', 'order_items'],
        'payments' => ['order_id', 'orders'],
        'order_fulfillments' => ['order_id', 'orders'],
        'order_status_histories' => ['order_id', 'orders'],
        'order_remarks' => ['order_id', 'orders'],
        'blog_conversions' => ['order_id', 'orders'],
        'returns' => ['order_id', 'orders'],
        'return_items' => ['return_id', 'returns'],
        'vendor_transactions' => ['order_id', 'orders'],
    ];

    /** Rows that stay and only point at the order (order_id): unlinked on delete, linked again on restore. */
    public const LINKS = [
        'access_blocks', 'checkout_leads', 'courier_fraud_checks', 'landing_page_visits', 'point_transactions',
        'promo_codes', 'referral_rewards', 'reviews', 'stock_adjustments', 'support_tickets',
    ];

    /** Why this order may not be deleted, or null. */
    public static function blocker(Order $order): ?string
    {
        // Commission a vendor is owed or was already paid: deleting would leave a payout with a
        // total but no breakdown. Cancelled transactions are no money, so they don't count.
        if (VendorTransaction::where('order_id', $order->id)->whereIn('status', ['hold', 'available', 'paid'])->exists()) {
            return 'has vendor commission (owed or paid out) — cancel or refund it instead';
        }
        // a return that already moved stock or money
        if (ProductReturn::where('order_id', $order->id)->whereIn('status', ['approved', 'in_progress', 'completed'])->exists()) {
            return 'has a processed return or refund — its record must stay';
        }

        return null;
    }

    /**
     * Stock: an order that was still to be sent (pending / confirmed) always gives its stock back;
     * for shipped and delivered orders the products left the shop, so only when asked; cancelled
     * and refunded orders already gave it back.
     *
     * @throws RuntimeException with the reason, when the order may not be deleted
     */
    public static function delete(Order $order, ?string $reason = null, bool $returnShippedStock = false): DeletedOrder
    {
        $trashed = DB::transaction(function () use ($order, $reason, $returnShippedStock) {
            $live = Order::whereKey($order->id)->lockForUpdate()->first();
            if (! $live) {
                throw new RuntimeException('is already deleted');
            }
            if ($why = self::blocker($live)) {
                throw new RuntimeException($why);
            }

            $give = in_array($live->status, ['pending', 'processing'], true)
                || ($returnShippedStock && in_array($live->status, ['shipped', 'delivered'], true));
            $released = $give && ! $live->inventory_released_at;
            if ($released) {
                OrderStockService::release($live, 'deleted', auth()->id());
            }

            $row = (array) DB::table('orders')->where('id', $live->id)->first();
            $children = [];
            foreach (self::CHILDREN as $table => [$column, $parent]) {
                $ids = $parent === 'orders' ? [$live->id] : array_column($children[$parent] ?? [], 'id');
                $children[$table] = $ids
                    ? DB::table($table)->whereIn($column, $ids)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all()
                    : [];
            }
            $links = [];
            foreach (self::LINKS as $table) {
                $ids = DB::table($table)->where('order_id', $live->id)->pluck('id')->all();
                if ($ids) {
                    $links[$table] = $ids;
                    DB::table($table)->whereIn('id', $ids)->update(['order_id' => null]);
                }
            }

            $trashed = DeletedOrder::create([
                'order_id' => $live->id,
                'order_number' => $live->order_number,
                'customer_name' => $live->shipping_name,
                'customer_phone' => $live->shipping_phone,
                'status' => $live->status,
                'payment_status' => $live->payment_status,
                'total' => $live->total,
                'items_count' => count($children['order_items']),
                'ordered_at' => $live->created_at,
                'stock_returned' => $released,
                'reason' => $reason ? mb_substr($reason, 0, 255) : null,
                'snapshot' => ['order' => $row, 'children' => $children, 'links' => $links],
                'deleted_by' => auth()->id(),
            ]);

            $live->delete(); // the database removes the child rows

            AuditLogger::log('order.deleted', "Order {$live->order_number} was moved to the trash (total: ৳{$live->total})"
                . ($reason ? " — {$reason}" : ''), null, [
                    'order_number' => $live->order_number, 'total' => $live->total, 'status' => $live->status, 'user_id' => $live->user_id,
                ], ['stock_returned' => $released, 'reason' => $reason]);

            return $trashed;
        });

        self::refreshContact($trashed);

        return $trashed;
    }

    /** @throws RuntimeException when the order cannot be put back */
    public static function restore(DeletedOrder $trashed): Order
    {
        $order = DB::transaction(function () use ($trashed) {
            $entry = DeletedOrder::whereKey($trashed->id)->lockForUpdate()->first();
            if (! $entry) {
                throw new RuntimeException('is not in the trash any more');
            }
            $snap = $entry->snapshot;
            $row = $snap['order'];
            if (DB::table('orders')->where('id', $row['id'])->orWhere('order_number', $row['order_number'])->exists()) {
                throw new RuntimeException('cannot be restored: its number is in use by another order');
            }

            $paymentId = $row['payment_id'] ?? null;
            self::insert('orders', [['payment_id' => null] + $row]);
            foreach (array_keys(self::CHILDREN) as $table) {
                self::insert($table, $snap['children'][$table] ?? []);
            }
            if ($paymentId && DB::table('payments')->where('id', $paymentId)->exists()) {
                DB::table('orders')->where('id', $row['id'])->update(['payment_id' => $paymentId]);
            }
            foreach ($snap['links'] ?? [] as $table => $ids) {
                if (in_array($table, self::LINKS, true)) {
                    // not when it belongs to another order by now (a promo code used again)
                    DB::table($table)->whereIn('id', $ids)->whereNull('order_id')->update(['order_id' => $row['id']]);
                }
            }

            $order = Order::findOrFail($row['id']);
            if ($entry->stock_returned) {
                OrderStockService::reclaim($order, 'restored', auth()->id());
            }
            $entry->delete();
            AuditLogger::log('order.restored', "Order {$order->order_number} was restored from the trash", $order);

            return $order->fresh();
        });

        \App\Reports\Support\Summary::touch($order->created_at);
        self::refreshContact($trashed);

        return $order;
    }

    /** Gone for good. */
    public static function purge(DeletedOrder $trashed): void
    {
        DB::transaction(function () use ($trashed) {
            AuditLogger::log('order.purged', "Order {$trashed->order_number} was permanently deleted (total: ৳{$trashed->total})", null,
                ['order_number' => $trashed->order_number, 'total' => $trashed->total]);
            $trashed->delete();
        });
    }

    /**
     * Writes rows back as they were. The shop may have changed since: columns that no longer exist
     * are left out, and a link to something deleted meanwhile (customer, product, staff member…)
     * is emptied — or, where it may not be empty, that row is skipped.
     */
    private static function insert(string $table, array $rows): void
    {
        if (! $rows || ! Schema::hasTable($table)) {
            return;
        }
        $columns = collect(Schema::getColumns($table))->keyBy('name');
        $rows = array_map(fn ($r) => array_intersect_key($r, $columns->all()), $rows);

        foreach (Schema::getForeignKeys($table) as $fk) {
            if (count($fk['columns']) !== 1) {
                continue;
            }
            $column = $fk['columns'][0];
            $wanted = array_values(array_unique(array_filter(array_column($rows, $column), fn ($v) => $v !== null)));
            if (! $wanted) {
                continue;
            }
            $there = array_flip(DB::table($fk['foreign_table'])->whereIn($fk['foreign_columns'][0], $wanted)->pluck($fk['foreign_columns'][0])->all());
            foreach ($rows as $i => $r) {
                if (($r[$column] ?? null) === null || isset($there[$r[$column]])) {
                    continue;
                }
                if ($columns[$column]['nullable']) {
                    $rows[$i][$column] = null;
                } else {
                    unset($rows[$i]);
                }
            }
        }
        foreach (array_chunk(array_values($rows), 200) as $chunk) {
            DB::table($table)->insert($chunk);
        }
    }

    /** The CRM customer's order count, spend and segment follow. Never fails the delete itself. */
    private static function refreshContact(DeletedOrder $trashed): void
    {
        try {
            $id = $trashed->orderRow()['crm_contact_id'] ?? null;
            if ($id && ($contact = CrmContact::find($id))) {
                app(CrmMetrics::class)->refreshContact($contact);
            }
        } catch (Throwable $e) {
            Log::warning('CRM refresh after deleting/restoring an order failed: ' . $e->getMessage());
        }
    }
}
