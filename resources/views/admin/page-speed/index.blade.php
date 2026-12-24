@extends('layouts.admin')
@section('title', 'Page Speed')

@section('content')
@php
    $grade = fn ($ms) => $ms === null ? ['—', '#6b7280', '#f3f4f6', 'ps-none'] : ($ms <= 200 ? ['Good', '#047857', '#ecfdf5', 'ps-good'] : ($ms <= 500 ? ['Needs improvement', '#b45309', '#fffbeb', 'ps-warn'] : ['Poor', '#b91c1c', '#fef2f2', 'ps-poor']));
    $types = ['home' => 'Homepage', 'product' => 'Product pages', 'category' => 'Category pages', 'brand' => 'Brand pages', 'shop' => 'Shop / search', 'collection' => 'Keyword pages', 'blog' => 'Blog', 'checkout' => 'Cart & checkout', 'other' => 'Other pages'];
@endphp
<style>
    .ps-none { color: #6b7280; } .ps-good { color: #047857; } .ps-warn { color: #b45309; } .ps-poor { color: #b91c1c; }
    html.dark .ps-none { color: #9ca3af; } html.dark .ps-good { color: #34d399; } html.dark .ps-warn { color: #fbbf24; } html.dark .ps-poor { color: #f87171; }
</style>
<div class="max-w-6xl">
    <div class="flex flex-wrap items-end justify-between gap-3 mb-5">
        <div>
            <h1 class="text-xl font-bold text-gray-900 dark:text-gray-100">⚡ Page Speed — real visitors</h1>
            <p class="text-sm text-gray-500 mt-1">How quickly the site answers a tap or key press (INP), measured on visitors' own phones. Google: good ≤ 200 ms. Search Console shows the same metric with a ~28-day delay.</p>
        </div>
        <form method="GET" class="flex gap-2">
            <select name="device" onchange="this.form.submit()" class="rounded-lg border-gray-300 text-sm dark:bg-gray-800 dark:border-gray-700">
                <option value="mobile" @selected($mobile)>📱 Mobile</option>
                <option value="desktop" @selected(! $mobile)>💻 Desktop</option>
            </select>
            <select name="days" onchange="this.form.submit()" class="rounded-lg border-gray-300 text-sm dark:bg-gray-800 dark:border-gray-700">
                @foreach([1 => 'Last 24 hours', 7 => 'Last 7 days', 28 => 'Last 28 days'] as $d => $l)<option value="{{ $d }}" @selected($days === $d)>{{ $l }}</option>@endforeach
            </select>
        </form>
    </div>

    @if(! $overall->views)
        <div class="bg-white dark:bg-gray-900 border border-gray-100 dark:border-gray-800 rounded-2xl p-8 text-center text-gray-500">
            No measurements yet. They arrive as visitors tap around the shop — check back in a few hours.
        </div>
    @else
        @php [$g, $c, $bg] = $grade($overall->p75); @endphp
        <div class="grid sm:grid-cols-4 gap-3 mb-5">
            <div class="rounded-2xl p-4" style="background: {{ $bg }}"><p class="text-xs font-semibold" style="color:#6b7280">INP (75th percentile)</p><p class="text-2xl font-extrabold" style="color: {{ $c }}">{{ $overall->p75 }} ms</p><p class="text-xs font-bold" style="color: {{ $c }}">{{ $g }}</p></div>
            <div class="rounded-2xl p-4 bg-white dark:bg-gray-900 border border-gray-100 dark:border-gray-800"><p class="text-xs font-semibold text-gray-500">Page views measured</p><p class="text-2xl font-extrabold text-gray-900 dark:text-gray-100">{{ number_format($overall->views) }}</p><p class="text-xs text-gray-500">{{ number_format($overall->slow) }} with a tap slower than 200 ms</p></div>
            <div class="rounded-2xl p-4 bg-white dark:bg-gray-900 border border-gray-100 dark:border-gray-800 sm:col-span-2">
                <p class="text-xs font-semibold text-gray-500 mb-1">Where the time goes (75th percentile)</p>
                <p class="text-sm text-gray-700 dark:text-gray-300"><b>{{ $overall->delay ?? '—' }} ms</b> waiting (page busy with other scripts) · <b>{{ $overall->processing ?? '—' }} ms</b> our tap handlers · <b>{{ $overall->presentation ?? '—' }} ms</b> drawing the next frame</p>
            </div>
        </div>

        <div class="bg-white dark:bg-gray-900 border border-gray-100 dark:border-gray-800 rounded-2xl overflow-hidden mb-5">
            <p class="px-5 py-3 font-bold text-gray-800 dark:text-gray-100 border-b border-gray-100 dark:border-gray-800">By page type</p>
            <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="text-xs text-gray-500 text-left"><tr><th class="px-5 py-2">Pages</th><th class="px-3 py-2 text-right">INP p75</th><th class="px-3 py-2 text-right">Views</th><th class="px-3 py-2 text-right">Waiting</th><th class="px-3 py-2 text-right">Handlers</th><th class="px-5 py-2 text-right">Drawing</th></tr></thead>
                <tbody>
                @foreach($byType as $type => $s)
                    @php [$g, $c, $bg, $cls] = $grade($s->p75); @endphp
                    <tr class="border-t border-gray-50 dark:border-gray-800"><td class="px-5 py-2">{{ $types[$type] ?? $type }}</td><td class="px-3 py-2 text-right font-bold {{ $cls }}">{{ $s->p75 }} ms</td><td class="px-3 py-2 text-right">{{ number_format($s->views) }}</td><td class="px-3 py-2 text-right">{{ $s->delay }} ms</td><td class="px-3 py-2 text-right">{{ $s->processing }} ms</td><td class="px-5 py-2 text-right">{{ $s->presentation }} ms</td></tr>
                @endforeach
                </tbody>
            </table>
            </div>
        </div>

        <div class="grid lg:grid-cols-2 gap-5">
            <div class="bg-white dark:bg-gray-900 border border-gray-100 dark:border-gray-800 rounded-2xl overflow-hidden">
                <p class="px-5 py-3 font-bold text-gray-800 dark:text-gray-100 border-b border-gray-100 dark:border-gray-800">Slow taps (over 200 ms) — on what</p>
                @forelse($targets as $t)
                    <div class="px-5 py-2 border-t border-gray-50 dark:border-gray-800 text-sm"><code class="text-xs break-all">{{ $t->target }}</code><p class="text-xs text-gray-500">{{ $t->count }}× · p75 {{ $t->p75 }} ms · {{ $t->event }} · e.g. {{ $t->path }}</p></div>
                @empty
                    <p class="px-5 py-4 text-sm text-gray-500">No slow taps in this period 🎉</p>
                @endforelse
            </div>
            <div class="bg-white dark:bg-gray-900 border border-gray-100 dark:border-gray-800 rounded-2xl overflow-hidden">
                <p class="px-5 py-3 font-bold text-gray-800 dark:text-gray-100 border-b border-gray-100 dark:border-gray-800">Scripts busy during slow taps</p>
                @forelse($scripts as $s)
                    <div class="px-5 py-2 border-t border-gray-50 dark:border-gray-800 text-sm"><code class="text-xs break-all">{{ $s->script }}</code><p class="text-xs text-gray-500">{{ $s->count }}×</p></div>
                @empty
                    <p class="px-5 py-4 text-sm text-gray-500">Nothing reported (Chrome on Android reports this; other browsers don't).</p>
                @endforelse
            </div>
        </div>
    @endif
</div>
@endsection
