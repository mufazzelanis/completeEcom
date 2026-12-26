<?php

namespace App\Reports\Categories;

use App\Models\CheckoutLead;
use App\Reports\ReportContext;
use App\Reports\ReportDefinition as R;
use App\Reports\Support\Q;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Marketing reports: coupons & promo codes, landing-page campaigns, ad traffic, abandoned
 * checkouts and wishlists. Sales numbers use Q (a sale = not cancelled/refunded, on the day
 * it was placed), so they agree with the Sales reports.
 */
class MarketingReports
{
    public static function reports(): array
    {
        return [
            self::couponUsage(),
            self::campaignSales(),
            self::adSales(),
            self::abandonedCart(),
            self::wishlist(),
        ];
    }

    public static function filters(): array
    {
        return [
            'lead_status' => ['label' => 'Lead status', 'type' => 'select',
                'options' => array_map(fn ($s) => $s[0], CheckoutLead::STATUSES)],
        ];
    }

    // ── Coupon usage ────────────────────────────────────────────────────

    /** Group key: a single-use promo code collapses into its batch; a coupon stays itself. */
    private const COUPON_KEY = "COALESCE(CONCAT('Promo batch: ', pcx.batch_name), o.coupon_code)";

    private static function couponBase(ReportContext $ctx)
    {
        $promo = DB::table('promo_codes as pc')->leftJoin('promo_code_batches as pb', 'pb.id', '=', 'pc.batch_id')
            ->selectRaw('pc.code, MAX(pb.name) AS batch_name')->groupBy('pc.code');

        return Q::orders($ctx)->whereNotNull('o.coupon_code')->where('o.coupon_code', '!=', '')
            ->leftJoin('coupons as c', 'c.code', '=', 'o.coupon_code')
            ->leftJoinSub($promo, 'pcx', 'pcx.code', '=', 'o.coupon_code');
    }

