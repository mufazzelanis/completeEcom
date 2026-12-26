<?php

namespace App\Reports\Categories;

use App\Http\Controllers\Admin\OrderController;
use App\Reports\ReportContext;
use App\Reports\ReportDefinition as R;
use App\Reports\Support\Q;
use App\Reports\Support\Summary;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Arr;

/**
 * Order reports: every order placed (not only sales), by stage of its life: pending →
 * confirmed (processing) → shipped → delivered, or cancelled / returned / failed delivery.
 * Stage times, courier and cancel reason come from order_fulfillments (alias f).
 */
class OrderReports
{
    /**
     * A failed delivery: the customer did not receive it, or it was shipped and then
     * cancelled/refunded without ever being delivered. Needs `o` and `f`.
     */
    public const FAILED = "(f.cancel_reason = 'Customer did not receive' OR (f.shipped_at IS NOT NULL AND o.status IN ('cancelled','refunded') AND o.delivered_at IS NULL))";

    /** When a failed delivery failed. */
    public const FAILED_AT = 'COALESCE(f.cancelled_at, f.shipped_at, o.updated_at)';

    public static function reports(): array
    {
        return [
            self::statusSummary(),
            self::allOrders(),
            self::pending(),
            self::confirmed(),
            self::shipped(),
            self::delivered(),
            self::cancelled(),
            self::returned(),
            self::failedDelivery(),
            self::averageOrderValue(),
        ];
    }

    // ── shared building blocks (also used by DeliveryReports / ReturnReports) ──────────

    /**
     * orders AS o ⟕ order_fulfillments AS f, with every common order filter (Q::orderFilters)
     * plus courier / cancel reason (which live in f), dated on $dateExpr (any SQL expression;
     * null = no date filter).
     */
    public static function base(ReportContext $ctx, bool $sales = false, ?string $dateExpr = 'o.created_at', bool $fulfilmentFilters = true): Builder
    {
        // Q::orders without its own date filter and without the f-side filters (applied here on f)
        $c = clone $ctx;
        $c->def = clone $ctx->def;
        $c->def->dated = false;
        $strip = ['courier', 'cancel_reason'];
        $c->request = $ctx->request->duplicate(
            Arr::except($ctx->request->query->all(), $strip),
            Arr::except($ctx->request->request->all(), $strip)
        );

        $q = Q::withFulfillment(Q::orders($c, $sales));
        if ($ctx->def->dated && $dateExpr) {
            $q->whereRaw("{$dateExpr} BETWEEN ? AND ?", $ctx->range());
        }
        if ($fulfilmentFilters && ($v = $ctx->f('courier'))) {
            $q->where('f.courier', $v);
        }
        if ($fulfilmentFilters && ($v = $ctx->f('cancel_reason'))) {
            $q->where('f.cancel_reason', $v);
        }

        return $q;
    }

    /** The `q` search box: order number, phone or name. */
    public static function search(Builder $q, ReportContext $ctx): Builder
    {
        $v = trim((string) $ctx->f('q', ''));
        if ($v !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $v) . '%';
            $q->where(fn ($w) => $w->where('o.order_number', 'like', $like)->orWhere('o.shipping_phone', 'like', $like)
                ->orWhere('o.shipping_name', 'like', $like));
        }

