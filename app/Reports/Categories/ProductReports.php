<?php

namespace App\Reports\Categories;

use App\Reports\ReportContext;
use App\Reports\ReportDefinition as R;
use App\Reports\Support\Q;
use App\Reports\Support\Summary;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Product reports: what sells, what doesn't, what people look at, what they think of it and
 * what needs restocking. Sales figures come from the product summary (report_product_sales_daily),
 * so "units sold" agrees with Sales by Product.
 */
class ProductReports
{
    /** Selling price shown to customers (sale price when set). */
    public const PRICE = 'COALESCE(NULLIF(p.sale_price, 0), p.price)';

    public static function reports(): array
    {
        return [
            self::bestSelling(),
            self::slowSelling(),
            self::viewVsSale(),
            self::rating(),
            self::outOfStock(),
            self::lowStock(),
            self::newProducts(),
            self::priceChange(),
        ];
    }

    public static function filters(): array
    {
        return [
            'metric' => ['label' => 'Rank by', 'type' => 'select', 'options' => ['qty' => 'Units sold', 'revenue' => 'Item sales']],
            'only_unsold' => ['label' => 'Show', 'type' => 'select', 'options' => ['1' => 'Viewed but not sold']],
        ];
    }

    // ── shared pieces ──────────────────────────────────────────────────

    /** Units / sales per product over the last 30 shop days (for undated stock reports). */
    public static function sold30(): Builder
    {
        Summary::flush();

        return DB::table('report_product_sales_daily')
            ->whereBetween('date', [site_now()->subDays(29)->toDateString(), site_now()->toDateString()])
            ->groupBy('product_id')->selectRaw('product_id, SUM(quantity) AS qty, SUM(revenue) AS revenue');
    }

    /** Last shop day each product sold (all time). */
    public static function lastSold(): Builder
    {
        Summary::flush();

        return DB::table('report_product_sales_daily')->where('quantity', '>', 0)
            ->groupBy('product_id')->selectRaw('product_id, MAX(date) AS last_sold');
    }

    /** Physical products only (digital products have no stock). */
    public static function physical(Builder $q, string $p = 'p'): Builder
    {
        return $q->where(fn ($w) => $w->whereNull("{$p}.type")->orWhere("{$p}.type", '!=', 'digital'));
    }

    private static function short(string $s): string
    {
        return mb_strimwidth($s, 0, 32, '…');
    }

    // ── reports ────────────────────────────────────────────────────────