    private static function couponUsage(): R
    {
        $key = self::COUPON_KEY;

        return R::make('coupon-usage', 'Coupon Usage Report')->purpose('How each coupon / promo code performs')->frequency('Weekly')->range('30d')
            ->filters(['coupon', 'channel'])
            ->note('Uses = sale orders placed with the code in the period. Single-use promo codes are grouped by their batch. "Used (all time)" is the coupon\'s own counter.')
            ->kpis(function ($ctx) {
                $t = self::couponBase($ctx)->selectRaw('COUNT(*) n, COALESCE(SUM(o.discount),0) disc, COALESCE(SUM(o.subtotal),0) gross,
                    COALESCE(SUM(o.total),0) net, COUNT(DISTINCT o.coupon_code) codes')->first();
                $promo = DB::table('promo_codes')->whereBetween('used_at', $ctx->range())->count();

                return [
                    'uses' => R::kpi('Coupon orders', (int) $t->n, 'int', 'up', (int) $t->codes . ' different codes'),
                    'discount' => R::kpi('Discount given', (float) $t->disc, 'money', 'down'),
                    'net' => R::kpi('Net sales with coupon', (float) $t->net, 'money'),
                    'aov' => R::kpi('Avg. coupon order', $t->n ? $t->net / $t->n : 0, 'money'),
                    'rate' => R::kpi('Discount %', Q::pct($t->disc, $t->gross), 'pct', 'down', 'Discount ÷ item sales'),
                    'promo' => R::kpi('Promo codes redeemed', $promo, 'int', 'up', 'Single-use codes used in the period'),
                ];
            })
            ->chart(function ($ctx) use ($key) {
                $r = self::couponBase($ctx)->selectRaw("{$key} AS code, COUNT(*) uses, SUM(o.discount) discount")
                    ->groupByRaw($key)->orderByDesc('uses')->limit(10)->get();

                return ['type' => 'bar', 'labels' => $r->pluck('code')->map(fn ($n) => mb_strimwidth((string) $n, 0, 28, '…'))->all(), 'format' => 'int', 'datasets' => [
                    ['label' => 'Uses', 'data' => $r->pluck('uses')->map(fn ($v) => (int) $v)->all()],
                    ['label' => 'Discount given', 'data' => $r->pluck('discount')->map(fn ($v) => (float) $v)->all(), 'type' => 'line', 'yAxisID' => 'y1'],
                ]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'code' => R::col('Code'), 'kind' => R::col('Type'), 'value' => R::col('Value'),
                    'uses' => R::col('Uses', 'int', true), 'discount' => R::col('Discount given', 'money', true),
                    'net' => R::col('Net sales', 'money', true), 'aov' => R::col('Avg. order', 'money'),
                    'disc_pct' => R::col('Discount %', 'pct'), 'used_count' => R::col('Used (all time)', 'int'),
                    'max_uses' => R::col('Max uses', 'int'), 'expires_at' => R::col('Expires', 'date'), 'state' => R::col('Status', 'status'),
                ],
                'rows' => self::couponBase($ctx)->selectRaw("{$key} AS code,
                    CASE WHEN MAX(c.id) IS NOT NULL THEN 'Coupon' WHEN MAX(pcx.code) IS NOT NULL THEN 'Promo code' ELSE 'Unknown code' END AS kind,
                    CASE WHEN MAX(c.type) = 'percent' OR MAX(c.type) = 'percentage' THEN CONCAT(ROUND(MAX(c.value), 2), '%')
                         WHEN MAX(c.id) IS NOT NULL THEN CONCAT('৳', ROUND(MAX(c.value), 2)) ELSE '—' END AS value,
                    COUNT(*) AS uses, SUM(o.discount) AS discount, SUM(o.total) AS net, SUM(o.total) / NULLIF(COUNT(*), 0) AS aov,
                    SUM(o.discount) / NULLIF(SUM(o.subtotal), 0) * 100 AS disc_pct,
                    MAX(c.used_count) AS used_count, MAX(c.max_uses) AS max_uses, MAX(c.expires_at) AS expires_at,
                    CASE WHEN MAX(c.id) IS NULL THEN '—'
                         WHEN MAX(c.expires_at) IS NOT NULL AND MAX(c.expires_at) < NOW() THEN 'Expired'
                         WHEN MAX(c.max_uses) IS NOT NULL AND MAX(c.max_uses) > 0 AND MAX(c.used_count) >= MAX(c.max_uses) THEN 'Used up'
                         WHEN MAX(c.is_active) = 1 THEN 'Active' ELSE 'Inactive' END AS state")
                    ->groupByRaw($key),
                'sort' => ['uses', 'desc'],
            ]);
    }

    // ── Campaign (landing page) sales ───────────────────────────────────

    private static function campaignRows(ReportContext $ctx)
    {
        $orders = Q::orders($ctx)->whereNotNull('o.landing_page_id')
            ->selectRaw('o.landing_page_id AS id, COUNT(*) orders, SUM(o.total) sales')
            ->groupBy('o.landing_page_id')->get()->keyBy('id');

        $visits = collect();
        $hasVisits = Schema::hasTable('landing_page_visits');
        if ($hasVisits) {
            $v = DB::table('landing_page_visits as v')->whereBetween('v.created_at', $ctx->range());
            if ($id = $ctx->f('landing_page_id')) {
                $v->where('v.landing_page_id', $id);
            }
            $visits = $v->selectRaw('v.landing_page_id AS id, COUNT(*) views, COUNT(DISTINCT v.visitor_key) visitors')
                ->groupBy('v.landing_page_id')->get()->keyBy('id');
        }

        $ids = $orders->keys()->merge($visits->keys())->unique()->filter()->values();
        $pages = $ids->isEmpty() ? collect() : DB::table('landing_pages')->whereIn('id', $ids->all())
            ->get(['id', 'title', 'status', 'views_count'])->keyBy('id');

        return $ids->map(function ($id) use ($orders, $visits, $pages, $hasVisits) {
            $p = $pages->get($id);
            $o = $orders->get($id);
            $v = $visits->get($id);
            $n = (int) ($o->orders ?? 0);
            $sales = (float) ($o->sales ?? 0);
            $views = $hasVisits ? (int) ($v->views ?? 0) : (int) ($p->views_count ?? 0);

            return (object) [
                'landing_page_id' => $id, 'title' => $p->title ?? "Deleted page #{$id}", 'status' => $p->status ?? '—',
                'views' => $views, 'visitors' => (int) ($v->visitors ?? 0), 'orders' => $n, 'sales' => $sales,
                'conv_rate' => Q::pct($n, $views), 'aov' => $n ? $sales / $n : 0, 'lifetime_views' => (int) ($p->views_count ?? 0),
            ];
        })->values();
    }

    private static function campaignSales(): R
    {
        return R::make('campaign-sales', 'Campaign Sales Report')->purpose('Views, orders and sales per landing page')->frequency('Weekly')->range('30d')
            ->filters(['landing_page_id'])
            ->note('Views = landing page visits in the period; conversion = sale orders ÷ views. "Lifetime views" is the page\'s own counter.')
            ->kpis(function ($ctx) {
                $r = self::campaignRows($ctx);
                $views = $r->sum('views');
                $orders = $r->sum('orders');
                $sales = $r->sum('sales');
                $top = $r->sortByDesc('sales')->first();

                return [
                    'views' => R::kpi('Page views', $views),
                    'orders' => R::kpi('Campaign orders', $orders),
                    'sales' => R::kpi('Campaign sales', $sales, 'money'),
                    'conv_rate' => R::kpi('Conversion rate', Q::pct($orders, $views), 'pct', 'up', 'Orders ÷ views'),
                    'aov' => R::kpi('Avg. order value', $orders ? $sales / $orders : 0, 'money'),
                    'top' => R::kpi('Best campaign', $top->title ?? '—', 'text'),
                ];
            })
            ->chart(function ($ctx) {
                $r = self::campaignRows($ctx)->sortByDesc('sales')->take(10)->values();

                return ['type' => 'bar', 'labels' => $r->pluck('title')->map(fn ($n) => mb_strimwidth((string) $n, 0, 28, '…'))->all(), 'format' => 'money', 'datasets' => [
                    ['label' => 'Sales', 'data' => $r->pluck('sales')->all()],
                    ['label' => 'Orders', 'data' => $r->pluck('orders')->all(), 'type' => 'line', 'yAxisID' => 'y1'],
                ]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'title' => R::col('Landing page'), 'status' => R::col('Status', 'status'), 'views' => R::col('Views', 'int', true),
                    'visitors' => R::col('Unique visitors', 'int', true), 'orders' => R::col('Orders', 'int', true),
                    'sales' => R::col('Sales', 'money', true), 'conv_rate' => R::col('Conversion', 'pct'),
                    'aov' => R::col('Avg. order', 'money'), 'lifetime_views' => R::col('Lifetime views', 'int'),
                ],
                'rows' => self::campaignRows($ctx), 'sort' => ['sales', 'desc'],
            ]);
    }

    // ── Ad / traffic-source sales ───────────────────────────────────────

    public static function sessions(ReportContext $ctx)
    {
        $q = DB::table('visitor_sessions as vs')->where(fn ($w) => $w->where('vs.is_team', 0)->orWhereNull('vs.is_team'));
        if ($ctx->def->dated) {
            $q->whereBetween('vs.started_at', $ctx->range());
        }
        if ($v = $ctx->f('source')) {
            $q->where('vs.source', $v);
        }
        if ($v = $ctx->f('device')) {
            $q->where('vs.device', $v);
        }

        return $q;
    }

    private const SOURCE = "IF(COALESCE(vs.source, '') = '', 'Unknown', vs.source)";

    private static function adSales(): R
    {
        $src = self::SOURCE;
        $rows = fn (ReportContext $ctx) => self::sessions($ctx)->selectRaw("{$src} AS source, COUNT(*) sessions,
                SUM(vs.reached_product) product, SUM(vs.reached_checkout) checkout, SUM(vs.ordered) orders,
                SUM(vs.ordered) / NULLIF(COUNT(*), 0) * 100 AS conv_rate,
                SUM(CASE WHEN vs.ordered = 1 THEN COALESCE(vs.cart_max, 0) ELSE 0 END) AS value")
            ->groupByRaw($src);

        return R::make('ad-sales', 'Facebook / Ad Sales Report')->purpose('Sessions, orders and value per traffic source')->frequency('Daily')->range('30d')
            ->filters(['source', 'device'])
            ->note('From visitor sessions (team members excluded). Order value is approx.: the largest cart of each session that ordered, not the final order total.')
            ->kpis(function ($ctx) use ($rows) {
                $r = $rows($ctx)->get();
                $sessions = (int) $r->sum('sessions');
                $orders = (int) $r->sum('orders');
                $fb = $r->first(fn ($x) => stripos((string) $x->source, 'facebook') !== false);

                return [
                    'sessions' => R::kpi('Sessions', $sessions),
                    'orders' => R::kpi('Sessions that ordered', $orders),
                    'conv_rate' => R::kpi('Conversion rate', Q::pct($orders, $sessions), 'pct'),
                    'value' => R::kpi('Order value (approx.)', (float) $r->sum('value'), 'money', 'up', 'Σ largest cart of ordering sessions'),
                    'fb' => R::kpi('Facebook sessions', (int) ($fb->sessions ?? 0), 'int', 'up', Q::pct($fb->sessions ?? 0, $sessions) . '% of all · ' . (int) ($fb->orders ?? 0) . ' orders'),
                ];
            })
            ->chart(function ($ctx) use ($rows) {
                $r = $rows($ctx)->orderByDesc('sessions')->limit(10)->get();

                return ['type' => 'bar', 'labels' => $r->pluck('source')->all(), 'format' => 'int', 'datasets' => [
                    ['label' => 'Sessions', 'data' => $r->pluck('sessions')->map(fn ($v) => (int) $v)->all()],
                    ['label' => 'Orders', 'data' => $r->pluck('orders')->map(fn ($v) => (int) $v)->all(), 'type' => 'line', 'yAxisID' => 'y1'],
                ]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'source' => R::col('Source'), 'sessions' => R::col('Sessions', 'int', true), 'product' => R::col('Reached product', 'int', true),
                    'checkout' => R::col('Reached checkout', 'int', true), 'orders' => R::col('Ordered', 'int', true),
                    'conv_rate' => R::col('Conversion', 'pct'), 'value' => R::col('Order value (approx.)', 'money', true),
                ],
                'rows' => $rows($ctx), 'sort' => ['sessions', 'desc'],
            ]);
    }

    // ── Abandoned checkouts ─────────────────────────────────────────────

    private static function leads(ReportContext $ctx)
    {
        $q = DB::table('checkout_leads as cl')->whereBetween('cl.created_at', $ctx->range());
        if ($v = $ctx->f('lead_status')) {
            $q->where('cl.status', $v);
        }

        return $q;
    }

    private static function abandonedCart(): R
    {
        return R::make('abandoned-cart', 'Abandoned Cart Report')->purpose('Checkouts started but not ordered, and how many were recovered')->frequency('Daily')->range('7d')->grouped()
            ->filters(['lead_status'])
            ->note('A lead is a checkout form filled in but not submitted. Recovered = the lead later became an order.')
            ->kpis(function ($ctx) {
                $t = self::leads($ctx)->leftJoin('orders as ro', 'ro.id', '=', 'cl.order_id')
                    ->selectRaw('COUNT(*) n, COALESCE(SUM(cl.subtotal),0) value, SUM(CASE WHEN cl.order_id IS NOT NULL THEN 1 ELSE 0 END) rec,
                        COALESCE(SUM(CASE WHEN cl.order_id IS NOT NULL THEN COALESCE(ro.total, cl.subtotal) ELSE 0 END),0) rec_value,
                        SUM(CASE WHEN cl.contacted_at IS NOT NULL THEN 1 ELSE 0 END) contacted')->first();

                return [
                    'leads' => R::kpi('Abandoned checkouts', (int) $t->n, 'int', 'down'),
                    'value' => R::kpi('Cart value', (float) $t->value, 'money', 'down', 'Σ subtotal of all leads'),
                    'recovered' => R::kpi('Recovered', (int) $t->rec, 'int', 'up', (int) $t->contacted . ' contacted'),
                    'rate' => R::kpi('Recovery rate', Q::pct($t->rec, $t->n), 'pct'),
                    'rec_value' => R::kpi('Recovered value', (float) $t->rec_value, 'money'),
                ];
            })
            ->chart(function ($ctx) {
                $s = Q::series($ctx, self::leads($ctx), 'cl.created_at', [
                    'leads' => 'COUNT(*)', 'recovered' => 'SUM(CASE WHEN cl.order_id IS NOT NULL THEN 1 ELSE 0 END)',
                ]);

                return ['type' => 'bar', 'labels' => $s->pluck('label')->values()->all(), 'format' => 'int', 'datasets' => [
                    ['label' => 'Abandoned', 'data' => $s->pluck('leads')->values()->all()],
                    ['label' => 'Recovered', 'data' => $s->pluck('recovered')->values()->all(), 'type' => 'line'],
                ]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'created_at' => R::col('Started', 'datetime'), 'name' => R::col('Name'), 'phone' => R::col('Phone', 'customer'),
                    'city' => R::col('City'), 'items' => R::col('Items', 'int', true), 'subtotal' => R::col('Subtotal', 'money', true),
                    'status' => R::col('Status', 'status'), 'contacted' => R::col('Contacted', 'datetime'), 'order_number' => R::col('Recovered order', 'order'),
                ],
                'rows' => self::leads($ctx)->leftJoin('orders as ro', 'ro.id', '=', 'cl.order_id')
                    ->selectRaw("cl.id, cl.created_at, COALESCE(cl.name, '—') AS name, cl.phone, COALESCE(cl.city, '—') AS city,
                        CASE WHEN JSON_VALID(cl.items) THEN JSON_LENGTH(cl.items) ELSE 0 END AS items, cl.subtotal,
                        cl.status, cl.contacted_at AS contacted, ro.order_number, cl.order_id"),
                'sort' => ['created_at', 'desc'],
            ]);
    }

    // ── Wishlist ────────────────────────────────────────────────────────

    private static function wishlistQuery(ReportContext $ctx)
    {
        $sold = Q::items($ctx)->selectRaw('oi.product_id, SUM(oi.quantity) units')->groupBy('oi.product_id');
        $buyers = Q::items($ctx)->whereNotNull('o.user_id')->selectRaw('o.user_id, oi.product_id')->distinct();

        $q = DB::table('wishlists as w')->join('products as p', 'p.id', '=', 'w.product_id')
            ->leftJoinSub($sold, 'sold', 'sold.product_id', '=', 'w.product_id')
            ->leftJoinSub($buyers, 'bp', fn ($j) => $j->on('bp.user_id', '=', 'w.user_id')->on('bp.product_id', '=', 'w.product_id'))
            ->whereBetween('w.created_at', $ctx->range());

        return Q::productFilters($q, $ctx);
    }

    private const WISHER = "COALESCE(CONCAT('u', w.user_id), CONCAT('s', w.session_id))";

    private static function wishlist(): R
    {
        $who = self::WISHER;

        return R::make('wishlist-report', 'Product Wishlist Report')->purpose('Which products people want, and whether they buy')->frequency('Monthly')->range('30d')
            ->filters(['category_id', 'brand_id'])
            ->note('Bought = signed-in wishlisters who ordered the product in the same period (guests cannot be matched). Units sold = all sale orders in the period.')
            ->kpis(function ($ctx) use ($who) {
                $t = self::wishlistQuery($ctx)->selectRaw("COUNT(*) n, COUNT(DISTINCT w.product_id) products, COUNT(DISTINCT {$who}) people,
                    COUNT(DISTINCT w.user_id) users, COUNT(DISTINCT bp.user_id, bp.product_id) bought,
                    COUNT(DISTINCT CASE WHEN p.stock <= 0 OR p.marked_out_of_stock = 1 THEN w.product_id END) oos")->first();
                $pairs = self::wishlistQuery($ctx)->whereNotNull('w.user_id')->selectRaw('COUNT(DISTINCT w.user_id, w.product_id) n')->value('n');

                return [
                    'adds' => R::kpi('Wishlist adds', (int) $t->n),
                    'products' => R::kpi('Products wishlisted', (int) $t->products),
                    'people' => R::kpi('Unique wishlisters', (int) $t->people, 'int', 'up', (int) $t->users . ' signed in'),
                    'conv_rate' => R::kpi('Wishlist → sale', Q::pct($t->bought, $pairs), 'pct', 'up', 'Signed-in wishlists that were bought'),
                    'oos' => R::kpi('Wanted but out of stock', (int) $t->oos, 'int', 'down', 'Wishlisted products with no stock'),
                ];
            })
            ->chart(function ($ctx) {
                $r = self::wishlistQuery($ctx)->selectRaw('w.product_id, MAX(p.name) name, COUNT(*) n')
                    ->groupBy('w.product_id')->orderByDesc('n')->limit(10)->get();

                return ['type' => 'bar', 'indexAxis' => 'y', 'labels' => $r->pluck('name')->map(fn ($n) => mb_strimwidth((string) $n, 0, 32, '…'))->all(),
                    'format' => 'int', 'datasets' => [['label' => 'Times wishlisted', 'data' => $r->pluck('n')->map(fn ($v) => (int) $v)->all()]]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'name' => R::col('Product', 'product'), 'wished' => R::col('Times wishlisted', 'int', true),
                    'people' => R::col('Unique people', 'int', true), 'stock' => R::col('Stock', 'int'), 'stock_state' => R::col('Availability', 'status'),
                    'units' => R::col('Units sold', 'int', true), 'bought' => R::col('Wishlisters who bought', 'int', true),
                    'conv_rate' => R::col('Wishlist → sale', 'pct'),
                ],
                'rows' => self::wishlistQuery($ctx)->selectRaw("w.product_id, MAX(p.name) AS name, COUNT(*) AS wished,
                    COUNT(DISTINCT {$who}) AS people, MAX(p.stock) AS stock,
                    CASE WHEN MAX(p.stock) > 0 AND COALESCE(MAX(p.marked_out_of_stock), 0) = 0 THEN 'In stock' ELSE 'Out of stock' END AS stock_state,
                    COALESCE(MAX(sold.units), 0) AS units, COUNT(DISTINCT bp.user_id) AS bought,
                    COUNT(DISTINCT bp.user_id) / NULLIF(COUNT(DISTINCT w.user_id), 0) * 100 AS conv_rate")
                    ->groupBy('w.product_id'),
                'sort' => ['wished', 'desc'],
            ]);
    }
}
