<?php

namespace App\Reports\Support;

use App\Reports\ReportContext;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The Report Center's shared definitions. Every report builds on these, so "a sale", "net
 * sales" or "the district" mean the same thing on every page (and match the dashboard).
 *
 *  - A sale = an order that is not cancelled/refunded and whose payment isn't refunded,
 *    counted on the day it was placed (shop calendar).
 *  - Net sales = order total (items − discount + shipping + tax).
 *  - District = shipping "District" field, falling back to City.
 *  - Channel = Phone (typed in by staff), Landing Page, or Website.
 */
class Q
{
    public const NOT_SALE = ['cancelled', 'refunded'];

    public static function offset(): string
    {
        return site_now()->format('P');
    }

    /** A UTC column read on the shop's clock. */
    public static function local(string $col): string
    {
        return "CONVERT_TZ({$col}, '+00:00', '" . self::offset() . "')";
    }

    /** Period key for grouping: Y-m-d (day / week start, Monday) · Y-m · Y. */
    public static function bucket(string $col, string $group): string
    {
        $l = self::local($col);

        return match ($group) {
            'week' => "DATE(DATE_SUB({$l}, INTERVAL WEEKDAY({$l}) DAY))",
            'month' => "DATE_FORMAT({$l}, '%Y-%m')",
            'year' => "DATE_FORMAT({$l}, '%Y')",
            default => "DATE({$l})",
        };
    }

    public static function district(string $o = 'o'): string
    {
        return "IF(TRIM(COALESCE({$o}.shipping_state, '')) <> '', TRIM({$o}.shipping_state), IF(TRIM(COALESCE({$o}.shipping_city, '')) <> '', TRIM({$o}.shipping_city), 'Unknown'))";
    }

    public static function division(string $o = 'o'): string
    {
        return BdGeo::divisionCase(self::district($o));
    }

    public static function channel(string $o = 'o'): string
    {
        return "IF({$o}.source = 'phone', 'Phone', IF({$o}.landing_page_id IS NOT NULL, 'Landing Page', 'Website'))";
    }

    /** Only orders that count as sales. */
    public static function sale(Builder $q, string $o = 'o'): Builder
    {
        return $q->whereNotIn("{$o}.status", self::NOT_SALE)
            ->where(fn ($w) => $w->where("{$o}.payment_status", '!=', 'refunded')->orWhereNull("{$o}.payment_status"));
    }

    /**
     * orders AS o, inside the context's dates (on $dateCol) and the order filters it carries.
     * $sales = only orders that count as sales.
     */
    public static function orders(ReportContext $ctx, bool $sales = true, string $dateCol = 'o.created_at'): Builder
    {
        $q = DB::table('orders as o');
        if ($ctx->def->dated) {
            $q->whereBetween($dateCol, $ctx->range());
        }
        if ($sales) {
            self::sale($q);
        }

        return self::orderFilters($q, $ctx);
    }

    public static function orderFilters(Builder $q, ReportContext $ctx, string $o = 'o'): Builder
    {
        if ($v = $ctx->f('status')) {
            $q->where("{$o}.status", $v);
        }
        if ($v = $ctx->f('payment_method')) {
            $q->where("{$o}.payment_method", $v);
        }
        if ($v = $ctx->f('payment_status')) {
            $q->where("{$o}.payment_status", $v);
        }
        if ($v = $ctx->f('district')) {
            $q->whereRaw(self::district($o) . ' = ?', [$v]);
        }
        if ($v = $ctx->f('division')) {
            $q->whereRaw(self::division($o) . ' = ?', [$v]);
        }
        if ($v = $ctx->f('channel')) {
            $q->whereRaw(self::channel($o) . ' = ?', [$v]);
        }
        if ($v = $ctx->f('courier')) {
            $q->whereExists(fn ($e) => $e->from('order_fulfillments as qf')->whereColumn('qf.order_id', "{$o}.id")->where('qf.courier', $v));
        }
        if ($v = $ctx->f('coupon')) {
            $q->where("{$o}.coupon_code", $v);
        }
        if ($v = $ctx->f('zone')) {
            $q->where("{$o}.shipping_zone", $v);
        }
        if ($v = $ctx->f('staff_id')) {
            $q->where("{$o}.created_by", $v);
        }
        if ($v = $ctx->f('landing_page_id')) {
            $q->where("{$o}.landing_page_id", $v);
        }
        if ($v = $ctx->f('cancel_reason')) {
            $q->whereExists(fn ($e) => $e->from('order_fulfillments as qf')->whereColumn('qf.order_id', "{$o}.id")->where('qf.cancel_reason', $v));
        }

        return $q;
    }

    /** order_items AS oi ⋈ orders AS o ⟕ products AS p, with order + product filters. */
    public static function items(ReportContext $ctx, bool $sales = true): Builder
    {
        $q = self::orders($ctx, $sales)->join('order_items as oi', 'oi.order_id', '=', 'o.id')
            ->leftJoin('products as p', 'p.id', '=', 'oi.product_id');

        return self::productFilters($q, $ctx);
    }

