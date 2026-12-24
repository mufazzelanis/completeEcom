{{-- "Clean" desktop header (Admin → Settings → Header → Layout: Clean). Phones keep the
     floating capsule + bottom tab bar; this is md: and up only.

       1. a thin strip: flash sale · quick tabs · Blog / Help / "Order by"  — scrolls away
       2. logo · "Delivery to" area picker · smart search · Account / Orders / Wishlist / Cart — stays
       3. category tabs with a sliding underline and a hover panel — stays

     The <header> is sticky with a negative top equal to strip 1's height, so strip 1 simply
     scrolls off and rows 2 + 3 stay pinned: no scroll listener, no layout jump.
     Light on purpose: no blur filter, server-rendered links (crawlable), the only fetched part is
     a category's sub-menu (on first hover, same nav.panel route the classic header uses). --}}
@php
    $chxFlash = \App\Support\StorefrontCache::remember('header_flash', function () {
        $sale = \App\Models\FlashSale::current();
        if (! $sale) {
            return false; // not null: a cached null counts as "not cached", so the query ran on every page
        }
        $pct = (int) $sale->products()->reorder()->where('discount_type', 'percent')->max('discount_value');

        return ['name' => $sale->name, 'url' => $sale->url, 'ends' => $sale->ends_at?->timestamp, 'pct' => $pct];
    });
    if ($chxFlash && $chxFlash['ends'] && $chxFlash['ends'] < now()->timestamp) {
        $chxFlash = null;
    }
    $chxZones = setting('shipping_method', 'zone') === 'zone';
    $chxCur = setting('currency_symbol', '৳');
    $chxDhaka = ['days' => setting('delivery_days_dhaka') ?: '1-3', 'fee' => (int) setting('dhaka_charge', 60)];
    $chxOut = ['days' => setting('delivery_days_outside') ?: '2-5', 'fee' => (int) setting('outside_dhaka_charge', 120)];
    $chxFree = setting('free_shipping_enabled', '0') === '1' ? (int) setting('free_shipping_min', 0) : 0;
    $chxWa = whatsapp_chat_url();
    $chxMessenger = setting('messenger_link');
    $chxPhone = $topbarPhone ?? setting('topbar_phone', '');
    $chxCart = \App\Support\StorefrontCache::cartCount();
    $chxTabs = [
        ['Home', route('home'), request()->routeIs('home')],
        ['Offers', route('shop.index', ['on_sale' => 1]), request()->routeIs('shop.index') && request()->boolean('on_sale')],
        ['New Arrivals', route('shop.index', ['sort' => 'latest']), request()->routeIs('shop.index') && request('sort') === 'latest'],
        ['Best Sellers', route('shop.index', ['sort' => 'popular']), request()->routeIs('shop.index') && request('sort') === 'popular'],
        ['Brands', route('brands.index'), request()->routeIs('brands.*', 'shop.brand')],
        ['Categories', route('categories.index'), request()->routeIs('categories.index')],
    ];
@endphp

<style>
    /* desktop: solid (no blur filter — cheaper to paint) and the thin strip scrolls away: the sticky
       header stops 2.5rem above the top, so only the logo/search row and the categories stay */
    @media (min-width: 768px) {
        header.chx-header { background: #fff; -webkit-backdrop-filter: none; backdrop-filter: none; box-shadow: 0 6px 20px -14px rgba(15, 23, 42, .25); }
        header.chx-header.sticky { top: -2.5rem; }
        .dark header.chx-header { background: #111827; }
    }
    .chx-in { max-width: 1200px; margin: 0 auto; padding: 0 1rem; }
    /* 1 strip */
    .chx-strip { height: 2.5rem; border-bottom: 1px solid #eef2f6; background: linear-gradient(90deg, rgb(var(--brand-50) / .7), #fff 40%, #fff 60%, rgb(var(--secondary-50) / .6)); }
    .dark .chx-strip { background: #0b1220; border-color: #1f2937; }
    .chx-strip-in { height: 100%; display: flex; align-items: center; gap: 1rem; font-size: .8rem; }
    .chx-flash { display: inline-flex; align-items: center; gap: .35rem; font-weight: 700; color: #0f172a; white-space: nowrap; }
    .chx-flash em { font-style: normal; font-weight: 600; color: rgb(var(--accent-600)); }
    .chx-flash:hover { color: rgb(var(--brand-700)); }
    .dark .chx-flash { color: #f3f4f6; }
    .dark .chx-flash em { color: rgb(var(--accent-400)); }
    .chx-bolt { display: inline-block; animation: chx-zap 2.4s ease-in-out infinite; }
    @keyframes chx-zap { 0%, 70%, 100% { transform: none; } 75% { transform: scale(1.35) rotate(-12deg); } 85% { transform: scale(1.1) rotate(8deg); } }
    .chx-muted { color: #64748b; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 18rem; }
    .chx-tabs { flex: 1; display: flex; justify-content: center; gap: .2rem; min-width: 0; overflow: hidden; }
    .chx-tabs a { position: relative; padding: .5rem .7rem; font-weight: 600; color: #475569; white-space: nowrap; transition: color .15s; }
    .chx-tabs a::after { content: ''; position: absolute; left: .7rem; right: .7rem; bottom: 0; height: 2px; border-radius: 2px; background: rgb(var(--brand-600)); transform: scaleX(0); transition: transform .25s ease; }
    .chx-tabs a:hover, .chx-tabs a.is-on { color: rgb(var(--brand-700)); }
    .chx-tabs a:hover::after, .chx-tabs a.is-on::after { transform: scaleX(1); }
    .dark .chx-tabs a { color: #cbd5e1; } .dark .chx-tabs a:hover, .dark .chx-tabs a.is-on { color: rgb(var(--brand-300)); }
    .chx-strip-end { display: flex; align-items: center; gap: .2rem; }
    .chx-link { display: inline-flex; align-items: center; gap: .3rem; padding: .35rem .55rem; border-radius: .5rem; font-weight: 600; color: #475569; white-space: nowrap; }
    .chx-link:hover { color: rgb(var(--brand-700)); background: rgb(var(--brand-50)); }
    .dark .chx-link { color: #cbd5e1; } .dark .chx-link:hover { background: rgb(var(--brand-600) / .15); color: #fff; }
    /* the ring is a pseudo-element scaled + faded (compositor only) — animating box-shadow repainted every frame */
    .chx-live { position: relative; width: .45rem; height: .45rem; border-radius: 50%; background: rgb(var(--accent-500)); }
    .chx-live::after { content: ''; position: absolute; inset: 0; border-radius: 50%; background: rgb(var(--accent-500) / .55); animation: chx-ping 1.8s ease-out infinite; will-change: transform, opacity; }
    @keyframes chx-ping { to { transform: scale(2.6); opacity: 0; } }

    /* dropdowns */
    .chx-drop { position: relative; }
    .chx-menu { position: absolute; top: calc(100% + .4rem); left: 0; z-index: 60; min-width: 15rem; padding: .4rem; border-radius: 1rem; background: #fff; box-shadow: 0 24px 48px -16px rgba(15, 23, 42, .28), 0 0 0 1px rgba(15, 23, 42, .06); }
    .chx-menu::before { content: ''; position: absolute; left: 0; right: 0; top: -.5rem; height: .5rem; } /* hover bridge */
    .chx-menu--right { left: auto; right: 0; }
    .dark .chx-menu { background: #111827; box-shadow: 0 24px 48px -16px rgba(0, 0, 0, .6), 0 0 0 1px rgba(255, 255, 255, .08); }
    .chx-menu a, .chx-menu button { width: 100%; display: flex; align-items: center; gap: .65rem; padding: .55rem .6rem; border-radius: .7rem; text-align: left; color: #0f172a; transition: background .15s; }
    .chx-menu a:hover, .chx-menu button:hover { background: rgb(var(--brand-50)); }
    .dark .chx-menu a, .dark .chx-menu button { color: #f3f4f6; } .dark .chx-menu a:hover, .dark .chx-menu button:hover { background: rgb(var(--brand-600) / .15); }
    .chx-menu b { display: block; font-size: .84rem; font-weight: 700; }
    .chx-menu small { display: block; font-size: .72rem; color: #64748b; }
    .chx-mi { width: 2.1rem; height: 2.1rem; flex-shrink: 0; border-radius: .65rem; display: flex; align-items: center; justify-content: center; font-size: 1.05rem; background: color-mix(in srgb, var(--c, rgb(var(--brand-500))) 12%, #fff); }
    .dark .chx-mi { background: #1f2937; }
    .chx-menu-h { font-size: .72rem; font-weight: 800; text-transform: uppercase; letter-spacing: .04em; color: #64748b; padding: .35rem .6rem .25rem; }
    .chx-menu-f { font-size: .72rem; color: #475569; padding: .5rem .6rem .3rem; margin-top: .25rem; border-top: 1px dashed #e2e8f0; }
    .dark .chx-menu-f { color: #9ca3af; border-color: #374151; }
    .chx-tick { margin-left: auto; width: 1.3rem; height: 1.3rem; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: .7rem; color: #fff; background: rgb(var(--brand-600)); opacity: 0; transform: scale(.5); transition: all .2s; }
    .chx-menu .is-on { background: rgb(var(--brand-50)); } .dark .chx-menu .is-on { background: rgb(var(--brand-600) / .15); }
    .chx-menu .is-on .chx-tick { opacity: 1; transform: none; }
    .chx-out { color: rgb(var(--accent-600)) !important; }

    /* 2 main row */
    .chx-main { background: #fff; }
    .dark .chx-main { background: #111827; }
    .chx-main-in { height: 4.5rem; display: flex; align-items: center; gap: 1.1rem; }
    .chx-two { display: flex; flex-direction: column; line-height: 1.15; text-align: left; min-width: 0; }
    .chx-two small { font-size: .7rem; color: #64748b; font-weight: 500; }
    .chx-two b { font-size: .86rem; font-weight: 700; color: #0f172a; white-space: nowrap; }
    .chx-two b i { font-style: normal; font-size: .65rem; color: #94a3b8; }
    .dark .chx-two b { color: #f3f4f6; } .dark .chx-two small { color: #9ca3af; }
    .chx-area-btn { display: flex; align-items: center; gap: .45rem; padding: .35rem .6rem .35rem .4rem; border-radius: .8rem; color: rgb(var(--brand-700)); transition: background .15s; }
    .chx-area-btn:hover { background: rgb(var(--brand-50)); }
    .dark .chx-area-btn { color: rgb(var(--brand-300)); } .dark .chx-area-btn:hover { background: rgb(var(--brand-600) / .15); }
    .chx-area-menu { min-width: 18rem; }
    .chx-acts { display: flex; align-items: center; gap: .15rem; margin-left: auto; }
    .chx-act { display: flex; align-items: center; gap: .45rem; padding: .4rem .6rem; border-radius: .8rem; color: #334155; transition: background .15s, color .15s; }
    .chx-act:hover { background: #f1f5f9; color: rgb(var(--brand-700)); }
    .dark .chx-act { color: #d1d5db; } .dark .chx-act:hover { background: #1f2937; color: #fff; }
    .chx-act--icon { padding: .55rem; }
    .chx-act--icon:hover { color: rgb(var(--accent-500)); }
    .chx-avatar { width: 2rem; height: 2rem; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: .8rem; font-weight: 800; color: #fff; background: linear-gradient(135deg, rgb(var(--brand-500)), rgb(var(--secondary-500))); }
    .chx-name { max-width: 6.5rem; overflow: hidden; text-overflow: ellipsis; }
    .chx-cart { margin-left: .2rem; padding: .45rem .85rem .45rem .7rem; color: #fff !important; background: rgb(var(--brand-700)); box-shadow: 0 8px 18px -10px rgb(var(--brand-600)); }
    .chx-cart:hover { background: rgb(var(--brand-800)) !important; transform: translateY(-1px); }
    .chx-cart b { font-size: .86rem; font-weight: 800; }
    .chx-badge { position: absolute; top: -.45rem; right: -.55rem; min-width: 1.15rem; height: 1.15rem; padding: 0 .25rem; border-radius: 999px; display: flex; align-items: center; justify-content: center;
        font-size: .62rem; font-weight: 800; color: #fff; background: rgb(var(--secondary-500)); box-shadow: 0 0 0 2px rgb(var(--brand-600)); }
    .chx-badge.hidden { display: none; }

    /* 3 categories */
    .chx-cats { background: #fff; border-top: 1px solid #f1f5f9; border-bottom: 1px solid #e8edf3; }
    .dark .chx-cats { background: #111827; border-color: #1f2937; }
    .chx-cats-in { position: relative; display: flex; align-items: center; }
    .chx-track { position: relative; flex: 1; min-width: 0; display: flex; overflow-x: auto; scrollbar-width: none; scroll-behavior: smooth; }
    .chx-track::-webkit-scrollbar { display: none; }
    .chx-cat { flex-shrink: 0; display: inline-flex; align-items: center; gap: .25rem; padding: .85rem .75rem; font-size: .88rem; font-weight: 600; color: #334155; white-space: nowrap; transition: color .15s; }
    .chx-cat svg { opacity: .5; transition: transform .2s; }
    .chx-cat:hover, .chx-cat.is-on { color: rgb(var(--brand-700)); }
    .chx-cat:hover svg { transform: rotate(180deg); opacity: 1; }
    .dark .chx-cat { color: #d1d5db; } .dark .chx-cat:hover, .dark .chx-cat.is-on { color: rgb(var(--brand-300)); }
    .chx-cat--all { font-weight: 800; color: rgb(var(--brand-700)); }
    .chx-cat.is-on { position: relative; }
    .chx-cats:not(.chx-ready) .chx-cat.is-on::after { content: ''; position: absolute; left: 12px; right: 12px; bottom: 0; height: 3px; border-radius: 3px 3px 0 0; background: linear-gradient(90deg, rgb(var(--brand-500)), rgb(var(--brand-700))); }
    .chx-uline { position: absolute; left: 0; bottom: 0; height: 3px; border-radius: 3px 3px 0 0; background: linear-gradient(90deg, rgb(var(--brand-500)), rgb(var(--brand-700))); pointer-events: none;
        transition: transform .32s cubic-bezier(.3, .9, .3, 1.05), width .32s cubic-bezier(.3, .9, .3, 1.05), opacity .2s; }
    .chx-arrow { position: absolute; top: 50%; z-index: 2; width: 2.1rem; height: 2.1rem; margin-top: -1.05rem; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: #334155; background: #fff;
        box-shadow: 0 4px 12px -4px rgba(15, 23, 42, .3), 0 0 0 1px rgba(15, 23, 42, .06); transition: transform .15s; }
    .chx-arrow:hover { transform: scale(1.08); color: rgb(var(--brand-700)); }
    .chx-arrow--l { left: .25rem; } .chx-arrow--r { right: .25rem; }
    .dark .chx-arrow { background: #1f2937; color: #e5e7eb; }
    .chx-panel { position: fixed; z-index: 150; width: 17rem; margin-top: -1px; border-radius: 0 0 1rem 1rem; overflow: hidden; background: #fff; color: #374151; box-shadow: 0 28px 50px -20px rgba(15, 23, 42, .35), 0 0 0 1px rgba(15, 23, 42, .06); }
    .dark .chx-panel { background: #111827; color: #d1d5db; }
    .chx-panel-in { animation: chx-drop .18s cubic-bezier(.2, .9, .3, 1); }
    @keyframes chx-drop { from { opacity: 0; transform: translateY(-6px); } }
    /* nested category flyouts (.chx-submenu / .nav-submenu) live in resources/css/app.css,
       not here — this partial's hover panel is rendered by BOTH header layouts (Clean and
       the classic one in layouts/app.blade.php — see NavPanelController's doc comment), so
       the shared CSS needs to load regardless of which one is active. */
    @media (max-width: 1100px) { .chx-tabs a:nth-child(n+5) { display: none; } .chx-muted { display: none; } }
    /* tablets: icons without their labels, fewer quick tabs */
    @media (max-width: 1023px) {
        .chx-main-in { gap: .6rem; }
        .chx-act .chx-two, .chx-area .chx-two small { display: none; }
        .chx-act { padding: .55rem; }
        .chx-tabs a:nth-child(n+4), .chx-strip-end .chx-link:nth-child(2) { display: none; }
        .chx-cat { padding: .8rem .6rem; font-size: .84rem; }
    }
    @media (max-width: 899px) {
        .chx-cart b, .chx-main .chx-area .chx-two { display: none; }
        .chx-cart { padding: .55rem .7rem; }
    }
    @media (prefers-reduced-motion: reduce) { .chx-bolt, .chx-live { animation: none; } .chx-uline { transition: none; } }
</style>
{{-- 1 ── thin strip (scrolls away) --}}
<div class="chx-strip">
    <div class="chx-in chx-strip-in">
        @if($chxFlash)
            <a href="{{ $chxFlash['url'] }}" class="chx-flash">
                <span class="chx-bolt" aria-hidden="true">⚡</span>
                {{ $chxFlash['name'] ?: 'Flash Sale' }}@if($chxFlash['pct'] > 0) <em>(Save up to {{ $chxFlash['pct'] }}%)</em>@endif
            </a>
        @else
            <span class="chx-muted">{{ ($topbarText ?? '') ?: '100% original products · Cash on delivery' }}</span>
        @endif

        <nav class="chx-tabs" aria-label="Shop">
            @foreach($chxTabs as [$label, $url, $on])
                <a href="{{ $url }}" @class(['is-on' => $on])>{{ $label }}</a>
            @endforeach
        </nav>

        <div class="chx-strip-end">
            <a href="{{ setting('nav_blog_url') ?: route('blog.index') }}" class="chx-link"><span class="chx-live" aria-hidden="true"></span>Blog</a>
            <a href="{{ route('guest.order.track.form') }}" class="chx-link">Track Order</a>
            @if($chxWa || $chxPhone || $chxMessenger)
                <div class="chx-drop" x-data="{ open: false }" @mouseenter="open = true" @mouseleave="open = false" @keydown.escape="open = false">
                    <button type="button" class="chx-link" @click="open = !open" :aria-expanded="open">
                        Order by
                        <svg width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24" :style="open && 'transform: rotate(180deg)'" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div class="chx-menu chx-menu--right" x-show="open" x-cloak x-transition.opacity.duration.150ms>
                        @if($chxWa)<a href="{{ $chxWa }}" target="_blank" rel="noopener nofollow"><span class="chx-mi" style="--c:#16a34a">💬</span><span><b>WhatsApp</b><small>Send the product name or a photo</small></span></a>@endif
                        @if($chxPhone)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $chxPhone) }}"><span class="chx-mi" style="--c:#0ea5e9">📞</span><span><b>Call {{ $chxPhone }}</b><small>We take the order on the phone</small></span></a>@endif
                        @if($chxMessenger)<a href="{{ $chxMessenger }}" target="_blank" rel="noopener nofollow"><span class="chx-mi" style="--c:#8b5cf6">✉️</span><span><b>Messenger</b><small>Chat with us on Facebook</small></span></a>@endif
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>

{{-- 2 ── logo · delivery area · search · actions --}}
<div class="chx-main">
    <div class="chx-in chx-main-in">
        @include('partials.storefront.header-logo')

        @include('partials.storefront.header-area')

        @include('partials.storefront.header-search')

        <div class="chx-acts">
            @if($showLanguageSwitcher ?? false)
                <div class="chx-drop" x-data="{ open: false }" @click.outside="open = false">
                    <button type="button" class="chx-act" @click="open = !open" aria-label="Language"><span class="text-lg">{{ $currentLanguage->flag_emoji ?? '🌐' }}</span></button>
                    <div class="chx-menu chx-menu--right" x-show="open" x-cloak>
                        @foreach($activeLanguages as $lang)
                            <a href="{{ request()->fullUrlWithQuery(['lang' => $lang->code]) }}"><span class="chx-mi">{{ $lang->flag_emoji }}</span><span><b>{{ $lang->native_name }}</b></span></a>
                        @endforeach
                    </div>
                </div>
            @endif
            @include('partials.theme-toggle')

            @auth
                <div class="chx-drop" x-data="{ open: false }" @mouseenter="open = true" @mouseleave="open = false" @keydown.escape="open = false">
                    <a href="{{ route('account.dashboard') }}" class="chx-act">
                        <span class="chx-avatar" aria-hidden="true">{{ strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
                        <span class="chx-two"><small>Hello,</small><b class="chx-name">{{ \Illuminate\Support\Str::of(auth()->user()->name)->explode(' ')->first() }}</b></span>
                    </a>
                    <div class="chx-menu chx-menu--right" x-show="open" x-cloak x-transition.opacity.duration.150ms>
                        <a href="{{ route('account.dashboard') }}"><span class="chx-mi">👤</span><span><b>{{ t('header.my_account', 'My Account', [], 'header') }}</b></span></a>
                        <a href="{{ route('orders.index') }}"><span class="chx-mi">📦</span><span><b>{{ t('header.my_orders', 'My Orders', [], 'header') }}</b></span></a>
                        <a href="{{ route('wishlist.index') }}"><span class="chx-mi">❤️</span><span><b>{{ t('header.wishlist', 'Wishlist', [], 'header') }}</b></span></a>
                        @if(auth()->user()->isAdmin())
                            <a href="{{ route('admin.dashboard') }}"><span class="chx-mi">⚙️</span><span><b>{{ t('header.admin_panel', 'Admin Panel', [], 'header') }}</b></span></a>
                        @endif
                        <form method="POST" action="{{ route('logout') }}" data-turbo="false">
                            @csrf
                            <button type="submit" class="chx-out"><span class="chx-mi">↩</span><span><b>{{ t('header.logout', 'Logout', [], 'header') }}</b></span></button>
                        </form>
                    </div>
                </div>
            @else
                <a href="{{ route('login') }}" class="chx-act">
                    <svg width="24" height="24" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                    <span class="chx-two"><small>Account</small><b>{{ t('header.login', 'Login', [], 'header') }}</b></span>
                </a>
            @endauth

            <a href="{{ auth()->check() ? route('orders.index') : route('guest.order.track.form') }}" class="chx-act">
                <svg width="24" height="24" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/></svg>
                <span class="chx-two"><small>Orders</small><b>{{ auth()->check() ? 'My orders' : 'Track' }}</b></span>
            </a>

            <a href="{{ auth()->check() ? route('wishlist.index') : route('login') }}" class="chx-act chx-act--icon" aria-label="Wishlist">
                <svg width="24" height="24" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"/></svg>
            </a>

            <a href="{{ route('cart.index') }}" class="chx-act chx-cart" aria-label="Cart">
                <span class="relative">
                    <svg width="26" height="26" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                    <span id="header-cart-count" class="chx-badge {{ $chxCart > 0 ? '' : 'hidden' }}">{{ $chxCart > 99 ? '99+' : $chxCart }}</span>
                </span>
                <b>Cart</b>
            </a>
        </div>
    </div>
</div>

{{-- 3 ── categories --}}
<div class="chx-cats" x-data="{
        at: 'start', open: null, top: 0, left: 0, html: {}, ux: 0, uw: 0, ushow: false, home: null, t: null, ready: false,
        leave() { clearTimeout(this.t); this.t = setTimeout(() => { this.open = null; this.unmark(); }, 140); },
        stay() { clearTimeout(this.t); },
        // the first underline placement lands without sliding in, exactly where the server-drawn
        // .is-on::after underline already is, which it then replaces (.chx-ready)
        init() { this.$nextTick(() => { const u = this.$refs.uline; u.style.transition = 'none'; this.edges(); const on = this.$refs.track.querySelector('.is-on'); if (on) this.mark(on, true); requestAnimationFrame(() => requestAnimationFrame(() => { u.style.transition = ''; this.ready = true; })); }); },
        edges() { const t = this.$refs.track; if (!t) return; this.at = t.scrollLeft < 4 ? 'start' : (t.scrollLeft + t.clientWidth >= t.scrollWidth - 4 ? 'end' : 'mid'); if (t.scrollWidth <= t.clientWidth + 4) this.at = 'none'; },
        go(d) { this.$refs.track.scrollBy({ left: d * this.$refs.track.clientWidth * .7, behavior: 'smooth' }); },
        // A mostly-vertical wheel gesture (an ordinary mouse wheel — trackpads send real deltaX
        // for a two-finger horizontal swipe) over this horizontally-overflowing track gets
        // hijacked by the browser into scrolling the track sideways instead of the page, since
        // it's the nearest scrollable-on-this-axis element under the cursor. That scrollLeft
        // change then fired the @scroll handler below, which closes any open hover panel — so
        // simply trying to scroll the page while the mouse happened to rest on the category bar
        // made the dropdown vanish instantly. Steer a vertical-dominant wheel back to scrolling
        // the page ourselves instead of letting the browser redirect it.
        wheel(e) { if (Math.abs(e.deltaY) > Math.abs(e.deltaX)) { e.preventDefault(); window.scrollBy(0, e.deltaY); } },
        mark(el, keep) { const t = this.$refs.track.getBoundingClientRect(), r = el.getBoundingClientRect(); this.ux = r.left - t.left + this.$refs.track.scrollLeft + 12; this.uw = r.width - 24; this.ushow = true; if (keep) this.home = { x: this.ux, w: this.uw }; },
        unmark() { if (this.home) { this.ux = this.home.x; this.uw = this.home.w; } else this.ushow = false; },
        async enter(el, slug, url) {
            this.stay(); this.mark(el);
            const r = el.getBoundingClientRect(); this.top = r.bottom; this.left = Math.max(12, Math.min(r.left, innerWidth - 300));
            this.open = slug;
            if (url && this.html[slug] === undefined) { this.html[slug] = ''; try { const res = await fetch(url); this.html[slug] = res.ok ? await res.text() : null; } catch (e) { this.html[slug] = null; } }
        },
     }" :class="ready && 'chx-ready'" @mouseleave="leave()" @mouseenter="stay()"
     {{-- top/left above are getBoundingClientRect() coordinates taken once, at the moment of
          hover — correct for a `position:fixed` panel as long as the page doesn't move after
          that. A real page scroll doesn't (and shouldn't) make that panel glide along with the
          cursor; since nothing recomputed it, it just stayed frozen at its old screen spot while
          the content scrolled past underneath — a tall panel ends up stranded over whatever
          section scrolled into that spot, and the cursor is often still resting inside its (now
          stale) rectangle, so @mouseenter="stay()" above kept it pinned open indefinitely. Any
          real scroll of the page itself (not the category strip's own horizontal @scroll above)
          closes it outright instead — the same thing nearly every hover mega-menu does. --}}
     @scroll.window.passive="if (open) { open = null; unmark(); }">
    <div class="chx-in chx-cats-in">
        <button type="button" class="chx-arrow chx-arrow--l" @click="go(-1)" x-show="at === 'mid' || at === 'end'" x-cloak aria-label="Scroll categories left">
            <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 19l-7-7 7-7"/></svg>
        </button>
        <nav class="chx-track" x-ref="track" @scroll.passive="edges(); open = null" @wheel="wheel($event)" aria-label="Categories">
            <span class="chx-uline" x-ref="uline" aria-hidden="true" :style="`transform: translateX(${ux}px); width: ${uw}px; opacity: ${ushow ? 1 : 0}`"></span>
            @foreach($navCategories as $navCat)
                @php $on = request()->is('shop/category/' . $navCat->slug); @endphp
                <a href="{{ route('shop.category', $navCat->slug) }}" @class(['chx-cat', 'is-on' => $on])
                   @mouseenter="enter($el, @js($navCat->slug), @js($navCat->children->count() ? route('nav.panel', $navCat->slug) : null))">
                    {{ $navCat->name }}
                    @if($navCat->children->count())<svg width="11" height="11" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>@endif
                </a>
            @endforeach
            <a href="{{ route('shop.index') }}" class="chx-cat chx-cat--all" @mouseenter="enter($el, 'all', null)">{{ t('header.all_products', 'All Products', [], 'header') }} →</a>
        </nav>
        {{-- no x-cloak: at starts as 'start', so the arrow is on screen from the first paint
             instead of popping in once Alpine boots (it hides then only if nothing overflows) --}}
        <button type="button" class="chx-arrow chx-arrow--r" @click="go(1)" x-show="at === 'start' || at === 'mid'" aria-label="Scroll categories right">
            <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/></svg>
        </button>
    </div>
    {{-- one shared sub-menu panel; contents fetched on the first hover of each category --}}
    <template x-teleport="body">
        <div class="chx-panel" x-show="open && html[open] !== undefined && html[open] !== null" x-cloak
             x-transition:enter="chx-panel-in" @mouseenter="stay()" @mouseleave="leave()"
             :style="`top: ${top}px; left: ${left}px`">
            <div x-html="open ? (html[open] || '') : ''"></div>
            <div x-show="open && html[open] === ''" class="p-4 space-y-2" aria-hidden="true"><div class="h-9 rounded-lg bg-gray-100 dark:bg-gray-800 animate-pulse"></div><div class="h-9 rounded-lg bg-gray-100 dark:bg-gray-800 animate-pulse"></div></div>
        </div>
    </template>
</div>

