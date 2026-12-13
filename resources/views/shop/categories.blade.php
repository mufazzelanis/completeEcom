@extends('layouts.app')
@section('title', 'All Categories – Shop Online in Bangladesh | ' . setting('site_name', 'ShopVista'))

{{-- All Categories. Two designs (Admin → Settings → Category Display):
       showcase — search box, quick-jump chips, photo-banner cards with their sub-categories (default)
       classic  — the earlier compact list
     $categories: App\Support\CategoryShowcase::forPage() — plain arrays, counts include
     sub-category products (the sub-category pills used to say "(0)"). --}}
@php
    $cpStyle = \App\Support\CategoryShowcase::pageStyle();
    $cpTotal = $categories->sum('total');
@endphp

@section('content')
<div class="max-w-7xl mx-auto px-4 py-6 md:py-8">
    <nav class="flex items-center gap-2 text-sm text-gray-500 dark:text-gray-400 mb-4" aria-label="Breadcrumb">
        <a href="{{ route('home') }}" class="hover:text-orange-700">Home</a>
        <span>/</span>
        <span class="text-gray-900 dark:text-gray-100 font-medium">Categories</span>
    </nav>

    @if($categories->isEmpty())
        <h1 class="text-xl md:text-2xl font-extrabold text-gray-900 dark:text-gray-100">All Categories</h1>
        <div class="text-center py-16 text-gray-400">No categories found.</div>

    @elseif($cpStyle === 'classic')
        <div class="mb-6">
            <h1 class="text-xl md:text-2xl font-extrabold text-gray-900 dark:text-gray-100">All Categories</h1>
            <p class="text-gray-400 text-sm mt-1">Browse every category and find what you need</p>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 items-start">
            @foreach($categories as $c)
                <div class="group/card bg-white dark:bg-gray-800 rounded-2xl border border-gray-100 dark:border-gray-700 shadow-sm hover:shadow-lg hover:-translate-y-0.5 transition-all duration-200 overflow-hidden">
                    <div class="h-1 bg-gradient-to-r from-orange-500 via-pink-500 to-orange-400"></div>
                    <div class="p-5">
                        <a href="{{ route('shop.category', $c['slug']) }}" class="flex items-center gap-4">
                            <div class="w-16 h-16 rounded-2xl flex items-center justify-center flex-shrink-0 overflow-hidden text-3xl dark:!bg-gray-700" style="background: color-mix(in srgb, {{ $c['color'] }} 14%, #fff)">
                                @if($c['image'])
                                    <img src="{{ image_thumb($c['image'], 200) }}" alt="{{ $c['name'] }}" loading="lazy" decoding="async" class="w-full h-full object-cover">
                                @else
                                    <span aria-hidden="true">{{ $c['icon'] }}</span>
                                @endif
                            </div>
                            <div class="min-w-0 flex-1">
                                <h2 class="font-bold text-gray-900 dark:text-gray-100 group-hover/card:text-orange-600 transition truncate">{{ $c['name'] }}</h2>
                                <p class="text-gray-400 text-xs mt-0.5">{{ number_format($c['total']) }} {{ Str::plural('product', $c['total']) }}</p>
                            </div>
                        </a>
                        @if(count($c['kids']))
                            <div class="flex flex-wrap gap-2 mt-4 pt-4 border-t border-gray-50 dark:border-gray-700/60">
                                @foreach($c['kids'] as $k)
                                    <a href="{{ route('shop.category', $k['slug']) }}" class="text-xs font-medium text-gray-600 dark:text-gray-300 bg-gray-50 dark:bg-gray-700/50 hover:bg-orange-50 hover:text-orange-600 px-3 py-1.5 rounded-full transition">
                                        {{ $k['name'] }}@if($k['total'] > 0) <span class="text-gray-400">({{ $k['total'] }})</span>@endif
                                    </a>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>

    @else
        <div x-data="{ q: '', all: @js($categories->map(fn ($c) => mb_strtolower($c['name'] . ' ' . collect($c['kids'])->pluck('name')->implode(' ')))->values()), matches(text) { return !this.q.trim() || text.includes(this.q.trim().toLowerCase()); }, get none() { return !!this.q.trim() && !this.all.some(t => this.matches(t)); } }">
            {{-- hero: title, totals, search --}}
            <header class="cp-hero">
                <div class="cp-hero-glow" aria-hidden="true"></div>
                <div class="relative">
                    <p class="cp-eyebrow">{{ $categories->count() }} categories · {{ number_format($cpTotal) }}+ products</p>
                    <h1 class="cp-title">All Categories</h1>
                    <p class="cp-sub">আপনার দরকারি পণ্যের ক্যাটাগরি খুঁজে নিন</p>
                    <label class="cp-search">
                        <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 11A6 6 0 115 11a6 6 0 0112 0z"/></svg>
                        <input type="search" x-model="q" placeholder="Find a category — e.g. vitamins, baby, sun care" aria-label="Find a category">
                        <button type="button" x-show="q" x-cloak @click="q = ''" aria-label="Clear">✕</button>
                    </label>
                </div>
            </header>

            {{-- quick jump --}}
            <nav class="cp-jump" aria-label="Jump to a category" x-show="!q" x-transition.opacity>
                @foreach($categories as $c)
                    <a href="#cat-{{ $c['slug'] }}" style="--c: {{ $c['color'] }}"><span aria-hidden="true">{{ $c['icon'] }}</span>{{ $c['name'] }}</a>
                @endforeach
            </nav>

            <div class="cp-grid">
                @foreach($categories as $i => $c)
                    @php
                        $kidNames = collect($c['kids'])->pluck('name')->implode(' ');
                        $search = mb_strtolower($c['name'] . ' ' . $kidNames);
                        $extra = max(0, count($c['kids']) - 6);
                    @endphp
                    <article id="cat-{{ $c['slug'] }}" class="cp-card" style="--c: {{ $c['color'] }}; --i: {{ $i % 6 }}"
                             x-data="{ more: false }" x-show="matches(@js($search))" x-transition.opacity.duration.200ms data-cp-card>
                        <a href="{{ route('shop.category', $c['slug']) }}" class="cp-banner">
                            <span class="cp-emoji" aria-hidden="true">{{ $c['icon'] }}</span>
                            @if($c['image'])<img src="{{ image_thumb($c['image'], 800) }}" srcset="{{ image_thumb($c['image'], 400) }} 400w, {{ image_thumb($c['image'], 800) }} 800w" sizes="(min-width: 1024px) 380px, (min-width: 640px) 48vw, 92vw" alt="" loading="lazy" decoding="async" onerror="this.remove()">@endif
                            <span class="cp-shade" aria-hidden="true"></span>
                            <span class="cp-head">
                                <h2>{{ $c['name'] }}</h2>
                                <small>{{ $c['total'] > 0 ? number_format($c['total']) . ' ' . Str::plural('product', $c['total']) : 'Coming soon' }}@if(count($c['kids'])) · {{ count($c['kids']) }} {{ Str::plural('type', count($c['kids'])) }}@endif</small>
                            </span>
                        </a>
                        <div class="cp-body">
                            @if(count($c['kids']))
                                <ul class="cp-kids">
                                    @foreach($c['kids'] as $j => $k)
                                        <li @if($j >= 6) x-show="more || q" x-cloak x-transition.opacity @endif>
                                            <a href="{{ route('shop.category', $k['slug']) }}" :class="q && @js(mb_strtolower($k['name'])).includes(q.trim().toLowerCase()) ? 'is-hit' : ''">
                                                <span>{{ $k['name'] }}</span>
                                                @if($k['total'] > 0)<em>{{ number_format($k['total']) }}</em>@endif
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                                @if($extra)
                                    <button type="button" class="cp-more" x-show="!q" @click="more = !more" :aria-expanded="more">
                                        <span x-text="more ? 'Show less' : '+{{ $extra }} more'">+{{ $extra }} more</span>
                                        <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24" :style="more && 'transform: rotate(180deg)'" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                    </button>
                                @endif
                            @else
                                <p class="cp-none">সব পণ্য এক পেজে — এখনই দেখুন</p>
                            @endif
                            <a href="{{ route('shop.category', $c['slug']) }}" class="cp-shop">
                                Shop {{ $c['name'] }}
                                <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M13 7l5 5m0 0l-5 5m5-5H6"/></svg>
                            </a>
                        </div>
                    </article>
                @endforeach
            </div>

            <div class="cp-empty" x-show="none" x-cloak>
                <p class="text-3xl mb-2" aria-hidden="true">🔍</p>
                <p class="font-bold text-gray-800 dark:text-gray-100">No category matches "<span x-text="q"></span>"</p>
                <a :href="'{{ route('shop.index') }}?search=' + encodeURIComponent(q)" class="cp-shop mt-3 inline-flex">Search all products instead →</a>
            </div>
        </div>
    @endif