    public static function productFilters(Builder $q, ReportContext $ctx, string $p = 'p'): Builder
    {
        if ($v = $ctx->f('category_id')) {
            $q->where("{$p}.category_id", $v);
        }
        if ($v = $ctx->f('brand_id')) {
            $q->where("{$p}.brand_id", $v);
        }
        if ($v = $ctx->f('product_id')) {
            $q->where("{$p}.id", $v);
        }

        return $q;
    }

    /** Average received purchase cost per product (fallback cost for P&L). */
    public static function purchaseCostSub(): Builder
    {
        return DB::table('purchase_items')->where('quantity_received', '>', 0)->whereNotNull('product_id')
            ->groupBy('product_id')
            ->selectRaw('product_id, SUM(unit_cost * quantity_received) / SUM(quantity_received) AS avg_cost');
    }

    /** Join the cost sources onto a query that has `oi` (order_items); use with self::COST. */
    public static function withCost(Builder $q): Builder
    {
        return $q->leftJoin('order_item_costs as oic', 'oic.order_item_id', '=', 'oi.id')
            ->leftJoin('product_costs as pcost', 'pcost.product_id', '=', 'oi.product_id')
            ->leftJoinSub(self::purchaseCostSub(), 'pc', 'pc.product_id', '=', 'oi.product_id');
    }

    /** Unit cost: frozen at sale → product's cost price → average purchase cost. */
    public const COST = 'COALESCE(oic.unit_cost, pcost.cost_price, pc.avg_cost)';

    /** order_fulfillments AS f, left-joined onto orders AS o. */
    public static function withFulfillment(Builder $q): Builder
    {
        return $q->leftJoin('order_fulfillments as f', 'f.order_id', '=', 'o.id');
    }

    /** All period keys in the context (zero-filled series), oldest first. */
    public static function periods(ReportContext $ctx, ?Carbon $dataStart = null): array
    {
        $tz = site_now()->getTimezone();
        $from = site_time($ctx->from)->copy();
        if ($ctx->preset === 'all' && $dataStart) {
            $from = site_time($dataStart)->copy();
        }
        $to = site_time($ctx->to)->copy();
        if ($from->gt($to)) {
            return [];
        }
        $step = match ($ctx->group) { 'week' => '1 week', 'month' => '1 month', 'year' => '1 year', default => '1 day' };
        $start = match ($ctx->group) {
            'week' => $from->copy()->startOfWeek(Carbon::MONDAY),
            'month' => $from->copy()->startOfMonth(),
            'year' => $from->copy()->startOfYear(),
            default => $from->copy()->startOfDay(),
        };
        $fmt = match ($ctx->group) { 'month' => 'Y-m', 'year' => 'Y', default => 'Y-m-d' };
        $keys = [];
        foreach (CarbonPeriod::create($start, $step, $to)->setTimezone($tz) as $d) {
            $keys[] = $d->format($fmt);
            if (count($keys) > 1500) {
                break;
            }
        }

        return $keys;
    }

    public static function periodLabel(string $key, string $group): string
    {
        try {
            return match ($group) {
                'month' => Carbon::createFromFormat('Y-m', $key)->format('M Y'),
                'year' => $key,
                'week' => 'Wk of ' . Carbon::parse($key)->format('d M'),
                default => Carbon::parse($key)->format('d M'),
            };
        } catch (\Throwable) {
            return $key;
        }
    }

    /**
     * Aggregates per period, zero-filled: $aggs = [alias => 'SQL aggregate'].
     * @return Collection<string, object> keyed by period key
     */
    public static function series(ReportContext $ctx, Builder $q, string $dateCol, array $aggs): Collection
    {
        $b = self::bucket($dateCol, $ctx->group);
        $sel = ["{$b} AS k"];
        foreach ($aggs as $alias => $sql) {
            $sel[] = "{$sql} AS {$alias}";
        }
        $rows = (clone $q)->selectRaw(implode(', ', $sel))->groupByRaw($b)->orderByRaw($b)->get()->keyBy('k');
        $first = $rows->keys()->first();
        $keys = self::periods($ctx, $first ? self::keyToDate($first, $ctx->group) : null);
        $out = collect();
        foreach ($keys as $k) {
            $row = $rows->get($k);
            $obj = (object) ['k' => $k, 'label' => self::periodLabel($k, $ctx->group)];
            foreach (array_keys($aggs) as $alias) {
                $obj->{$alias} = $row ? (float) $row->{$alias} : 0.0;
            }
            $out->put($k, $obj);
        }

        return $out;
    }

    private static function keyToDate(string $k, string $group): ?Carbon
    {
        try {
            $tz = site_now()->getTimezone();

            return match ($group) {
                'month' => Carbon::createFromFormat('Y-m-d', $k . '-01', $tz)->startOfDay(),
                'year' => Carbon::createFromFormat('Y-m-d', $k . '-01-01', $tz)->startOfDay(),
                default => Carbon::createFromFormat('Y-m-d', $k, $tz)->startOfDay(),
            };
        } catch (\Throwable) {
            return null;
        }
    }

    /** Percentage with a zero-safe denominator. */
    public static function pct(float|int|null $part, float|int|null $whole): float
    {
        return $whole ? round(((float) $part / (float) $whole) * 100, 1) : 0.0;
    }
}
