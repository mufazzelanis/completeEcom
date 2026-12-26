<?php

namespace App\Reports\Categories;

use App\Reports\ReportContext;
use App\Reports\ReportDefinition as R;
use App\Reports\Support\Q;

/**
 * Delivery reports: courier, area and timing, from order_fulfillments (f: shipped_at, courier,
 * courier_charge) and orders (o.delivered_at). "Shipped in the period" = f.shipped_at in range.
 * Failed = OrderReports::FAILED.
 */
class DeliveryReports
{
    private const COURIER = "COALESCE(f.courier, 'Not set')";

    public static function reports(): array
    {
        return [
            self::courierPerformance(),
            self::deliveryTime(),
            self::areaDelivery(),
            self::shippingCost(),
        ];
    }

    /** Orders handed to a courier in the period. */
    private static function shipped(ReportContext $ctx)
    {
        return OrderReports::base($ctx, false, 'f.shipped_at')->whereNotNull('f.shipped_at');
    }

    private static function courierPerformance(): R
    {
        $c = self::COURIER;
        $failed = OrderReports::FAILED;
        $transit = OrderReports::days('f.shipped_at', 'o.delivered_at');
        $rows = fn (ReportContext $ctx) => self::shipped($ctx)
            ->selectRaw("{$c} AS courier, COUNT(*) AS shipped, COALESCE(SUM(o.status = 'delivered'),0) AS delivered,
                COALESCE(SUM({$failed}),0) AS failed, COALESCE(SUM(o.status = 'shipped'),0) AS in_transit,
                COALESCE(SUM(o.status = 'delivered'),0) * 100 / NULLIF(COALESCE(SUM(o.status = 'delivered'),0) + COALESCE(SUM({$failed}),0), 0) AS success,
                AVG(CASE WHEN o.status = 'delivered' AND o.delivered_at IS NOT NULL THEN {$transit} END) AS avg_days,
                AVG(f.courier_charge) AS avg_cost, COALESCE(SUM(f.courier_charge),0) AS cost")
            ->groupByRaw($c);

        return R::make('courier-performance', 'Courier Performance Report')->purpose('Which courier delivers best')->frequency('Weekly')->range('30d')
            ->filters(['courier', 'zone', 'division', 'district'])
            ->note('Orders handed to each courier in the period. Success rate = delivered ÷ (delivered + failed); orders still in transit are left out. Delivery days = shipped → delivered.')
            ->kpis(function ($ctx) use ($rows) {
                $r = $rows($ctx)->get();
                $done = $r->sum('delivered') + $r->sum('failed');
                $best = $r->filter(fn ($x) => $x->delivered + $x->failed >= 5)->sortByDesc('success')->first();
                $avg = $r->sum('delivered') ? $r->sum(fn ($x) => (float) $x->avg_days * $x->delivered) / $r->sum('delivered') : 0;

                return [
                    'shipped' => R::kpi('Shipped', (int) $r->sum('shipped')),
                    'delivered' => R::kpi('Delivered', (int) $r->sum('delivered')),
                    'success' => R::kpi('Success rate', Q::pct($r->sum('delivered'), $done), 'pct'),
                    'days' => R::kpi('Avg. delivery days', round($avg, 2), 'days', 'down', 'Shipped → delivered'),
                    'cost' => R::kpi('Courier cost', (float) $r->sum('cost'), 'money', 'down'),
                    'best' => R::kpi('Best courier', $best->courier ?? '—', 'text', 'up', $best ? round((float) $best->success, 1) . '% success' : 'Needs 5+ completed deliveries'),
                ];
            })
            ->chart(function ($ctx) use ($rows) {
                $r = $rows($ctx)->orderByDesc('shipped')->get();

                return ['type' => 'bar', 'labels' => $r->pluck('courier')->all(), 'format' => 'int', 'datasets' => [
                    ['label' => 'Delivered', 'data' => $r->pluck('delivered')->map(fn ($v) => (int) $v)->all()],
                    ['label' => 'Failed', 'data' => $r->pluck('failed')->map(fn ($v) => (int) $v)->all()],
                    ['label' => 'In transit', 'data' => $r->pluck('in_transit')->map(fn ($v) => (int) $v)->all()],
                ]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'courier' => R::col('Courier'), 'shipped' => R::col('Shipped', 'int', true), 'delivered' => R::col('Delivered', 'int', true),
                    'failed' => R::col('Failed', 'int', true), 'in_transit' => R::col('In transit', 'int', true), 'success' => R::col('Success rate', 'pct'),
                    'avg_days' => R::col('Avg. delivery days', 'days'), 'avg_cost' => R::col('Avg. cost', 'money'), 'cost' => R::col('Total cost', 'money', true),
                ],
                'rows' => $rows($ctx), 'sort' => ['shipped', 'desc'],
            ]);
    }

    private static function deliveryTime(): R
    {
        $toShip = OrderReports::days('o.created_at', 'f.shipped_at');
        $inTransit = OrderReports::days('f.shipped_at', 'o.delivered_at');
        $total = OrderReports::days('o.created_at', 'o.delivered_at');
        $base = fn (ReportContext $ctx) => OrderReports::base($ctx, false, 'o.delivered_at')->where('o.status', 'delivered')->whereNotNull('o.delivered_at');
        $aggs = "COUNT(*) AS delivered, AVG(CASE WHEN f.shipped_at IS NOT NULL THEN {$toShip} END) AS to_ship,
            AVG(CASE WHEN f.shipped_at IS NOT NULL THEN {$inTransit} END) AS in_transit, AVG({$total}) AS total_days,
            COALESCE(SUM({$total} <= 3),0) * 100 / NULLIF(COUNT(*),0) AS within3";

        return R::make('delivery-time', 'Delivery Time Report')->purpose('How long delivery takes')->frequency('Weekly')->range('30d')
            ->filters(['courier', 'zone', 'division', 'district'])
            ->note('Orders delivered in the period. Order → ship = placed to handed to courier; ship → deliver = in transit; total = placed to delivered.')
            ->kpis(function ($ctx) use ($base, $aggs) {
                $t = $base($ctx)->selectRaw($aggs)->first();

                return [
                    'delivered' => R::kpi('Delivered', (int) $t->delivered),
                    'to_ship' => R::kpi('Order → ship', round((float) $t->to_ship, 2), 'days', 'down'),
                    'transit' => R::kpi('Ship → deliver', round((float) $t->in_transit, 2), 'days', 'down'),
                    'total' => R::kpi('Total delivery time', round((float) $t->total_days, 2), 'days', 'down'),
                    'within3' => R::kpi('Within 3 days', round((float) $t->within3, 1), 'pct'),
                ];
            })
            ->chart(function ($ctx) use ($base, $total) {
                $b = $base($ctx)->selectRaw("COALESCE(SUM({$total} <= 1),0) a, COALESCE(SUM({$total} > 1 AND {$total} <= 2),0) b,
                    COALESCE(SUM({$total} > 2 AND {$total} <= 3),0) c, COALESCE(SUM({$total} > 3 AND {$total} <= 5),0) d, COALESCE(SUM({$total} > 5),0) e")->first();

                return ['type' => 'bar', 'labels' => ['≤ 1 day', '1–2 days', '2–3 days', '3–5 days', '5+ days'], 'format' => 'int',
                    'datasets' => [['label' => 'Delivered orders', 'data' => [(int) $b->a, (int) $b->b, (int) $b->c, (int) $b->d, (int) $b->e]]]];
            })
            ->table(function ($ctx) use ($base, $aggs) {
                $d = Q::district();
                $div = Q::division();

                return [
                    'columns' => [
                        'district' => R::col('District'), 'division' => R::col('Division'), 'delivered' => R::col('Delivered', 'int', true),
                        'to_ship' => R::col('Order → ship', 'days'), 'in_transit' => R::col('Ship → deliver', 'days'),
                        'total_days' => R::col('Total', 'days'), 'within3' => R::col('Within 3 days', 'pct'),
                    ],
                    'rows' => $base($ctx)->selectRaw("{$d} AS district, {$div} AS division, {$aggs}")->groupBy('district', 'division'),
                    'sort' => ['delivered', 'desc'],
                ];
            });
    }

    private static function areaDelivery(): R
    {
        $failed = OrderReports::FAILED;
        $days = OrderReports::days('o.created_at', 'o.delivered_at');
        $d = Q::district();
        $div = Q::division();
        $base = fn (ReportContext $ctx) => self::shipped($ctx)
            ->leftJoinSub(\Illuminate\Support\Facades\DB::table('returns')->select('order_id')->distinct(), 'rt', 'rt.order_id', '=', 'o.id');
        $aggs = "COUNT(*) AS shipped, COALESCE(SUM(o.status = 'delivered'),0) AS delivered, COALESCE(SUM({$failed}),0) AS failed,
            COALESCE(SUM(rt.order_id IS NOT NULL),0) AS returned,
            COALESCE(SUM(o.status = 'delivered'),0) * 100 / NULLIF(COUNT(*),0) AS success,
            COALESCE(SUM(rt.order_id IS NOT NULL),0) * 100 / NULLIF(COALESCE(SUM(o.status = 'delivered'),0),0) AS return_rate,
            AVG(CASE WHEN o.status = 'delivered' AND o.delivered_at IS NOT NULL THEN {$days} END) AS avg_days";
        $rows = fn (ReportContext $ctx) => $base($ctx)->selectRaw("{$d} AS district, {$div} AS division, {$aggs}")->groupBy('district', 'division');

        return R::make('area-delivery', 'Area-wise Delivery Report')->purpose('Delivery success by district')->frequency('Monthly')->range('30d')
            ->filters(['division', 'district', 'courier', 'zone'])
            ->note('Orders shipped in the period, by district. Success = delivered ÷ shipped; return rate = orders with a return ÷ delivered; days = placed → delivered.')
            ->kpis(function ($ctx) use ($base, $aggs, $rows) {
                $t = $base($ctx)->selectRaw($aggs)->first();
                $worst = $rows($ctx)->havingRaw('COUNT(*) >= 5')->orderByRaw('(COALESCE(SUM(o.status = \'delivered\'),0) / COUNT(*)) ASC')->first();

                return [
                    'shipped' => R::kpi('Shipped', (int) $t->shipped),
                    'success' => R::kpi('Success rate', round((float) $t->success, 1), 'pct'),
                    'failed' => R::kpi('Failed', (int) $t->failed, 'int', 'down'),
                    'returns' => R::kpi('Return rate', round((float) $t->return_rate, 1), 'pct', 'down'),
                    'worst' => R::kpi('Weakest district', $worst->district ?? '—', 'text', 'up', $worst ? round((float) $worst->success, 1) . '% success' : 'Needs 5+ shipments'),
                ];
            })
            ->chart(function ($ctx) use ($rows) {
                $r = $rows($ctx)->orderByDesc('shipped')->limit(12)->get();

                return ['type' => 'bar', 'labels' => $r->pluck('district')->all(), 'format' => 'int', 'datasets' => [
                    ['label' => 'Delivered', 'data' => $r->pluck('delivered')->map(fn ($v) => (int) $v)->all()],
                    ['label' => 'Failed', 'data' => $r->pluck('failed')->map(fn ($v) => (int) $v)->all()],
                    ['label' => 'Returned', 'data' => $r->pluck('returned')->map(fn ($v) => (int) $v)->all()],
                ]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'district' => R::col('District'), 'division' => R::col('Division'), 'shipped' => R::col('Shipped', 'int', true),
                    'delivered' => R::col('Delivered', 'int', true), 'failed' => R::col('Failed', 'int', true), 'returned' => R::col('Returned', 'int', true),
                    'success' => R::col('Success rate', 'pct'), 'return_rate' => R::col('Return rate', 'pct'), 'avg_days' => R::col('Avg. days', 'days'),
                ],
                'rows' => $rows($ctx), 'sort' => ['shipped', 'desc'],
            ]);
    }

    private static function shippingCost(): R
    {
        $c = self::COURIER;
        $zone = "CASE WHEN o.shipping_zone <> '' THEN o.shipping_zone ELSE 'unknown' END";
        $aggs = 'COUNT(*) AS orders, COALESCE(SUM(o.shipping),0) AS charged, COALESCE(SUM(f.courier_charge),0) AS cost,
            COALESCE(SUM(o.shipping),0) - COALESCE(SUM(f.courier_charge),0) AS margin, AVG(f.courier_charge) AS avg_cost,
            COALESCE(SUM(f.courier_charge IS NULL),0) AS no_cost';
        $rows = fn (ReportContext $ctx) => self::shipped($ctx)->selectRaw("{$c} AS courier, {$zone} AS zone, {$aggs}")->groupByRaw("{$c}, {$zone}");

        return R::make('shipping-cost', 'Shipping Cost Report')->purpose('Delivery charged vs courier cost')->frequency('Monthly')->range('this_month')
            ->filters(['courier', 'zone', 'division', 'district'])
            ->note('Orders shipped in the period. Charged = delivery charge the customer paid; cost = courier charge recorded on the order; margin = charged − cost.')
            ->kpis(function ($ctx) use ($aggs) {
                $t = self::shipped($ctx)->selectRaw($aggs)->first();

                return [
                    'charged' => R::kpi('Delivery charged', (float) $t->charged, 'money'),
                    'cost' => R::kpi('Courier cost', (float) $t->cost, 'money', 'down'),
                    'margin' => R::kpi('Margin', (float) $t->margin, 'money', 'up', 'Charged − cost'),
                    'avg' => R::kpi('Avg. cost / order', (float) $t->avg_cost, 'money', 'down'),
                    'no_cost' => R::kpi('Orders without cost', (int) $t->no_cost, 'int', 'down', 'Add the courier charge on the order'),
                ];
            })
            ->chart(function ($ctx) use ($c) {
                $r = self::shipped($ctx)->selectRaw("{$c} AS courier, COALESCE(SUM(o.shipping),0) charged, COALESCE(SUM(f.courier_charge),0) cost")
                    ->groupByRaw($c)->orderByDesc('cost')->get();

                return ['type' => 'bar', 'labels' => $r->pluck('courier')->all(), 'format' => 'money', 'datasets' => [
                    ['label' => 'Charged to customer', 'data' => $r->pluck('charged')->map(fn ($v) => (float) $v)->all()],
                    ['label' => 'Courier cost', 'data' => $r->pluck('cost')->map(fn ($v) => (float) $v)->all()],
                ]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'courier' => R::col('Courier'), 'zone' => R::col('Zone', 'status'), 'orders' => R::col('Orders', 'int', true),
                    'charged' => R::col('Charged to customer', 'money', true), 'cost' => R::col('Courier cost', 'money', true),
                    'margin' => R::col('Margin', 'money', true), 'avg_cost' => R::col('Avg. cost / order', 'money'),
                ],
                'rows' => $rows($ctx), 'sort' => ['cost', 'desc'],
            ]);
    }
}
