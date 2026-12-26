<?php

namespace App\Reports\Support;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The daily summary tables (report_sales_daily, report_product_sales_daily): one row per shop
 * day × dimension, rebuilt from the live orders. Reports read these instead of scanning every
 * order, which is what keeps them fast as the shop grows.
 *
 * Staying correct: any change to an order (or its items) marks that order's day dirty —
 * kept in the cache, so it survives across processes — and the day is rebuilt after the
 * response, whenever a report page opens, and nightly (`reports:rebuild`).
 */
class Summary
{
    public const DIRTY_KEY = 'report-summary:dirty';

    /** Turned off by bulk jobs (the demo seeder) that rebuild everything at the end. */
    public static bool $enabled = true;

    private static array $pending = [];
    private static bool $hooked = false;

    public static function touch(?CarbonInterface $createdAt): void
    {
        if (! self::$enabled || ! $createdAt) {
            return;
        }
        $day = site_time($createdAt)->toDateString();
        self::$pending[$day] = true;
        $dirty = Cache::get(self::DIRTY_KEY, []);
        $dirty[$day] = true;
        Cache::forever(self::DIRTY_KEY, $dirty);

        if (! self::$hooked) {
            self::$hooked = true;
            app()->terminating(fn () => self::flush(array_keys(self::$pending)));
        }
    }

    /** Rebuild the given days, or every dirty day when none are given. */
    public static function flush(?array $days = null): void
    {
        $dirty = Cache::get(self::DIRTY_KEY, []);
        $days ??= array_keys($dirty);
        if (! $days) {
            return;
        }
        $done = [];
        foreach ($days as $day) {
            try {
                self::rebuildDay($day);
                $done[$day] = true;
            } catch (\Throwable $e) {
                report($e); // stays dirty, retried next time
            }
        }
        // re-read: another request may have marked new days meanwhile
        Cache::forever(self::DIRTY_KEY, array_diff_key(Cache::get(self::DIRTY_KEY, []), $done));
        self::$pending = [];
    }

    public static function rebuildRange(string $fromDay, string $toDay): int
    {
        $d = Carbon::parse($fromDay);
        $end = Carbon::parse($toDay);
        $n = 0;
        while ($d->lte($end)) {
            self::rebuildDay($d->toDateString());
            $d->addDay();
            $n++;
        }

        return $n;
    }

    /** First and last shop day that has orders (for a full rebuild). */
    public static function orderSpan(): ?array
    {
        $row = DB::table('orders')->selectRaw('MIN(created_at) a, MAX(created_at) b')->first();
        if (! $row || ! $row->a) {
            return null;
        }

        return [site_time(Carbon::parse($row->a, 'UTC'))->toDateString(), site_time(Carbon::parse($row->b, 'UTC'))->toDateString()];
    }

    public static function rebuildDay(string $day): void
    {
        // One at a time per day: orders placed in the same second otherwise deadlocked here, or the
        // slower one saved totals it had read before the other order existed. No turn within 10s =
        // an exception, and flush() leaves the day marked for the next run.
        Cache::lock('report-summary:' . $day, 60)->block(10, fn () => self::writeDay($day));
    }

