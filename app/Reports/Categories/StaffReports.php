<?php

namespace App\Reports\Categories;

use App\Reports\ReportContext;
use App\Reports\ReportDefinition as R;
use App\Reports\Support\Filters;
use App\Reports\Support\Q;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Staff reports. Staff = users whose role is not customer / user / vendor / system.
 *  - Work done: order status changes recorded in order_status_histories by that user.
 *  - Sales: orders the staff member typed in (orders.created_by, the phone orders).
 */
class StaffReports
{
    public static function reports(): array
    {
        return [
            self::orderWork(),
            self::staffSales(),
        ];
    }

    /** Status changes per staff user in the context's dates. */
    private static function historyAgg(ReportContext $ctx): Builder
    {
        $q = DB::table('order_status_histories as h')->whereNotNull('h.user_id')->whereBetween('h.created_at', $ctx->range())
            ->groupBy('h.user_id')
            ->selectRaw("h.user_id, COUNT(*) AS actions,
                SUM(CASE WHEN h.to_status = 'processing' THEN 1 ELSE 0 END) AS confirmed,
                SUM(CASE WHEN h.to_status = 'shipped' THEN 1 ELSE 0 END) AS shipped,
                SUM(CASE WHEN h.to_status = 'delivered' THEN 1 ELSE 0 END) AS delivered,
                SUM(CASE WHEN h.to_status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled,
                COUNT(DISTINCT h.order_id) AS orders_touched");
        if ($v = $ctx->f('staff_id')) {
            $q->where('h.user_id', $v);
        }

        return $q;
    }

    private static function orderWork(): R
    {
        $rows = function (ReportContext $ctx): Builder {
            $created = Q::orders($ctx, false)->whereNotNull('o.created_by')
                ->selectRaw('o.created_by, COUNT(*) AS created')->groupBy('o.created_by');
            $q = DB::table('users as u')->whereNotIn('u.role', Filters::NOT_STAFF)
                ->leftJoinSub(self::historyAgg($ctx), 'ha', 'ha.user_id', '=', 'u.id')
                ->leftJoinSub($created, 'oc', 'oc.created_by', '=', 'u.id')
                ->where(fn ($w) => $w->whereNotNull('ha.user_id')->orWhereNotNull('oc.created_by'))
                ->selectRaw('u.id AS staff_id, u.name AS staff, u.role, COALESCE(ha.actions,0) AS actions, COALESCE(ha.orders_touched,0) AS orders_touched,
                    COALESCE(ha.confirmed,0) AS confirmed, COALESCE(ha.shipped,0) AS shipped, COALESCE(ha.delivered,0) AS delivered,
                    COALESCE(ha.cancelled,0) AS cancelled, COALESCE(oc.created,0) AS created');
            if ($v = $ctx->f('staff_id')) {
                $q->where('u.id', $v);
            }

            return $q;
        };

        return R::make('staff-order-report', 'Staff Order Report')->purpose('Who confirmed, shipped, delivered or cancelled orders')->frequency('Weekly')->range('30d')
            ->filters(['staff_id'])
            ->note('Counts status changes made by each staff member (Confirmed = moved to Processing). Orders created = phone / manual orders they typed in.')
            ->kpis(function ($ctx) use ($rows) {
                $t = DB::query()->fromSub($rows($ctx), 't')->selectRaw('COUNT(*) n, COALESCE(SUM(actions),0) actions, COALESCE(SUM(confirmed),0) confirmed,
                    COALESCE(SUM(shipped),0) shipped, COALESCE(SUM(delivered),0) delivered, COALESCE(SUM(created),0) created')->first();

                return [
                    'staff' => R::kpi('Active staff', (int) $t->n),
                    'actions' => R::kpi('Status changes', (int) $t->actions),
                    'confirmed' => R::kpi('Confirmed', (int) $t->confirmed),
                    'shipped' => R::kpi('Shipped', (int) $t->shipped),
                    'delivered' => R::kpi('Delivered', (int) $t->delivered),
                    'created' => R::kpi('Orders created', (int) $t->created),
                ];
            })
            ->chart(function ($ctx) use ($rows) {
                $r = DB::query()->fromSub($rows($ctx), 't')->orderByDesc('actions')->orderByDesc('created')->limit(10)->get();
                if ($r->isEmpty()) {
                    return null;
                }

                return ['type' => 'bar', 'format' => 'int', 'labels' => $r->pluck('staff')->map(fn ($n) => mb_strimwidth((string) $n, 0, 24, '…'))->all(),
                    'datasets' => collect(['confirmed' => 'Confirmed', 'shipped' => 'Shipped', 'delivered' => 'Delivered', 'cancelled' => 'Cancelled', 'created' => 'Created'])
                        ->map(fn ($label, $k) => ['label' => $label, 'data' => $r->pluck($k)->map(fn ($v) => (int) $v)->all()])->values()->all()];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'staff' => R::col('Staff'), 'role' => R::col('Role', 'status'), 'actions' => R::col('Status changes', 'int', true),
                    'orders_touched' => R::col('Orders handled', 'int', true), 'confirmed' => R::col('Confirmed', 'int', true),
                    'shipped' => R::col('Shipped', 'int', true), 'delivered' => R::col('Delivered', 'int', true),
                    'cancelled' => R::col('Cancelled', 'int', true), 'created' => R::col('Orders created', 'int', true),
                ],
                'rows' => $rows($ctx), 'sort' => ['actions', 'desc'],
            ]);
    }

    /** "Is a sale" as SQL (same rule as Q::sale). */
    private const IS_SALE = "(o.status NOT IN ('cancelled','refunded') AND (o.payment_status IS NULL OR o.payment_status != 'refunded'))";

    /** Orders typed in by staff (created_by), joined to the staff user. */
    private static function staffOrders(ReportContext $ctx): Builder
    {
        return Q::orders($ctx, false)->join('users as u', 'u.id', '=', 'o.created_by')->whereNotIn('u.role', Filters::NOT_STAFF);
    }

    private static function staffSales(): R
    {
        $rows = fn (ReportContext $ctx) => self::staffOrders($ctx)
            ->selectRaw('o.created_by AS staff_id, MAX(u.name) AS staff, COUNT(*) AS orders,
                SUM(CASE WHEN ' . self::IS_SALE . ' THEN 1 ELSE 0 END) AS sale_orders,
                COALESCE(SUM(CASE WHEN ' . self::IS_SALE . ' THEN o.total ELSE 0 END),0) AS net,
                COALESCE(SUM(CASE WHEN ' . self::IS_SALE . ' THEN o.total ELSE 0 END),0) / NULLIF(SUM(CASE WHEN ' . self::IS_SALE . " THEN 1 ELSE 0 END), 0) AS aov,
                SUM(CASE WHEN o.status = 'delivered' THEN 1 ELSE 0 END) AS delivered,
                SUM(CASE WHEN o.status = 'delivered' THEN 1 ELSE 0 END) / NULLIF(COUNT(*), 0) * 100 AS delivered_pct,
                SUM(CASE WHEN o.status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled,
                SUM(CASE WHEN o.status = 'cancelled' THEN 1 ELSE 0 END) / NULLIF(COUNT(*), 0) * 100 AS cancelled_pct")
            ->groupBy('o.created_by');

        return R::make('staff-sales-report', 'Staff Sales Report')->purpose('Sales from the orders each staff member typed in')->frequency('Monthly')->range('30d')->grouped()
            ->filters(['staff_id', 'status', 'payment_method'])
            ->note('Orders created by staff (phone / manual orders). Net sales and avg. order count only sales (not cancelled / refunded); delivered % and cancelled % are of all their orders.')
            ->kpis(function ($ctx) {
                $t = self::staffOrders($ctx)->selectRaw('COUNT(*) n, COUNT(DISTINCT o.created_by) staff,
                    COALESCE(SUM(CASE WHEN ' . self::IS_SALE . ' THEN 1 ELSE 0 END),0) sales,
                    COALESCE(SUM(CASE WHEN ' . self::IS_SALE . " THEN o.total ELSE 0 END),0) net,
                    COALESCE(SUM(CASE WHEN o.status = 'delivered' THEN 1 ELSE 0 END),0) delivered,
                    COALESCE(SUM(CASE WHEN o.status = 'cancelled' THEN 1 ELSE 0 END),0) cancelled")->first();

                return [
                    'net' => R::kpi('Net sales', (float) $t->net, 'money'),
                    'orders' => R::kpi('Orders', (int) $t->n),
                    'aov' => R::kpi('Avg. order value', $t->sales ? $t->net / $t->sales : 0, 'money'),
                    'delivered' => R::kpi('Delivered rate', Q::pct($t->delivered, $t->n), 'pct'),
                    'cancelled' => R::kpi('Cancel rate', Q::pct($t->cancelled, $t->n), 'pct', 'down'),
                    'staff' => R::kpi('Staff selling', (int) $t->staff),
                ];
            })
            ->chart(function ($ctx) use ($rows) {
                $top = $rows($ctx)->orderByDesc('net')->limit(5)->get();
                if ($top->isEmpty()) {
                    return null;
                }
                $b = Q::bucket('o.created_at', $ctx->group);
                $data = Q::sale(self::staffOrders($ctx))->whereIn('o.created_by', $top->pluck('staff_id'))
                    ->selectRaw("{$b} AS k, o.created_by AS sid, SUM(o.total) AS net")->groupByRaw("{$b}, o.created_by")->get();
                $first = $data->pluck('k')->sort()->first();
                $keys = Q::periods($ctx, $first ? from_site_time(strlen($first) === 4 ? "{$first}-01-01" : (strlen($first) === 7 ? "{$first}-01" : $first)) : null);
                $map = $data->keyBy(fn ($d) => $d->k . '|' . $d->sid);

                return ['type' => 'line', 'format' => 'money', 'labels' => array_map(fn ($k) => Q::periodLabel($k, $ctx->group), $keys),
                    'datasets' => $top->map(fn ($s) => ['label' => (string) $s->staff,
                        'data' => array_map(fn ($k) => (float) ($map[$k . '|' . $s->staff_id]->net ?? 0), $keys)])->values()->all()];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'staff' => R::col('Staff'), 'orders' => R::col('Orders', 'int', true), 'sale_orders' => R::col('Sales', 'int', true),
                    'net' => R::col('Net sales', 'money', true), 'aov' => R::col('Avg. order', 'money'),
                    'delivered' => R::col('Delivered', 'int', true), 'delivered_pct' => R::col('Delivered %', 'pct'),
                    'cancelled' => R::col('Cancelled', 'int', true), 'cancelled_pct' => R::col('Cancelled %', 'pct'),
                ],
                'rows' => $rows($ctx), 'sort' => ['net', 'desc'],
            ]);
    }
}
