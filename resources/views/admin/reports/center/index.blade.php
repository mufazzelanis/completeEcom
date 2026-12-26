@extends('layouts.admin')
@section('title', 'Report Center')

@php
    use App\Reports\Support\Fmt;
    $pct = fn ($a, $b) => $b > 0 ? round(($a - $b) / $b * 100, 1) : null;
    $cards = [
        ['Today\'s sales', $today->net, 'money', $pct($today->net, $yesterday->net), 'vs yesterday'],
        ['Today\'s orders', $today->orders, 'int', $pct($today->orders, $yesterday->orders), 'vs yesterday'],
        ['This month sales', $month->net, 'money', $pct($month->net, $lastMonth->net), 'vs same days last month'],
        ['This month gross profit', $month->profit, 'money', $pct($month->profit, $lastMonth->profit), 'vs same days last month'],
    ];
@endphp

@section('content')
<div class="space-y-5">
    @include('admin.reports.center._top')

    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-xl sm:text-2xl font-bold text-gray-900">Report Center</h1>
            <p class="text-sm text-gray-500">{{ array_sum(array_map(fn ($c) => count($c['reports']), $categories)) }} reports in {{ count($categories) }} groups · every figure follows one set of rules, so pages always agree.</p>
        </div>
        @if(auth()->user()->canRoute('admin.reports.rebuild'))
        <form method="POST" action="{{ route('admin.reports.rebuild') }}">
            @csrf
            <button type="submit" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-sm font-medium bg-white border border-gray-200 text-gray-700 hover:bg-gray-50" title="Recalculate the last 60 days of report data">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh data
            </button>
        </form>
        @endif
    </div>

    {{-- Headline --}}
    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3">
        @foreach($cards as [$label, $value, $format, $delta, $vs])
            <div class="bg-white rounded-2xl shadow-sm p-4 min-w-0">
                <p class="text-xs font-medium text-gray-500">{{ $label }}</p>
                <p class="mt-1 text-lg sm:text-2xl font-bold text-gray-900 tabular-nums">{{ Fmt::value($value, $format) }}</p>
                <p class="mt-1 text-xs">
                    @if($delta !== null)
                        <span @class(['font-semibold', 'text-green-600' => $delta >= 0, 'text-red-600' => $delta < 0])>{{ $delta >= 0 ? '▲' : '▼' }} {{ number_format(abs($delta), 1) }}%</span>
                    @endif
                    <span class="text-gray-400">{{ $vs }}</span>
                </p>
            </div>
        @endforeach
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        <div class="lg:col-span-2 bg-white rounded-2xl shadow-sm p-4">
            <div class="flex items-center justify-between mb-2">
                <h2 class="font-semibold text-gray-800 text-sm">Net sales · last 30 days</h2>
                @if(auth()->user()->hasPermission('reports.sales.daily-sales'))<a href="{{ route('admin.reports.show', ['sales', 'daily-sales']) }}" class="text-xs font-medium text-indigo-600 hover:underline">Daily Sales Report →</a>@endif
            </div>
            <div class="relative h-64">
                <canvas data-report-chart="{{ json_encode(['type' => 'line', 'labels' => $labels, 'format' => 'money', 'datasets' => [['label' => 'Net sales', 'data' => $values]]]) }}" role="img" aria-label="Net sales, last 30 days"></canvas>
            </div>
        </div>
        <div class="bg-white rounded-2xl shadow-sm p-4">
            <h2 class="font-semibold text-gray-800 text-sm mb-3">Needs attention</h2>
            @php
                $alerts = [
                    [$pending, 'orders waiting for confirmation', route('admin.reports.show', ['orders', 'pending-orders']), 'amber'],
                    [$toShip, 'confirmed orders to ship', route('admin.reports.show', ['orders', 'confirmed-orders']), 'blue'],
                    [$lowStock, 'products low on stock', route('admin.reports.show', ['products', 'low-stock']), 'orange'],
                    [$outStock, 'products out of stock', route('admin.reports.show', ['products', 'out-of-stock']), 'red'],
                ];
                $alerts = array_filter($alerts, fn ($a) => \App\Support\Access\Access::canUrl(auth()->user(), $a[2]));
            @endphp
            <ul class="space-y-2">
                @foreach($alerts as [$n, $text, $url, $color])
                    <li>
                        <a href="{{ $url }}" class="flex items-center gap-3 p-2.5 rounded-xl hover:bg-gray-50 transition">
                            <span @class(['min-w-[2.5rem] text-center px-2 py-1 rounded-lg text-sm font-bold tabular-nums',
                                'bg-amber-100 text-amber-700' => $color === 'amber', 'bg-blue-100 text-blue-700' => $color === 'blue',
                                'bg-orange-100 text-orange-700' => $color === 'orange', 'bg-red-100 text-red-700' => $color === 'red'])>{{ number_format($n) }}</span>
                            <span class="text-sm text-gray-700">{{ $text }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>

    {{-- Favourites (stored in this browser) --}}
    <div x-data="{ favs: [], all: @js(\App\Reports\ReportRegistry::index($categories)) }"
         x-init="const f = JSON.parse(localStorage.getItem('report-favs') || '[]'); favs = all.filter(r => f.includes(r.c + '/' + r.s));"
         x-show="favs.length" x-cloak class="bg-white rounded-2xl shadow-sm p-4">
        <h2 class="font-semibold text-gray-800 text-sm mb-3 flex items-center gap-1.5">
            <svg class="w-4 h-4 text-amber-400" fill="currentColor" viewBox="0 0 24 24"><path d="M11.48 3.5a.56.56 0 011.04 0l2.13 5.11a.56.56 0 00.47.35l5.52.44c.5.04.7.66.32.99l-4.2 3.6a.56.56 0 00-.18.56l1.28 5.38a.56.56 0 01-.84.61l-4.72-2.88a.56.56 0 00-.59 0l-4.72 2.88a.56.56 0 01-.84-.61l1.28-5.38a.56.56 0 00-.18-.56l-4.2-3.6a.56.56 0 01.32-.99l5.52-.44a.56.56 0 00.47-.35z"/></svg>
            Favourite reports
        </h2>
        <div class="flex flex-wrap gap-2">
            <template x-for="r in favs" :key="r.c + r.s">
                <a :href="r.u" class="px-3 py-1.5 rounded-full text-xs font-medium bg-indigo-50 text-indigo-700 hover:bg-indigo-100" x-text="r.t"></a>
            </template>
        </div>
    </div>

    {{-- All groups --}}
    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
        @foreach($categories as $slug => $c)
            <div class="bg-white rounded-2xl shadow-sm p-4 min-w-0">
                <a href="{{ route('admin.reports.category', $slug) }}" class="flex items-center gap-2.5 mb-3 group">
                    <span class="w-9 h-9 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $c['icon'] }}"/></svg>
                    </span>
                    <span class="min-w-0">
                        <span class="block font-semibold text-gray-800 group-hover:text-indigo-600">{{ $c['label'] }}</span>
                        <span class="block text-xs text-gray-400">{{ count($c['reports']) }} reports</span>
                    </span>
                </a>
                <ul class="space-y-0.5">
                    @foreach($c['reports'] as $r)
                        <li>
                            <a href="{{ route('admin.reports.show', [$slug, $r->slug]) }}" class="flex items-center justify-between gap-2 px-2 py-1.5 rounded-lg text-sm text-gray-600 hover:bg-gray-50 hover:text-indigo-600">
                                <span class="truncate">{{ $r->title }}</span>
                                <span class="text-[10px] uppercase tracking-wide text-gray-400 shrink-0">{{ $r->frequency }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </div>
</div>

@include('admin.reports.center._chart-script')
@endsection
