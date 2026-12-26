<?php

namespace App\Reports\Categories;

use App\Reports\ReportContext;
use App\Reports\ReportDefinition as R;
use App\Reports\Support\BdGeo;
use App\Reports\Support\Q;
use App\Reports\Support\Summary;
use Illuminate\Support\Facades\DB;

/**
 * Sales reports. Built on the daily summary tables (report_sales_daily /
 * report_product_sales_daily), so they stay fast on any date range.
 * A sale = not cancelled/refunded, counted on the day the order was placed (see Q).
 */
class SalesReports
{
    public static function reports(): array
    {
        return [
            self::timeSeries('daily-sales', 'Daily Sales Report', 'Total sales per day', 'Daily', 'day', '30d'),
            self::timeSeries('monthly-sales', 'Monthly Sales Report', 'Total sales per month', 'Monthly', 'month', '12m'),
            self::timeSeries('yearly-sales', 'Yearly Sales Report', 'Yearly performance', 'Yearly', 'year', 'all'),
            self::byDimension('sales-by-category', 'Sales by Category', 'Which category sells most', 'category'),
            self::byDimension('sales-by-brand', 'Sales by Brand', 'Which brand sells most', 'brand'),
            self::byProduct(),
            self::byArea(),
            self::byChannel(),
            self::discounts(),
            self::profitLoss(),
        ];
    }

