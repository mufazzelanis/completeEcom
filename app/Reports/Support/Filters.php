<?php

namespace App\Reports\Support;

use App\Http\Controllers\Admin\OrderController;
use App\Models\OrderFulfillment;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Every filter a report can offer, by key. A report lists the keys it uses; the page renders
 * them and the report reads the values through ReportContext::f().
 *  type: select (options = [value => label]) · number · text
 */
class Filters
{
    /** Roles that are not staff (for the staff filter and reports). */
    public const NOT_STAFF = ['customer', 'user', 'vendor', 'system'];

    public static function get(string $key): ?array
    {
        $opt = fn (string $k, \Closure $c) => Cache::remember("report-filter:{$k}", 300, $c);

        return match ($key) {
            'status' => ['label' => 'Order status', 'type' => 'select', 'options' => array_combine(OrderController::STATUSES, array_map('ucfirst', OrderController::STATUSES))],
            'payment_method' => ['label' => 'Payment method', 'type' => 'select', 'options' => $opt('pm', fn () => self::distinct('orders', 'payment_method'))],
            'payment_status' => ['label' => 'Payment status', 'type' => 'select', 'options' => ['pending' => 'Pending', 'paid' => 'Paid', 'failed' => 'Failed', 'refunded' => 'Refunded']],
            'district' => ['label' => 'District', 'type' => 'select', 'options' => $opt('district', function () {
                $d = Q::district('orders');

                return DB::table('orders')->selectRaw("{$d} AS v")->groupBy("v")->orderBy("v")->limit(300)->pluck('v', 'v')->all();
            })],
            'division' => ['label' => 'Division', 'type' => 'select', 'options' => array_combine(array_keys(BdGeo::DIVISIONS), array_keys(BdGeo::DIVISIONS)) + ['Other' => 'Other']],
            'channel' => ['label' => 'Channel', 'type' => 'select', 'options' => ['Website' => 'Website', 'Landing Page' => 'Landing Page', 'Phone' => 'Phone order']],
            'courier' => ['label' => 'Courier', 'type' => 'select', 'options' => array_combine(OrderFulfillment::COURIERS, OrderFulfillment::COURIERS)],
            'zone' => ['label' => 'Delivery zone', 'type' => 'select', 'options' => $opt('zone', fn () => self::distinct('orders', 'shipping_zone'))],
            'coupon' => ['label' => 'Coupon / promo code', 'type' => 'select', 'options' => $opt('coupon', fn () => self::distinct('orders', 'coupon_code'))],
            'cancel_reason' => ['label' => 'Cancel reason', 'type' => 'select', 'options' => array_combine(OrderFulfillment::CANCEL_REASONS, OrderFulfillment::CANCEL_REASONS)],
            'category_id' => ['label' => 'Category', 'type' => 'select', 'options' => $opt('cat', fn () => DB::table('categories')->orderBy('name')->pluck('name', 'id')->all())],
            'brand_id' => ['label' => 'Brand', 'type' => 'select', 'options' => $opt('brand', fn () => DB::table('brands')->orderBy('name')->pluck('name', 'id')->all())],
            'product_id' => ['label' => 'Product', 'type' => 'select', 'options' => $opt('product', fn () => DB::table('products')->orderBy('name')->limit(1000)->pluck('name', 'id')->all())],
            'warehouse_id' => ['label' => 'Warehouse', 'type' => 'select', 'options' => $opt('wh', fn () => DB::table('warehouses')->orderBy('name')->pluck('name', 'id')->all())],
            'supplier_id' => ['label' => 'Supplier', 'type' => 'select', 'options' => $opt('sup', fn () => DB::table('suppliers')->orderBy('name')->pluck('name', 'id')->all())],
            'reason_id' => ['label' => 'Reason', 'type' => 'select', 'options' => $opt('reason', fn () => DB::table('stock_reasons')->orderBy('sort_order')->pluck('label', 'id')->all())],
            'adj_type' => ['label' => 'Movement', 'type' => 'select', 'options' => ['in' => 'Stock in', 'out' => 'Stock out']],
            'expense_category' => ['label' => 'Expense type', 'type' => 'select', 'options' => $opt('expcat', fn () => DB::table('expense_categories')->orderBy('sort_order')->pluck('name', 'id')->all())],
            'staff_id' => ['label' => 'Staff', 'type' => 'select', 'options' => $opt('staff', fn () => DB::table('users')->whereNotIn('role', self::NOT_STAFF)->orderBy('name')->pluck('name', 'id')->all())],
            'rating' => ['label' => 'Rating', 'type' => 'select', 'options' => [5 => '★★★★★ 5', 4 => '★★★★ 4', 3 => '★★★ 3', 2 => '★★ 2', 1 => '★ 1']],
            'refund_type' => ['label' => 'Return type', 'type' => 'select', 'options' => ['refund' => 'Refund', 'exchange' => 'Exchange', 'store_credit' => 'Store credit']],
            'return_status' => ['label' => 'Return status', 'type' => 'select', 'options' => $opt('rs', fn () => self::distinct('returns', 'status'))],
            'source' => ['label' => 'Traffic source', 'type' => 'select', 'options' => $opt('src', fn () => self::distinct('visitor_sessions', 'source'))],
            'device' => ['label' => 'Device', 'type' => 'select', 'options' => $opt('dev', fn () => self::distinct('visitor_sessions', 'device'))],
            'landing_page_id' => ['label' => 'Campaign / landing page', 'type' => 'select', 'options' => $opt('lp', fn () => DB::table('landing_pages')->orderBy('title')->pluck('title', 'id')->all())],
            'stock_limit' => ['label' => 'Stock at or below', 'type' => 'number', 'placeholder' => 'Product threshold'],
            'days' => ['label' => 'No order for (days)', 'type' => 'number', 'placeholder' => '90'],
            'min_orders' => ['label' => 'Min. orders', 'type' => 'number', 'placeholder' => '2'],
            'min_amount' => ['label' => 'Min. spent ৳', 'type' => 'number', 'placeholder' => '0'],
            'expiry_days' => ['label' => 'Expiring within (days)', 'type' => 'number', 'placeholder' => '30'],
            'q' => ['label' => 'Search', 'type' => 'text', 'placeholder' => 'Name, phone, order no…'],
            default => self::fromCategories($key),
        };
    }

    /** Extra filters a category class defines itself (static filters(): [key => definition]). */
    private static function fromCategories(string $key): ?array
    {
        foreach (\App\Reports\ReportRegistry::CATEGORIES as [, $class]) {
            if (class_exists($class) && method_exists($class, "filters")) {
                $defs = $class::filters();
                if (isset($defs[$key])) {
                    return $defs[$key];
                }
            }
        }

        return null;
    }

    private static function distinct(string $table, string $col): array
    {
        return DB::table($table)->whereNotNull($col)->where($col, '!=', '')->distinct()->orderBy($col)->limit(300)
            ->pluck($col)->mapWithKeys(fn ($v) => [$v => ucwords(str_replace(['_', '-'], ' ', (string) $v))])->all();
    }
}
