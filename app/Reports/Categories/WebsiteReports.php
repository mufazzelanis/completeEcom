<?php

namespace App\Reports\Categories;

use App\Reports\ReportContext;
use App\Reports\ReportDefinition as R;
use App\Reports\Support\Q;
use Illuminate\Support\Facades\DB;

/**
 * Website reports, from the storefront tracker: visitor sessions (team members excluded),
 * product views and searches. Order numbers for reference come from Q (sale orders).
 */
class WebsiteReports
{
    public static function reports(): array
    {
        return [
            self::visitors(),
            self::trafficSource(),
            self::conversionRate(),
            self::mostViewed(),
            self::searchKeywords(),
            self::devices(),
        ];
    }

    /** visitor_sessions AS vs in the context's dates, without team traffic, with source/device filters. */
    private static function sessions(ReportContext $ctx)
    {
        return MarketingReports::sessions($ctx);
    }

    // ── Visitors ────────────────────────────────────────────────────────

    private static function visitors(): R
    {
        $series = fn (ReportContext $ctx) => Q::series($ctx, self::sessions($ctx), 'vs.started_at', [
            'sessions' => 'COUNT(*)', 'visitors' => 'COUNT(DISTINCT vs.visitor_key)', 'pages' => 'COALESCE(SUM(vs.pages), 0)',
            'bounces' => 'SUM(CASE WHEN COALESCE(vs.pages, 0) <= 1 THEN 1 ELSE 0 END)',
        ]);

        return R::make('visitor-report', 'Visitor Report')->purpose('How many people visit the shop')->frequency('Daily')->range('30d')->grouped()
            ->filters(['source', 'device'])
            ->note('Team members are excluded. Visitors per period are unique within that period, so they do not add up to the total unique visitors. Bounce = sessions with one page or less.')
            ->kpis(function ($ctx) {
                $t = self::sessions($ctx)->selectRaw('COUNT(*) n, COUNT(DISTINCT vs.visitor_key) visitors, COALESCE(SUM(vs.pages),0) pages,
                    SUM(CASE WHEN COALESCE(vs.pages, 0) <= 1 THEN 1 ELSE 0 END) bounces,
                    AVG(TIMESTAMPDIFF(SECOND, vs.started_at, vs.last_seen_at)) secs')->first();

                return [
                    'sessions' => R::kpi('Sessions', (int) $t->n),
                    'visitors' => R::kpi('Unique visitors', (int) $t->visitors),
                    'pps' => R::kpi('Pages / session', $t->n ? round($t->pages / $t->n, 2) : 0, 'num'),
                    'bounce' => R::kpi('Bounce rate', Q::pct($t->bounces, $t->n), 'pct', 'down', 'Sessions with ≤ 1 page'),
                    'duration' => R::kpi('Avg. session (min)', round(max(0, (float) $t->secs) / 60, 1), 'num', 'up', 'First to last page seen'),
                ];
            })
            ->chart(function ($ctx) use ($series) {
                $s = $series($ctx);

                return ['type' => 'line', 'labels' => $s->pluck('label')->values()->all(), 'format' => 'int', 'datasets' => [
                    ['label' => 'Sessions', 'data' => $s->pluck('sessions')->values()->all()],
                    ['label' => 'Unique visitors', 'data' => $s->pluck('visitors')->values()->all()],
                ]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'period' => R::col('Period'), 'sessions' => R::col('Sessions', 'int', true), 'visitors' => R::col('Unique visitors', 'int'),
                    'pages' => R::col('Pages viewed', 'int', true), 'pps' => R::col('Pages / session', 'num'), 'bounce' => R::col('Bounce rate', 'pct'),
                ],
                'rows' => $series($ctx)->map(fn ($r) => (object) [
                    'k' => $r->k, 'period' => $r->label, 'sessions' => (int) $r->sessions, 'visitors' => (int) $r->visitors, 'pages' => (int) $r->pages,
                    'pps' => $r->sessions ? round($r->pages / $r->sessions, 2) : 0, 'bounce' => Q::pct($r->bounces, $r->sessions),
                ])->reverse()->values(),
                'sort' => ['k', 'desc'],
            ]);
    }

    // ── Traffic source ──────────────────────────────────────────────────

    private const SOURCE = "IF(COALESCE(vs.source, '') = '', 'Unknown', vs.source)";

    private const FUNNEL = 'COUNT(*) AS sessions, COUNT(DISTINCT vs.visitor_key) AS visitors,
        COALESCE(SUM(vs.reached_product), 0) AS product, COALESCE(SUM(vs.reached_cart), 0) AS cart,
        COALESCE(SUM(vs.reached_checkout), 0) AS checkout, COALESCE(SUM(vs.ordered), 0) AS ordered,
        SUM(vs.ordered) / NULLIF(COUNT(*), 0) * 100 AS conv_rate';

    private static function trafficSource(): R
    {
        $src = self::SOURCE;
        $rows = fn (ReportContext $ctx) => self::sessions($ctx)->selectRaw("{$src} AS source, " . self::FUNNEL)->groupByRaw($src);

        return R::make('traffic-source', 'Traffic Source Report')->purpose('Where visitors come from and which source converts')->frequency('Weekly')->range('30d')
            ->filters(['source', 'device'])
            ->note('Source = where the session arrived from (Facebook, Google, direct…). Conversion = sessions that ordered ÷ sessions.')
            ->kpis(function ($ctx) use ($rows) {
                $r = $rows($ctx)->get();
                $sessions = (int) $r->sum('sessions');
                $top = $r->sortByDesc('sessions')->first();
                $best = $r->where('sessions', '>=', 20)->sortByDesc('conv_rate')->first();

                return [
                    'sessions' => R::kpi('Sessions', $sessions),
                    'ordered' => R::kpi('Sessions that ordered', (int) $r->sum('ordered')),
                    'conv_rate' => R::kpi('Conversion rate', Q::pct($r->sum('ordered'), $sessions), 'pct'),
                    'top' => R::kpi('Top source', $top->source ?? '—', 'text', 'up', $top ? Q::pct($top->sessions, $sessions) . '% of sessions' : null),
                    'best' => R::kpi('Best converting', $best->source ?? '—', 'text', 'up', $best ? round((float) $best->conv_rate, 1) . '% (min. 20 sessions)' : null),
                ];
            })
            ->chart(function ($ctx) use ($rows) {
                $r = $rows($ctx)->orderByDesc('sessions')->limit(12)->get();

                return ['type' => 'doughnut', 'labels' => $r->pluck('source')->all(), 'format' => 'int',
                    'datasets' => [['label' => 'Sessions', 'data' => $r->pluck('sessions')->map(fn ($v) => (int) $v)->all()]]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'source' => R::col('Source'), 'sessions' => R::col('Sessions', 'int', true), 'visitors' => R::col('Visitors', 'int'),
                    'product' => R::col('Reached product', 'int', true), 'cart' => R::col('Reached cart', 'int', true),
                    'checkout' => R::col('Reached checkout', 'int', true), 'ordered' => R::col('Ordered', 'int', true),
                    'conv_rate' => R::col('Conversion', 'pct'),
                ],
                'rows' => $rows($ctx), 'sort' => ['sessions', 'desc'],
            ]);
    }

    // ── Conversion rate ─────────────────────────────────────────────────

    private static function conversionSeries(ReportContext $ctx)
    {
        $s = Q::series($ctx, self::sessions($ctx), 'vs.started_at', [
            'sessions' => 'COUNT(*)', 'product' => 'COALESCE(SUM(vs.reached_product), 0)', 'cart' => 'COALESCE(SUM(vs.reached_cart), 0)',
            'checkout' => 'COALESCE(SUM(vs.reached_checkout), 0)', 'ordered' => 'COALESCE(SUM(vs.ordered), 0)',
        ]);
        $b = Q::bucket('o.created_at', $ctx->group);
        $orders = Q::orders($ctx)->selectRaw("{$b} AS k, COUNT(*) n")->groupByRaw($b)->pluck('n', 'k');

        return $s->map(fn ($r) => (object) [
            'k' => $r->k, 'period' => $r->label, 'sessions' => (int) $r->sessions, 'product' => (int) $r->product, 'cart' => (int) $r->cart,
            'checkout' => (int) $r->checkout, 'ordered' => (int) $r->ordered, 'conv_rate' => Q::pct($r->ordered, $r->sessions),
            'cart_rate' => Q::pct($r->cart, $r->sessions), 'orders' => (int) ($orders[$r->k] ?? 0),
        ]);
    }

    private static function conversionRate(): R
    {
        return R::make('conversion-rate', 'Conversion Rate Report')->purpose('How many visitors become buyers, step by step')->frequency('Weekly')->range('30d')->grouped()
            ->filters(['source', 'device'])
            ->note('Funnel from visitor sessions: session → product page → cart → checkout → ordered. "Orders placed" are the real sale orders in the period (incl. phone orders), for reference.')
            ->kpis(function ($ctx) {
                $t = self::sessions($ctx)->selectRaw(self::FUNNEL)->first();
                $n = (int) $t->sessions;
                $orders = Q::orders($ctx)->count();

                return [
                    'sessions' => R::kpi('Sessions', $n),
                    'product' => R::kpi('Viewed a product', (int) $t->product, 'int', 'up', Q::pct($t->product, $n) . '% of sessions'),
                    'cart' => R::kpi('Added to cart', (int) $t->cart, 'int', 'up', Q::pct($t->cart, $t->product) . '% of product viewers'),
                    'checkout' => R::kpi('Reached checkout', (int) $t->checkout, 'int', 'up', Q::pct($t->checkout, $t->cart) . '% of carts'),
                    'ordered' => R::kpi('Ordered', (int) $t->ordered, 'int', 'up', Q::pct($t->ordered, $t->checkout) . "% of checkouts · {$orders} orders placed"),
                    'conv_rate' => R::kpi('Conversion rate', Q::pct($t->ordered, $n), 'pct', 'up', 'Ordered ÷ sessions'),
                ];
            })
            ->chart(function ($ctx) {
                $s = self::conversionSeries($ctx);

                return ['type' => 'line', 'labels' => $s->pluck('period')->values()->all(), 'format' => 'pct', 'datasets' => [
                    ['label' => 'Conversion %', 'data' => $s->pluck('conv_rate')->values()->all()],
                    ['label' => 'Add-to-cart %', 'data' => $s->pluck('cart_rate')->values()->all()],
                ]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'period' => R::col('Period'), 'sessions' => R::col('Sessions', 'int', true), 'product' => R::col('Product', 'int', true),
                    'cart' => R::col('Cart', 'int', true), 'checkout' => R::col('Checkout', 'int', true), 'ordered' => R::col('Ordered', 'int', true),
                    'conv_rate' => R::col('Conversion', 'pct'), 'orders' => R::col('Orders placed', 'int', true),
                ],
                'rows' => self::conversionSeries($ctx)->reverse()->values(),
                'sort' => ['k', 'desc'],
            ]);
    }

    // ── Most viewed products ────────────────────────────────────────────

    private static function viewsQuery(ReportContext $ctx)
    {
        $sold = Q::items($ctx)->selectRaw('oi.product_id, COUNT(DISTINCT o.id) orders, SUM(oi.quantity) units')->groupBy('oi.product_id');
        $q = DB::table('product_views as pv')->join('products as p', 'p.id', '=', 'pv.product_id')
            ->leftJoinSub($sold, 'sold', 'sold.product_id', '=', 'pv.product_id')
            ->whereBetween('pv.viewed_at', $ctx->range());

        return Q::productFilters($q, $ctx);
    }

    private static function mostViewed(): R
    {
        return R::make('most-viewed-products', 'Most Viewed Products')->purpose('Which products people look at, and whether they buy')->frequency('Weekly')->range('30d')
            ->filters(['category_id', 'brand_id'])
            ->note('Views = product page views in the period; sessions = distinct visitors who viewed it. Conversion = sale orders with the product ÷ viewing sessions.')
            ->kpis(function ($ctx) {
                $t = self::viewsQuery($ctx)->selectRaw('COALESCE(SUM(pv.view_count),0) views, COUNT(DISTINCT pv.session_id) sessions,
                    COUNT(DISTINCT pv.product_id) products')->first();
                $top = self::viewsQuery($ctx)->selectRaw('pv.product_id, MAX(p.name) name, SUM(pv.view_count) v')->groupBy('pv.product_id')->orderByDesc('v')->first();

                return [
                    'views' => R::kpi('Product views', (int) $t->views),
                    'sessions' => R::kpi('Viewing sessions', (int) $t->sessions),
                    'products' => R::kpi('Products viewed', (int) $t->products),
                    'per' => R::kpi('Views / session', $t->sessions ? round($t->views / $t->sessions, 2) : 0, 'num'),
                    'top' => R::kpi('Most viewed', $top->name ?? '—', 'text'),
                ];
            })
            ->chart(function ($ctx) {
                $r = self::viewsQuery($ctx)->selectRaw('pv.product_id, MAX(p.name) name, SUM(pv.view_count) v')->groupBy('pv.product_id')->orderByDesc('v')->limit(10)->get();

                return ['type' => 'bar', 'indexAxis' => 'y', 'labels' => $r->pluck('name')->map(fn ($n) => mb_strimwidth((string) $n, 0, 32, '…'))->all(),
                    'format' => 'int', 'datasets' => [['label' => 'Views', 'data' => $r->pluck('v')->map(fn ($v) => (int) $v)->all()]]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'name' => R::col('Product', 'product'), 'sku' => R::col('SKU'), 'views' => R::col('Views', 'int', true),
                    'sessions' => R::col('Sessions', 'int', true), 'users' => R::col('Signed-in viewers', 'int'),
                    'orders' => R::col('Orders', 'int', true), 'units' => R::col('Units sold', 'int', true), 'conv_rate' => R::col('View → order', 'pct'),
                ],
                'rows' => self::viewsQuery($ctx)->selectRaw("pv.product_id, MAX(p.name) AS name, COALESCE(MAX(p.sku), '—') AS sku,
                    SUM(pv.view_count) AS views, COUNT(DISTINCT pv.session_id) AS sessions, COUNT(DISTINCT pv.user_id) AS users,
                    COALESCE(MAX(sold.orders), 0) AS orders, COALESCE(MAX(sold.units), 0) AS units,
                    COALESCE(MAX(sold.orders), 0) / NULLIF(COUNT(DISTINCT pv.session_id), 0) * 100 AS conv_rate")
                    ->groupBy('pv.product_id'),
                'sort' => ['views', 'desc'],
            ]);
    }

    // ── Search keywords ─────────────────────────────────────────────────

    private const TERM = 'LOWER(TRIM(sq.query))';

    private static function searches(ReportContext $ctx)
    {
        $q = DB::table('search_queries as sq')->whereBetween('sq.searched_at', $ctx->range())
            ->whereNotNull('sq.query')->whereRaw("TRIM(sq.query) != ''");
        if ($v = $ctx->f('q')) {
            $q->where('sq.query', 'like', '%' . addcslashes((string) $v, '%_\\') . '%');
        }

        return $q;
    }

    private static function searchKeywords(): R
    {
        $term = self::TERM;
        $rows = fn (ReportContext $ctx) => self::searches($ctx)->selectRaw("{$term} AS term, COUNT(*) searches,
                COUNT(DISTINCT sq.session_id) sessions, COUNT(DISTINCT sq.user_id) users, MAX(sq.searched_at) last_searched")
            ->groupByRaw($term);

        return R::make('search-keyword', 'Search Keyword Report')->purpose('What customers search for')->frequency('Weekly')->range('30d')
            ->filters(['q'])
            ->note('Searches typed into the shop search box. Terms are grouped ignoring case and surrounding spaces; Bangla and English terms are kept as typed.')
            ->kpis(function ($ctx) use ($term, $rows) {
                $t = self::searches($ctx)->selectRaw("COUNT(*) n, COUNT(DISTINCT {$term}) terms, COUNT(DISTINCT sq.session_id) sessions")->first();
                $top = $rows($ctx)->orderByDesc('searches')->first();

                return [
                    'searches' => R::kpi('Total searches', (int) $t->n),
                    'terms' => R::kpi('Unique terms', (int) $t->terms),
                    'sessions' => R::kpi('Searching sessions', (int) $t->sessions),
                    'top' => R::kpi('Top term', $top->term ?? '—', 'text', 'up', $top ? (int) $top->searches . ' searches' : null),
                ];
            })
            ->chart(function ($ctx) use ($rows) {
                $r = $rows($ctx)->orderByDesc('searches')->limit(10)->get();

                return ['type' => 'bar', 'indexAxis' => 'y', 'labels' => $r->pluck('term')->map(fn ($n) => mb_strimwidth((string) $n, 0, 32, '…'))->all(),
                    'format' => 'int', 'datasets' => [['label' => 'Searches', 'data' => $r->pluck('searches')->map(fn ($v) => (int) $v)->all()]]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'term' => R::col('Search term'), 'searches' => R::col('Searches', 'int', true), 'sessions' => R::col('Unique sessions', 'int'),
                    'users' => R::col('Signed-in users', 'int'), 'last_searched' => R::col('Last searched', 'datetime'),
                ],
                'rows' => $rows($ctx), 'sort' => ['searches', 'desc'],
            ]);
    }

    // ── Devices ─────────────────────────────────────────────────────────

    /** Nested IF, not CASE: MariaDB does not match a CASE/NULLIF select expression to the same GROUP BY expression. */
    private const ORDER_DEVICE = "IF(COALESCE(o.source, '') = 'phone', 'Phone order (staff)',
        IF(COALESCE(o.user_agent, '') = '', 'Unknown',
        IF(o.user_agent REGEXP 'iPad|Tablet', 'Tablet',
        IF(o.user_agent REGEXP 'Mobile|Android|iPhone', 'Mobile', 'Desktop'))))";

    private static function deviceRows(ReportContext $ctx)
    {
        $dev = "IF(COALESCE(vs.device, '') = '', 'Unknown', vs.device)";
        $sessions = self::sessions($ctx)->selectRaw("{$dev} AS device, COUNT(*) sessions, COUNT(DISTINCT vs.visitor_key) visitors,
                COALESCE(SUM(vs.ordered), 0) ordered")
            ->groupByRaw($dev)->get()->keyBy(fn ($r) => ucfirst(strtolower((string) $r->device)));
        $od = self::ORDER_DEVICE;
        $orders = Q::orders($ctx)->selectRaw("{$od} AS device, COUNT(*) orders, SUM(o.total) revenue")->groupByRaw($od)->get()
            ->keyBy(fn ($r) => (string) $r->device === 'Phone order (staff)' ? $r->device : ucfirst(strtolower((string) $r->device)));

        return $sessions->keys()->merge($orders->keys())->unique()->values()->map(function ($d) use ($sessions, $orders) {
            $s = $sessions->get($d);
            $o = $orders->get($d);
            $n = (int) ($s->sessions ?? 0);
            $cnt = (int) ($o->orders ?? 0);
            $rev = (float) ($o->revenue ?? 0);

            return (object) [
                'device' => $d, 'sessions' => $n, 'visitors' => (int) ($s->visitors ?? 0), 'ordered' => (int) ($s->ordered ?? 0),
                'conv_rate' => Q::pct($s->ordered ?? 0, $n), 'orders' => $cnt, 'revenue' => $rev, 'aov' => $cnt ? $rev / $cnt : 0,
            ];
        });
    }

    private static function devices(): R
    {
        return R::make('device-report', 'Device Report')->purpose('Mobile vs desktop visitors and orders')->frequency('Monthly')->range('30d')
            ->filters(['source', 'channel'])
            ->note('Sessions from the visitor tracker. Orders / revenue are sale orders by the browser they were placed from; orders typed in by staff are shown separately.')
            ->kpis(function ($ctx) {
                $r = self::deviceRows($ctx)->keyBy('device');
                $sessions = $r->sum('sessions');
                $mobile = $r->get('Mobile');
                $desktop = $r->get('Desktop');

                return [
                    'sessions' => R::kpi('Sessions', $sessions),
                    'mobile_share' => R::kpi('Mobile sessions', Q::pct($mobile->sessions ?? 0, $sessions), 'pct', 'up', 'Share of all sessions'),
                    'mobile_conv' => R::kpi('Mobile conversion', (float) ($mobile->conv_rate ?? 0), 'pct'),
                    'desktop_conv' => R::kpi('Desktop conversion', (float) ($desktop->conv_rate ?? 0), 'pct'),
                    'mobile_rev' => R::kpi('Mobile revenue', (float) ($mobile->revenue ?? 0), 'money', 'up', Q::pct($mobile->revenue ?? 0, $r->sum('revenue')) . '% of sales'),
                ];
            })
            ->chart(function ($ctx) {
                $r = self::deviceRows($ctx)->where('sessions', '>', 0)->sortByDesc('sessions')->take(12)->values();

                return ['type' => 'doughnut', 'labels' => $r->pluck('device')->all(), 'format' => 'int',
                    'datasets' => [['label' => 'Sessions', 'data' => $r->pluck('sessions')->all()]]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'device' => R::col('Device'), 'sessions' => R::col('Sessions', 'int', true), 'visitors' => R::col('Visitors', 'int'),
                    'ordered' => R::col('Sessions ordered', 'int', true), 'conv_rate' => R::col('Conversion', 'pct'),
                    'orders' => R::col('Orders', 'int', true), 'revenue' => R::col('Revenue', 'money', true), 'aov' => R::col('Avg. order', 'money'),
                ],
                'rows' => self::deviceRows($ctx), 'sort' => ['sessions', 'desc'],
            ]);
    }
}
