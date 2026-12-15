{{-- Clean header, phones (< md). Two parts:
       $part = 'top'  — inside <header>, pinned: logo · theme · (search) · menu
       $part = 'rows' — right under <header>, scrolls away: full-width search · "Deliver to"
                        strip · quick tabs · category tabs (product/cart pages: the strip only;
                        checkout: nothing — the area is picked in the form there). Once scrolled past, the pinned search bar
                        (partials/storefront/mobile-scroll-search) takes over.
     The tab rows only show where they help (home and product listings); on a product page, cart
     and checkout the screen belongs to the product / the order. --}}
@php
    $part ??= 'rows';
    $chmFocus = request()->routeIs('products.show', 'cart.index', 'checkout.index');
    $chmTabs = request()->routeIs('home', 'shop.*', 'categories.index', 'brands.index', 'flash-sale.show');
@endphp

@if($part === 'top')
<style>
    @media (max-width: 767px) {
        /* flat white bar instead of the floating capsule */
        header.chx-header { background: #fff; -webkit-backdrop-filter: none; backdrop-filter: none; box-shadow: 0 1px 0 #eef2f6; }
        .dark header.chx-header { background: #111827; box-shadow: 0 1px 0 #1f2937; }
    }
    /* Top bar: the logo owns the left side (the "Delivery to" picker moved to its own strip
       under the search bar, so nothing competes with it any more); round, equal-size action
       buttons on the right. */
    .chm-top { display: flex; align-items: center; gap: .6rem; height: 4rem; padding: 0 .85rem; }
    @media (min-width: 480px) { .chm-top { height: 4.5rem; padding: 0 1.1rem; } }
    .chm-top > a { flex-shrink: 0; min-width: 0; }
    .chm-top .mv-logo-m { max-width: clamp(130px, 46vw, 240px); }
    @media (min-width: 768px) { .chm-top, .chm-rows { display: none !important; } }
    .chm-acts { margin-left: auto; display: flex; align-items: center; gap: .45rem; flex-shrink: 0; }
    .chm-btn { position: relative; width: 2.5rem; height: 2.5rem; border-radius: 999px; display: flex; align-items: center; justify-content: center;
        color: #334155; background: #f4f6fa; box-shadow: inset 0 0 0 1px #e7ebf1; transition: transform .15s, background .2s, box-shadow .2s; }
    .chm-btn:active { transform: scale(.9); }
    .dark .chm-btn { color: #e5e7eb; background: #1f2937; box-shadow: inset 0 0 0 1px #2b3646; }
    /* theme: a moon in light mode, a sun in dark mode — drawn from html.dark, so it's right before Alpine boots */
    .chm-theme-btn .i-sun { display: none; color: #f59e0b; }
    .chm-theme-btn .i-moon { color: #6366f1; }
    .dark .chm-theme-btn .i-sun { display: block; }
    .dark .chm-theme-btn .i-moon { display: none; }
    .chm-menu { color: #fff; background: linear-gradient(145deg, #1e293b, #0f172a); box-shadow: 0 8px 18px -8px rgba(15, 23, 42, .65); }
    .dark .chm-menu { color: #0f172a; background: linear-gradient(145deg, #fff, #e5e7eb); box-shadow: 0 8px 18px -8px rgba(0, 0, 0, .7); }

    /* "Deliver to" strip — under the search bar, the full width to itself */
    .chm-deliver { position: relative; display: flex; align-items: center; justify-content: space-between; gap: .5rem;
        margin: .15rem .75rem .45rem; padding: .25rem .3rem .25rem .25rem; border-radius: .9rem;
        background: linear-gradient(90deg, rgb(var(--brand-50)), rgb(var(--brand-50) / .35)); box-shadow: inset 0 0 0 1px rgb(var(--brand-100)); }
    .dark .chm-deliver { background: linear-gradient(90deg, rgb(var(--brand-600) / .16), rgb(var(--brand-600) / .05)); box-shadow: inset 0 0 0 1px rgb(var(--brand-600) / .25); }
    .chm-deliver:first-child { margin-top: .6rem; } /* product/cart pages: no search bar above it */
    .chm-deliver .chx-drop { position: static; min-width: 0; }
    .chm-deliver .chx-area-btn { min-width: 0; max-width: 100%; padding: .1rem .4rem .1rem .1rem; gap: .5rem; border-radius: .7rem; background: none; }
    .chm-deliver .chx-area-btn svg { width: 1.9rem; height: 1.9rem; padding: .38rem; flex-shrink: 0; border-radius: 999px; background: #fff; color: rgb(var(--brand-600));
        box-shadow: 0 2px 6px -2px rgb(var(--brand-600) / .35); }
    .dark .chm-deliver .chx-area-btn svg { background: #111827; color: rgb(var(--brand-300)); }
    .chm-deliver .chx-two { flex-direction: row; align-items: baseline; gap: .3rem; min-width: 0; overflow: hidden; }
    .chm-deliver .chx-area .chx-two small { display: inline; font-size: .72rem; white-space: nowrap; } /* beats header-clean's tablet rule that hides it */
    .chm-deliver .chx-two b { font-size: .82rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .chm-deliver .chx-two b i { font-size: .7rem; margin-left: .1rem; color: rgb(var(--brand-600)); }
    .chm-deliver .chx-menu { position: absolute; left: 0; right: 0; top: calc(100% + .35rem); min-width: 0; }
    .chm-cod { flex-shrink: 0; display: inline-flex; align-items: center; gap: .3rem; padding: .3rem .55rem; border-radius: 999px; font-size: .68rem; font-weight: 700;
        color: #047857; background: #fff; box-shadow: 0 1px 4px -1px rgba(4, 120, 87, .25), inset 0 0 0 1px #d1fae5; white-space: nowrap; }
    .dark .chm-cod { color: #6ee7b7; background: #052e24; box-shadow: inset 0 0 0 1px #065f46; }
    .chm-cod .s { display: none; }
    @media (max-width: 359px) { .chm-cod .l { display: none; } .chm-cod .s { display: inline; } .chm-deliver .chx-area .chx-two small { display: none; } }

    .chm-rows { display: flow-root; background: #fff; border-bottom: 1px solid #eef2f6; } /* flow-root: the strip's top margin stays inside the white */
    .dark .chm-rows { background: #111827; border-color: #1f2937; }
    .chm-search { padding: .5rem .75rem .35rem; }
    .chm-scroll { display: flex; overflow-x: auto; scrollbar-width: none; padding: 0 .4rem; -webkit-mask-image: linear-gradient(90deg, #000 88%, transparent); mask-image: linear-gradient(90deg, #000 88%, transparent); }
    .chm-scroll::-webkit-scrollbar { display: none; }
    .chm-scroll a { position: relative; flex-shrink: 0; white-space: nowrap; transition: color .15s; }
    .chm-scroll a::after { content: ''; position: absolute; left: .55rem; right: .55rem; bottom: 0; height: 2.5px; border-radius: 3px 3px 0 0; background: rgb(var(--brand-600)); transform: scaleX(0); transition: transform .25s ease; }
    .chm-scroll a.is-on::after { transform: scaleX(1); }
    .chm-quick { border-bottom: 1px solid #f1f5f9; }
    .dark .chm-quick { border-color: #1f2937; }
    .chm-quick a { display: inline-flex; align-items: center; gap: .35rem; padding: .6rem .55rem .65rem; font-size: .8rem; font-weight: 700; color: #475569; }
    .chm-quick a svg { color: #94a3b8; transition: color .15s; }
    .chm-quick a.is-on, .chm-quick a.is-on svg { color: rgb(var(--brand-700)); }
    .chm-cats a { padding: .65rem .55rem; font-size: .8rem; font-weight: 600; color: #334155; }
    .chm-cats a.is-on { color: rgb(var(--brand-700)); font-weight: 800; }
    .chm-cats .chm-all { color: rgb(var(--brand-700)); font-weight: 800; }
    .dark .chm-quick a, .dark .chm-cats a { color: #cbd5e1; }
    .dark .chm-quick a.is-on, .dark .chm-quick a.is-on svg, .dark .chm-cats a.is-on { color: rgb(var(--brand-300)); }
</style>
<div class="md:hidden chm-top">
    @include('partials.storefront.header-logo')
    <div class="chm-acts">
        <button type="button" class="chm-btn chm-theme-btn" @click="$store.theme.toggle()"
                :aria-label="$store.theme.dark ? 'Switch to light mode' : 'Switch to dark mode'" aria-label="Switch theme">
            <svg class="i-moon" width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"/></svg>
            <svg class="i-sun" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
        </button>
        @if($chmFocus)
            <button type="button" class="chm-btn" @click="mobileOpen = true; setTimeout(() => document.querySelector('[data-ss-drawer] input[type=search]')?.focus(), 60)" aria-label="Search">
                <svg width="21" height="21" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
            </button>
        @endif
        <button type="button" class="chm-btn chm-menu" @click="mobileOpen = !mobileOpen" aria-label="Toggle menu">
            <svg x-show="!mobileOpen" width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
            <svg x-show="mobileOpen" x-cloak width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
        </button>
    </div>
</div>
@else
@php
    $chmQuick = [
        ['Home', route('home'), request()->routeIs('home'), 'M3 12l9-8 9 8M5 10v10h5v-6h4v6h5V10'],
        ['Offers', route('shop.index', ['on_sale' => 1]), request()->boolean('on_sale'), 'M7 7h.01M7 3h5a2 2 0 011.41.59l7 7a2 2 0 010 2.82l-7 7a2 2 0 01-2.82 0l-7-7A2 2 0 013 12V7a4 4 0 014-4z'],
        ['New', route('shop.index', ['sort' => 'latest']), request('sort') === 'latest', 'M12 3l2.5 5.5L20 9l-4 4 1 6-5-3-5 3 1-6-4-4 5.5-.5z'],
        ['Best Sellers', route('shop.index', ['sort' => 'popular']), request('sort') === 'popular', 'M13 10V3L4 14h7v7l9-11h-7z'],
        ['Brands', route('brands.index'), request()->routeIs('brands.index', 'shop.brand'), 'M5 13l4 4L19 7'],
        ['Categories', route('categories.index'), request()->routeIs('categories.index'), 'M4 6h6v6H4zM14 6h6v6h-6zM4 16h6v4H4zM14 16h6v4h-6z'],
        ['Blog', setting('nav_blog_url') ?: route('blog.index'), request()->routeIs('blog.*'), 'M19 20H7a2 2 0 01-2-2V4a2 2 0 012-2h7l5 5v11a2 2 0 01-2 2zM9 13h6m-6 4h4'],
    ];
@endphp
@unless(request()->routeIs('checkout.index'))
<div class="md:hidden chm-rows">
    @unless($chmFocus)
        <div class="chm-search">@include('partials.storefront.smart-search', ['variant' => 'bar'])</div>
    @endunless
    @if(setting('shipping_method', 'zone') === 'zone')
        <div class="chm-deliver">
            @include('partials.storefront.header-area', ['compact' => true])
            <span class="chm-cod">
                <svg width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.6" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                <span class="l">Cash on Delivery</span><span class="s">COD</span>
            </span>
        </div>
    @endif
    @if($chmTabs && !$chmFocus)
        <nav class="chm-scroll chm-quick" aria-label="Shop">
            @foreach($chmQuick as [$label, $url, $on, $icon])
                <a href="{{ $url }}" @class(['is-on' => $on])>
                    <svg width="17" height="17" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="{{ $icon }}"/></svg>
                    {{ $label }}
                </a>
            @endforeach
        </nav>
        <nav class="chm-scroll chm-cats" aria-label="Categories">
            @foreach($navCategories as $navCat)
                <a href="{{ route('shop.category', $navCat->slug) }}" @class(['is-on' => request()->is('shop/category/' . $navCat->slug)])>{{ $navCat->name }}</a>
            @endforeach
            <a href="{{ route('shop.index') }}" class="chm-all">{{ t('header.all_products', 'All Products', [], 'header') }} →</a>
        </nav>
    @endif
</div>
@endunless
<script>
    // the current tab scrolled into view (a category far down the list would otherwise be off screen)
    // — after the first paint, when the sizes are already known and reading them costs nothing
    (window.mvAfterPaint || function (f) { f(); })(function () {
        document.querySelectorAll('.chm-scroll').forEach(function (row) {
            var on = row.querySelector('.is-on');
            if (on && on.offsetLeft + on.offsetWidth > row.clientWidth) row.scrollLeft = on.offsetLeft - row.clientWidth / 2 + on.offsetWidth / 2;
        });
    });
</script>
@endif
