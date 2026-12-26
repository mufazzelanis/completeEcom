@extends('layouts.admin')
@section('title', 'Dashboard')

@section('content')
@php
    $me = auth()->user();
    $hour = site_now()->hour;
    $hello = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
    $money = fn ($v) => '৳' . number_format((float) $v);
    // sparkline: the period's daily values as an SVG path in a 100×30 box
    $spark = function (array $v) {
        $max = max(1, max($v));
        $step = 100 / max(1, count($v) - 1);
        $pts = [];
        foreach (array_values($v) as $i => $n) {
            $pts[] = round($i * $step, 2) . ',' . round(27 - $n / $max * 24, 2);
        }
        return implode(' ', $pts);
    };
    $aovSeries = array_map(fn ($s, $n) => $n ? $s / $n : 0, $series['sales'], $series['orders']);
    // a report over the same days, for those who may open it
    $report = function (string $cat, string $slug, array $extra = []) use ($data) {
        $url = route('admin.reports.show', [$cat, $slug] + $data->dates() + $extra);
        return \App\Support\Access\Access::canUrl(auth()->user(), $url) ? $url : null;
    };
    $orderList = fn (array $extra = []) => auth()->user()->canRoute('admin.orders.index') ? route('admin.orders.index', ['range' => 'custom'] + $data->dates() + $extra) : null;
    $cards = [
        ['Sales', 'Order totals, with delivery and tax', $money($kpis['sales']['value']), $kpis['sales'], $money($kpis['sales']['before']), $series['sales'], $report('sales', 'daily-sales')],
        ['Revenue', 'Products sold minus discounts, without delivery and tax', $money($kpis['revenue']['value']), $kpis['revenue'], $money($kpis['revenue']['before']), $series['revenue'], $report('sales', 'profit-loss')],
        ['Orders', 'Cancelled and refunded orders are left out', number_format($kpis['orders']['value']), $kpis['orders'], number_format($kpis['orders']['before']), $series['orders'], $orderList()],
        ['Products sold', 'Units in those orders', number_format($kpis['units']['value']), $kpis['units'], number_format($kpis['units']['before']), $series['units'], $report('products', 'best-selling')],
        ['Average order', 'Sales divided by orders', $money($kpis['aov']['value']), $kpis['aov'], $money($kpis['aov']['before']), $aovSeries, null],
        ['New customers', 'Accounts opened', number_format($kpis['customers']['value']), $kpis['customers'], number_format($kpis['customers']['before']), $series['customers'], $me->canRoute('admin.users.index') ? route('admin.users.index', ['role' => 'customer']) : null],
    ];
    array_push($cards,
        ['Visits', 'Visits to the shop, bots and your team left out', number_format($traffic['visits']['value']), $traffic['visits'], number_format($traffic['visits']['before']), $series['visits'], $report('website', 'visitor-report')],
        ['Conversion rate', 'Out of 100 visits, how many ordered', $traffic['conversion']['value'] . '%', $traffic['conversion'], $traffic['conversion']['before'] . '%', [], $report('website', 'conversion-rate')],
    );
    $pct = fn ($a, $b) => $b ? round($a / $b * 100, 1) : 0;
    $f = $traffic['funnel'];
    $funnel = [['Visited the shop', $f['visits']], ['Looked at a product', $f['product']], ['Added to cart', $f['cart']], ['Reached checkout', $f['checkout']], ['Ordered', $f['ordered']]];
    $canProducts = $me->canRoute('admin.products.index');
    $productList = fn (array $q = []) => $canProducts ? route('admin.products.index', $q) : null;
    $perWord = ['hour' => 'hour', 'day' => 'day', 'month' => 'month'][$data->chartUnit()];
    $pipeLabel = ['pending' => 'Pending', 'processing' => 'Confirmed', 'shipped' => 'Shipped', 'delivered' => 'Delivered', 'cancelled' => 'Cancelled', 'refunded' => 'Refunded'];
    $pipeColor = ['pending' => '#d97706', 'processing' => '#2563eb', 'shipped' => '#7c3aed', 'delivered' => '#059669', 'cancelled' => '#dc2626', 'refunded' => '#6b7280'];
    $pipeTotal = array_sum($pipeline);
@endphp

