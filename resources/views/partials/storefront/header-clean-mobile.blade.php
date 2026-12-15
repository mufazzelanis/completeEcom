{{-- Clean header, phones (< md). Two parts:
       $part = 'top'  — inside <header>, pinned: logo · "Delivery To" (not on checkout, where the
                        form picks the area) · theme · (search) · cart
       $part = 'rows' — right under <header>, scrolls away: full-width search · quick tabs ·
                        category tabs. Once scrolled past, the pinned search bar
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
    /* Top bar: logo · "Delivery To / Bangladesh ▾" · then theme · (search) · cart on the right.
       Every piece has a floor it can shrink to, so it fits a 320px phone without overlapping:
       the delivery label gives way first (name ends in "…", then just the pin). */
    .chm-top { display: flex; align-items: center; gap: .55rem; height: 4rem; padding: 0 .8rem; }
    @media (min-width: 480px) { .chm-top { height: 4.5rem; padding: 0 1.1rem; gap: .8rem; } }
    .chm-top > a { flex-shrink: 0; min-width: 0; }
    .chm-top .mv-logo-m { height: clamp(2.3rem, 10vw, 3.2rem); max-width: clamp(100px, 31vw, 200px); }
    @media (min-width: 768px) { .chm-top, .chm-rows { display: none !important; } }

    /* delivery: a hairline divider after the logo, pin + two lines, no box — like a label, not a button */
    .chm-top .chx-area { flex: 0 1 auto; min-width: 0; padding-left: .55rem; border-left: 1px solid #e5e9f0; }
    .dark .chm-top .chx-area { border-color: #2b3646; }
    .chm-top .chx-area-btn { max-width: 100%; min-width: 0; padding: .2rem .3rem .2rem 0; gap: .3rem; border-radius: .6rem; background: none; }
    .chm-top .chx-area-btn svg { width: 20px; height: 20px; flex-shrink: 0; color: rgb(var(--brand-600)); }
    .dark .chm-top .chx-area-btn svg { color: rgb(var(--brand-300)); }
    .chm-top .chx-two { min-width: 0; overflow: hidden; line-height: 1.2; }
    .chm-top .chx-area .chx-two small { display: block; font-size: .64rem; font-weight: 600; white-space: nowrap; } /* beats header-clean's tablet rule that hides it */
    .chm-top .chx-two b { display: block; font-size: .78rem; font-weight: 800; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .chm-top .chx-two b i { font-size: .62rem; margin-left: .1rem; color: rgb(var(--brand-600)); }
    /* phones under 400px: the ▾ goes (the whole label is still the button) so "Bangladesh" reads whole */
    @media (max-width: 399px) { .chm-top .chx-two b { font-size: .76rem; letter-spacing: -.01em; } .chm-top .chx-two b i { display: none; } }
    .chx-area--m .chx-menu { position: fixed; left: .75rem; right: .75rem; top: 3.9rem; min-width: 0; }
    @media (min-width: 480px) { .chx-area--m .chx-menu { top: 4.4rem; } }
    /* product / cart pages carry one more button (search): the delivery shows as just its pin on phones */
    @media (max-width: 419px) { .chm-top--focus .chx-two { display: none; } .chm-top--focus .chx-area-btn { padding-right: .1rem; } }

    .chm-acts { margin-left: auto; display: flex; align-items: center; gap: .4rem; flex-shrink: 0; }
    .chm-btn { position: relative; width: 2.4rem; height: 2.4rem; border-radius: 999px; display: flex; align-items: center; justify-content: center;
        color: #334155; background: #f4f6fa; box-shadow: inset 0 0 0 1px #e7ebf1; transition: transform .15s, background .2s, box-shadow .2s; }
    @media (min-width: 480px) { .chm-btn { width: 2.6rem; height: 2.6rem; } }
    /* the smallest phones (320–359px): slightly tighter everything, so "Bangladesh" still reads whole */
    @media (max-width: 359px) {
        .chm-top { gap: .4rem; padding: 0 .6rem; }
        .chm-top .mv-logo-m { max-width: 29vw; }
        .chm-top .chx-area { padding-left: .4rem; }
        .chm-acts { gap: .3rem; }
        .chm-btn { width: 2.2rem; height: 2.2rem; }
        .chm-btn svg { width: 18px; height: 18px; }
    }
    .chm-btn:active { transform: scale(.9); }
    .dark .chm-btn { color: #e5e7eb; background: #1f2937; box-shadow: inset 0 0 0 1px #2b3646; }
    /* theme: a moon in light mode, a sun in dark mode — drawn from html.dark, so it's right before Alpine boots */
    .chm-theme-btn .i-sun { display: none; color: #f59e0b; }
    .chm-theme-btn .i-moon { color: #6366f1; }
    .dark .chm-theme-btn .i-sun { display: block; }
    .dark .chm-theme-btn .i-moon { display: none; }
    /* cart: brand-tinted, with the live item count */
    .chm-cart { color: rgb(var(--brand-700)); background: rgb(var(--brand-50)); box-shadow: inset 0 0 0 1px rgb(var(--brand-100)); }
    .dark .chm-cart { color: rgb(var(--brand-300)); background: rgb(var(--brand-600) / .15); box-shadow: inset 0 0 0 1px rgb(var(--brand-600) / .3); }
    .chm-count { position: absolute; top: -.3rem; right: -.35rem; min-width: 1.15rem; height: 1.15rem; padding: 0 .28rem; border-radius: 999px;
        display: flex; align-items: center; justify-content: center; font-size: .64rem; font-weight: 800; line-height: 1;
        color: #fff; background: #ef4444; box-shadow: 0 0 0 2px #fff; }
    .dark .chm-count { box-shadow: 0 0 0 2px #111827; }
    .chm-count.hidden { display: none; }
    .chm-count.pop { animation: chm-pop .45s cubic-bezier(.34, 1.56, .64, 1); }
    @keyframes chm-pop { 0% { transform: scale(.4); } 100% { transform: scale(1); } }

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
<div @class(['md:hidden chm-top', 'chm-top--focus' => $chmFocus])>
    @include('partials.storefront.header-logo')
    @unless(request()->routeIs('checkout.index'))
        @include('partials.storefront.header-area', ['compact' => true])
    @endunless
    <div class="chm-acts">
        <button type="button" class="chm-btn chm-theme-btn" @click="$store.theme.toggle()"
                :aria-label="$store.theme.dark ? 'Switch to light mode' : 'Switch to dark mode'" aria-label="Switch theme">
            <svg class="i-moon" width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"/></svg>
            <svg class="i-sun" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
        </button>
        @if($chmFocus)
            <button type="button" class="chm-btn" @click="mobileOpen = true; setTimeout(() => document.querySelector('[data-ss-drawer] input[type=search]')?.focus(), 60)" aria-label="Search">
                <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
            </button>
        @endif
        @php $chmCart = \App\Support\StorefrontCache::cartCount(); @endphp
        <a href="{{ route('cart.index') }}" class="chm-btn chm-cart" aria-label="Cart">
            <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
            <span data-chm-count class="chm-count {{ $chmCart > 0 ? '' : 'hidden' }}">{{ $chmCart > 99 ? '99+' : $chmCart }}</span>
        </a>
    </div>
</div>
<script>
    // Every cart update on the site already rewrites the bottom tab bar's badge
    // (#bottom-nav-cart-count: add to cart, cart-fx.js, bought-together…), so the header's
    // copy simply follows it instead of every one of those places learning a third id.
    // (the bottom bar is rendered further down the page, so this waits until it exists)
    (function (go) { document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', go, { once: true }) : setTimeout(go, 0); })(function () {
        var src = document.getElementById('bottom-nav-cart-count'), dst = document.querySelector('[data-chm-count]');
        if (!src || !dst) return;
        new MutationObserver(function () {
            var n = src.textContent.trim(), hide = src.classList.contains('hidden');
            if (dst.textContent === n && dst.classList.contains('hidden') === hide) return;
            dst.textContent = n; dst.classList.toggle('hidden', hide);
            dst.classList.remove('pop'); void dst.offsetWidth; dst.classList.add('pop');
        }).observe(src, { childList: true, characterData: true, subtree: true, attributes: true, attributeFilter: ['class'] });
    });
</script>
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
@unless($chmFocus)
<div class="md:hidden chm-rows">
    <div class="chm-search">@include('partials.storefront.smart-search', ['variant' => 'bar'])</div>
    @if($chmTabs)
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
