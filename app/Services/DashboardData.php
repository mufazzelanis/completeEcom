<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductReturn;
use App\Models\SupportTicket;
use App\Models\User;
use App\Reports\Support\Q;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Numbers for the admin dashboard, for one period next to an equal stretch of time before it.
 * The rules are the Report Center's (App\Reports\Support\Q), so both show the same figure:
 *
 *  - a sale     = an order that is not cancelled/refunded and whose payment was not refunded,
 *                 counted on the day it was placed (shop time)
 *  - sales      = order totals (items − discount + delivery + tax) = "Net sales" in the reports
 *  - revenue    = item sales − discounts, without delivery and tax = "Revenue" in Profit & Loss
 *  - units sold = item quantities of those orders
 */
class DashboardData
{
    public const RANGES = [
        'today' => 'Today', '7d' => '7 days', '30d' => '30 days', '90d' => '90 days',
        'this_month' => 'This month', 'last_month' => 'Last month', 'custom' => 'Custom',
    ];

    /** Above this many days the chart shows months instead of days. */
    private const DAILY_MAX = 92;

    public readonly string $range;
    /** Shop-time days, both included. */
    public readonly Carbon $from;
    public readonly Carbon $to;
    public readonly Carbon $prevFrom;
    /** Exact end (a time, not only a day): a running period is compared up to the same time of day. */
    public readonly Carbon $prevTo;

    public function __construct(string $range = '30d', ?string $from = null, ?string $to = null)
    {
        $today = site_now()->startOfDay();
        $a = self::day($from);
        $b = self::day($to);
        if (! isset(self::RANGES[$range]) || ($range === 'custom' && ! $a && ! $b)) {
            $range = '30d';
        }
        [$start, $end] = match ($range) {
            'today' => [$today->copy(), $today->copy()],
            '7d' => [$today->copy()->subDays(6), $today->copy()],
            '90d' => [$today->copy()->subDays(89), $today->copy()],
            'this_month' => [$today->copy()->startOfMonth(), $today->copy()],
            'last_month' => [$today->copy()->startOfMonth()->subMonth(), $today->copy()->startOfMonth()->subDay()],
            'custom' => [$a ?? $b->copy(), $b ?? $today->copy()],
            default => [$today->copy()->subDays(29), $today->copy()],
        };
        if ($start->gt($end)) {
            [$start, $end] = [$end, $start];
        }
        // nothing is sold in the future
        $end = $end->gt($today) ? $today->copy() : $end;
        $start = $start->gt($end) ? $end->copy() : $start;

        $days = (int) round($start->diffInDays($end)) + 1;
        if ($range === 'this_month' || $range === 'last_month') {
            // month against month: the same dates of the month before / the whole month before
            $pFrom = $start->copy()->subMonth();
            $pTo = $range === 'last_month' ? $start->copy()->subDay() : $end->copy()->subMonthNoOverflow();
        } else {
            $pFrom = $start->copy()->subDays($days);
            $pTo = $start->copy()->subDay();
        }
        $this->range = $range;
        $this->from = $start;
        $this->to = $end;
        $this->prevFrom = $pFrom;
        $this->prevTo = $end->isSameDay($today) ? $pTo->copy()->setTimeFrom(site_now()) : $pTo->copy()->endOfDay();
    }

    public static function fromRequest(Request $request): self
    {
        // ?days=30 is the address the first version of this page used
        $range = $request->query('range') ?? match ((int) $request->query('days')) { 7 => '7d', 90 => '90d', default => '30d' };
        $text = fn (string $k) => is_string($request->query($k)) ? $request->query($k) : null;

        return new self(is_string($range) ? $range : '30d', $text('from'), $text('to'));
    }

