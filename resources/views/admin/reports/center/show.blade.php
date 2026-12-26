@extends('layouts.admin')
@section('title', $def->title . ' · Reports')

@php
    use App\Reports\Support\Fmt;
    use App\Reports\Support\Filters;
    use App\Reports\ReportContext;
    $q = request()->query();
    $exportUrl = fn ($format) => route('admin.reports.export', [$def->category, $def->slug]) . '?' . http_build_query(array_merge($q, ['format' => $format]));
    $sortUrl = function ($key) use ($q, $sortKey, $sortDir) {
        $dir = ($sortKey === $key && $sortDir === 'desc') ? 'asc' : 'desc';
        return request()->url() . '?' . http_build_query(array_merge(\Illuminate\Support\Arr::except($q, ['page']), ['sort' => $key, 'dir' => $dir]));
    };
    $filterDefs = collect($def->filters)->mapWithKeys(fn ($k) => [$k => Filters::get($k)])->filter();
    $activeFilters = $filterDefs->keys()->filter(fn ($k) => $ctx->has($k))->count();
    $isNum = fn ($f) => in_array($f, ['int', 'num', 'money', 'pct', 'days', 'stars'], true);
@endphp

@section('content')
<div class="space-y-4">
    @include('admin.reports.center._top')

    {{-- Title --}}
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="text-xl sm:text-2xl font-bold text-gray-900">{{ $def->title }}</h1>
                @if($def->frequency)
                    <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-indigo-50 text-indigo-700">{{ $def->frequency }}</span>
                @endif
                <button type="button" x-data="{ k: @js($def->category . '/' . $def->slug), on: false }"
                        x-init="on = JSON.parse(localStorage.getItem('report-favs') || '[]').includes(k)"
                        @click="let f = JSON.parse(localStorage.getItem('report-favs') || '[]'); on = !on; f = on ? [...new Set([...f, k])] : f.filter(x => x !== k); localStorage.setItem('report-favs', JSON.stringify(f));"
                        :title="on ? 'Remove from favourites' : 'Add to favourites'" :aria-pressed="on.toString()"
                        class="p-1 rounded-lg hover:bg-gray-100 transition" aria-label="Favourite">
                    <svg class="w-5 h-5" :class="on ? 'text-amber-400' : 'text-gray-300'" :fill="on ? 'currentColor' : 'none'" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M11.48 3.5a.56.56 0 011.04 0l2.13 5.11a.56.56 0 00.47.35l5.52.44c.5.04.7.66.32.99l-4.2 3.6a.56.56 0 00-.18.56l1.28 5.38a.56.56 0 01-.84.61l-4.72-2.88a.56.56 0 00-.59 0l-4.72 2.88a.56.56 0 01-.84-.61l1.28-5.38a.56.56 0 00-.18-.56l-4.2-3.6a.56.56 0 01.32-.99l5.52-.44a.56.56 0 00.47-.35z"/></svg>
                </button>
            </div>
            <p class="text-sm text-gray-500 mt-0.5">{{ $def->purpose }}@if($def->dated) · <span class="font-medium text-gray-700">{{ $ctx->label() }}</span>@endif</p>
        </div>
        @if(auth()->user()->hasPermission('reports.export'))
        <div class="flex flex-wrap gap-2">
            <a href="{{ $exportUrl('csv') }}" data-turbo="false" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-sm font-medium bg-white border border-gray-200 text-gray-700 hover:bg-gray-50">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>CSV
            </a>
            <a href="{{ $exportUrl('xlsx') }}" data-turbo="false" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-sm font-medium bg-white border border-gray-200 text-gray-700 hover:bg-gray-50">
                <svg class="w-4 h-4 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>Excel
            </a>
            <a href="{{ $exportUrl('print') }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-sm font-medium bg-white border border-gray-200 text-gray-700 hover:bg-gray-50">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>Print / PDF
            </a>
        </div>
        @endif
    </div>

    {{-- This category's reports --}}
    <nav class="-mx-1 px-1 flex gap-1.5 overflow-x-auto scrollbar-hide pb-1" aria-label="{{ $cat['label'] }}">
        @foreach($cat['reports'] as $r)
            <a href="{{ route('admin.reports.show', [$def->category, $r->slug]) }}"
               @class(['shrink-0 px-3 py-1.5 rounded-full text-xs font-medium whitespace-nowrap transition',
                   'bg-indigo-600 text-white shadow-sm' => $r->slug === $def->slug,
                   'bg-white border border-gray-200 text-gray-600 hover:border-indigo-300 hover:text-indigo-600' => $r->slug !== $def->slug])
               @if($r->slug === $def->slug) aria-current="page" @endif>{{ $r->title }}</a>
        @endforeach
    </nav>

    {{-- Filters --}}
    <form method="GET" action="{{ request()->url() }}" class="bg-white rounded-2xl shadow-sm p-4"
          x-data="{ range: @js($ctx->preset), more: {{ $activeFilters ? 'true' : 'false' }} }">
        @if(request('sort'))<input type="hidden" name="sort" value="{{ request('sort') }}"><input type="hidden" name="dir" value="{{ request('dir') }}">@endif
        <div class="flex flex-wrap items-end gap-3">
            @if($def->dated)
                <label class="block">
                    <span class="block text-xs font-medium text-gray-500 mb-1">Date range</span>
                    <select name="range" x-model="range" class="border border-gray-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        @foreach(ReportContext::PRESETS as $k => $label)
                            <option value="{{ $k }}" @selected($ctx->preset === $k)>{{ $label }}</option>
                        @endforeach
                        <option value="custom" @selected($ctx->preset === 'custom')>Custom…</option>
                    </select>
                </label>
                <div x-show="range === 'custom'" x-cloak class="flex flex-wrap items-end gap-2">
                    <label class="block"><span class="block text-xs font-medium text-gray-500 mb-1">From</span>
                        <input type="date" name="from" :disabled="range !== 'custom'" value="{{ site_time($ctx->from)->toDateString() }}" class="border border-gray-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"></label>
                    <label class="block"><span class="block text-xs font-medium text-gray-500 mb-1">To</span>
                        <input type="date" name="to" :disabled="range !== 'custom'" value="{{ site_time($ctx->to)->toDateString() }}" class="border border-gray-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"></label>
                </div>
                @if($def->grouped)
                    <label class="block">
                        <span class="block text-xs font-medium text-gray-500 mb-1">Group by</span>
                        <select name="group" class="border border-gray-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
                            @foreach(ReportContext::GROUPS as $k => $label)
                                <option value="{{ $k }}" @selected($ctx->group === $k)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                <label class="inline-flex items-center gap-2 py-2 text-sm text-gray-700 cursor-pointer select-none">
                    <input type="checkbox" name="compare" value="1" @checked($ctx->compare) class="w-4 h-4 rounded text-indigo-600 focus:ring-indigo-500">
                    Compare with previous period
                </label>
            @endif
            @if($filterDefs->isNotEmpty())
                <button type="button" @click="more = !more" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-sm font-medium border border-gray-200 text-gray-700 hover:bg-gray-50">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/></svg>
                    Filters @if($activeFilters)<span class="px-1.5 rounded-full bg-indigo-600 text-white text-[11px]">{{ $activeFilters }}</span>@endif
                </button>
            @endif
            <div class="flex gap-2 ml-auto">
                <a href="{{ request()->url() }}" class="px-3 py-2 rounded-xl text-sm font-medium text-gray-600 hover:bg-gray-100">Reset</a>
                <button type="submit" class="px-4 py-2 rounded-xl text-sm font-semibold bg-indigo-600 text-white hover:bg-indigo-700">Apply</button>
            </div>
        </div>
        @if($filterDefs->isNotEmpty())
            <div x-show="more" x-cloak class="mt-3 pt-3 border-t border-gray-100 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                @foreach($filterDefs as $key => $f)
                    <label class="block min-w-0">
                        <span class="block text-xs font-medium text-gray-500 mb-1">{{ $f['label'] }}</span>
                        @if($f['type'] === 'select')
                            <select name="{{ $key }}" class="w-full border border-gray-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
                                <option value="">All</option>
                                @foreach($f['options'] ?? [] as $val => $lbl)
                                    <option value="{{ $val }}" @selected((string) request($key) === (string) $val)>{{ $lbl }}</option>
                                @endforeach
                            </select>
                        @else
                            <input type="{{ $f['type'] === 'number' ? 'number' : 'search' }}" name="{{ $key }}" value="{{ request($key) }}" placeholder="{{ $f['placeholder'] ?? '' }}"
                                   @if($f['type'] === 'number') min="0" step="any" @endif
                                   class="w-full border border-gray-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        @endif
                    </label>
                @endforeach
            </div>
        @endif
    </form>

    {{-- KPI cards --}}
    @if($kpis)
        <div class="grid grid-cols-2 md:grid-cols-3 {{ [2 => 'xl:grid-cols-2', 3 => 'xl:grid-cols-3', 4 => 'xl:grid-cols-4', 5 => 'xl:grid-cols-5', 6 => 'xl:grid-cols-6'][min(max(count($kpis), 2), 6)] }} gap-3">
            @foreach($kpis as $k)
                @php
                    $delta = $k['delta'] ?? null;
                    $better = $delta === null ? null : (($k['good'] ?? 'up') === 'up' ? $delta >= 0 : $delta <= 0);
                @endphp
                <div class="bg-white rounded-2xl shadow-sm p-4 min-w-0">
                    <p class="text-xs font-medium text-gray-500 truncate" title="{{ $k['label'] }}">{{ $k['label'] }}</p>
                    <p class="mt-1 text-lg sm:text-2xl font-bold text-gray-900 tabular-nums break-words">{{ ($k['format'] ?? 'int') === 'text' ? ($k['value'] ?: '—') : Fmt::value($k['value'], $k['format'] ?? 'int') }}</p>
                    @if(array_key_exists('prev', $k))
                        <p class="mt-1 text-xs flex flex-wrap items-center gap-1">
                            @if($delta !== null)
                                <span @class(['font-semibold', 'text-green-600' => $better, 'text-red-600' => ! $better])>{{ $delta >= 0 ? '▲' : '▼' }} {{ number_format(abs($delta), 1) }}%</span>
                            @endif
                            <span class="text-gray-400" title="{{ $ctx->prevLabel() }}">vs {{ Fmt::value($k['prev'], $k['format'] ?? 'int') }}</span>
                        </p>
                    @elseif(! empty($k['hint']))
                        <p class="mt-1 text-xs text-gray-400 truncate" title="{{ $k['hint'] }}">{{ $k['hint'] }}</p>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    {{-- Chart --}}
    @if($chart && collect($chart['datasets'] ?? [])->flatMap(fn ($d) => $d['data'] ?? [])->filter()->isNotEmpty())
        <div class="bg-white rounded-2xl shadow-sm p-4">
            <div class="relative {{ ($chart['type'] ?? '') === 'doughnut' ? 'h-72' : 'h-72 sm:h-80' }}">
                <canvas data-report-chart="{{ json_encode($chart) }}" aria-label="{{ $def->title }} chart" role="img"></canvas>
            </div>
        </div>
    @endif

    @if($def->note || $tableNote)
        <p class="text-xs text-gray-500 flex gap-1.5"><svg class="w-4 h-4 shrink-0 text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>{{ $tableNote ?? $def->note }}</p>
    @endif

    {{-- Table --}}
    @if($columns)
        @php $total = $rows instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator ? $rows->total() : count($rows); @endphp
        <div class="bg-white rounded-2xl shadow-sm overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 border-b border-gray-100">
                <p class="text-sm text-gray-600"><span class="font-semibold text-gray-900">{{ number_format($total) }}</span> {{ \Illuminate\Support\Str::plural('row', $total) }}</p>
                <form method="GET" action="{{ request()->url() }}" class="flex items-center gap-2 text-sm text-gray-500">
                    @foreach(\Illuminate\Support\Arr::except($q, ['per_page', 'page']) as $k => $v)
                        @if(is_scalar($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
                    @endforeach
                    <label for="per-page">Rows</label>
                    <select id="per-page" name="per_page" onchange="this.form.requestSubmit()" class="border border-gray-200 rounded-lg px-2 py-1 text-sm">
                        @foreach([25, 50, 100, 250] as $n)<option value="{{ $n }}" @selected((int) request('per_page', 25) === $n)>{{ $n }}</option>@endforeach
                    </select>
                </form>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                        <tr>
                            @foreach($columns as $key => $col)
                                <th scope="col" class="px-4 py-2.5 font-semibold whitespace-nowrap {{ $isNum($col['format']) ? 'text-right' : 'text-left' }}">
                                    @if($nosort)
                                        {{ $col['label'] }}
                                    @else
                                        <a href="{{ $sortUrl($key) }}" class="inline-flex items-center gap-1 hover:text-indigo-600 {{ $sortKey === $key ? 'text-indigo-600' : '' }}">
                                            {{ $col['label'] }}
                                            @if($sortKey === $key)<span aria-hidden="true">{{ $sortDir === 'asc' ? '↑' : '↓' }}</span>@endif
                                        </a>
                                    @endif
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($rows as $row)
                            @php $kind = data_get($row, 'kind'); @endphp
                            <tr @class(['hover:bg-gray-50/60', 'bg-indigo-50/40 font-semibold' => $kind === 'total', 'text-gray-400 italic' => $kind === 'info'])>
                                @foreach($columns as $key => $col)
                                    <td class="px-4 py-2.5 {{ $isNum($col['format']) ? 'text-right tabular-nums whitespace-nowrap' : 'text-gray-700' }} {{ $col['format'] === 'text' ? 'max-w-xs break-words' : '' }}">
                                        @include('admin.reports.center._cell', ['v' => data_get($row, $key), 'f' => $col['format'], 'row' => $row])
                                    </td>
                                @endforeach
                            </tr>
                        @empty
                            <tr><td colspan="{{ count($columns) }}" class="px-4 py-12 text-center text-gray-400">No data for this period and filters.</td></tr>
                        @endforelse
                    </tbody>
                    @if($totals && $total)
                        <tfoot class="bg-gray-50 border-t-2 border-gray-200 font-semibold text-gray-900">
                            <tr>
                                @foreach($columns as $key => $col)
                                    <td class="px-4 py-2.5 {{ $isNum($col['format']) ? 'text-right tabular-nums whitespace-nowrap' : '' }}">
                                        @if($loop->first && ! array_key_exists($key, $totals))
                                            Total
                                        @elseif(array_key_exists($key, $totals))
                                            {{ Fmt::value($totals[$key], $col['format'] === 'order' || $col['format'] === 'product' ? 'int' : $col['format']) }}
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
            @if($rows instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator && $rows->hasPages())
                <div class="px-4 py-3 border-t border-gray-100">{{ $rows->onEachSide(1)->links() }}</div>
            @endif
        </div>
    @endif
</div>

@include('admin.reports.center._chart-script')
@endsection