    private static function bestSelling(): R
    {
        $q = fn (ReportContext $ctx) => Summary::products($ctx)->join('products as p', 'p.id', '=', 'ps.product_id')
            ->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
            ->selectRaw("ps.product_id, MAX(p.name) AS name, MAX(p.sku) AS sku, COALESCE(MAX(c.name), '—') AS category,
                SUM(ps.orders) AS orders, SUM(ps.quantity) AS qty, SUM(ps.revenue) AS revenue,
                SUM(ps.revenue) / NULLIF(SUM(ps.quantity), 0) AS avg_price, SUM(ps.revenue) - SUM(ps.cost) AS profit, MAX(p.stock) AS stock")
            ->groupBy('ps.product_id');
        $metric = fn (ReportContext $ctx) => $ctx->f('metric') === 'revenue' ? 'revenue' : 'qty';

        return R::make('best-selling', 'Best Selling Products')->purpose('Which products sell the most')->frequency('Weekly')->range('30d')
            ->filters(['category_id', 'brand_id', 'metric'])
            ->note('Sales = orders that are not cancelled/refunded. Gross profit uses the cost price frozen at sale, else the product cost price, else the average purchase cost.')
            ->kpis(function ($ctx) use ($q, $metric) {
                $t = Summary::products($ctx)->selectRaw('COALESCE(SUM(quantity),0) qty, COALESCE(SUM(revenue),0) rev, COUNT(DISTINCT product_id) n')->first();
                $m = $metric($ctx);
                $top10 = $q($ctx)->orderByDesc($m)->limit(10)->get();
                $top = $top10->first();
                $whole = $m === 'revenue' ? (float) $t->rev : (float) $t->qty;

                return [
                    'qty' => R::kpi('Units sold', (int) $t->qty),
                    'revenue' => R::kpi('Item sales', (float) $t->rev, 'money'),
                    'products' => R::kpi('Products sold', (int) $t->n),
                    'top' => R::kpi('Best seller', $top->name ?? '—', 'text', 'up', $top ? ((int) $top->qty . ' units') : null),
                    'top10' => R::kpi('Top 10 share', Q::pct($top10->sum($m), $whole), 'pct', 'up', 'Of ' . ($m === 'revenue' ? 'item sales' : 'units sold')),
                ];
            })
            ->chart(function ($ctx) use ($q, $metric) {
                $m = $metric($ctx);
                $r = $q($ctx)->orderByDesc($m)->limit(10)->get();

                return ['type' => 'bar', 'indexAxis' => 'y', 'labels' => $r->pluck('name')->map(fn ($n) => self::short((string) $n))->all(),
                    'format' => $m === 'revenue' ? 'money' : 'int',
                    'datasets' => [['label' => $m === 'revenue' ? 'Item sales' : 'Units sold', 'data' => $r->pluck($m)->map(fn ($v) => (float) $v)->all()]]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'name' => R::col('Product', 'product'), 'sku' => R::col('SKU'), 'category' => R::col('Category'),
                    'qty' => R::col('Units', 'int', true), 'orders' => R::col('Orders', 'int', true),
                    'avg_price' => R::col('Avg. price', 'money'), 'revenue' => R::col('Item sales', 'money', true),
                    'profit' => R::col('Gross profit', 'money', true), 'stock' => R::col('In stock', 'int'),
                ],
                'rows' => $q($ctx), 'sort' => [$metric($ctx), 'desc'],
            ]);
    }

    private static function slowSelling(): R
    {
        $q = function (ReportContext $ctx) {
            $sold = Summary::products($ctx)->groupBy('ps.product_id')
                ->selectRaw('ps.product_id, SUM(ps.quantity) AS qty, SUM(ps.revenue) AS revenue');
            $q = DB::table('products as p')->where('p.is_active', 1)
                ->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
                ->leftJoinSub($sold, 's', 's.product_id', '=', 'p.id')
                ->leftJoinSub(self::lastSold(), 'ls', 'ls.product_id', '=', 'p.id')
                ->selectRaw("p.id AS product_id, p.name AS name, p.sku AS sku, COALESCE(c.name, '—') AS category,
                    COALESCE(s.qty, 0) AS qty, COALESCE(s.revenue, 0) AS revenue, p.stock AS stock,
                    ls.last_sold AS last_sold, DATEDIFF(?, ls.last_sold) AS days_since", [site_now()->toDateString()]);

            return Q::productFilters($q, $ctx);
        };

        return R::make('slow-selling', 'Slow Selling Products')->purpose('Active products that barely sell')->frequency('Monthly')->range('30d')
            ->filters(['category_id', 'brand_id'])
            ->note('Every active product with the units it sold in the period, slowest first. "Last sold" looks at all time.')
            ->kpis(function ($ctx) use ($q) {
                $t = DB::query()->fromSub($q($ctx), 't')->selectRaw('COUNT(*) n, COALESCE(SUM(qty = 0),0) unsold, COALESCE(SUM(last_sold IS NULL),0) never,
                    COALESCE(SUM(CASE WHEN qty = 0 THEN GREATEST(stock, 0) ELSE 0 END),0) stuck')->first();

                return [
                    'active' => R::kpi('Active products', (int) $t->n),
                    'unsold' => R::kpi('Not sold in period', (int) $t->unsold, 'int', 'down', Q::pct($t->unsold, $t->n) . '% of active products'),
                    'never' => R::kpi('Never sold', (int) $t->never, 'int', 'down'),
                    'stuck' => R::kpi('Units sitting unsold', (int) $t->stuck, 'int', 'down', 'Stock of products with no sale in the period'),
                ];
            })
            ->chart(function ($ctx) use ($q) {
                $b = "CASE WHEN last_sold IS NULL THEN '5 Never sold' WHEN days_since <= 7 THEN '1 ≤ 7 days' WHEN days_since <= 30 THEN '2 8–30 days'
                    WHEN days_since <= 90 THEN '3 31–90 days' ELSE '4 90+ days' END";
                $r = DB::query()->fromSub($q($ctx), 't')->selectRaw("{$b} AS b, COUNT(*) n")->groupByRaw($b)->orderByRaw($b)->get();

                return ['type' => 'doughnut', 'labels' => $r->pluck('b')->map(fn ($l) => mb_substr($l, 2))->all(), 'format' => 'int',
                    'datasets' => [['label' => 'Products by last sale', 'data' => $r->pluck('n')->map(fn ($v) => (int) $v)->all()]]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'name' => R::col('Product', 'product'), 'sku' => R::col('SKU'), 'category' => R::col('Category'),
                    'qty' => R::col('Units sold', 'int', true), 'revenue' => R::col('Item sales', 'money', true),
                    'stock' => R::col('In stock', 'int', true), 'last_sold' => R::col('Last sold', 'date'),
                    'days_since' => R::col('Days since sale', 'days'),
                ],
                'rows' => $q($ctx), 'sort' => ['qty', 'asc'],
            ]);
    }

    private static function viewVsSale(): R
    {
        $q = function (ReportContext $ctx, bool $applyUnsold = true) {
            $views = DB::table('product_views')->whereBetween('viewed_at', $ctx->range())->groupBy('product_id')
                ->selectRaw('product_id, SUM(COALESCE(view_count, 1)) AS views, COUNT(DISTINCT session_id) AS visitors');
            $sold = Summary::products($ctx)->groupBy('ps.product_id')
                ->selectRaw('ps.product_id, SUM(ps.orders) AS orders, SUM(ps.quantity) AS qty, SUM(ps.revenue) AS revenue');
            $q = DB::table('products as p')->joinSub($views, 'v', 'v.product_id', '=', 'p.id')
                ->leftJoinSub($sold, 's', 's.product_id', '=', 'p.id')
                ->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
                ->selectRaw("p.id AS product_id, p.name AS name, COALESCE(c.name, '—') AS category, v.views AS views, v.visitors AS visitors,
                    COALESCE(s.orders, 0) AS orders, COALESCE(s.qty, 0) AS qty, COALESCE(s.revenue, 0) AS revenue,
                    COALESCE(s.orders, 0) / NULLIF(v.views, 0) * 100 AS conv_rate");
            if ($applyUnsold && $ctx->f('only_unsold')) {
                $q->whereRaw('COALESCE(s.qty, 0) = 0');
            }

            return Q::productFilters($q, $ctx);
        };

        return R::make('product-view-vs-sale', 'Product View vs Sale')->purpose('Which viewed products turn into orders')->frequency('Weekly')->range('30d')
            ->filters(['category_id', 'brand_id', 'only_unsold'])
            ->note('Views = product page views by shoppers in the period. Conversion = orders ÷ views. High views with low conversion often means a price, photo or description problem.')
            ->kpis(function ($ctx) use ($q) {
                $t = DB::query()->fromSub($q($ctx, false), 't')->selectRaw('COUNT(*) n, COALESCE(SUM(views),0) views, COALESCE(SUM(orders),0) orders,
                    COALESCE(SUM(qty),0) qty, COALESCE(SUM(qty = 0),0) unsold')->first();

                return [
                    'views' => R::kpi('Product views', (int) $t->views),
                    'viewed' => R::kpi('Products viewed', (int) $t->n),
                    'orders' => R::kpi('Orders from them', (int) $t->orders, 'int', 'up', (int) $t->qty . ' units'),
                    'conversion' => R::kpi('View → order rate', Q::pct($t->orders, $t->views), 'pct'),
                    'unsold' => R::kpi('Viewed, not sold', (int) $t->unsold, 'int', 'down'),
                ];
            })
            ->chart(function ($ctx) use ($q) {
                $r = $q($ctx)->orderByDesc('views')->limit(10)->get();

                return ['type' => 'bar', 'labels' => $r->pluck('name')->map(fn ($n) => self::short((string) $n))->all(), 'format' => 'int', 'datasets' => [
                    ['label' => 'Views', 'data' => $r->pluck('views')->map(fn ($v) => (int) $v)->all()],
                    ['label' => 'Orders', 'data' => $r->pluck('orders')->map(fn ($v) => (int) $v)->all(), 'type' => 'line', 'yAxisID' => 'y1'],
                ]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'name' => R::col('Product', 'product'), 'category' => R::col('Category'), 'views' => R::col('Views', 'int', true),
                    'visitors' => R::col('Visitors', 'int', true), 'orders' => R::col('Orders', 'int', true), 'qty' => R::col('Units sold', 'int', true),
                    'revenue' => R::col('Item sales', 'money', true), 'conv_rate' => R::col('Conversion', 'pct'),
                ],
                'rows' => $q($ctx), 'sort' => ['views', 'desc'],
            ]);
    }

    private static function rating(): R
    {
        $base = fn (ReportContext $ctx) => Q::productFilters(DB::table('reviews as r')->whereBetween('r.created_at', $ctx->range())
            ->join('products as p', 'p.id', '=', 'r.product_id'), $ctx);
        $rows = function (ReportContext $ctx) use ($base) {
            $q = $base($ctx)->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
                ->selectRaw("r.product_id, MAX(p.name) AS name, COALESCE(MAX(c.name), '—') AS category, COUNT(*) AS reviews, AVG(r.rating) AS avg_rating,
                    SUM(r.rating = 5) AS r5, SUM(r.rating = 4) AS r4, SUM(r.rating = 3) AS r3, SUM(r.rating = 2) AS r2, SUM(r.rating = 1) AS r1,
                    SUM(r.is_approved = 1) AS approved, MAX(r.created_at) AS last_review")
                ->groupBy('r.product_id');
            if ($v = $ctx->f('rating')) {
                $q->havingRaw('SUM(r.rating = ?) > 0', [(int) $v]);
            }

            return $q;
        };

        return R::make('product-rating', 'Product Rating Report')->purpose('What customers think of each product')->frequency('Monthly')->range('90d')
            ->filters(['category_id', 'brand_id', 'rating'])
            ->note('Reviews written in the period, approved or not. Rating filter = products that received at least one review of that rating.')
            ->kpis(function ($ctx) use ($base) {
                $t = $base($ctx)->selectRaw('COUNT(*) n, AVG(r.rating) avg, COALESCE(SUM(r.rating >= 4),0) pos, COALESCE(SUM(r.is_approved = 0 OR r.is_approved IS NULL),0) pending')->first();
                $low = DB::query()->fromSub($base($ctx)->selectRaw('r.product_id')->groupBy('r.product_id')->havingRaw('AVG(r.rating) <= 2'), 't')->count();

                return [
                    'avg' => R::kpi('Average rating', round((float) $t->avg, 2), 'stars'),
                    'reviews' => R::kpi('Reviews', (int) $t->n),
                    'positive' => R::kpi('Positive (4–5★)', Q::pct($t->pos, $t->n), 'pct'),
                    'low' => R::kpi('Products rated ≤ 2★', $low, 'int', 'down'),
                    'pending' => R::kpi('Awaiting approval', (int) $t->pending, 'int', 'down'),
                ];
            })
            ->chart(function ($ctx) use ($base) {
                $r = $base($ctx)->selectRaw('r.rating AS k, COUNT(*) n')->groupBy('r.rating')->pluck('n', 'k');

                return ['type' => 'doughnut', 'labels' => ['5★', '4★', '3★', '2★', '1★'], 'format' => 'int',
                    'datasets' => [['label' => 'Reviews', 'data' => array_map(fn ($s) => (int) ($r[$s] ?? 0), [5, 4, 3, 2, 1])]]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'name' => R::col('Product', 'product'), 'category' => R::col('Category'), 'avg_rating' => R::col('Avg. rating', 'stars'),
                    'reviews' => R::col('Reviews', 'int', true), 'r5' => R::col('5★', 'int', true), 'r4' => R::col('4★', 'int', true),
                    'r3' => R::col('3★', 'int', true), 'r2' => R::col('2★', 'int', true), 'r1' => R::col('1★', 'int', true),
                    'approved' => R::col('Approved', 'int', true), 'last_review' => R::col('Last review', 'datetime'),
                ],
                'rows' => $rows($ctx), 'sort' => ['reviews', 'desc'],
            ]);
    }

    private static function outOfStock(): R
    {
        $q = fn (ReportContext $ctx) => Q::productFilters(self::physical(DB::table('products as p'))->where('p.is_active', 1)
            ->where(fn ($w) => $w->where('p.stock', '<=', 0)->orWhere('p.marked_out_of_stock', 1))
            ->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
            ->leftJoinSub(self::sold30(), 'd', 'd.product_id', '=', 'p.id')
            ->leftJoinSub(self::lastSold(), 'ls', 'ls.product_id', '=', 'p.id')
            ->selectRaw("p.id AS product_id, p.name AS name, p.sku AS sku, COALESCE(c.name, '—') AS category, " . self::PRICE . " AS price,
                p.stock AS stock, CASE WHEN p.marked_out_of_stock = 1 THEN 'Marked out of stock' ELSE 'No stock' END AS why,
                COALESCE(d.qty, 0) AS sold_30d, COALESCE(d.revenue, 0) AS revenue_30d, ls.last_sold AS last_sold"), $ctx);

        return R::make('out-of-stock', 'Out of Stock Products')->purpose('Active products customers cannot buy')->frequency('Daily')->undated()
            ->filters(['category_id', 'brand_id'])
            ->note('Active products with stock ≤ 0 or marked out of stock. "Sold last 30 days" shows the demand you are missing: restock those first.')
            ->kpis(function ($ctx) use ($q) {
                $t = DB::query()->fromSub($q($ctx), 't')->selectRaw("COUNT(*) n, COALESCE(SUM(why = 'Marked out of stock'),0) marked,
                    COALESCE(SUM(sold_30d > 0),0) demand, COALESCE(SUM(sold_30d),0) units, COALESCE(SUM(revenue_30d),0) rev")->first();

                return [
                    'count' => R::kpi('Out of stock', (int) $t->n, 'int', 'down'),
                    'marked' => R::kpi('Marked manually', (int) $t->marked, 'int', 'down'),
                    'demand' => R::kpi('Still in demand', (int) $t->demand, 'int', 'down', 'Sold in the last 30 days'),
                    'units' => R::kpi('Units sold (30 days)', (int) $t->units, 'int', 'up', 'Before running out'),
                    'rev' => R::kpi('Their sales (30 days)', (float) $t->rev, 'money'),
                ];
            })
            ->chart(function ($ctx) use ($q) {
                $r = DB::query()->fromSub($q($ctx), 't')->selectRaw('category, COUNT(*) n')->groupBy('category')->orderByDesc('n')->limit(12)->get();

                return $r->isEmpty() ? null : ['type' => 'bar', 'labels' => $r->pluck('category')->all(), 'format' => 'int',
                    'datasets' => [['label' => 'Out-of-stock products', 'data' => $r->pluck('n')->map(fn ($v) => (int) $v)->all()]]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'name' => R::col('Product', 'product'), 'sku' => R::col('SKU'), 'category' => R::col('Category'),
                    'price' => R::col('Price', 'money'), 'stock' => R::col('Stock', 'int'), 'why' => R::col('Status'),
                    'sold_30d' => R::col('Sold last 30 days', 'int', true), 'revenue_30d' => R::col('Sales last 30 days', 'money', true),
                    'last_sold' => R::col('Last sold', 'date'),
                ],
                'rows' => $q($ctx), 'sort' => ['sold_30d', 'desc'],
            ]);
    }

    private static function lowStock(): R
    {
        $q = function (ReportContext $ctx) {
            $lim = $ctx->f('stock_limit');
            $thr = is_numeric($lim) ? (string) max(0, (int) $lim) : 'COALESCE(NULLIF(p.low_stock_threshold, 0), 5)';
            $sold = 'COALESCE(d.qty, 0)';

            return Q::productFilters(self::physical(DB::table('products as p'))->where('p.is_active', 1)
                ->where(fn ($w) => $w->where('p.marked_out_of_stock', 0)->orWhereNull('p.marked_out_of_stock'))
                ->where('p.stock', '>', 0)->whereRaw("p.stock <= {$thr}")
                ->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
                ->leftJoinSub(self::sold30(), 'd', 'd.product_id', '=', 'p.id')
                ->selectRaw("p.id AS product_id, p.name AS name, p.sku AS sku, COALESCE(c.name, '—') AS category, p.stock AS stock,
                    {$thr} AS threshold, {$sold} AS sold_30d, {$sold} / 30 AS daily_avg,
                    ROUND(p.stock / NULLIF({$sold} / 30, 0), 1) AS cover_days, GREATEST({$sold} - p.stock, 0) AS reorder"), $ctx);
        };

        return R::make('low-stock', 'Low Stock Alert')->purpose('Products about to run out')->frequency('Daily')->undated()
            ->filters(['stock_limit', 'category_id', 'brand_id'])
            ->note('In stock but at or below the product\'s low-stock threshold (5 when none is set), or the limit you enter. Days of cover = stock ÷ average daily sales (last 30 days). Suggested reorder = 30 days of sales − stock.')
            ->kpis(function ($ctx) use ($q) {
                $t = DB::query()->fromSub($q($ctx), 't')->selectRaw('COUNT(*) n, COALESCE(SUM(stock),0) units, COALESCE(SUM(cover_days <= 7),0) soon, COALESCE(SUM(reorder),0) reorder')->first();

                return [
                    'count' => R::kpi('Low-stock products', (int) $t->n, 'int', 'down'),
                    'units' => R::kpi('Units left', (int) $t->units),
                    'soon' => R::kpi('Run out within 7 days', (int) $t->soon, 'int', 'down', 'At the last 30 days\' pace'),
                    'reorder' => R::kpi('Suggested reorder', (int) $t->reorder, 'int', 'up', 'Units for 30 days of sales'),
                ];
            })
            ->chart(function ($ctx) use ($q) {
                $r = $q($ctx)->orderBy('stock')->limit(12)->get();

                return $r->isEmpty() ? null : ['type' => 'bar', 'indexAxis' => 'y', 'labels' => $r->pluck('name')->map(fn ($n) => self::short((string) $n))->all(), 'format' => 'int', 'datasets' => [
                    ['label' => 'In stock', 'data' => $r->pluck('stock')->map(fn ($v) => (int) $v)->all()],
                    ['label' => 'Sold last 30 days', 'data' => $r->pluck('sold_30d')->map(fn ($v) => (int) $v)->all()],
                ]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'name' => R::col('Product', 'product'), 'sku' => R::col('SKU'), 'category' => R::col('Category'),
                    'stock' => R::col('In stock', 'int', true), 'threshold' => R::col('Alert at', 'int'),
                    'sold_30d' => R::col('Sold last 30 days', 'int', true), 'daily_avg' => R::col('Per day', 'num'),
                    'cover_days' => R::col('Days of cover', 'days'), 'reorder' => R::col('Suggested reorder', 'int', true),
                ],
                'rows' => $q($ctx), 'sort' => ['stock', 'asc'],
            ]);
    }

    private static function newProducts(): R
    {
        $base = fn (ReportContext $ctx) => Q::productFilters(DB::table('products as p')->whereBetween('p.created_at', $ctx->range()), $ctx);
        $q = function (ReportContext $ctx) use ($base) {
            Summary::flush();
            $sales = DB::table('report_product_sales_daily')->whereIn('product_id', $base($ctx)->select('p.id'))
                ->groupBy('product_id')->selectRaw('product_id, SUM(quantity) AS qty, SUM(revenue) AS revenue, SUM(orders) AS orders');

            return $base($ctx)->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
                ->leftJoinSub($sales, 's', 's.product_id', '=', 'p.id')
                ->selectRaw("p.id AS product_id, p.name AS name, p.sku AS sku, COALESCE(c.name, '—') AS category, p.created_at AS added,
                    " . self::PRICE . " AS price, p.stock AS stock, COALESCE(p.views, 0) AS views, COALESCE(s.orders, 0) AS orders,
                    COALESCE(s.qty, 0) AS qty, COALESCE(s.revenue, 0) AS revenue,
                    CASE WHEN p.is_active = 1 THEN 'Active' ELSE 'Inactive' END AS state");
        };

        return R::make('new-products', 'New Products Report')->purpose('How recently added products are doing')->frequency('Monthly')->range('90d')->grouped()
            ->filters(['category_id', 'brand_id'])
            ->note('Products added in the period, with everything they have sold since they were added.')
            ->kpis(function ($ctx) use ($q) {
                $t = DB::query()->fromSub($q($ctx), 't')->selectRaw('COUNT(*) n, COALESCE(SUM(qty > 0),0) sold, COALESCE(SUM(qty),0) qty, COALESCE(SUM(revenue),0) rev')->first();

                return [
                    'count' => R::kpi('New products', (int) $t->n),
                    'sold' => R::kpi('Sold at least once', (int) $t->sold, 'int', 'up', Q::pct($t->sold, $t->n) . '% of new products'),
                    'qty' => R::kpi('Units sold', (int) $t->qty),
                    'rev' => R::kpi('Item sales', (float) $t->rev, 'money'),
                ];
            })
            ->chart(function ($ctx) use ($base) {
                $s = Q::series($ctx, $base($ctx), 'p.created_at', ['n' => 'COUNT(*)']);

                return ['type' => 'bar', 'labels' => $s->pluck('label')->values()->all(), 'format' => 'int',
                    'datasets' => [['label' => 'Products added', 'data' => $s->pluck('n')->values()->all()]]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'name' => R::col('Product', 'product'), 'sku' => R::col('SKU'), 'category' => R::col('Category'),
                    'added' => R::col('Added', 'datetime'), 'state' => R::col('Status', 'status'), 'price' => R::col('Price', 'money'),
                    'stock' => R::col('In stock', 'int'), 'views' => R::col('Views', 'int', true), 'orders' => R::col('Orders', 'int', true),
                    'qty' => R::col('Units sold', 'int', true), 'revenue' => R::col('Item sales', 'money', true),
                ],
                'rows' => $q($ctx), 'sort' => ['added', 'desc'],
            ]);
    }

    private static function priceChange(): R
    {
        $old = 'COALESCE(NULLIF(h.old_sale_price, 0), h.old_price)';
        $new = 'COALESCE(NULLIF(h.new_sale_price, 0), h.new_price)';
        $base = fn (ReportContext $ctx) => Q::productFilters(DB::table('product_price_histories as h')->whereBetween('h.created_at', $ctx->range())
            ->leftJoin('products as p', 'p.id', '=', 'h.product_id'), $ctx);

        return R::make('price-change', 'Product Price Change Report')->purpose('Every price and sale-price change')->frequency('Monthly')->range('90d')->grouped()
            ->filters(['product_id', 'category_id'])
            ->note('Change % compares the selling price (sale price when set, else regular price) before and after.')
            ->kpis(function ($ctx) use ($base, $old, $new) {
                $t = $base($ctx)->selectRaw("COUNT(*) n, COUNT(DISTINCT h.product_id) products, COALESCE(SUM({$new} > {$old}),0) up,
                    COALESCE(SUM({$new} < {$old}),0) down, AVG(({$new} - {$old}) / NULLIF({$old}, 0) * 100) avg")->first();

                return [
                    'changes' => R::kpi('Price changes', (int) $t->n),
                    'products' => R::kpi('Products affected', (int) $t->products),
                    'up' => R::kpi('Increases', (int) $t->up),
                    'down' => R::kpi('Decreases', (int) $t->down),
                    'avg' => R::kpi('Avg. change', round((float) $t->avg, 1), 'pct'),
                ];
            })
            ->chart(function ($ctx) use ($base, $old, $new) {
                $s = Q::series($ctx, $base($ctx), 'h.created_at', ['up' => "SUM({$new} > {$old})", 'down' => "SUM({$new} < {$old})"]);

                return ['type' => 'bar', 'labels' => $s->pluck('label')->values()->all(), 'format' => 'int', 'datasets' => [
                    ['label' => 'Increases', 'data' => $s->pluck('up')->values()->all()],
                    ['label' => 'Decreases', 'data' => $s->pluck('down')->values()->all()],
                ]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'changed_at' => R::col('When', 'datetime'), 'name' => R::col('Product', 'product'),
                    'old_price' => R::col('Old price', 'money'), 'new_price' => R::col('New price', 'money'),
                    'old_sale_price' => R::col('Old sale price', 'money'), 'new_sale_price' => R::col('New sale price', 'money'),
                    'change_pct' => R::col('Change', 'pct'), 'direction' => R::col('Direction'), 'by_name' => R::col('Changed by'),
                ],
                'rows' => $base($ctx)->leftJoin('users as u', 'u.id', '=', 'h.changed_by')
                    ->selectRaw("h.id AS id, h.product_id AS product_id, COALESCE(p.name, CONCAT('#', h.product_id)) AS name,
                        h.old_price AS old_price, h.new_price AS new_price, h.old_sale_price AS old_sale_price, h.new_sale_price AS new_sale_price,
                        ({$new} - {$old}) / NULLIF({$old}, 0) * 100 AS change_pct,
                        CASE WHEN {$new} > {$old} THEN 'Increase' WHEN {$new} < {$old} THEN 'Decrease' ELSE 'No change' END AS direction,
                        COALESCE(u.name, 'System') AS by_name, h.created_at AS changed_at"),
                'sort' => ['changed_at', 'desc'],
            ]);
    }
}