    private static function writeDay(string $day): void
    {
        $from = from_site_time($day);
        $to = from_site_time($day, true);
        $now = now();
        $channel = Q::channel();
        $district = Q::district();

        $orders = Q::sale(DB::table('orders as o'))->whereBetween('o.created_at', [$from, $to])
            ->selectRaw("{$channel} AS channel, COALESCE(o.payment_method, '') AS pm, {$district} AS district,
                COUNT(*) AS orders, SUM(o.subtotal) AS gross, SUM(o.discount) AS discount, SUM(o.shipping) AS shipping,
                SUM(o.tax) AS tax, SUM(o.total) AS net")
            ->groupByRaw("{$channel}, COALESCE(o.payment_method, ''), {$district}")->get();

        $itemsQ = Q::sale(DB::table('orders as o'))->whereBetween('o.created_at', [$from, $to])
            ->join('order_items as oi', 'oi.order_id', '=', 'o.id');
        $items = Q::withCost(clone $itemsQ)
            ->selectRaw("{$channel} AS channel, COALESCE(o.payment_method, '') AS pm, {$district} AS district,
                SUM(oi.quantity) AS items, SUM(oi.quantity * COALESCE(" . self::costSql() . ", 0)) AS cogs,
                SUM(CASE WHEN " . self::costSql() . ' IS NULL THEN oi.quantity ELSE 0 END) AS nocost')
            ->groupByRaw("{$channel}, COALESCE(o.payment_method, ''), {$district}")->get()
            ->keyBy(fn ($r) => $r->channel . '|' . $r->pm . '|' . $r->district);

        $salesRows = $orders->map(function ($r) use ($items, $day, $now) {
            $i = $items->get($r->channel . '|' . $r->pm . '|' . $r->district);

            return [
                'date' => $day, 'channel' => $r->channel, 'payment_method' => mb_substr($r->pm, 0, 40), 'district' => mb_substr($r->district, 0, 80),
                'orders' => (int) $r->orders, 'items' => (int) ($i->items ?? 0),
                'gross' => (float) $r->gross, 'discount' => (float) $r->discount, 'shipping' => (float) $r->shipping,
                'tax' => (float) $r->tax, 'net' => (float) $r->net,
                'cogs' => round((float) ($i->cogs ?? 0), 2), 'items_without_cost' => (int) ($i->nocost ?? 0), 'updated_at' => $now,
            ];
        })->all();

        $productRows = Q::withCost((clone $itemsQ)->join('products as p', 'p.id', '=', 'oi.product_id'))
            ->selectRaw('oi.product_id, p.category_id, p.brand_id, COUNT(DISTINCT o.id) AS orders, SUM(oi.quantity) AS qty,
                SUM(oi.subtotal) AS revenue, SUM(oi.quantity * COALESCE(' . self::costSql() . ', 0)) AS cost')
            ->groupBy('oi.product_id', 'p.category_id', 'p.brand_id')->get()
            ->map(fn ($r) => [
                'date' => $day, 'product_id' => $r->product_id, 'category_id' => $r->category_id, 'brand_id' => $r->brand_id,
                'orders' => (int) $r->orders, 'quantity' => (int) $r->qty, 'revenue' => (float) $r->revenue,
                'cost' => round((float) $r->cost, 2), 'updated_at' => $now,
            ])->all();

        DB::transaction(function () use ($day, $salesRows, $productRows) {
            DB::table('report_sales_daily')->where('date', $day)->delete();
            DB::table('report_product_sales_daily')->where('date', $day)->delete();
            foreach (array_chunk($salesRows, 500) as $chunk) {
                DB::table('report_sales_daily')->insert($chunk);
            }
            foreach (array_chunk($productRows, 500) as $chunk) {
                DB::table('report_product_sales_daily')->insert($chunk);
            }
        }, 3);
    }

    private static function costSql(): string
    {
        return Q::COST;
    }

    // ── reading ─────────────────────────────────────────────────────────

    /** report_sales_daily AS s in the context's days, with the filters the summary carries. */
    public static function sales(\App\Reports\ReportContext $ctx): \Illuminate\Database\Query\Builder
    {
        self::flush();
        $q = DB::table('report_sales_daily as s');
        if ($ctx->def->dated) {
            $q->whereBetween('s.date', [site_time($ctx->from)->toDateString(), site_time($ctx->to)->toDateString()]);
        }
        if ($v = $ctx->f('channel')) {
            $q->where('s.channel', $v);
        }
        if ($v = $ctx->f('payment_method')) {
            $q->where('s.payment_method', $v);
        }
        if ($v = $ctx->f('district')) {
            $q->where('s.district', $v);
        }
        if ($v = $ctx->f('division')) {
            $q->whereRaw(BdGeo::divisionCase('s.district') . ' = ?', [$v]);
        }

        return $q;
    }

    /** report_product_sales_daily AS ps in the context's days, with category/brand/product filters. */
    public static function products(\App\Reports\ReportContext $ctx): \Illuminate\Database\Query\Builder
    {
        self::flush();
        $q = DB::table('report_product_sales_daily as ps');
        if ($ctx->def->dated) {
            $q->whereBetween('ps.date', [site_time($ctx->from)->toDateString(), site_time($ctx->to)->toDateString()]);
        }
        foreach (['category_id', 'brand_id', 'product_id'] as $k) {
            if ($v = $ctx->f($k)) {
                $q->where("ps.{$k}", $v);
            }
        }

        return $q;
    }

    /** Period key for a summary `date` column (no time zone shift: it already is a shop day). */
    public static function bucket(string $col, string $group): string
    {
        return match ($group) {
            'week' => "DATE(DATE_SUB({$col}, INTERVAL WEEKDAY({$col}) DAY))",
            'month' => "DATE_FORMAT({$col}, '%Y-%m')",
            'year' => "DATE_FORMAT({$col}, '%Y')",
            default => "DATE_FORMAT({$col}, '%Y-%m-%d')",
        };
    }
}