{{-- Greeting + period: one filter for everything on the page except "Needs attention" --}}
<div class="flex flex-wrap items-end justify-between gap-3 mb-5" x-data="{ custom: @js($data->range === 'custom') }">
    <div>
        <h1 class="a-title">{{ $hello }}, {{ explode(' ', $me->name)[0] }}</h1>
        <p class="a-sub"><b class="font-semibold" style="color: var(--a-ink)">{{ $data->label() }}</b> compared with {{ $data->prevLabel() }}</p>
    </div>
    <div class="ad-period">
        <div class="a-seg" role="group" aria-label="Period">
            @foreach(\App\Services\DashboardData::RANGES as $key => $label)
                @if($key === 'custom')
                    <button type="button" @click="custom = !custom" :aria-expanded="custom" @class(['is-on' => $data->range === 'custom'])>Custom</button>
                @else
                    <a href="{{ route('admin.dashboard', ['range' => $key]) }}" @class(['is-on' => $key === $data->range]) @if($key === $data->range) aria-current="true" @endif>{{ $label }}</a>
                @endif
            @endforeach
        </div>
        <form method="GET" action="{{ route('admin.dashboard') }}" class="ad-custom" x-show="custom" @if($data->range !== 'custom') x-cloak @endif>
            <input type="hidden" name="range" value="custom">
            <label>From <input type="date" name="from" required max="{{ site_now()->toDateString() }}" value="{{ $data->from->toDateString() }}"></label>
            <label>To <input type="date" name="to" required max="{{ site_now()->toDateString() }}" value="{{ $data->to->toDateString() }}"></label>
            <button type="submit" class="a-btn is-primary">Apply</button>
        </form>
    </div>
</div>