</div>

@if($cpStyle === 'showcase' && $categories->isNotEmpty())
@push('head-styles')
<style data-turbo-track="dynamic">
    .cp-hero { position: relative; overflow: hidden; border-radius: 1.5rem; padding: 1.6rem 1.25rem 1.4rem; margin-bottom: 1rem; color: #fff;
        background: linear-gradient(135deg, rgb(var(--brand-600)), rgb(var(--brand-800, var(--brand-700))) 60%, rgb(var(--secondary-500) / .9)); }
    @media (min-width: 768px) { .cp-hero { padding: 2.4rem 2.4rem 2rem; } }
    .cp-hero-glow { position: absolute; inset: -40% -10% auto auto; width: 26rem; height: 26rem; border-radius: 50%; background: radial-gradient(circle, rgba(255, 255, 255, .18), transparent 65%); animation: cp-float 9s ease-in-out infinite alternate; }
    @keyframes cp-float { to { transform: translate(-3rem, 2.5rem) scale(1.1); } }
    .cp-eyebrow { display: inline-block; font-size: .72rem; font-weight: 700; padding: .25rem .7rem; border-radius: 999px; background: rgba(255, 255, 255, .16); box-shadow: inset 0 0 0 1px rgba(255, 255, 255, .25); }
    .cp-title { font-size: 1.7rem; font-weight: 900; line-height: 1.15; margin-top: .6rem; letter-spacing: -.01em; }
    @media (min-width: 768px) { .cp-title { font-size: 2.4rem; } }
    .cp-sub { font-size: .9rem; opacity: .9; margin-top: .25rem; }
    .cp-search { margin-top: 1.1rem; max-width: 34rem; display: flex; align-items: center; gap: .6rem; padding: 0 .5rem 0 1rem; height: 3rem; border-radius: 999px; background: #fff; color: #64748b; box-shadow: 0 14px 30px -12px rgba(2, 6, 23, .45); }
    .cp-search input { flex: 1; min-width: 0; border: 0; outline: 0; background: transparent; color: #0f172a; font-size: .92rem; box-shadow: none !important; }
    .cp-search input::-webkit-search-cancel-button { -webkit-appearance: none; display: none; }
    .cp-search button { width: 2rem; height: 2rem; border-radius: 999px; background: #f1f5f9; color: #475569; font-size: .8rem; }
    .dark .cp-search { background: #1f2937; color: #9ca3af; }
    .dark .cp-search input { color: #f3f4f6; }
    .dark .cp-search button { background: #374151; color: #e5e7eb; }

    .cp-jump { display: flex; gap: .5rem; overflow-x: auto; scrollbar-width: none; padding: .2rem 0 .8rem; margin-bottom: .4rem; }
    .cp-jump::-webkit-scrollbar { display: none; }
    .cp-jump a { flex-shrink: 0; display: inline-flex; align-items: center; gap: .35rem; padding: .4rem .8rem; border-radius: 999px; font-size: .78rem; font-weight: 700; color: #334155;
        background: color-mix(in srgb, var(--c) 8%, #fff); box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--c) 22%, transparent); transition: transform .2s, background .2s; }
    .cp-jump a:hover { transform: translateY(-2px); background: color-mix(in srgb, var(--c) 16%, #fff); }
    .dark .cp-jump a { color: #e5e7eb; background: color-mix(in srgb, var(--c) 14%, #1f2937); }

    .cp-grid { display: grid; grid-template-columns: 1fr; gap: 1rem; align-items: start; }
    @media (min-width: 640px) { .cp-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    @media (min-width: 1024px) { .cp-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 1.25rem; } }
    .cp-card { scroll-margin-top: 7rem; border-radius: 1.25rem; overflow: hidden; background: #fff; box-shadow: 0 1px 2px rgba(15, 23, 42, .05), inset 0 0 0 1px color-mix(in srgb, var(--c) 14%, #e5e7eb);
        transition: transform .3s ease, box-shadow .3s ease; }
    .cp-card:hover { transform: translateY(-4px); box-shadow: 0 22px 40px -24px var(--c), inset 0 0 0 1px color-mix(in srgb, var(--c) 35%, transparent); }
    .cp-card:target { box-shadow: 0 0 0 3px var(--c); animation: cp-pulse 1.2s ease 2; }
    @keyframes cp-pulse { 50% { box-shadow: 0 0 0 7px color-mix(in srgb, var(--c) 30%, transparent); } }
    .dark .cp-card { background: #1f2937; box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--c) 22%, #374151); }

    /* reveal as the shopper scrolls (JS adds .cp-hide to cards below the fold, removes it when they arrive) */
    .cp-card.cp-hide { opacity: 0; transform: translateY(22px); }
    .cp-card.cp-show { transition: opacity .55s ease, transform .6s cubic-bezier(.2, .8, .2, 1.1); transition-delay: calc(var(--i) % 3 * 80ms); }

    .cp-banner { position: relative; display: flex; align-items: flex-end; aspect-ratio: 16 / 7; overflow: hidden; isolation: isolate;
        background: linear-gradient(135deg, color-mix(in srgb, var(--c) 35%, #fff), color-mix(in srgb, var(--c) 80%, #0f172a)); }
    .cp-banner img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; z-index: -2; transition: transform .9s cubic-bezier(.2, .8, .2, 1); }
    .cp-card:hover .cp-banner img { transform: scale(1.08); }
    .cp-emoji { position: absolute; right: 1rem; top: .7rem; font-size: 3.2rem; z-index: -2; transform: rotate(-8deg); filter: drop-shadow(0 10px 14px rgba(0, 0, 0, .25)); transition: transform .5s ease; }
    .cp-card:hover .cp-emoji { transform: rotate(6deg) scale(1.12); }
    .cp-banner:has(img) .cp-emoji { visibility: hidden; }
    .cp-shade { position: absolute; inset: 0; z-index: -1; background: linear-gradient(to top, rgba(2, 6, 23, .8), rgba(2, 6, 23, .15) 60%, transparent); }
    .cp-head { padding: .85rem 1rem; color: #fff; min-width: 0; }
    .cp-head h2 { font-size: 1.1rem; font-weight: 900; line-height: 1.2; text-shadow: 0 2px 10px rgba(0, 0, 0, .35); }
    .cp-head small { display: block; font-size: .74rem; font-weight: 600; opacity: .9; margin-top: .1rem; }

    .cp-body { padding: .8rem 1rem 1rem; }
    .cp-kids { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .15rem .5rem; }
    .cp-kids a { display: flex; align-items: center; justify-content: space-between; gap: .4rem; padding: .42rem .55rem; border-radius: .6rem; font-size: .78rem; font-weight: 600; color: #334155; transition: background .15s, color .15s, padding .15s; }
    .cp-kids a span { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .cp-kids a em { font-style: normal; flex-shrink: 0; font-size: .65rem; font-weight: 800; padding: .05rem .4rem; border-radius: 999px; color: color-mix(in srgb, var(--c) 55%, #0f172a); background: color-mix(in srgb, var(--c) 12%, #fff); }
    .cp-kids a:hover, .cp-kids a.is-hit { background: color-mix(in srgb, var(--c) 9%, #fff); color: color-mix(in srgb, var(--c) 55%, #0f172a); padding-left: .75rem; }
    .dark .cp-kids a { color: #d1d5db; }
    .dark .cp-kids a em { color: #fff; background: color-mix(in srgb, var(--c) 35%, #1f2937); }
    .dark .cp-kids a:hover, .dark .cp-kids a.is-hit { background: color-mix(in srgb, var(--c) 16%, #1f2937); color: #fff; }
    .cp-more { margin-top: .35rem; display: inline-flex; align-items: center; gap: .25rem; font-size: .75rem; font-weight: 800; color: color-mix(in srgb, var(--c) 55%, #0f172a); padding: .3rem .55rem; border-radius: .5rem; }
    .cp-more:hover { background: color-mix(in srgb, var(--c) 9%, #fff); }
    .cp-more svg { transition: transform .25s; }
    .dark .cp-more { color: color-mix(in srgb, var(--c) 70%, #fff); }
    .cp-none { font-size: .8rem; color: #64748b; padding: .2rem 0 .1rem; }
    .cp-shop { margin-top: .75rem; display: flex; align-items: center; justify-content: center; gap: .4rem; width: 100%; padding: .6rem .9rem; border-radius: .85rem; font-size: .82rem; font-weight: 800;
        color: color-mix(in srgb, var(--c, rgb(var(--brand-600))) 55%, #0f172a); background: color-mix(in srgb, var(--c, rgb(var(--brand-600))) 9%, #fff); transition: background .2s, gap .2s, color .2s; }
    .cp-shop:hover { gap: .7rem; background: color-mix(in srgb, var(--c, rgb(var(--brand-600))) 55%, #0f172a); color: #fff; }
    .dark .cp-shop { color: #fff; background: color-mix(in srgb, var(--c, rgb(var(--brand-600))) 25%, #1f2937); }
    .cp-empty { text-align: center; padding: 3rem 1rem; }
    .cp-empty .cp-shop { width: auto; }

    @media (prefers-reduced-motion: reduce) {
        .cp-card.cp-hide { opacity: 1; transform: none; }
        .cp-hero-glow, .cp-card, .cp-card *, .cp-card:target { animation: none !important; transition: none !important; }
    }
</style>
@endpush
<script>
(function () {
    if (!('IntersectionObserver' in window) || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    var cards = document.querySelectorAll('[data-cp-card]');
    var io = new IntersectionObserver(function (entries) {
        entries.forEach(function (e) {
            var card = e.target, hidden = card.classList.contains('cp-hide');
            // the first report says where each card is: only the ones below the screen are hidden
            if (!hidden && e.boundingClientRect.top >= innerHeight) { card.classList.add('cp-hide'); return; }
            if (hidden && !e.isIntersecting) return;
            if (hidden) { card.classList.add('cp-show'); card.classList.remove('cp-hide'); }
            io.unobserve(card);
        });
    }, { rootMargin: '0px 0px -8% 0px' });
    cards.forEach(function (card) { io.observe(card); });
})();
</script>
@endif
@endsection