    /** Headline KPIs from the sales summary (shared by the time-series reports). */
    public static function salesKpis(ReportContext $ctx): array
    {
        $s = Summary::sales($ctx)->selectRaw('COALESCE(SUM(orders),0) orders, COALESCE(SUM(items),0) items, COALESCE(SUM(gross),0) gross,
            COALESCE(SUM(discount),0) discount, COALESCE(SUM(shipping),0) shipping, COALESCE(SUM(net),0) net')->first();
        $delivered = Q::orders($ctx, false)->where('o.status', 'delivered')->sum('o.total');

        return [
            'net' => R::kpi('Net sales', (float) $s->net, 'money', 'up', 'Items − discount + delivery + tax'),
            'orders' => R::kpi('Orders', (int) $s->orders),
            'aov' => R::kpi('Avg. order value', $s->orders ? $s->net / $s->orders : 0, 'money'),
            'items' => R::kpi('Items sold', (int) $s->items),
            'discount' => R::kpi('Discounts given', (float) $s->discount, 'money', 'down'),
            'delivered' => R::kpi('Delivered sales', (float) $delivered, 'money', 'up', 'Orders already delivered'),
        ];
    }

    private static function timeSeries(string $slug, string $title, string $purpose, string $freq, string $group, string $range): R
    {
        $series = function (ReportContext $ctx) {
            $b = Summary::bucket('s.date', $ctx->group);
            $rows = Summary::sales($ctx)->selectRaw("{$b} AS k, SUM(orders) orders, SUM(items) items, SUM(gross) gross, SUM(discount) discount,
                SUM(shipping) shipping, SUM(tax) tax, SUM(net) net")->groupByRaw($b)->get()->keyBy('k');
            $first = $rows->keys()->sort()->first();
            $keys = Q::periods($ctx, $first ? from_site_time(strlen($first) === 4 ? "{$first}-01-01" : (strlen($first) === 7 ? "{$first}-01" : $first)) : null);

            return collect($keys)->map(function ($k) use ($rows, $ctx) {
                $r = $rows->get($k);
                $orders = (int) ($r->orders ?? 0);
                $net = (float) ($r->net ?? 0);

                return (object) [
                    'period' => Q::periodLabel($k, $ctx->group), 'k' => $k, 'orders' => $orders, 'items' => (int) ($r->items ?? 0),
                    'gross' => (float) ($r->gross ?? 0), 'discount' => (float) ($r->discount ?? 0), 'shipping' => (float) ($r->shipping ?? 0),
                    'tax' => (float) ($r->tax ?? 0), 'net' => $net, 'aov' => $orders ? $net / $orders : 0,
                ];
            });
        };

        return R::make($slug, $title)->purpose($purpose)->frequency($freq)->range($range)->grouped($group)
            ->filters(['payment_method', 'channel', 'division', 'district'])
            ->kpis(fn ($ctx) => self::salesKpis($ctx))
            ->chart(function ($ctx) use ($series) {
                $s = $series($ctx);

                return ['type' => 'bar', 'labels' => $s->pluck('period')->all(), 'format' => 'money', 'datasets' => [
                    ['label' => 'Net sales', 'data' => $s->pluck('net')->all(), 'type' => 'bar'],
                    ['label' => 'Orders', 'data' => $s->pluck('orders')->all(), 'type' => 'line', 'yAxisID' => 'y1'],
                ]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'period' => R::col('Period'), 'orders' => R::col('Orders', 'int', true), 'items' => R::col('Items', 'int', true),
                    'gross' => R::col('Item sales', 'money', true), 'discount' => R::col('Discount', 'money', true),
                    'shipping' => R::col('Delivery', 'money', true), 'tax' => R::col('Tax', 'money', true),
                    'net' => R::col('Net sales', 'money', true), 'aov' => R::col('Avg. order', 'money'),
                ],
                'rows' => $series($ctx)->reverse()->values(),
                'sort' => ['k', 'desc'],
            ]);
    }

    /** Category / brand breakdown from the product summary. */
    private static function byDimension(string $slug, string $title, string $purpose, string $dim): R
    {
        $rows = function (ReportContext $ctx) use ($dim) {
            $table = $dim === 'category' ? 'categories' : 'brands';
            $q = Summary::products($ctx)->leftJoin("{$table} as d", 'd.id', '=', "ps.{$dim}_id")
                ->selectRaw("ps.{$dim}_id AS id, COALESCE(MAX(d.name), 'Uncategorised') AS name, SUM(ps.quantity) qty, SUM(ps.revenue) revenue,
                    SUM(ps.cost) cost, COUNT(DISTINCT ps.product_id) products")
                ->groupBy("ps.{$dim}_id")->get();
            $total = (float) $q->sum('revenue');

            return $q->map(fn ($r) => (object) [
                'name' => $r->name, 'products' => (int) $r->products, 'qty' => (int) $r->qty, 'revenue' => (float) $r->revenue,
                'profit' => (float) $r->revenue - (float) $r->cost, 'share' => Q::pct($r->revenue, $total),
            ]);
        };

        return R::make($slug, $title)->purpose($purpose)->frequency('Weekly')->range('30d')
            ->filters($dim === 'category' ? ['category_id'] : ['brand_id', 'category_id'])
            ->kpis(function ($ctx) use ($rows) {
                $r = $rows($ctx);
                $top = $r->sortByDesc('revenue')->first();

                return [
                    'revenue' => R::kpi('Item sales', $r->sum('revenue'), 'money'),
                    'qty' => R::kpi('Units sold', $r->sum('qty')),
                    'top' => R::kpi('Top seller', $top->name ?? '—', 'text'),
                    'top_share' => R::kpi('Top seller share', $top->share ?? 0, 'pct'),
                ];
            })
            ->chart(function ($ctx) use ($rows) {
                $r = $rows($ctx)->sortByDesc('revenue')->take(10);

                return ['type' => 'doughnut', 'labels' => $r->pluck('name')->all(), 'format' => 'money',
                    'datasets' => [['label' => 'Item sales', 'data' => $r->pluck('revenue')->all()]]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'name' => R::col($dim === 'category' ? 'Category' : 'Brand'), 'products' => R::col('Products sold', 'int'),
                    'qty' => R::col('Units', 'int', true), 'revenue' => R::col('Item sales', 'money', true),
                    'profit' => R::col('Gross profit', 'money', true), 'share' => R::col('Share', 'pct'),
                ],
                'rows' => $rows($ctx), 'sort' => ['revenue', 'desc'],
            ]);
    }

    private static function byProduct(): R
    {
        $q = fn (ReportContext $ctx) => Summary::products($ctx)->join('products as p', 'p.id', '=', 'ps.product_id')
            ->selectRaw('ps.product_id, MAX(p.name) AS name, MAX(p.sku) AS sku, SUM(ps.orders) orders, SUM(ps.quantity) qty,
                SUM(ps.revenue) revenue, SUM(ps.revenue) / NULLIF(SUM(ps.quantity), 0) AS avg_price, SUM(ps.revenue) - SUM(ps.cost) AS profit')
            ->groupBy('ps.product_id');

        return R::make('sales-by-product', 'Sales by Product')->purpose('Revenue per product')->frequency('Weekly')->range('30d')
            ->filters(['category_id', 'brand_id', 'product_id'])
            ->kpis(function ($ctx) {
                $t = Summary::products($ctx)->selectRaw('COALESCE(SUM(revenue),0) rev, COALESCE(SUM(quantity),0) qty, COUNT(DISTINCT product_id) n')->first();

                return [
                    'revenue' => R::kpi('Item sales', (float) $t->rev, 'money'),
                    'qty' => R::kpi('Units sold', (int) $t->qty),
                    'products' => R::kpi('Products sold', (int) $t->n),
                    'avg' => R::kpi('Avg. unit price', $t->qty ? $t->rev / $t->qty : 0, 'money'),
                ];
            })
            ->chart(function ($ctx) use ($q) {
                $r = $q($ctx)->orderByDesc('revenue')->limit(10)->get();

                return ['type' => 'bar', 'indexAxis' => 'y', 'labels' => $r->pluck('name')->map(fn ($n) => mb_strimwidth($n, 0, 32, '…'))->all(),
                    'format' => 'money', 'datasets' => [['label' => 'Item sales', 'data' => $r->pluck('revenue')->all()]]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'name' => R::col('Product', 'product'), 'sku' => R::col('SKU'), 'orders' => R::col('Orders', 'int', true),
                    'qty' => R::col('Units', 'int', true), 'avg_price' => R::col('Avg. price', 'money'),
                    'revenue' => R::col('Item sales', 'money', true), 'profit' => R::col('Gross profit', 'money', true),
                ],
                'rows' => $q($ctx), 'sort' => ['revenue', 'desc'],
            ]);
    }

    private static function byArea(): R
    {
        $rows = function (ReportContext $ctx) {
            $div = BdGeo::divisionCase('s.district');

            return Summary::sales($ctx)->selectRaw("s.district AS district, {$div} AS division, SUM(orders) orders, SUM(net) net, SUM(net)/NULLIF(SUM(orders),0) aov")
                ->groupBy('s.district')->get();
        };

        return R::make('sales-by-area', 'Sales by Area / District')->purpose('Where orders come from')->frequency('Monthly')->range('this_month')
            ->filters(['division', 'district', 'channel'])
            ->kpis(function ($ctx) use ($rows) {
                $r = $rows($ctx);
                $top = $r->sortByDesc('net')->first();
                $dhaka = $r->where('division', 'Dhaka')->sum('net');

                return [
                    'net' => R::kpi('Net sales', $r->sum('net'), 'money'),
                    'districts' => R::kpi('Districts ordering', $r->where('district', '!=', 'Unknown')->count()),
                    'top' => R::kpi('Top district', $top->district ?? '—', 'text'),
                    'dhaka' => R::kpi('Dhaka division share', Q::pct($dhaka, $r->sum('net')), 'pct'),
                ];
            })
            ->chart(function ($ctx) use ($rows) {
                $d = $rows($ctx)->groupBy('division')->map(fn ($g) => $g->sum('net'))->sortDesc();

                return ['type' => 'doughnut', 'labels' => $d->keys()->all(), 'format' => 'money', 'datasets' => [['label' => 'Net sales by division', 'data' => $d->values()->all()]]];
            })
            ->table(function ($ctx) use ($rows) {
                $r = $rows($ctx);
                $total = $r->sum('net');

                return [
                    'columns' => [
                        'district' => R::col('District'), 'division' => R::col('Division'), 'orders' => R::col('Orders', 'int', true),
                        'net' => R::col('Net sales', 'money', true), 'aov' => R::col('Avg. order', 'money'), 'share' => R::col('Share', 'pct'),
                    ],
                    'rows' => $r->map(fn ($x) => (object) ((array) $x + ['share' => Q::pct($x->net, $total)])),
                    'sort' => ['net', 'desc'],
                ];
            });
    }

    private static function byChannel(): R
    {
        $rows = fn (ReportContext $ctx) => Summary::sales($ctx)
            ->selectRaw('s.channel, SUM(orders) orders, SUM(items) items, SUM(net) net, SUM(discount) discount, SUM(net)/NULLIF(SUM(orders),0) aov')
            ->groupBy('s.channel')->get();

        return R::make('sales-by-channel', 'Sales by Channel')->purpose('Website / Landing page / Phone orders')->frequency('Weekly')->range('30d')->grouped()
            ->filters(['payment_method', 'district'])
            ->note('Website = storefront checkout · Landing Page = campaign landing pages · Phone = orders typed in by staff.')
            ->kpis(function ($ctx) use ($rows) {
                $r = $rows($ctx)->keyBy('channel');
                $total = $r->sum('net');

                return collect(['Website', 'Landing Page', 'Phone'])->mapWithKeys(fn ($c) => [
                    \Illuminate\Support\Str::slug($c) => R::kpi($c, (float) ($r[$c]->net ?? 0), 'money', 'up', Q::pct($r[$c]->net ?? 0, $total) . '% of sales · ' . (int) ($r[$c]->orders ?? 0) . ' orders'),
                ])->all();
            })
            ->chart(function ($ctx) {
                $b = Summary::bucket('s.date', $ctx->group);
                $data = Summary::sales($ctx)->selectRaw("{$b} k, s.channel, SUM(net) net")->groupByRaw("{$b}, s.channel")->get();
                $keys = $data->pluck('k')->unique()->sort()->values();

                return ['type' => 'line', 'labels' => $keys->map(fn ($k) => Q::periodLabel($k, $ctx->group))->all(), 'format' => 'money',
                    'datasets' => collect(['Website', 'Landing Page', 'Phone'])->map(fn ($c) => ['label' => $c,
                        'data' => $keys->map(fn ($k) => (float) ($data->first(fn ($d) => $d->k === $k && $d->channel === $c)->net ?? 0))->all()])->all()];
            })
            ->table(fn ($ctx) => [
                'columns' => ['channel' => R::col('Channel'), 'orders' => R::col('Orders', 'int', true), 'items' => R::col('Items', 'int', true),
                    'discount' => R::col('Discount', 'money', true), 'net' => R::col('Net sales', 'money', true), 'aov' => R::col('Avg. order', 'money')],
                'rows' => $rows($ctx), 'sort' => ['net', 'desc'],
            ]);
    }

    private static function discounts(): R
    {
        $base = fn (ReportContext $ctx) => Q::orders($ctx)->where(fn ($w) => $w->where('o.discount', '>', 0)->orWhereNotNull('o.coupon_code'));

        return R::make('discount-sales', 'Discount Sales Report')->purpose('Sales with discount')->frequency('Weekly')->range('30d')
            ->filters(['coupon', 'channel'])
            ->kpis(function ($ctx) use ($base) {
                $d = $base($ctx)->selectRaw('COUNT(*) n, COALESCE(SUM(o.discount),0) disc, COALESCE(SUM(o.subtotal),0) gross, COALESCE(SUM(o.total),0) net')->first();
                $all = Q::orders($ctx)->count();

                return [
                    'orders' => R::kpi('Discounted orders', (int) $d->n),
                    'share' => R::kpi('Orders with discount', Q::pct($d->n, $all), 'pct'),
                    'discount' => R::kpi('Total discount', (float) $d->disc, 'money', 'down'),
                    'rate' => R::kpi('Avg. discount rate', Q::pct($d->disc, $d->gross), 'pct', 'down', 'Discount ÷ item sales'),
                    'net' => R::kpi('Sales with discount', (float) $d->net, 'money'),
                ];
            })
            ->chart(function ($ctx) use ($base) {
                $s = Q::series($ctx, $base($ctx), 'o.created_at', ['discount' => 'SUM(o.discount)', 'net' => 'SUM(o.total)']);

                return ['type' => 'bar', 'labels' => $s->pluck('label')->values()->all(), 'format' => 'money', 'datasets' => [
                    ['label' => 'Discount', 'data' => $s->pluck('discount')->values()->all()],
                    ['label' => 'Sales', 'data' => $s->pluck('net')->values()->all(), 'type' => 'line'],
                ]];
            })
            ->table(fn ($ctx) => [
                'columns' => ['code' => R::col('Coupon / promo code'), 'orders' => R::col('Orders', 'int', true),
                    'gross' => R::col('Item sales', 'money', true), 'discount' => R::col('Discount', 'money', true),
                    'net' => R::col('Net sales', 'money', true), 'rate' => R::col('Discount rate', 'pct')],
                'rows' => $base($ctx)->selectRaw("COALESCE(o.coupon_code, '(automatic / manual)') AS code, COUNT(*) orders, SUM(o.subtotal) gross,
                    SUM(o.discount) discount, SUM(o.total) net, SUM(o.discount) / NULLIF(SUM(o.subtotal), 0) * 100 AS rate")
                    ->groupByRaw("COALESCE(o.coupon_code, '(automatic / manual)')"),
                'sort' => ['discount', 'desc'],
            ]);
    }

    /** Profit & Loss statement: summary sales + courier cost + expenses. */
    public static function pl(ReportContext $ctx): array
    {
        $s = Summary::sales($ctx)->selectRaw('COALESCE(SUM(gross),0) gross, COALESCE(SUM(discount),0) discount, COALESCE(SUM(shipping),0) shipping,
            COALESCE(SUM(tax),0) tax, COALESCE(SUM(cogs),0) cogs, COALESCE(SUM(items_without_cost),0) nocost, COALESCE(SUM(orders),0) orders')->first();
        $courier = (float) Q::withFulfillment(Q::orders($ctx, false))->sum('f.courier_charge');
        $expenses = (float) DB::table('expenses')->whereBetween('expense_date', [site_time($ctx->from)->toDateString(), site_time($ctx->to)->toDateString()])->sum('amount');
        $revenue = (float) $s->gross - (float) $s->discount;
        $grossProfit = $revenue - (float) $s->cogs;
        $net = $grossProfit + (float) $s->shipping - $courier - $expenses;

        return compact('revenue', 'grossProfit', 'net', 'courier', 'expenses') + ['s' => $s];
    }

    private static function profitLoss(): R
    {
        return R::make('profit-loss', 'Profit & Loss Report')->purpose('Revenue minus cost')->frequency('Monthly')->range('this_month')->grouped('month')
            ->filters(['channel'])
            ->note('Cost of goods = cost price frozen at sale → product cost price → average purchase cost. Tax collected is a liability, not income. Courier cost includes failed and returned parcels (the courier still charges for them). Expenses come from Admin › Expenses.')
            ->kpis(function ($ctx) {
                $p = self::pl($ctx);

                return [
                    'revenue' => R::kpi('Revenue', $p['revenue'], 'money', 'up', 'Item sales − discounts'),
                    'gross' => R::kpi('Gross profit', $p['grossProfit'], 'money', 'up', 'Margin ' . Q::pct($p['grossProfit'], $p['revenue']) . '%'),
                    'expenses' => R::kpi('Expenses', $p['expenses'], 'money', 'down'),
                    'net' => R::kpi('Net profit', $p['net'], 'money', 'up', 'Net margin ' . Q::pct($p['net'], $p['revenue']) . '%'),
                    'nocost' => R::kpi('Units without cost', (int) $p['s']->nocost, 'int', 'down', 'Add cost prices for an exact profit'),
                ];
            })
            ->chart(function ($ctx) {
                $b = Summary::bucket('s.date', $ctx->group);
                $sales = Summary::sales($ctx)->selectRaw("{$b} k, SUM(gross-discount) rev, SUM(cogs) cogs, SUM(shipping) ship")->groupByRaw($b)->get()->keyBy('k');
                $eb = Summary::bucket('e.expense_date', $ctx->group);
                $exp = DB::table('expenses as e')->whereBetween('e.expense_date', [site_time($ctx->from)->toDateString(), site_time($ctx->to)->toDateString()])
                    ->selectRaw("{$eb} k, SUM(amount) amt")->groupByRaw($eb)->pluck('amt', 'k');
                $cb = Q::bucket('o.created_at', $ctx->group);
                $cour = Q::withFulfillment(Q::orders($ctx, false))->selectRaw("{$cb} k, SUM(f.courier_charge) c")->groupByRaw($cb)->pluck('c', 'k');
                $keys = $sales->keys()->merge($exp->keys())->unique()->sort()->values();

                return ['type' => 'bar', 'labels' => $keys->map(fn ($k) => Q::periodLabel($k, $ctx->group))->all(), 'format' => 'money', 'datasets' => [
                    ['label' => 'Revenue', 'data' => $keys->map(fn ($k) => (float) ($sales[$k]->rev ?? 0))->all()],
                    ['label' => 'Cost of goods', 'data' => $keys->map(fn ($k) => (float) ($sales[$k]->cogs ?? 0))->all()],
                    ['label' => 'Net profit', 'type' => 'line', 'data' => $keys->map(fn ($k) => round((float) ($sales[$k]->rev ?? 0) - (float) ($sales[$k]->cogs ?? 0)
                        + (float) ($sales[$k]->ship ?? 0) - (float) ($cour[$k] ?? 0) - (float) ($exp[$k] ?? 0), 2))->all()],
                ]];
            })
            ->table(function ($ctx) {
                $p = self::pl($ctx);
                $s = $p['s'];
                $rev = $p['revenue'] ?: 0;
                $line = fn ($label, $amount, $kind = 'line') => (object) ['line' => $label, 'amount' => round($amount, 2), 'share' => Q::pct($amount, $rev), 'kind' => $kind];
                $byCat = DB::table('expenses as e')->join('expense_categories as c', 'c.id', '=', 'e.expense_category_id')
                    ->whereBetween('e.expense_date', [site_time($ctx->from)->toDateString(), site_time($ctx->to)->toDateString()])
                    ->selectRaw('c.name, SUM(e.amount) amt')->groupBy('c.name')->orderByDesc('amt')->get();

                $rows = collect([
                    $line('Item sales (gross)', (float) $s->gross),
                    $line('− Discounts', -(float) $s->discount),
                    $line('= Revenue', $p['revenue'], 'total'),
                    $line('− Cost of goods sold', -(float) $s->cogs),
                    $line('= Gross profit', $p['grossProfit'], 'total'),
                    $line('+ Delivery charges collected', (float) $s->shipping),
                    $line('− Courier cost', -$p['courier']),
                ]);
                foreach ($byCat as $c) {
                    $rows->push($line('− Expense: ' . $c->name, -(float) $c->amt));
                }
                $rows->push($line('= Net profit', $p['net'], 'total'));
                $rows->push($line('Tax collected (not income)', (float) $s->tax, 'info'));

                return ['columns' => ['line' => R::col('Line'), 'amount' => R::col('Amount', 'money'), 'share' => R::col('% of revenue', 'pct')],
                    'rows' => $rows, 'sort' => [null, 'asc'], 'nosort' => true];
            });
    }
}