{{-- Live visitors right now — polls Admin → Live Visitors' summary every 10 s (paused while the tab is hidden) --}}
@if($me->canRoute('admin.live-visitors.index'))
<a href="{{ route('admin.live-visitors.index') }}" class="a-card ad-live mb-4"
   x-data="{
        count: null, checkout: 0, team: 0, today: null, byType: {}, top: [], timer: null,
        labels: { checkout: ['Checkout','💳'], cart: ['Cart','🛒'], product: ['Product','🧴'], search: ['Search','🔎'], category: ['Category','🗂️'], brand: ['Brand','🏷️'], shop: ['Shop','🛍️'], home: ['Home','🏠'], landing: ['Landing','🚀'], blog: ['Blog','📝'], account: ['Account','👤'], other: ['Other','📄'] },
        async load() {
            if (document.hidden) return;
            try {
                const r = await fetch('{{ route('admin.live-visitors.summary') }}', { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
                if (!r.ok) return;
                const d = await r.json();
                this.count = d.count; this.checkout = d.checkout; this.team = d.team; this.today = d.today; this.byType = d.byType; this.top = d.top;
            } catch (e) {}
        },
        init() {
            this.load();
            this.timer = setInterval(() => this.load(), 10000);
            const stop = () => { clearInterval(this.timer); document.removeEventListener('turbo:before-visit', stop); };
            document.addEventListener('turbo:before-visit', stop);
        },
        destroy() { clearInterval(this.timer); }
   }">
    <span class="relative flex h-2.5 w-2.5">
        <span class="animate-ping absolute inline-flex h-full w-full rounded-full" style="background:#4ade80; opacity:.75"></span>
        <span class="relative inline-flex rounded-full h-2.5 w-2.5" style="background:#22c55e"></span>
    </span>
    <span class="text-sm text-gray-600"><b x-text="count === null ? '…' : count">…</b> <span x-text="count === 1 ? 'person' : 'people'">people</span> on the site now<span x-show="team > 0" x-cloak x-text="' · plus ' + team + ' from your team, not counted'"></span><span x-show="today !== null" x-cloak x-text="' · ' + Number(today).toLocaleString('en-US') + ' visits today'"></span></span>
    <span class="flex flex-wrap gap-1.5 flex-1 min-w-0">
        <template x-for="(n, type) in byType" :key="type">
            <span class="ad-chip" x-text="(labels[type] || labels.other)[0] + ' ' + n"></span>
        </template>
    </span>
    <span class="hidden xl:flex items-center gap-1.5">
        <template x-for="p in top.slice(0, 2)" :key="p.url">
            <span class="ad-chip" :title="p.name + ' · ' + p.viewers + ' looking'">
                <img :src="p.image || ''" x-show="p.image" alt="" class="w-5 h-5 rounded object-contain" style="background:#fff">
                <span class="truncate" style="max-width: 9rem;" x-text="p.name"></span>
            </span>
        </template>
    </span>
    <span x-show="checkout > 0" x-cloak class="a-pill is-good" x-text="checkout + ' at checkout'"></span>
    <span class="a-link">View all →</span>
</a>
@endif

{{-- Headline figures --}}
<div class="ad-kpis mb-4">
    @foreach($cards as [$label, $hint, $value, $k, $before, $line, $href])
        <{!! $href ? 'a href="' . e($href) . '"' : 'div' !!} class="a-card ad-kpi" title="{{ $hint }}">
            <span class="ad-kpi-l">{{ $label }}
                @if($k['change'] !== null)
                    <span class="a-pill {{ $k['change'] > 0 ? 'is-good' : ($k['change'] < 0 ? 'is-bad' : '') }}">{{ $k['change'] > 0 ? '▲' : ($k['change'] < 0 ? '▼' : '•') }} {{ number_format(abs($k['change']), abs($k['change']) >= 100 ? 0 : 1) }}%</span>
                @endif
            </span>
            <span class="ad-kpi-v">{{ $value }}</span>
            <span class="ad-kpi-n">{{ $before }} before that</span>
            @if(count(array_filter($line, fn ($v) => $v !== null)) > 1)
            @php $p = $spark(array_filter($line, fn ($v) => $v !== null)); @endphp
            <svg class="ad-spark" viewBox="0 0 100 30" preserveAspectRatio="none" aria-hidden="true">
                <polygon points="0,30 {{ $p }} 100,30" fill="currentColor" opacity=".1"/>
                <polyline points="{{ $p }}" fill="none" stroke="currentColor" stroke-width="2" vector-effect="non-scaling-stroke" stroke-linejoin="round" stroke-linecap="round"/>
            </svg>
            @endif
        </{{ $href ? 'a' : 'div' }}>
    @endforeach
</div>

{{-- The shop itself, as it is now --}}
@if($canProducts)
@php
    $shop = [
        ['Total products', number_format($store['total']), number_format($store['live']) . ' on sale in the shop' . ($store['total'] - $store['live'] ? ', ' . number_format($store['total'] - $store['live']) . ' hidden' : ''), $productList()],
        ['Sold this period', number_format($store['sold']) . ' of ' . number_format($store['live']), 'products with at least one sale', $report('products', 'slow-selling')],
        ['Units in stock', number_format($store['units']), 'worth ' . $money($store['value']) . ' at selling price', $report('inventory', 'current-stock')],
        ['Out of stock', number_format($store['out']), 'and ' . number_format($store['low']) . ' running low', $productList(['stock_status' => 'out'])],
        ['Added this month', number_format($store['fresh']), $store['pending'] ? number_format($store['pending']) . ' waiting for approval' : 'in ' . $store['categories'] . ' categories, ' . $store['brands'] . ' brands', $productList()],
    ];
@endphp
<div class="a-card ad-totals ad-shop mb-4">
    @foreach($shop as [$label, $value, $note, $url])
        <{!! $url ? 'a href="' . e($url) . '"' : 'div' !!} class="ad-total"><span>{{ $label }}</span><b>{{ $value }}</b><small>{{ $note }}</small></{{ $url ? 'a' : 'div' }}>
    @endforeach
</div>
@endif

<div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-4">
    {{-- Sales / orders per day --}}
    <div class="a-card lg:col-span-2 flex flex-col" x-data="{ m: 'sales' }">
        <div class="a-card-h">
            <div>
                <h2 x-text="{ sales: 'Sales', revenue: 'Revenue', orders: 'Orders', units: 'Products sold', visits: 'Visits' }[m] + ' per {{ $perWord }}'">Sales per {{ $perWord }}</h2>
                <p x-text="m === 'visits' ? 'Bots and your team are left out' : 'Cancelled and refunded orders are left out'">Cancelled and refunded orders are left out</p>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <span class="hidden sm:inline-flex items-center gap-3 text-xs font-medium text-gray-600">
                    <span class="inline-flex items-center gap-1.5"><i style="width:1rem;height:2px;border-radius:2px;background:var(--a-brand)"></i>This period</span>
                    <span class="inline-flex items-center gap-1.5"><i style="width:1rem;border-top:2px dashed var(--a-mute)"></i>Before</span>
                </span>
                <div class="a-seg">
                    @foreach(['sales' => 'Sales', 'revenue' => 'Revenue', 'orders' => 'Orders', 'units' => 'Units', 'visits' => 'Visits'] as $m => $label)
                        <button type="button" :class="m === '{{ $m }}' && 'is-on'" @click="m = '{{ $m }}'; $dispatch('dash-metric', m)">{{ $label }}</button>
                    @endforeach
                </div>
            </div>
        </div>
        <div class="px-3 mb-4 mt-2 relative flex-1" style="min-height: 18rem;"><canvas style="position:absolute;inset:0 .75rem;width:calc(100% - 1.5rem);height:100%" id="dash-chart" role="img" aria-label="Sales, revenue, orders and units per {{ $perWord }}, {{ $data->label() }}, compared with {{ $data->prevLabel() }}"></canvas></div>
    </div>

    {{-- Waiting for somebody --}}
    <div class="a-card">
        <div class="a-card-h"><div><h2>Needs attention</h2><p>Right now, whatever the dates above</p></div>@if($todo)<span class="a-pill is-warn">{{ count($todo) }}</span>@endif</div>
        <div class="ad-todo px-3 pb-3 pt-1">
            @forelse($todo as $t)
                <a href="{{ $t['url'] }}">
                    <i class="is-{{ $t['tone'] }}"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="{{ $t['icon'] }}"/></svg></i>
                    <span>{{ $t['label'] }}<small>{{ $t['hint'] }}</small></span>
                    <b>{{ number_format($t['count']) }}</b>
                </a>
            @empty
                <div class="text-center py-10">
                    <p class="font-semibold text-gray-800">Nothing is waiting</p>
                    <p class="text-sm text-gray-500">New orders, payments and stock problems show up here.</p>
                </div>
            @endforelse
        </div>
    </div>
</div>

{{-- From visit to order · where visitors come from · what sells by category --}}
<div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-4">
    <div class="a-card">
        <div class="a-card-h"><div><h2>From visit to order</h2><p>{{ $data->label() }}</p></div>@if($u = $report('website', 'conversion-rate'))<a href="{{ $u }}" class="a-link">Report →</a>@endif</div>
        <div class="px-5 pb-5 pt-1">
            @foreach($funnel as $i => [$label, $count])
                <div class="ad-step">
                    <span>{{ $label }}</span><b>{{ number_format($count) }}</b>
                    <em><u style="width: {{ $f['visits'] && $count ? max(1.5, $pct($count, $f['visits'])) : 0 }}%"></u></em>
                    <small>{{ $i ? $pct($count, $funnel[$i - 1][1]) . "% of the step before" : "All visits, 100%" }}</small>
                </div>
            @endforeach
        </div>
    </div>
    <div class="a-card">
        <div class="a-card-h"><div><h2>Where visitors come from</h2><p>Visits, and how many of them ordered</p></div>@if($u = $report('website', 'traffic-source'))<a href="{{ $u }}" class="a-link">Report →</a>@endif</div>
        <div class="px-5 pb-5 pt-1">
            @forelse($traffic['sources'] as $r)
                <div class="ad-step">
                    <span>{{ $r->source }}</span><b>{{ number_format($r->visits) }}</b>
                    <em><u style="width: {{ max(1.5, $pct($r->visits, $traffic['sources'][0]->visits)) }}%"></u></em>
                    <small>{{ number_format($r->ordered) }} ordered ({{ $pct($r->ordered, $r->visits) }}%)</small>
                </div>
            @empty
                <p class="text-sm text-gray-500 text-center py-8">No visits in this period.</p>
            @endforelse
        </div>
    </div>
    <div class="a-card">
        <div class="a-card-h"><div><h2>Sales by category</h2><p>Product sales before order discounts</p></div>@if($u = $report('sales', 'sales-by-category'))<a href="{{ $u }}" class="a-link">Report →</a>@endif</div>
        <div class="px-5 pb-5 pt-1">
            @forelse($categories as $r)
                <div class="ad-step">
                    <span>{{ $r->name }}</span><b>{{ $money($r->revenue) }}</b>
                    <em><u style="width: {{ max(1.5, $pct($r->revenue, $categories[0]->revenue)) }}%"></u></em>
                    <small>{{ number_format($r->units) }} units, {{ $r->share }}% of sales</small>
                </div>
            @empty
                <p class="text-sm text-gray-500 text-center py-8">Nothing sold in this period.</p>
            @endforelse
        </div>
    </div>
</div>

    <!-- Recent Orders — live: tabs, one-tap next step, quick view, refreshes every 45s -->
    <style>
        .do-tabs { display: flex; gap: .35rem; overflow-x: auto; scrollbar-width: none; padding: .75rem 1.25rem; border-bottom: 1px solid #f1f5f9; }
        .do-tabs::-webkit-scrollbar { display: none; }
        .do-tab { flex-shrink: 0; display: inline-flex; align-items: center; gap: .35rem; padding: .35rem .75rem; border-radius: 999px; font-size: .8rem; font-weight: 600; color: #4b5563; background: #f8fafc; border: 1px solid #eef2f7; white-space: nowrap; }
        .do-tab:hover { border-color: var(--a-brand); }
        .do-tab.is-on { background: var(--a-tint-2); border-color: transparent; color: var(--ink-brand); }
        .do-tab i { font-style: normal; font-size: .7rem; font-weight: 800; padding: 0 .4rem; border-radius: 999px; background: #fff; color: #111827; min-width: 1.2rem; text-align: center; }
        .do-tab i.is-hot { background: rgb(var(--brand-btn)); color: #fff; }
        .do-tab.is-on i { background: rgb(var(--brand-btn)); color: #fff; }
        .do-list { min-height: 12rem; }
        .do-row { display: grid; grid-template-columns: auto minmax(0, 1fr) auto auto; align-items: center; gap: .85rem; padding: .8rem 1.25rem; border-bottom: 1px solid #f8fafc; cursor: pointer; transition: background-color .15s; }
        .do-row:last-child { border-bottom: 0; }
        .do-row:hover { background: var(--a-soft); }
        .do-row.is-open { background: var(--a-tint); box-shadow: inset 3px 0 0 var(--a-brand); }
        .do-row.is-new { animation: doNew 2.5s ease-out; }
        @keyframes doNew { 0%, 40% { background: var(--a-tint-2); } 100% { background: transparent; } }
        .do-av { width: 2.4rem; height: 2.4rem; border-radius: 999px; color: #fff; font-weight: 800; font-size: .85rem; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; }
        .do-main { min-width: 0; }
        .do-name { display: flex; align-items: center; gap: .35rem; font-size: .9rem; font-weight: 700; color: #111827; min-width: 0; }
        .do-tag { flex-shrink: 0; font-size: .6rem; font-weight: 800; padding: .08rem .4rem; border-radius: 999px; letter-spacing: .03em; }
        .do-meta { font-size: .75rem; color: var(--a-mute); margin-top: .1rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .do-num { color: var(--ink-brand); font-weight: 700; }
        .do-thumbs { display: flex; margin-top: .35rem; }
        .do-thumbs img, .do-thumbs span { width: 1.5rem; height: 1.5rem; border-radius: .4rem; object-fit: cover; border: 2px solid #fff; background: #f3f4f6; margin-left: -.3rem; font-size: .6rem; font-weight: 700; color: #6b7280; display: inline-flex; align-items: center; justify-content: center; }
        .do-thumbs > :first-child { margin-left: 0; }
        .do-side { text-align: right; display: flex; flex-direction: column; align-items: flex-end; gap: .2rem; }
        .do-total { font-size: .95rem; font-weight: 800; color: #111827; }
        .do-pay { font-size: .7rem; color: #6b7280; display: inline-flex; align-items: center; gap: .3rem; white-space: nowrap; }
        .do-dot { width: .45rem; height: .45rem; border-radius: 999px; }
        .do-acts { display: flex; align-items: center; gap: .4rem; }
        .do-go { font-size: .75rem; font-weight: 700; padding: .4rem .7rem; border-radius: .65rem; background: rgb(var(--brand-btn)); color: #fff; white-space: nowrap; transition: background-color .15s; }
        .do-go:hover { background: rgb(var(--brand-btn-2)); }
        .do-go:disabled { opacity: .5; }
        .do-eye { width: 2rem; height: 2rem; border-radius: .65rem; display: inline-flex; align-items: center; justify-content: center; color: var(--ink-brand); background: var(--a-tint); }
        .do-eye:hover { background: var(--a-tint-2); }
        .do-empty { text-align: center; padding: 2.5rem 1rem; }
        .do-live { display: inline-flex; align-items: center; gap: .35rem; font-size: .7rem; font-weight: 700; color: #059669; background: #ecfdf5; padding: .15rem .55rem; border-radius: 999px; }
        .do-live b { width: .45rem; height: .45rem; border-radius: 999px; background: #10b981; animation: doPulse 1.6s infinite; }
        @keyframes doPulse { 0% { box-shadow: 0 0 0 0 rgba(16,185,129,.5); } 70% { box-shadow: 0 0 0 6px rgba(16,185,129,0); } 100% { box-shadow: 0 0 0 0 rgba(16,185,129,0); } }
        .dark .do-tab { background: var(--a-soft); border-color: var(--a-line); color: #d1d5db; }
        .dark .do-tab.is-on { background: var(--a-tint-2); color: var(--ink-brand); }
        .dark .do-tab i:not(.is-hot) { background: var(--a-card); color: #e5e7eb; }
        .dark .do-tabs, .dark .do-row { border-color: var(--a-line); }
        .dark .do-name, .dark .do-total { color: #f9fafb; }
        .dark .do-thumbs img, .dark .do-thumbs span { border-color: #111827; background: #1f2937; }
        .dark .do-live { background: rgba(16,185,129,.12); color: #34d399; }
        .dark .do-pay { color: #9ca3af; }
        @media (max-width: 640px) {
            .do-row { grid-template-columns: auto minmax(0, 1fr) auto; grid-template-areas: "av main side" "av acts acts"; padding: .8rem 1rem; gap: .5rem .7rem; align-items: start; }
            .do-av { grid-area: av; width: 2.1rem; height: 2.1rem; }
            .do-main { grid-area: main; } .do-side { grid-area: side; } .do-acts { grid-area: acts; justify-content: flex-end; }
            .do-hide-s { display: none; }
            .do-tabs { padding: .65rem 1rem; }
        }
    </style>
    <script>
        window.dashOrders = function (cfg) {
            return withOrderDrawer(cfg, {
                tab: 'all', counts: cfg.counts, latest: cfg.latest, busy: null, refreshing: false, timer: null,
                init() {
                    const m = location.hash.match(/^#order-(\d+)$/);
                    if (m) this.show(+m[1]);
                    this.timer = setInterval(() => { if (document.visibilityState === 'visible' && !this.open) this.load(true); }, 45000);
                    this._onUpdate = () => this.load();
                    window.addEventListener('order-updated', this._onUpdate);
                },
                destroy() { clearInterval(this.timer); window.removeEventListener('order-updated', this._onUpdate); },
                async load(poll = false) {
                    if (this.refreshing) return;
                    this.refreshing = true;
                    try {
                        const since = poll ? this.latest : 0;
                        const r = await fetch(cfg.url + (cfg.url.includes('?') ? '&' : '?') + 'tab=' + this.tab + '&since=' + since, { headers: { Accept: 'application/json' } });
                        if (!r.ok) return;
                        const d = await r.json();
                        if (poll && d.latest > this.latest) {
                            const n = d.latest - this.latest;
                            ordersListToast(true, '🔔 ' + n + ' new order' + (n > 1 ? 's' : '') + ' just came in');
                        }
                        this.$refs.list.innerHTML = d.html;
                        this.ids = d.ids; this.counts = d.counts; this.latest = Math.max(this.latest, d.latest);
                    } finally { this.refreshing = false; }
                },
                pick(t) { if (t === this.tab) return; this.tab = t; this.load(); },
                rowClick(e, id) {
                    const hit = e.target.closest('a, button, input, select, label');
                    if (hit && e.currentTarget.contains(hit)) return;
                    this.show(id);
                },
                async advance(id, status) {
                    this.busy = id;
                    try {
                        const r = await fetch(cfg.statusUrl.replace('__ID__', id), { method: 'PATCH', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content }, body: JSON.stringify({ status }) });
                        if (!r.ok) throw new Error();
                        ordersListToast(true, '✓ Order moved to ' + ({ processing: 'Confirmed', shipped: 'Shipped', delivered: 'Delivered' })[status]);
                        await this.load();
                    } catch (e) { ordersListToast(false, 'Could not update — please try again.'); } finally { this.busy = null; }
                },
            });
        };
    </script>
    @include('admin.orders._quickview', ['part' => 'assets'])

<div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-4">
    <div class="lg:col-span-2 min-w-0"
         x-data="dashOrders(@js([
            'ids' => $recentOrders->pluck('id'),
            'counts' => $orderTabCounts,
            'latest' => (int) \App\Models\Order::max('id'),
            'url' => route('admin.dashboard.orders', $data->query()),
            'quickUrl' => route('admin.orders.quick', '__ID__'),
            'statusUrl' => route('admin.orders.status', '__ID__'),
         ]))" @keydown.window="key($event)" @keydown.escape.window="close()" @oq-open="show($event.detail)">
    <div class="a-card overflow-hidden">
        <div class="a-card-h">
            <div class="flex items-center gap-2.5">
                <h2>Recent orders</h2>
                <span class="do-live" title="Updates by itself every 45 seconds"><b></b>Live</span>
            </div>
            <a href="{{ $orderList() ?? route('admin.orders.index') }}" class="a-link">View all →</a>
        </div>
        <div class="do-tabs">
            @foreach(\App\Http\Controllers\Admin\DashboardController::ORDER_TABS as $key => $label)
                <button type="button" class="do-tab" :class="tab === '{{ $key }}' && 'is-on'" @click="pick('{{ $key }}')">
                    {{ $label }}
                    @if($key !== 'all')<i :class="{{ $key === 'pending' ? 'counts.pending > 0' : 'false' }} && 'is-hot'" x-text="counts['{{ $key }}']">{{ $orderTabCounts[$key] }}</i>@endif
                </button>
            @endforeach
        </div>
        <div class="do-list" x-ref="list" :class="refreshing && 'ob-loading'">
            @include('admin.dashboard._orders', ['orders' => $recentOrders, 'newSince' => 0])
        </div>
    </div>
        @include('admin.orders._quickview', ['part' => 'drawer'])
    </div>

    <div class="space-y-4 min-w-0">
        {{-- Where the period's orders are now --}}
        <div class="a-card">
            <div class="a-card-h"><div><h2>Order progress</h2><p>{{ number_format($pipeTotal) }} order{{ $pipeTotal === 1 ? '' : 's' }} placed, {{ $data->label() }}</p></div></div>
            <div class="px-3 pb-4 pt-1">
                @foreach($pipeline as $st => $n)
                    <a href="{{ route('admin.orders.index', ['status' => $st, 'range' => 'custom'] + $data->dates()) }}" class="ad-pipe">
                        <span>{{ $pipeLabel[$st] ?? ucfirst($st) }}</span>
                        <em><u style="width: {{ $pipeTotal && $n ? max(1.5, round($n / $pipeTotal * 100, 1)) : 0 }}%; background: {{ $pipeColor[$st] ?? '#6b7280' }}"></u></em>
                        <b>{{ number_format($n) }} <small>{{ $pipeTotal ? round($n / $pipeTotal * 100) : 0 }}%</small></b>
                    </a>
                @endforeach
            </div>
        </div>

        {{-- Best sellers of the period: how many units, in how many orders, for how much --}}
        <div class="a-card" x-data="{ by: 'units' }">
            <div class="a-card-h">
                <div><h2>Top selling products</h2><p>{{ $data->label() }}</p></div>
                <div class="a-seg" role="group" aria-label="Rank by">
                    <button type="button" :class="by === 'units' && 'is-on'" @click="by = 'units'">Units</button>
                    <button type="button" :class="by === 'revenue' && 'is-on'" @click="by = 'revenue'">Amount</button>
                </div>
            </div>
            @foreach($top as $by => $rows)
            <div class="px-3 pt-1" x-show="by === '{{ $by }}'" @if($by !== 'units') x-cloak @endif>
                @php $most = max(1, (float) $rows->max($by)); @endphp
                @forelse($rows as $rank => $item)
                    <a href="{{ $item->product ? route('admin.products.edit', $item->product) : '#' }}" class="flex items-center gap-3 p-2 rounded-xl hover:bg-gray-50 transition {{ $item->product ? '' : 'pointer-events-none' }}">
                        <span class="w-4 text-xs font-bold text-gray-500 text-center flex-shrink-0">{{ $rank + 1 }}</span>
                        <span class="w-10 h-10 rounded-lg overflow-hidden flex-shrink-0 flex items-center justify-center border border-gray-100" style="background:#fff">
                            @if($item->product?->image)<img src="{{ image_thumb($item->product->image, 96) }}" alt="" loading="lazy" class="w-full h-full object-contain">@endif
                        </span>
                        <span class="flex-1 min-w-0">
                            <span class="block text-sm font-medium text-gray-800 truncate" title="{{ $item->name }}">{{ $item->name }}</span>
                            <span class="block text-xs text-gray-500">in {{ number_format($item->orders) }} order{{ (int) $item->orders === 1 ? '' : 's' }}</span>
                            <span class="mt-1 block h-1 rounded-full overflow-hidden" style="background: var(--a-soft)"><span class="block h-full rounded-full" style="width: {{ max(4, round($item->$by / $most * 100)) }}%; background: var(--a-brand)"></span></span>
                        </span>
                        <span class="text-right flex-shrink-0"><span class="block text-sm font-bold text-gray-900">{{ number_format($item->units) }} sold</span><span class="block text-xs text-gray-500">{{ $money($item->revenue) }}</span></span>
                    </a>
                @empty
                    <p class="text-sm text-gray-500 text-center py-8">Nothing sold in this period.</p>
                @endforelse
            </div>
            @endforeach
            <p class="px-5 pb-4 pt-2">@if($bestUrl = $report('products', 'best-selling'))<a href="{{ $bestUrl }}" class="a-link">Every product sold →</a>@endif</p>
        </div>
    </div>
</div>

{{-- Money of the period's orders: received + to collect = Sales --}}
@php
    $strip = [
        ['Money received', $money($period['received']['amount']), number_format($period['received']['orders']) . ' paid orders', $orderList(['payment_status' => 'paid'])],
        ['Still to collect', $money($period['to_collect']['amount']), number_format($period['to_collect']['orders']) . ' unpaid orders', null],
        ['Cancelled / refunded', $money($period['lost']['amount']), number_format($period['lost']['orders']) . ' orders, not in Sales', $orderList(['status' => 'cancelled,refunded'])],
        ['Discounts given', $money($period['discount']['amount']), 'Already taken off', $report('sales', 'discount-sales')],
        ['Delivery charged', $money($period['delivery']['amount']), 'Part of Sales, not Revenue', $report('delivery', 'shipping-cost')],
    ];
@endphp
<h2 class="text-xs font-semibold text-gray-500 mb-2">Money from the orders of {{ $data->label() }}</h2>
<div class="a-card ad-totals">
    @foreach($strip as [$label, $value, $note, $url])
        <{!! $url ? 'a href="' . e($url) . '"' : 'div' !!} class="ad-total"><b>{{ $value }}</b><span>{{ $label }}<small>{{ $note }}</small></span></{{ $url ? 'a' : 'div' }}>
    @endforeach
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var el = document.getElementById('dash-chart');
    if (!el || !window.Chart) return;
    var data = @json($series);
    // read when drawing, so a theme or brand change is picked up on the next redraw
    var css = function (name) { return getComputedStyle(document.body).getPropertyValue(name).trim(); };
    var brand = function (a) { return 'rgb(' + css('--brand-' + (document.documentElement.classList.contains('dark') ? 500 : 600)) + ' / ' + a + ')'; };
    var metric = 'sales';
    var cash = function () { return metric === 'sales' || metric === 'revenue'; };
    var fmt = function (v) { return (cash() ? '৳' : '') + Math.round(v).toLocaleString('en-US'); };
    var short = function (v) { return (cash() ? '৳' : '') + (v >= 1e6 ? (v / 1e6).toFixed(1) + 'M' : v >= 1000 ? Math.round(v / 100) / 10 + 'k' : v); };
    var chart = new Chart(el, {
        type: 'line',
        data: { labels: data.labels, datasets: [
            { label: 'This period', data: data.sales, borderColor: function () { return brand(1); }, pointHoverBackgroundColor: function () { return brand(1); },
              backgroundColor: function (c) { var a = c.chart.chartArea; if (!a) return 'transparent'; var g = c.chart.ctx.createLinearGradient(0, a.top, 0, a.bottom); g.addColorStop(0, brand(.2)); g.addColorStop(1, brand(0)); return g; },
              fill: true, borderWidth: 2, tension: .3, cubicInterpolationMode: 'monotone', pointRadius: data.labels.length < 3 ? 4 : 0, pointHoverRadius: 5, pointHoverBorderWidth: 2, pointHoverBorderColor: function () { return css('--a-card'); } },
            { label: 'Before', data: data.sales_before, borderColor: function () { return css('--a-mute'); }, borderWidth: 1.5, borderDash: [4, 4], tension: .3, cubicInterpolationMode: 'monotone', pointRadius: 0, pointHoverRadius: 4, pointHoverBackgroundColor: function () { return css('--a-mute'); } }
        ] },
        options: {
            responsive: true, maintainAspectRatio: false, interaction: { mode: 'index', intersect: false }, animation: { duration: 350 },
            plugins: { legend: { display: false }, tooltip: { padding: 10, cornerRadius: 10, displayColors: true, boxWidth: 8, boxHeight: 8, usePointStyle: true, callbacks: { label: function (c) { return ' ' + c.dataset.label + ': ' + fmt(c.parsed.y); } } } },
            scales: {
                x: { grid: { display: false }, border: { display: false }, ticks: { maxRotation: 0, autoSkip: true, maxTicksLimit: 8, font: { size: 11 } } },
                y: { beginAtZero: true, border: { display: false }, grid: { color: function () { return css('--a-line'); } }, ticks: { maxTicksLimit: 5, precision: 0, font: { size: 11 }, callback: short } }
            }
        }
    });
    el.closest('[x-data]').addEventListener('dash-metric', function (e) {
        metric = e.detail;
        chart.data.datasets[0].data = data[metric];
        chart.data.datasets[1].data = data[metric + '_before'];
        chart.update();
    });
});
</script>
@endsection