    private static function day(?string $v): ?Carbon
    {
        if (! $v || ! preg_match('/^(20\d\d)-(\d\d)-(\d\d)$/', $v, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return Carbon::parse($v, site_tz())->startOfDay();
    }

    public function days(): int
    {
        return (int) round($this->from->diffInDays($this->to)) + 1;
    }

    /** For links to a report or the order list over the same days. */
    public function dates(): array
    {
        return ['from' => $this->from->toDateString(), 'to' => $this->to->toDateString()];
    }

    /** For links that keep the dashboard's own filter. */
    public function query(): array
    {
        return ['range' => $this->range] + ($this->range === 'custom' ? $this->dates() : []);
    }

    public function label(): string
    {
        return self::span($this->from, $this->to);
    }

    public function prevLabel(): string
    {
        $label = self::span($this->prevFrom, $this->prevTo);

        return $this->prevTo->format('H:i:s') === '23:59:59' ? $label : $label . ', until ' . $this->prevTo->format('g:i A');
    }

    private static function span(Carbon $a, Carbon $b): string
    {
        if ($a->isSameDay($b)) {
            return $a->format('j M Y');
        }

        return $a->format($a->year === $b->year ? 'j M' : 'j M Y') . ' – ' . $b->format('j M Y');
    }

    /** @return array{0: Carbon, 1: Carbon} UTC bounds */
    private function window(bool $before = false): array
    {
        return $before
            ? [$this->prevFrom->copy()->utc(), $this->prevTo->copy()->utc()]
            : [$this->from->copy()->utc(), $this->to->copy()->endOfDay()->utc()];
    }

    /** orders AS o placed in the period; $sales = only those that count as sales. */
    private function orders(bool $before = false, bool $sales = true): Builder
    {
        $q = DB::table('orders as o')->whereBetween('o.created_at', $this->window($before));

        return $sales ? Q::sale($q) : $q;
    }

    /** The period filter on an Order model query. */
    public function apply($query)
    {
        return $query->whereBetween('created_at', $this->window());
    }

    /** Headline figures for the period and the one before. */
    public function kpis(): array
    {
        $v = [];
        foreach (['now' => false, 'before' => true] as $key => $before) {
            $o = $this->orders($before)->selectRaw('COUNT(*) n, COALESCE(SUM(o.total), 0) sales, COALESCE(SUM(o.subtotal - o.discount), 0) revenue')->first();
            $v[$key] = [
                'sales' => round((float) $o->sales, 2),
                'revenue' => round((float) $o->revenue, 2),
                'orders' => (int) $o->n,
                'units' => (int) $this->orders($before)->join('order_items as oi', 'oi.order_id', '=', 'o.id')->sum('oi.quantity'),
                'aov' => $o->n > 0 ? $o->sales / $o->n : 0,
                'customers' => User::where('role', 'customer')->whereBetween('created_at', $this->window($before))->count(),
            ];
        }
        $out = [];
        foreach ($v['now'] as $k => $a) {
            $b = $v['before'][$k];
            // no percentage against nothing
            $out[$k] = ['value' => $a, 'before' => $b, 'change' => $b > 0 ? round(($a - $b) / $b * 100, 1) : null];
        }

        return $out;
    }

    /** visitor_sessions AS vs of the period, the team left out — the Website reports' sessions. */
    private function visits(bool $before = false): Builder
    {
        return DB::table('visitor_sessions as vs')->where('vs.is_team', false)->whereBetween('vs.started_at', $this->window($before));
    }

    /** Visits, how far they got, and where they came from. Conversion = visits that ordered ÷ visits. */
    public function traffic(): array
    {
        $sum = fn (bool $before) => array_map('intval', (array) $this->visits($before)->selectRaw('COUNT(*) visits, COALESCE(SUM(vs.reached_product), 0) product,
            COALESCE(SUM(vs.reached_cart), 0) cart, COALESCE(SUM(vs.reached_checkout), 0) checkout, COALESCE(SUM(vs.ordered), 0) ordered')->first());
        $now = $sum(false);
        $was = $sum(true);
        $change = fn ($a, $b) => $b > 0 ? round(($a - $b) / $b * 100, 1) : null;
        [$ra, $rb] = [Q::pct($now['ordered'], $now['visits']), Q::pct($was['ordered'], $was['visits'])];
        $sources = $this->visits()->selectRaw("IF(COALESCE(vs.source, '') = '', 'Unknown', vs.source) source, COUNT(*) visits, COALESCE(SUM(vs.ordered), 0) ordered")
            ->groupBy('source')->orderByDesc('visits')->orderBy('source')->get();

        return [
            'visits' => ['value' => $now['visits'], 'before' => $was['visits'], 'change' => $change($now['visits'], $was['visits'])],
            'conversion' => ['value' => $ra, 'before' => $rb, 'change' => $change($ra, $rb)],
            'funnel' => $now,
            'sources' => $sources->take(6),
        ];
    }

    /** Item sales per category, biggest first; share = of all item sales in the period. */
    public function categories(int $limit = 6)
    {
        $rows = $this->orders()->join('order_items as oi', 'oi.order_id', '=', 'o.id')->join('products as p', 'p.id', '=', 'oi.product_id')
            ->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
            ->selectRaw("p.category_id id, COALESCE(MAX(c.name), 'Uncategorised') name, SUM(oi.quantity) units, SUM(oi.subtotal) revenue")
            ->groupBy('p.category_id')->orderByDesc('revenue')->orderBy('p.category_id')->get();
        $all = (float) $rows->sum('revenue');

        return $rows->take($limit)->each(fn ($r) => $r->share = Q::pct($r->revenue, $all));
    }

    /** The shop as it is now (not a period): products and stock. sold = active products bought in the period. */
    public function store(): array
    {
        $stock = "CASE WHEN COALESCE(type, '') = 'digital' THEN 0 ELSE GREATEST(stock, 0) END"; // as in the Current Stock report
        $price = 'COALESCE(NULLIF(sale_price, 0), price)';
        $p = Product::toBase()->selectRaw("COUNT(*) total, COALESCE(SUM(is_active = 1 AND approval_status = 'approved'), 0) live,
            COALESCE(SUM(approval_status = 'pending'), 0) pending, COALESCE(SUM(is_active = 1 AND stock = 0), 0) `out`,
            COALESCE(SUM(is_active = 1 AND stock > 0 AND stock <= COALESCE(low_stock_threshold, 5)), 0) low,
            COALESCE(SUM({$stock}), 0) units, COALESCE(SUM(({$stock}) * {$price}), 0) value, COALESCE(SUM(created_at >= ?), 0) fresh",
            [site_now()->startOfMonth()->utc()])->first();

        return array_map(fn ($v) => $v + 0, (array) $p) + [
            'sold' => (int) $this->orders()->join('order_items as oi', 'oi.order_id', '=', 'o.id')->join('products as p', 'p.id', '=', 'oi.product_id')
                ->where('p.is_active', true)->where('p.approval_status', 'approved')->distinct()->count('oi.product_id'),
            'categories' => DB::table('categories')->count(),
            'brands' => DB::table('brands')->count(),
        ];
    }

    public function chartUnit(): string
    {
        return $this->days() === 1 ? 'hour' : ($this->days() > self::DAILY_MAX ? 'month' : 'day');
    }

    /**
     * The chart: one entry per hour (one day), day, or month (long periods), beside the matching
     * entry of the period before. Every column adds up to the headline figure above it.
     */
    public function series(): array
    {
        $unit = $this->chartUnit();
        $now = $this->buckets(false, $unit === 'hour');
        $was = $this->buckets(true, $unit === 'hour');
        $out = ['labels' => []] + array_fill_keys(['sales', 'revenue', 'orders', 'units', 'visits', 'customers', 'sales_before', 'revenue_before', 'orders_before', 'units_before', 'visits_before'], []);
        // the month before can be longer than this one; its extra days still belong in the picture
        $n = max(count($now), count($was));
        $nowHour = site_now()->hour;
        $slot = -1;
        $last = null;
        for ($i = 0; $i < $n; $i++) {
            $day = $this->from->copy()->addDays($i);
            $key = $unit === 'month' ? $day->format('Y-m') : $i;
            if ($key !== $last) {
                $last = $key;
                $slot++;
                $out['labels'][] = match (true) {
                    $unit === 'hour' => Carbon::createFromTime($i)->format('g A'),
                    $unit === 'month' => $day->format('M Y'),
                    $i >= count($now) => $this->prevFrom->copy()->addDays($i)->format('j M'),
                    default => $day->format('j M'),
                };
            }
            // hours still to come today, and days this month does not have, are gaps, not zeros
            $gap = $i >= count($now) || ($unit === 'hour' && $this->to->isToday() && $i > $nowHour);
            $hasBefore = isset($was[$i]) && ! ($unit === 'hour' && $i > $this->prevTo->hour);
            foreach (['sales', 'revenue', 'orders', 'units', 'visits', 'customers'] as $m) {
                $out[$m][$slot] = $gap ? ($out[$m][$slot] ?? null) : round(($out[$m][$slot] ?? 0) + $now[$i][$m], 2);
                if ($m !== 'customers') {
                    $out[$m . '_before'][$slot] = $hasBefore ? round(($out[$m . '_before'][$slot] ?? 0) + $was[$i][$m], 2) : ($out[$m . '_before'][$slot] ?? null);
                }
            }
        }

        return $out;
    }

    /** Totals per shop day (or hour) of a window, zero-filled, oldest first. */
    private function buckets(bool $before, bool $hourly): array
    {
        $key = fn (string $col) => $hourly ? 'HOUR(' . Q::local($col) . ')' : 'DATE(' . Q::local($col) . ')';
        $o = $this->orders($before)->selectRaw($key('o.created_at') . ' k, COUNT(*) n, SUM(o.total) sales, SUM(o.subtotal - o.discount) revenue')->groupBy('k')->get()->keyBy('k');
        $u = $this->orders($before)->join('order_items as oi', 'oi.order_id', '=', 'o.id')->selectRaw($key('o.created_at') . ' k, SUM(oi.quantity) q')->groupBy('k')->pluck('q', 'k');
        $c = $before ? collect() : User::where('role', 'customer')->whereBetween('created_at', $this->window())->selectRaw($key('created_at') . ' k, COUNT(*) n')->groupBy('k')->pluck('n', 'k');
        $v = $this->visits($before)->selectRaw($key('vs.started_at') . ' k, COUNT(*) n')->groupBy('k')->pluck('n', 'k');
        $first = $before ? $this->prevFrom : $this->from;
        $count = $hourly ? 24 : (int) floor($first->diffInDays($before ? $this->prevTo : $this->to->copy()->endOfDay())) + 1;
        $out = [];
        for ($i = 0; $i < $count; $i++) {
            $k = $hourly ? $i : $first->copy()->addDays($i)->toDateString();
            $out[] = [
                'sales' => (float) ($o[$k]->sales ?? 0), 'revenue' => (float) ($o[$k]->revenue ?? 0), 'orders' => (int) ($o[$k]->n ?? 0),
                'units' => (int) ($u[$k] ?? 0), 'visits' => (int) ($v[$k] ?? 0), 'customers' => (int) ($c[$k] ?? 0),
            ];
        }

        return $out;
    }

    /** Where the orders placed in the period are now: status => count, in working order. */
    public function pipeline(): array
    {
        $by = $this->orders(false, false)->selectRaw('o.status, COUNT(*) c')->groupBy('o.status')->pluck('c', 'status');

        return array_map('intval', array_merge(array_fill_keys(['pending', 'processing', 'shipped', 'delivered', 'cancelled', 'refunded'], 0), $by->all()));
    }

    /**
     * Best sellers of the period: units sold, in how many orders, and their item sales — the same
     * figures as the Best Selling Products report. $by = units|revenue.
     */
    public function topProducts(string $by = 'units', int $limit = 6)
    {
        $rows = $this->orders()->join('order_items as oi', 'oi.order_id', '=', 'o.id')->whereNotNull('oi.product_id')
            ->selectRaw('oi.product_id, MAX(oi.product_name) name, SUM(oi.quantity) units, COUNT(DISTINCT o.id) orders, SUM(oi.subtotal) revenue')
            ->groupBy('oi.product_id')->orderByDesc($by === 'revenue' ? 'revenue' : 'units')->orderByDesc($by === 'revenue' ? 'units' : 'revenue')->orderBy('oi.product_id')
            ->limit($limit)->get();
        $products = Product::whereIn('id', $rows->pluck('product_id'))->get(['id', 'name', 'slug', 'image', 'stock'])->keyBy('id');

        return $rows->map(function ($r) use ($products) {
            $r->product = $products[$r->product_id] ?? null;
            $r->name = $r->product->name ?? $r->name;

            return $r;
        });
    }

    /** What happened to the money of the period's orders. received + to collect = sales. */
    public function money(): array
    {
        $s = $this->orders()->selectRaw("COALESCE(SUM(o.total), 0) sales, COALESCE(SUM(CASE WHEN o.payment_status = 'paid' THEN o.total ELSE 0 END), 0) paid,
            COALESCE(SUM(o.payment_status = 'paid'), 0) paid_n, COUNT(*) n, COALESCE(SUM(o.discount), 0) discount, COALESCE(SUM(o.shipping), 0) delivery")->first();
        $all = $this->orders(false, false)->selectRaw('COUNT(*) n, COALESCE(SUM(o.total), 0) total')->first();

        return [
            'received' => ['amount' => (float) $s->paid, 'orders' => (int) $s->paid_n],
            'to_collect' => ['amount' => round($s->sales - $s->paid, 2), 'orders' => $s->n - $s->paid_n],
            'lost' => ['amount' => round($all->total - $s->sales, 2), 'orders' => $all->n - $s->n],
            'discount' => ['amount' => (float) $s->discount],
            'delivery' => ['amount' => (float) $s->delivery],
        ];
    }

    /**
     * Work that is waiting for somebody, most urgent first — only what this user may open, and
     * only what is not zero.
     *
     * @return array<int,array{label:string,hint:string,count:int,url:string,tone:string,icon:string}>
     */
    public function todo(User $user): array
    {
        $items = [
            ['admin.orders.index', ['status' => 'pending'], 'Orders to confirm', 'New orders nobody has confirmed', 'brand', 'M9 12l2 2 4-4M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z', fn () => Order::where('status', 'pending')->count()],
            ['admin.orders.index', ['status' => 'processing'], 'Orders to ship', 'Confirmed, not sent yet', 'brand', 'M13 16V6a1 1 0 00-1-1H4a1 1 0 00-1 1v10h1m9 0H9m4 0h2m4 0h1v-4l-3-4h-4v8M7 18a2 2 0 100-4 2 2 0 000 4zm10 0a2 2 0 100-4 2 2 0 000 4z', fn () => Order::where('status', 'processing')->count()],
            ['admin.orders.index', ['remark' => 'due'], 'Call back due', 'Promised calls, today or overdue', 'warn', 'M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z', fn () => Order::query()->callBackDue()->count()],
            ['admin.orders.index', ['refund' => 'due'], 'Refund due', 'Cancelled, but the customer has paid', 'bad', 'M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6', fn () => Order::where('status', 'cancelled')->where('payment_status', 'paid')->count()],
            ['admin.payments.index', ['status' => 'pending_verification'], 'Payments to verify', 'Transaction IDs to check', 'warn', 'M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z', fn () => Payment::where('status', 'pending_verification')->count()],
            ['admin.returns.index', ['status' => 'pending'], 'Return requests', 'Waiting for a decision', 'warn', 'M16 15v-1a4 4 0 00-4-4H8m0 0l3 3m-3-3l3-3m9 14V5a2 2 0 00-2-2H6a2 2 0 00-2 2v16l4-2 4 2 4-2 4 2z', fn () => ProductReturn::where('status', 'pending')->count()],
            ['admin.support-tickets.index', [], 'Open support tickets', 'Customers waiting for a reply', 'warn', 'M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z', fn () => SupportTicket::whereIn('status', ['open', 'pending'])->count()],
            ['admin.products.index', ['stock_status' => 'out'], 'Out of stock', 'Active products nobody can buy', 'bad', 'M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4', fn () => Product::where('is_active', true)->where('stock', 0)->count()],
            ['admin.products.index', ['stock_status' => 'low'], 'Low stock', 'At or under the alert level', 'warn', 'M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z', fn () => Product::where('is_active', true)->where('stock', '>', 0)->whereRaw('stock <= COALESCE(low_stock_threshold, 5)')->count()],
        ];
        $out = [];
        foreach ($items as [$route, $params, $label, $hint, $tone, $icon, $count]) {
            if ($user->canRoute($route) && ($n = $count()) > 0) {
                $out[] = ['label' => $label, 'hint' => $hint, 'count' => $n, 'url' => route($route, $params), 'tone' => $tone, 'icon' => $icon];
            }
        }

        return $out;
    }
}