        return $q;
    }

    /** Days between two timestamps (fractional). */
    public static function days(string $from, string $to = 'UTC_TIMESTAMP()'): string
    {
        return "TIMESTAMPDIFF(MINUTE, {$from}, {$to}) / 1440";
    }

    /** The columns every order list shares (row aliases = column keys). */
    private static function listSelect(): string
    {
        return 'o.id AS order_id, o.order_number, o.created_at, o.shipping_name AS customer_name, o.shipping_phone AS phone, '
            . Q::district() . ' AS district, o.total';
    }

    private static function listColumns(): array
    {
        return [
            'order_number' => R::col('Order', 'order'), 'created_at' => R::col('Placed', 'datetime'),
            'customer_name' => R::col('Customer'), 'phone' => R::col('Phone', 'customer'), 'district' => R::col('District'),
        ];
    }

    private const LIST_FILTERS = ['payment_method', 'payment_status', 'channel', 'division', 'district', 'q'];

    // ── reports ─────────────────────────────────────────────────────────

    private static function statusSummary(): R
    {
        $rows = function (ReportContext $ctx) {
            $data = self::base($ctx)->selectRaw('o.status, COUNT(*) orders, COALESCE(SUM(o.total),0) value')->groupBy('o.status')->get()->keyBy('status');
            $total = (int) $data->sum('orders');
            $statuses = array_values(array_unique(array_merge(OrderController::STATUSES, $data->keys()->filter()->all())));

            return collect($statuses)->map(fn ($s) => (object) [
                'status' => $s, 'orders' => (int) ($data[$s]->orders ?? 0), 'share' => Q::pct($data[$s]->orders ?? 0, $total),
                'value' => (float) ($data[$s]->value ?? 0),
                'avg' => ($data[$s]->orders ?? 0) ? (float) $data[$s]->value / (int) $data[$s]->orders : 0,
            ]);
        };

        return R::make('order-status-summary', 'Order Status Summary')->purpose('Count & value of orders by status')->frequency('Daily')->range('30d')
            ->filters(['payment_method', 'channel', 'division', 'district', 'courier'])
            ->note('All orders placed in the period (not only sales), by their current status.')
            ->kpis(function ($ctx) use ($rows) {
                $r = $rows($ctx)->keyBy('status');
                $total = $r->sum('orders');
                $pendingNow = self::base($ctx, false, null)->where('o.status', 'pending')->count();

                return [
                    'orders' => R::kpi('Orders placed', $total),
                    'value' => R::kpi('Order value', $r->sum('value'), 'money'),
                    'delivered' => R::kpi('Delivered', Q::pct($r['delivered']->orders ?? 0, $total), 'pct', 'up', (int) ($r['delivered']->orders ?? 0) . ' orders'),
                    'cancelled' => R::kpi('Cancelled', Q::pct($r['cancelled']->orders ?? 0, $total), 'pct', 'down', (int) ($r['cancelled']->orders ?? 0) . ' orders'),
                    'pending' => R::kpi('Pending now', $pendingNow, 'int', 'down', 'Waiting for confirmation, any date'),
                ];
            })
            ->chart(function ($ctx) use ($rows) {
                $r = $rows($ctx)->where('orders', '>', 0)->values();

                return ['type' => 'doughnut', 'labels' => $r->pluck('status')->map(fn ($s) => ucfirst($s))->all(), 'format' => 'int',
                    'datasets' => [['label' => 'Orders', 'data' => $r->pluck('orders')->all()]]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'status' => R::col('Status', 'status'), 'orders' => R::col('Orders', 'int', true), 'share' => R::col('Share', 'pct'),
                    'value' => R::col('Order value', 'money', true), 'avg' => R::col('Avg. order', 'money'),
                ],
                'rows' => $rows($ctx), 'sort' => ['orders', 'desc'],
            ]);
    }

    private static function allOrders(): R
    {
        $base = fn (ReportContext $ctx) => self::search(self::base($ctx), $ctx);

        return R::make('all-orders', 'All Orders Report')->purpose('Every order with its details')->frequency('Daily')->range('30d')
            ->filters(['status', ...self::LIST_FILTERS])
            ->kpis(function ($ctx) use ($base) {
                $t = $base($ctx)->selectRaw("COUNT(*) n, COALESCE(SUM(o.total),0) value, COALESCE(SUM(o.status = 'delivered'),0) delivered,
                    COALESCE(SUM(o.status = 'cancelled'),0) cancelled")->first();

                return [
                    'orders' => R::kpi('Orders', (int) $t->n),
                    'value' => R::kpi('Order value', (float) $t->value, 'money'),
                    'delivered' => R::kpi('Delivered', (int) $t->delivered, 'int', 'up', Q::pct($t->delivered, $t->n) . '% of orders'),
                    'cancelled' => R::kpi('Cancelled', (int) $t->cancelled, 'int', 'down', Q::pct($t->cancelled, $t->n) . '% of orders'),
                ];
            })
            ->chart(function ($ctx) use ($base) {
                $s = Q::series($ctx, $base($ctx), 'o.created_at', ['orders' => 'COUNT(*)', 'value' => 'SUM(o.total)']);

                return ['type' => 'bar', 'labels' => $s->pluck('label')->values()->all(), 'format' => 'int', 'datasets' => [
                    ['label' => 'Orders', 'data' => $s->pluck('orders')->values()->all()],
                    ['label' => 'Order value', 'data' => $s->pluck('value')->values()->all(), 'type' => 'line', 'yAxisID' => 'y1'],
                ]];
            })
            ->table(fn ($ctx) => [
                'columns' => self::listColumns() + [
                    'channel' => R::col('Channel'), 'status' => R::col('Status', 'status'), 'payment_method' => R::col('Payment'),
                    'payment_status' => R::col('Payment status', 'status'), 'items' => R::col('Items', 'int', true), 'total' => R::col('Total', 'money', true),
                ],
                'rows' => $base($ctx)->selectRaw(self::listSelect() . ', ' . Q::channel() . " AS channel, o.status, o.payment_method, o.payment_status,
                    (SELECT COALESCE(SUM(oi.quantity),0) FROM order_items oi WHERE oi.order_id = o.id) AS items"),
                'sort' => ['created_at', 'desc'],
            ]);
    }

    private static function pending(): R
    {
        $base = fn (ReportContext $ctx) => self::search(self::base($ctx), $ctx)->where('o.status', 'pending');
        $age = self::days('o.created_at');

        return R::make('pending-orders', 'Pending Orders Report')->purpose('Orders waiting for confirmation')->frequency('Daily')->range('all')
            ->filters(self::LIST_FILTERS)
            ->kpis(function ($ctx) use ($base, $age) {
                $t = $base($ctx)->selectRaw("COUNT(*) n, COALESCE(SUM(o.total),0) value,
                    COALESCE(SUM(o.created_at < UTC_TIMESTAMP() - INTERVAL 24 HOUR),0) old, COALESCE(MAX({$age}),0) oldest")->first();

                return [
                    'orders' => R::kpi('Pending orders', (int) $t->n, 'int', 'down'),
                    'value' => R::kpi('Value waiting', (float) $t->value, 'money'),
                    'old' => R::kpi('Older than 24 h', (int) $t->old, 'int', 'down'),
                    'oldest' => R::kpi('Oldest waiting', (float) $t->oldest, 'days', 'down'),
                ];
            })
            ->chart(function ($ctx) use ($base) {
                $h = 'TIMESTAMPDIFF(HOUR, o.created_at, UTC_TIMESTAMP())';
                $b = $base($ctx)->selectRaw("COALESCE(SUM({$h} < 6),0) a, COALESCE(SUM({$h} >= 6 AND {$h} < 24),0) b,
                    COALESCE(SUM({$h} >= 24 AND {$h} < 48),0) c, COALESCE(SUM({$h} >= 48 AND {$h} < 72),0) d, COALESCE(SUM({$h} >= 72),0) e")->first();

                return ['type' => 'bar', 'labels' => ['< 6 h', '6–24 h', '1–2 days', '2–3 days', '3+ days'], 'format' => 'int',
                    'datasets' => [['label' => 'Pending orders', 'data' => [(int) $b->a, (int) $b->b, (int) $b->c, (int) $b->d, (int) $b->e]]]];
            })
            ->table(fn ($ctx) => [
                'columns' => self::listColumns() + [
                    'channel' => R::col('Channel'), 'payment_method' => R::col('Payment'), 'age_hours' => R::col('Waiting (hours)', 'int'),
                    'age_days' => R::col('Waiting', 'days'), 'total' => R::col('Total', 'money', true),
                ],
                'rows' => $base($ctx)->selectRaw(self::listSelect() . ', ' . Q::channel() . " AS channel, o.payment_method,
                    TIMESTAMPDIFF(HOUR, o.created_at, UTC_TIMESTAMP()) AS age_hours, {$age} AS age_days"),
                'sort' => ['age_hours', 'desc'],
            ]);
    }

    private static function confirmed(): R
    {
        $base = fn (ReportContext $ctx) => self::search(self::base($ctx), $ctx)->where('o.status', 'processing');
        $wait = self::days('COALESCE(f.confirmed_at, o.created_at)');

        return R::make('confirmed-orders', 'Confirmed Orders Report')->purpose('Confirmed, ready to ship')->frequency('Daily')->range('all')
            ->filters(self::LIST_FILTERS)
            ->note('Confirmed = status "processing". Waiting = time since confirmation (or since the order was placed if no confirmation time is recorded).')
            ->kpis(function ($ctx) use ($base, $wait) {
                $t = $base($ctx)->selectRaw("COUNT(*) n, COALESCE(SUM(o.total),0) value, COALESCE(SUM({$wait} > 2),0) late, COALESCE(AVG({$wait}),0) avg_wait")->first();

                return [
                    'orders' => R::kpi('Ready to ship', (int) $t->n),
                    'value' => R::kpi('Value', (float) $t->value, 'money'),
                    'late' => R::kpi('Waiting > 2 days', (int) $t->late, 'int', 'down'),
                    'avg' => R::kpi('Avg. waiting', (float) $t->avg_wait, 'days', 'down'),
                ];
            })
            ->chart(function ($ctx) use ($base, $wait) {
                $b = $base($ctx)->selectRaw("COALESCE(SUM({$wait} < 1),0) a, COALESCE(SUM({$wait} >= 1 AND {$wait} < 2),0) b,
                    COALESCE(SUM({$wait} >= 2 AND {$wait} < 3),0) c, COALESCE(SUM({$wait} >= 3),0) d")->first();

                return ['type' => 'bar', 'labels' => ['< 1 day', '1–2 days', '2–3 days', '3+ days'], 'format' => 'int',
                    'datasets' => [['label' => 'Orders waiting to ship', 'data' => [(int) $b->a, (int) $b->b, (int) $b->c, (int) $b->d]]]];
            })
            ->table(fn ($ctx) => [
                'columns' => self::listColumns() + [
                    'payment_method' => R::col('Payment'), 'confirmed_at' => R::col('Confirmed', 'datetime'),
                    'waiting' => R::col('Waiting', 'days'), 'total' => R::col('Total', 'money', true),
                ],
                'rows' => $base($ctx)->selectRaw(self::listSelect() . ", o.payment_method, f.confirmed_at, {$wait} AS waiting"),
                'sort' => ['waiting', 'desc'],
            ]);
    }

    private static function shipped(): R
    {
        $base = fn (ReportContext $ctx) => self::search(self::base($ctx, false, 'f.shipped_at'), $ctx)->where('o.status', 'shipped');
        $transit = self::days('f.shipped_at');

        return R::make('shipped-orders', 'Shipped Orders Report')->purpose('Orders with the courier, in transit')->frequency('Daily')->range('30d')
            ->filters(['courier', 'payment_method', 'division', 'district', 'q'])
            ->note('Orders whose status is still "shipped", dated by when they were handed to the courier.')
            ->kpis(function ($ctx) use ($base, $transit) {
                $t = $base($ctx)->selectRaw("COUNT(*) n, COALESCE(SUM(o.total),0) value,
                    COALESCE(SUM(CASE WHEN o.payment_status = 'paid' THEN 0 ELSE o.total END),0) collect,
                    COALESCE(AVG({$transit}),0) avg_days, COALESCE(SUM({$transit} > 5),0) late")->first();

                return [
                    'orders' => R::kpi('In transit', (int) $t->n),
                    'value' => R::kpi('Value in transit', (float) $t->value, 'money'),
                    'collect' => R::kpi('To collect (unpaid)', (float) $t->collect, 'money', 'up', 'COD the couriers still owe'),
                    'avg' => R::kpi('Avg. days in transit', (float) $t->avg_days, 'days', 'down'),
                    'late' => R::kpi('In transit > 5 days', (int) $t->late, 'int', 'down'),
                ];
            })
            ->chart(function ($ctx) use ($base) {
                $r = $base($ctx)->selectRaw("COALESCE(f.courier, 'Not set') AS courier, COUNT(*) n")->groupByRaw("COALESCE(f.courier, 'Not set')")->orderByDesc('n')->get();

                return ['type' => 'bar', 'labels' => $r->pluck('courier')->all(), 'format' => 'int',
                    'datasets' => [['label' => 'Orders in transit', 'data' => $r->pluck('n')->map(fn ($v) => (int) $v)->all()]]];
            })
            ->table(fn ($ctx) => [
                'columns' => self::listColumns() + [
                    'courier' => R::col('Courier'), 'tracking_number' => R::col('Tracking'), 'shipped_at' => R::col('Shipped', 'datetime'),
                    'transit' => R::col('In transit', 'days'), 'total' => R::col('Total', 'money', true),
                ],
                'rows' => $base($ctx)->selectRaw(self::listSelect() . ", COALESCE(f.courier, 'Not set') AS courier, f.tracking_number, f.shipped_at, {$transit} AS transit"),
                'sort' => ['transit', 'desc'],
            ]);
    }

    private static function delivered(): R
    {
        $base = fn (ReportContext $ctx) => self::search(self::base($ctx, false, 'o.delivered_at'), $ctx)->where('o.status', 'delivered');
        $days = self::days('o.created_at', 'o.delivered_at');

        return R::make('delivered-orders', 'Delivered Orders Report')->purpose('Successfully delivered orders')->frequency('Daily')->range('30d')
            ->filters(['courier', 'payment_method', 'channel', 'division', 'district', 'q'])
            ->note('Dated by the delivery date. Delivery time = from order placed to delivered.')
            ->kpis(function ($ctx) use ($base, $days) {
                $t = $base($ctx)->selectRaw("COUNT(*) n, COALESCE(SUM(o.total),0) value, COALESCE(AVG({$days}),0) avg_days,
                    COALESCE(SUM({$days} <= 3),0) fast")->first();

                return [
                    'orders' => R::kpi('Delivered', (int) $t->n),
                    'value' => R::kpi('Delivered value', (float) $t->value, 'money'),
                    'avg' => R::kpi('Avg. delivery time', (float) $t->avg_days, 'days', 'down', 'Order placed → delivered'),
                    'fast' => R::kpi('Within 3 days', Q::pct($t->fast, $t->n), 'pct'),
                ];
            })
            ->chart(function ($ctx) use ($base) {
                $s = Q::series($ctx, $base($ctx), 'o.delivered_at', ['orders' => 'COUNT(*)', 'value' => 'SUM(o.total)']);

                return ['type' => 'bar', 'labels' => $s->pluck('label')->values()->all(), 'format' => 'int', 'datasets' => [
                    ['label' => 'Delivered', 'data' => $s->pluck('orders')->values()->all()],
                    ['label' => 'Delivered value', 'data' => $s->pluck('value')->values()->all(), 'type' => 'line', 'yAxisID' => 'y1'],
                ]];
            })
            ->table(fn ($ctx) => [
                'columns' => self::listColumns() + [
                    'courier' => R::col('Courier'), 'delivered_at' => R::col('Delivered', 'datetime'),
                    'delivery_days' => R::col('Delivery time', 'days'), 'total' => R::col('Total', 'money', true),
                ],
                'rows' => $base($ctx)->selectRaw(self::listSelect() . ", COALESCE(f.courier, 'Not set') AS courier, o.delivered_at, {$days} AS delivery_days"),
                'sort' => ['delivered_at', 'desc'],
            ]);
    }

    private static function cancelled(): R
    {
        $at = 'COALESCE(f.cancelled_at, o.created_at)';
        $reason = "CASE WHEN f.cancel_reason <> '' THEN f.cancel_reason ELSE 'Not recorded' END";
        $base = fn (ReportContext $ctx) => self::search(self::base($ctx, false, $at), $ctx)->where('o.status', 'cancelled');

        return R::make('cancelled-orders', 'Cancelled Orders Report')->purpose('Cancelled orders and why')->frequency('Daily')->range('30d')
            ->filters(['cancel_reason', 'payment_method', 'channel', 'division', 'district', 'q'])
            ->note('Dated by the cancellation date. Cancel rate = cancelled ÷ orders placed in the same period.')
            ->kpis(function ($ctx) use ($base) {
                $t = $base($ctx)->selectRaw('COUNT(*) n, COALESCE(SUM(o.total),0) value')->first();
                $placed = self::search(self::base($ctx, false, 'o.created_at', false), $ctx)->count();

                return [
                    'orders' => R::kpi('Cancelled', (int) $t->n, 'int', 'down'),
                    'value' => R::kpi('Value lost', (float) $t->value, 'money', 'down'),
                    'rate' => R::kpi('Cancel rate', Q::pct($t->n, $placed), 'pct', 'down', "of {$placed} orders placed"),
                ];
            })
            ->chart(function ($ctx) use ($base, $reason) {
                $r = $base($ctx)->selectRaw("{$reason} AS reason, COUNT(*) n")->groupByRaw($reason)->orderByDesc('n')->limit(12)->get();

                return ['type' => 'doughnut', 'labels' => $r->pluck('reason')->all(), 'format' => 'int',
                    'datasets' => [['label' => 'Cancelled orders', 'data' => $r->pluck('n')->map(fn ($v) => (int) $v)->all()]]];
            })
            ->table(fn ($ctx) => [
                'columns' => self::listColumns() + [
                    'reason' => R::col('Reason'), 'cancelled_at' => R::col('Cancelled', 'datetime'),
                    'payment_method' => R::col('Payment'), 'total' => R::col('Total', 'money', true),
                ],
                'rows' => $base($ctx)->selectRaw(self::listSelect() . ", {$reason} AS reason, {$at} AS cancelled_at, o.payment_method"),
                'sort' => ['cancelled_at', 'desc'],
            ]);
    }

    private static function returned(): R
    {
        $base = fn (ReportContext $ctx) => self::search(ReturnReports::base($ctx), $ctx);

        return R::make('returned-orders', 'Returned Orders Report')->purpose('Orders sent back by customers')->frequency('Weekly')->range('30d')
            ->filters(['refund_type', 'return_status', 'division', 'district', 'q'])
            ->note('Dated by when the return was requested. Return rate = returns ÷ orders delivered in the same period.')
            ->kpis(function ($ctx) use ($base) {
                $t = $base($ctx)->selectRaw("COUNT(*) n, COALESCE(SUM(ri.qty_req),0) qty, COALESCE(SUM(r.status = 'pending'),0) pending,
                    COALESCE(SUM(r.status IN ('approved','completed')),0) ok")->first();
                $delivered = self::base($ctx, false, 'o.delivered_at')->where('o.status', 'delivered')->count();

                return [
                    'returns' => R::kpi('Returns', (int) $t->n, 'int', 'down'),
                    'qty' => R::kpi('Items returned', (int) $t->qty, 'int', 'down'),
                    'pending' => R::kpi('Waiting for review', (int) $t->pending, 'int', 'down'),
                    'approved' => R::kpi('Approved / completed', (int) $t->ok),
                    'rate' => R::kpi('Return rate', Q::pct($t->n, $delivered), 'pct', 'down', "of {$delivered} delivered"),
                ];
            })
            ->chart(function ($ctx) use ($base) {
                $s = Q::series($ctx, $base($ctx), 'r.created_at', ['n' => 'COUNT(*)']);

                return ['type' => 'bar', 'labels' => $s->pluck('label')->values()->all(), 'format' => 'int',
                    'datasets' => [['label' => 'Returns', 'data' => $s->pluck('n')->values()->all()]]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'return_number' => R::col('Return no.'), 'order_number' => R::col('Order', 'order'), 'customer_name' => R::col('Customer'),
                    'phone' => R::col('Phone', 'customer'), 'reason' => R::col('Reason'), 'type' => R::col('Type', 'status'),
                    'status' => R::col('Status', 'status'), 'qty' => R::col('Qty', 'int', true), 'value' => R::col('Value (est.)', 'money', true),
                    'created_at' => R::col('Requested', 'datetime'),
                ],
                'rows' => $base($ctx)->selectRaw("r.id, r.return_number, o.id AS order_id, o.order_number, o.shipping_name AS customer_name,
                    o.shipping_phone AS phone, LEFT(TRIM(r.reason), 160) AS reason, r.refund_type AS type, r.status,
                    COALESCE(ri.qty_req, 0) AS qty, COALESCE(ri.value_est, 0) AS value, r.created_at"),
                'sort' => ['created_at', 'desc'],
            ]);
    }

    private static function failedDelivery(): R
    {
        $failed = fn (ReportContext $ctx) => self::base($ctx, false, self::FAILED_AT)->whereRaw(self::FAILED);
        $district = Q::district();
        $rows = function (ReportContext $ctx) use ($failed, $district) {
            $courier = "COALESCE(f.courier, 'Not set')";
            $f = $failed($ctx)->selectRaw("{$courier} AS courier, {$district} AS district, COUNT(*) failed,
                    COALESCE(SUM(o.total),0) value, COALESCE(SUM(f.courier_charge),0) cost")
                ->groupByRaw("{$courier}, district")->get();
            $shipped = self::base($ctx, false, 'f.shipped_at')->selectRaw("{$courier} AS courier, {$district} AS district, COUNT(*) n")
                ->groupByRaw("{$courier}, district")->get()->keyBy(fn ($r) => $r->courier . '|' . $r->district);

            return $f->map(function ($r) use ($shipped) {
                $s = (int) ($shipped[$r->courier . '|' . $r->district]->n ?? 0);

                return (object) ['courier' => $r->courier, 'district' => $r->district, 'failed' => (int) $r->failed, 'shipped' => $s,
                    'rate' => Q::pct($r->failed, $s), 'value' => (float) $r->value, 'cost' => (float) $r->cost];
            });
        };

        return R::make('failed-delivery', 'Failed Delivery Report')->purpose('Deliveries that did not reach the customer')->frequency('Weekly')->range('30d')
            ->filters(['courier', 'division', 'district', 'payment_method'])
            ->note('Failed = cancel reason "Customer did not receive", or shipped then cancelled/refunded without delivery. Failure rate = failed ÷ orders shipped in the same period.')
            ->kpis(function ($ctx) use ($failed) {
                $t = $failed($ctx)->selectRaw('COUNT(*) n, COALESCE(SUM(o.total),0) value, COALESCE(SUM(f.courier_charge),0) cost')->first();
                $shipped = self::base($ctx, false, 'f.shipped_at')->count();

                return [
                    'failed' => R::kpi('Failed deliveries', (int) $t->n, 'int', 'down'),
                    'rate' => R::kpi('Failure rate', Q::pct($t->n, $shipped), 'pct', 'down', "of {$shipped} shipped"),
                    'cost' => R::kpi('Courier cost lost', (float) $t->cost, 'money', 'down'),
                    'value' => R::kpi('Order value failed', (float) $t->value, 'money', 'down'),
                ];
            })
            ->chart(function ($ctx) use ($failed) {
                $r = $failed($ctx)->selectRaw("COALESCE(f.courier, 'Not set') AS courier, COUNT(*) n")->groupByRaw("COALESCE(f.courier, 'Not set')")->orderByDesc('n')->get();

                return ['type' => 'bar', 'labels' => $r->pluck('courier')->all(), 'format' => 'int',
                    'datasets' => [['label' => 'Failed deliveries', 'data' => $r->pluck('n')->map(fn ($v) => (int) $v)->all()]]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'courier' => R::col('Courier'), 'district' => R::col('District'), 'shipped' => R::col('Shipped', 'int', true),
                    'failed' => R::col('Failed', 'int', true), 'rate' => R::col('Failure rate', 'pct'),
                    'value' => R::col('Order value', 'money', true), 'cost' => R::col('Courier cost lost', 'money', true),
                ],
                'rows' => $rows($ctx), 'sort' => ['failed', 'desc'],
            ]);
    }

    private static function averageOrderValue(): R
    {
        $series = function (ReportContext $ctx) {
            $b = Summary::bucket('s.date', $ctx->group);
            $rows = Summary::sales($ctx)->selectRaw("{$b} AS k, SUM(orders) orders, SUM(items) items, SUM(net) net")->groupByRaw($b)->get()->keyBy('k');
            $first = $rows->keys()->sort()->first();
            $keys = Q::periods($ctx, $first ? from_site_time(strlen($first) === 4 ? "{$first}-01-01" : (strlen($first) === 7 ? "{$first}-01" : $first)) : null);

            return collect($keys)->map(function ($k) use ($rows, $ctx) {
                $r = $rows->get($k);
                $orders = (int) ($r->orders ?? 0);
                $net = (float) ($r->net ?? 0);
                $items = (int) ($r->items ?? 0);

                return (object) ['period' => Q::periodLabel($k, $ctx->group), 'k' => $k, 'orders' => $orders, 'items' => $items, 'net' => $net,
                    'aov' => $orders ? $net / $orders : 0, 'ipo' => $orders ? round($items / $orders, 2) : 0];
            });
        };

        return R::make('average-order-value', 'Average Order Value Report')->purpose('Average spend per order')->frequency('Monthly')->range('90d')->grouped('week')
            ->filters(['payment_method', 'channel', 'division', 'district'])
            ->note('Sales only (not cancelled/refunded). Average order value = net sales ÷ orders.')
            ->kpis(function ($ctx) {
                $s = Summary::sales($ctx)->selectRaw('COALESCE(SUM(orders),0) orders, COALESCE(SUM(items),0) items, COALESCE(SUM(net),0) net')->first();
                $o = self::base($ctx, true);
                $count = (clone $o)->count();
                $median = 0.0;
                if ($count > 0 && $count <= 50000) {
                    $totals = (clone $o)->orderBy('o.total')->pluck('o.total')->map(fn ($v) => (float) $v)->values();
                    $mid = intdiv($count, 2);
                    $median = $count % 2 ? $totals[$mid] : ($totals[$mid - 1] + $totals[$mid]) / 2;
                }

                return [
                    'aov' => R::kpi('Avg. order value', $s->orders ? (float) $s->net / $s->orders : 0, 'money'),
                    'median' => R::kpi('Median order value', $median, 'money', 'up', $count > 50000 ? 'Too many orders to compute' : 'Half of orders are below this'),
                    'ipo' => R::kpi('Items per order', $s->orders ? round($s->items / $s->orders, 2) : 0, 'num'),
                    'max' => R::kpi('Largest order', (float) ((clone $o)->max('o.total') ?? 0), 'money'),
                    'orders' => R::kpi('Orders', (int) $s->orders),
                ];
            })
            ->chart(function ($ctx) use ($series) {
                $s = $series($ctx);

                return ['type' => 'line', 'labels' => $s->pluck('period')->all(), 'format' => 'money', 'datasets' => [
                    ['label' => 'Avg. order value', 'data' => $s->pluck('aov')->map(fn ($v) => round($v, 2))->all()],
                    ['label' => 'Orders', 'data' => $s->pluck('orders')->all(), 'type' => 'bar', 'yAxisID' => 'y1'],
                ]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'period' => R::col('Period'), 'orders' => R::col('Orders', 'int', true), 'items' => R::col('Items', 'int', true),
                    'net' => R::col('Net sales', 'money', true), 'aov' => R::col('Avg. order value', 'money'), 'ipo' => R::col('Items / order', 'num'),
                ],
                'rows' => $series($ctx)->reverse()->values(),
                'sort' => ['k', 'desc'],
            ]);
    }
}
