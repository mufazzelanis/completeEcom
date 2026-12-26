<?php

namespace App\Reports\Categories;

use App\Reports\ReportContext;
use App\Reports\ReportDefinition as R;
use App\Reports\Support\BdGeo;
use App\Reports\Support\Q;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Customer reports. Guests have no account, so a customer = a shipping phone number
 * (orders.shipping_phone). Spend = order total of sales (not cancelled/refunded, see Q).
 */
class CustomerReports
{
    public const CUSTOMER_ROLES = ['customer', 'user'];

    public static function reports(): array
    {
        return [
            self::topCustomers(),
            self::newCustomers(),
            self::repeatCustomers(),
            self::orderHistory(),
            self::inactiveCustomers(),
            self::customerArea(),
        ];
    }

    // ── shared pieces ──────────────────────────────────────────────────

    /** Sale orders that have a phone, with the context's dates and order filters. */
    private static function withPhone(ReportContext $ctx, bool $sales = true): Builder
    {
        return Q::orders($ctx, $sales)->whereNotNull('o.shipping_phone')->where('o.shipping_phone', '!=', '');
    }

    /** One row per customer (phone): name, district, orders, spent, AOV, first/last order. */
    private static function perCustomer(Builder $q): Builder
    {
        $d = Q::district();

        return $q->selectRaw("o.shipping_phone AS phone, MAX(o.shipping_name) AS name, MAX({$d}) AS district, COUNT(*) AS orders,
                SUM(o.total) AS spent, SUM(o.total) / COUNT(*) AS aov, MIN(o.created_at) AS first_order, MAX(o.created_at) AS last_order")
            ->groupBy('o.shipping_phone');
    }

    private static function customerColumns(array $extra = []): array
    {
        return array_merge([
            'name' => R::col('Customer'), 'phone' => R::col('Phone', 'customer'), 'district' => R::col('District'),
            'orders' => R::col('Orders', 'int', true), 'spent' => R::col('Spent', 'money', true), 'aov' => R::col('Avg. order', 'money'),
        ], $extra);
    }

    // ── reports ────────────────────────────────────────────────────────

    private static function topCustomers(): R
    {
        $q = function (ReportContext $ctx) {
            $q = self::perCustomer(self::withPhone($ctx));
            if (is_numeric($min = $ctx->f('min_amount'))) {
                $q->havingRaw('SUM(o.total) >= ?', [(float) $min]);
            }

            return $q;
        };

        return R::make('top-customers', 'Top Customers Report')->purpose('Who spends the most')->frequency('Monthly')->range('30d')
            ->filters(['min_amount', 'channel', 'division', 'district'])
            ->note('A customer = a phone number (guest orders included). Spent = total of their sale orders in the period. Click a phone to see that customer\'s full order history.')
            ->kpis(function ($ctx) use ($q) {
                $t = DB::query()->fromSub($q($ctx), 't')->selectRaw('COUNT(*) n, COALESCE(SUM(spent),0) spent, COALESCE(SUM(orders),0) orders')->first();
                $top10 = (float) DB::query()->fromSub($q($ctx)->orderByDesc('spent')->limit(10), 't')->sum('spent');

                return [
                    'customers' => R::kpi('Customers', (int) $t->n),
                    'spent' => R::kpi('Their spend', (float) $t->spent, 'money'),
                    'per' => R::kpi('Avg. spend per customer', $t->n ? $t->spent / $t->n : 0, 'money'),
                    'orders' => R::kpi('Orders per customer', $t->n ? round($t->orders / $t->n, 2) : 0, 'num'),
                    'top10' => R::kpi('Top 10 share', Q::pct($top10, $t->spent), 'pct', 'up', 'Of spend from the 10 biggest customers'),
                ];
            })
            ->chart(function ($ctx) use ($q) {
                $r = $q($ctx)->orderByDesc('spent')->limit(10)->get();

                return $r->isEmpty() ? null : ['type' => 'bar', 'indexAxis' => 'y', 'format' => 'money',
                    'labels' => $r->map(fn ($x) => mb_strimwidth((string) ($x->name ?: $x->phone), 0, 24, '…'))->all(),
                    'datasets' => [['label' => 'Spent', 'data' => $r->pluck('spent')->map(fn ($v) => (float) $v)->all()]]];
            })
            ->table(fn ($ctx) => [
                'columns' => self::customerColumns(['last_order' => R::col('Last order', 'datetime')]),
                'rows' => $q($ctx), 'sort' => ['spent', 'desc'],
            ]);
    }

    private static function newCustomers(): R
    {
        $users = fn (ReportContext $ctx) => DB::table('users as u')->whereIn('u.role', self::CUSTOMER_ROLES)->whereBetween('u.created_at', $ctx->range());
        $q = function (ReportContext $ctx) use ($users) {
            $orders = Q::sale(DB::table('orders as o'))->whereIn('o.user_id', $users($ctx)->select('u.id'))
                ->groupBy('o.user_id')->selectRaw('o.user_id, COUNT(*) AS orders, SUM(o.total) AS spent, MIN(o.created_at) AS first_order, MIN(o.id) AS first_id');

            return $users($ctx)->leftJoinSub($orders, 'x', 'x.user_id', '=', 'u.id')->leftJoin('orders as fo', 'fo.id', '=', 'x.first_id')
                ->selectRaw("u.id AS id, u.name AS name, COALESCE(u.email, '') AS email, u.phone AS phone, u.created_at AS registered,
                    COALESCE(x.orders, 0) AS orders, COALESCE(x.spent, 0) AS spent, x.first_order AS first_order, COALESCE(fo.total, 0) AS first_value");
        };

        return R::make('new-customers', 'New Customers Report')->purpose('Who signed up and whether they bought')->frequency('Monthly')->range('30d')->grouped()
            ->note('Customer accounts registered in the period, with every sale order they have placed since (guest checkouts have no account, so they are not here; see Top Customers).')
            ->kpis(function ($ctx) use ($q) {
                $t = DB::query()->fromSub($q($ctx), 't')->selectRaw('COUNT(*) n, COALESCE(SUM(orders > 0),0) buyers, COALESCE(SUM(first_value),0) first, COALESCE(SUM(spent),0) spent')->first();

                return [
                    'new' => R::kpi('New customers', (int) $t->n),
                    'ordered' => R::kpi('Placed an order', Q::pct($t->buyers, $t->n), 'pct', 'up', (int) $t->buyers . ' customers'),
                    'first' => R::kpi('First-order revenue', (float) $t->first, 'money'),
                    'spent' => R::kpi('Total spent so far', (float) $t->spent, 'money'),
                ];
            })
            ->chart(function ($ctx) use ($users) {
                $s = Q::series($ctx, $users($ctx), 'u.created_at', ['n' => 'COUNT(*)']);

                return ['type' => 'bar', 'labels' => $s->pluck('label')->values()->all(), 'format' => 'int',
                    'datasets' => [['label' => 'Registrations', 'data' => $s->pluck('n')->values()->all()]]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'name' => R::col('Customer'), 'email' => R::col('Email'), 'phone' => R::col('Phone', 'customer'),
                    'registered' => R::col('Registered', 'datetime'), 'orders' => R::col('Orders', 'int', true),
                    'first_order' => R::col('First order', 'datetime'), 'first_value' => R::col('First order value', 'money', true),
                    'spent' => R::col('Spent', 'money', true),
                ],
                'rows' => $q($ctx), 'sort' => ['registered', 'desc'],
            ]);
    }

    private static function repeatCustomers(): R
    {
        $min = fn (ReportContext $ctx) => max(2, (int) $ctx->f('min_orders', 2));
        $all = fn (ReportContext $ctx) => self::perCustomer(self::withPhone($ctx));

        return R::make('repeat-customers', 'Repeat Customers Report')->purpose('Customers who come back')->frequency('Monthly')->range('90d')
            ->filters(['min_orders', 'channel', 'division', 'district'])
            ->note('Customers (phone numbers) with at least the minimum number of sale orders (2 by default) inside the period.')
            ->kpis(function ($ctx) use ($all, $min) {
                $m = $min($ctx);
                $t = DB::query()->fromSub($all($ctx), 't')->selectRaw('COUNT(*) n, COALESCE(SUM(orders >= ?),0) rep, COALESCE(SUM(spent),0) spent,
                    COALESCE(SUM(CASE WHEN orders >= ? THEN spent END),0) rep_spent, COALESCE(SUM(CASE WHEN orders >= ? THEN orders END),0) rep_orders', [$m, $m, $m])->first();

                return [
                    'repeat' => R::kpi('Repeat customers', (int) $t->rep),
                    'rate' => R::kpi('Repeat rate', Q::pct($t->rep, $t->n), 'pct', 'up', 'Of ' . (int) $t->n . ' customers in the period'),
                    'share' => R::kpi('Revenue from repeat', Q::pct($t->rep_spent, $t->spent), 'pct', 'up', \App\Reports\Support\Fmt::money($t->rep_spent)),
                    'avg' => R::kpi('Orders per repeat customer', $t->rep ? round($t->rep_orders / $t->rep, 2) : 0, 'num'),
                ];
            })
            ->chart(function ($ctx) use ($all) {
                $b = "CASE WHEN orders = 1 THEN '1 order' WHEN orders = 2 THEN '2 orders' WHEN orders = 3 THEN '3 orders' WHEN orders <= 5 THEN '4–5 orders' ELSE '6+ orders' END";
                $r = DB::query()->fromSub($all($ctx), 't')->selectRaw("{$b} AS k, COUNT(*) n, MIN(orders) o")->groupByRaw($b)->orderBy('o')->get();

                return $r->isEmpty() ? null : ['type' => 'doughnut', 'labels' => $r->pluck('k')->all(), 'format' => 'int',
                    'datasets' => [['label' => 'Customers', 'data' => $r->pluck('n')->map(fn ($v) => (int) $v)->all()]]];
            })
            ->table(fn ($ctx) => [
                'columns' => self::customerColumns(['first_order' => R::col('First order', 'datetime'), 'last_order' => R::col('Last order', 'datetime')]),
                'rows' => $all($ctx)->havingRaw('COUNT(*) >= ?', [$min($ctx)]), 'sort' => ['orders', 'desc'],
            ]);
    }

    private static function orderHistory(): R
    {
        $base = function (ReportContext $ctx): ?Builder {
            $s = trim((string) $ctx->f('q', ''));
            if ($s === '') {
                return null;
            }
            $like = '%' . addcslashes($s, '%_\\') . '%';

            return Q::orders($ctx, false)->leftJoin('users as u', 'u.id', '=', 'o.user_id')
                ->where(fn ($w) => $w->where('o.shipping_phone', $s)->orWhere('u.phone', $s)->orWhere('o.order_number', $s)
                    ->orWhere('o.shipping_name', 'like', $like)->orWhere('u.name', 'like', $like)->orWhere('u.email', 'like', $like));
        };
        $date = fn ($v) => $v ? site_time(\Carbon\Carbon::parse($v, 'UTC'))->format('d M Y') : '—';
        $notSale = "o.status IN ('" . implode("','", Q::NOT_SALE) . "') OR o.payment_status = 'refunded'";

        return R::make('customer-order-history', 'Customer Order History')->purpose('Every order of one customer')->frequency('On demand')->undated()
            ->filters(['q', 'status'])
            ->note('Search by phone number (exact), or by name, email or order number. Shows all of the customer\'s orders, any status, all time. Spent counts sales only (not cancelled/refunded).')
            ->kpis(function ($ctx) use ($base, $date, $notSale) {
                $b = $base($ctx);
                $t = $b ? $b->selectRaw("COUNT(*) n, COALESCE(SUM(CASE WHEN NOT ({$notSale}) THEN o.total END),0) spent,
                    COALESCE(SUM(o.status = 'delivered'),0) delivered, COALESCE(SUM(o.status = 'cancelled'),0) cancelled,
                    MIN(o.created_at) first, MAX(o.created_at) last")->first() : null;

                return [
                    'orders' => R::kpi('Lifetime orders', (int) ($t->n ?? 0)),
                    'spent' => R::kpi('Spent', (float) ($t->spent ?? 0), 'money'),
                    'delivered' => R::kpi('Delivered', (int) ($t->delivered ?? 0)),
                    'cancelled' => R::kpi('Cancelled', (int) ($t->cancelled ?? 0), 'int', 'down'),
                    'first' => R::kpi('First order', $date($t->first ?? null), 'text'),
                    'last' => R::kpi('Last order', $date($t->last ?? null), 'text'),
                ];
            })
            ->table(function ($ctx) use ($base) {
                $columns = [
                    'order_number' => R::col('Order', 'order'), 'created_at' => R::col('Date', 'datetime'), 'name' => R::col('Name'),
                    'phone' => R::col('Phone'), 'district' => R::col('District'), 'status' => R::col('Status', 'status'),
                    'payment_method' => R::col('Payment'), 'payment_status' => R::col('Payment status', 'status'), 'total' => R::col('Total', 'money', true),
                ];
                $b = $base($ctx);
                if (! $b) {
                    return ['columns' => $columns, 'rows' => collect(), 'sort' => ['created_at', 'desc'],
                        'note' => 'Type a phone number, name, email or order number in Search to see that customer\'s orders.'];
                }
                $phones = (clone $b)->distinct()->count('o.shipping_phone');

                return [
                    'columns' => $columns,
                    'rows' => $b->selectRaw('o.id AS order_id, o.order_number AS order_number, o.created_at AS created_at, o.shipping_name AS name,
                        o.shipping_phone AS phone, ' . Q::district() . ' AS district, o.status AS status, o.payment_method AS payment_method,
                        o.payment_status AS payment_status, o.total AS total'),
                    'sort' => ['created_at', 'desc'],
                    'note' => $phones > 1 ? "The search matched {$phones} different phone numbers. Search an exact phone number to see one customer." : null,
                ];
            });
    }

    private static function inactiveCustomers(): R
    {
        $q = function (ReportContext $ctx) {
            $days = max(1, (int) $ctx->f('days', 90));
            $q = self::perCustomer(self::withPhone($ctx))
                ->selectRaw('DATEDIFF(UTC_TIMESTAMP(), MAX(o.created_at)) AS days_inactive')
                ->havingRaw('MAX(o.created_at) < ?', [now()->subDays($days)->format('Y-m-d H:i:s')]);
            if (is_numeric($m = $ctx->f('min_orders'))) {
                $q->havingRaw('COUNT(*) >= ?', [(int) $m]);
            }
            if (is_numeric($a = $ctx->f('min_amount'))) {
                $q->havingRaw('SUM(o.total) >= ?', [(float) $a]);
            }

            return $q;
        };

        return R::make('inactive-customers', 'Inactive Customers Report')->purpose('Past buyers who stopped ordering')->frequency('Monthly')->undated()
            ->filters(['days', 'min_orders', 'min_amount', 'division', 'district'])
            ->note('Customers (phone numbers) whose last sale order is older than N days (90 by default). Sorted by lifetime spend: the best people to win back.')
            ->kpis(function ($ctx) use ($q) {
                $t = DB::query()->fromSub($q($ctx), 't')->selectRaw('COUNT(*) n, COALESCE(SUM(spent),0) spent, AVG(days_inactive) avg')->first();
                $all = (int) self::withPhone($ctx)->distinct()->count('o.shipping_phone');

                return [
                    'n' => R::kpi('Inactive customers', (int) $t->n, 'int', 'down'),
                    'share' => R::kpi('Of all customers', Q::pct($t->n, $all), 'pct', 'down', $all . ' customers have ordered'),
                    'spent' => R::kpi('Their lifetime spend', (float) $t->spent, 'money'),
                    'avg' => R::kpi('Avg. days inactive', round((float) $t->avg, 1), 'days', 'down'),
                ];
            })
            ->chart(function ($ctx) use ($q) {
                $b = "CASE WHEN days_inactive <= 180 THEN '1 Up to 6 months' WHEN days_inactive <= 365 THEN '2 6–12 months' WHEN days_inactive <= 730 THEN '3 1–2 years' ELSE '4 2+ years' END";
                $r = DB::query()->fromSub($q($ctx), 't')->selectRaw("{$b} AS k, COUNT(*) n")->groupByRaw($b)->orderByRaw($b)->get();

                return $r->isEmpty() ? null : ['type' => 'doughnut', 'labels' => $r->pluck('k')->map(fn ($l) => mb_substr($l, 2))->all(), 'format' => 'int',
                    'datasets' => [['label' => 'Customers', 'data' => $r->pluck('n')->map(fn ($v) => (int) $v)->all()]]];
            })
            ->table(fn ($ctx) => [
                'columns' => self::customerColumns(['last_order' => R::col('Last order', 'datetime'), 'days_inactive' => R::col('Days inactive', 'days')]),
                'rows' => $q($ctx), 'sort' => ['spent', 'desc'],
            ]);
    }

    private static function customerArea(): R
    {
        $rows = function (ReportContext $ctx) {
            // group a derived table: grouping by the district expression itself trips ONLY_FULL_GROUP_BY on MariaDB
            $inner = Q::orders($ctx)->selectRaw(Q::district() . " AS district, NULLIF(o.shipping_phone, '') AS phone, o.total AS total");
            $r = DB::query()->fromSub($inner, 't')->selectRaw('t.district AS district, ' . BdGeo::divisionCase('t.district') . ' AS division,
                    COUNT(DISTINCT t.phone) AS customers, COUNT(*) AS orders, SUM(t.total) AS revenue')
                ->groupBy('t.district')->get();
            $total = (float) $r->sum('revenue');

            return $r->map(fn ($x) => (object) [
                'district' => $x->district, 'division' => $x->division, 'customers' => (int) $x->customers, 'orders' => (int) $x->orders,
                'revenue' => (float) $x->revenue, 'aov' => $x->orders ? $x->revenue / $x->orders : 0,
                'per_customer' => $x->customers ? round($x->orders / $x->customers, 2) : 0, 'share' => Q::pct($x->revenue, $total),
            ]);
        };

        return R::make('customer-area', 'Customer Area Report')->purpose('Where customers live')->frequency('Monthly')->range('90d')
            ->filters(['division', 'channel'])
            ->note('District = shipping district (else city). Customers = distinct phone numbers with a sale order in the period.')
            ->kpis(function ($ctx) use ($rows) {
                $r = $rows($ctx);
                $top = $r->sortByDesc('customers')->first();
                $customers = (int) self::withPhone($ctx)->distinct()->count('o.shipping_phone');

                return [
                    'customers' => R::kpi('Customers', $customers),
                    'districts' => R::kpi('Districts', $r->where('district', '!=', 'Unknown')->count()),
                    'top' => R::kpi('Top district', $top->district ?? '—', 'text', 'up', $top ? $top->customers . ' customers' : null),
                    'dhaka' => R::kpi('Dhaka division share', Q::pct($r->where('division', 'Dhaka')->sum('revenue'), $r->sum('revenue')), 'pct', 'up', 'Of revenue'),
                ];
            })
            ->chart(function ($ctx) use ($rows) {
                $d = $rows($ctx)->groupBy('division')->map(fn ($g) => $g->sum('customers'))->sortDesc();

                return $d->isEmpty() ? null : ['type' => 'doughnut', 'labels' => $d->keys()->all(), 'format' => 'int',
                    'datasets' => [['label' => 'Customers by division', 'data' => $d->values()->all()]]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'district' => R::col('District'), 'division' => R::col('Division'), 'customers' => R::col('Customers', 'int', true),
                    'orders' => R::col('Orders', 'int', true), 'revenue' => R::col('Revenue', 'money', true), 'aov' => R::col('Avg. order', 'money'),
                    'per_customer' => R::col('Orders per customer', 'num'), 'share' => R::col('Revenue share', 'pct'),
                ],
                'rows' => $rows($ctx), 'sort' => ['customers', 'desc'],
            ]);
    }
}
