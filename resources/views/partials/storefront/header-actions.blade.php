{{-- Right Actions --}}
<div class="flex items-center gap-1 md:gap-3">
    {{-- Language Switcher --}}
    @if($showLanguageSwitcher ?? false)
    <div class="relative hidden md:block" x-data="{ open: false }">
        <button @click="open = !open" class="flex items-center gap-1.5 px-2 py-2 rounded-lg text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800 transition text-sm">
            <span>{{ $currentLanguage->flag_emoji ?? '🌐' }}</span>
            <span class="font-medium">{{ $currentLanguage->code ?? '' }}</span>
            <svg class="w-3 h-3 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
        </button>
        <div x-show="open" @click.outside="open = false" x-cloak x-transition
            class="absolute right-0 mt-2 w-44 bg-white dark:bg-gray-800 rounded-xl shadow-xl py-2 z-50 border border-gray-100 dark:border-gray-700">
            @foreach($activeLanguages as $lang)
                <a href="{{ request()->fullUrlWithQuery(['lang' => $lang->code]) }}"
                   class="flex items-center gap-2 px-4 py-2 text-sm hover:bg-gray-50 dark:hover:bg-gray-700 transition {{ ($currentLanguage->code ?? '') === $lang->code ? 'text-orange-600 font-semibold' : 'text-gray-700 dark:text-gray-200' }}">
                    <span>{{ $lang->flag_emoji }}</span>
                    <span>{{ $lang->native_name }}</span>
                </a>
            @endforeach
        </div>
    </div>
    @endif

    @include('partials.theme-toggle')

    {{-- Blog — always visible (no hidden/md: restriction) so it shows in this exact icon
         row on both mobile and desktop, not just buried inside the mobile drawer menu or
         the desktop-only category bar. Same ping-ring-over-solid-dot "live" badge used for
         the other Blogs entries, positioned like a notification-count badge would be.
         w-10 h-10 fixed box (not just p-2 padding) so this, Search and Cart all land on an
         identical touch-target size regardless of each icon's own viewBox/stroke-width. --}}
    <a href="{{ setting('nav_blog_url') ?: route('blog.index') }}" aria-label="Blog"
        class="relative w-10 h-10 flex items-center justify-center rounded-full text-gray-600 dark:text-gray-300 hover:text-orange-700 hover:bg-gray-100 dark:hover:bg-gray-800 active:scale-90 tap-spring transition-all duration-200">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 20H7a2 2 0 01-2-2V4a2 2 0 012-2h7l5 5v11a2 2 0 01-2 2z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 2v5h5M9 13h6m-6 4h4"/></svg>
        <span class="absolute top-1.5 right-1.5 flex h-2 w-2">
            <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-red-400 opacity-75"></span>
            <span class="relative inline-flex rounded-full h-2 w-2 bg-red-500 ring-2 ring-white dark:ring-gray-900"></span>
        </span>
    </a>

    {{-- Mobile Search — opens the mobile menu (its search field sits right at the top)
         instead of just navigating to the shop page, so tapping this actually lets you
         type a search rather than dropping you on an unfiltered product listing. --}}
    <button type="button" @click="mobileOpen = true; setTimeout(() => document.querySelector('[data-ss-drawer] input[type=search]')?.focus(), 60)"
        class="md:hidden w-10 h-10 flex items-center justify-center rounded-full text-gray-600 dark:text-gray-300 hover:text-orange-700 hover:bg-gray-100 dark:hover:bg-gray-800 active:scale-90 tap-spring transition-all duration-200" aria-label="Search">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
    </button>

@unless($chxMobile ?? false) {{-- the Clean header has its own desktop cart / account (one #header-cart-count on the page) --}}
    {{-- Cart — desktop only. Mobile already has a Cart tab (with its own live badge) in the
         bottom app-style tab bar (bottom-nav.blade.php), which is the thumb-reachable,
         always-on-screen place to find it on a phone; duplicating it up here too just gave
         mobile two cart icons on screen at once for no reason. Desktop has no bottom bar, so
         it keeps this as its only cart entry point. The one action in this row that leads
         straight to a sale, so on desktop it's the only icon with a permanent (not just
         hover) tinted background — reads as "the important button" at a glance. --}}
    <a href="{{ route('cart.index') }}" aria-label="Cart"
        class="relative hidden md:flex w-10 h-10 items-center justify-center rounded-full text-orange-600 dark:text-orange-400 bg-orange-50 dark:bg-orange-500/10 hover:bg-orange-100 dark:hover:bg-orange-500/20 active:scale-90 tap-spring transition-all duration-200 group">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
        @php
            $cartCount = \App\Support\StorefrontCache::cartCount();
        @endphp
        <span id="header-cart-count"
              class="absolute -top-1 -right-1 bg-red-500 text-white text-[10px] rounded-full min-w-[18px] h-[18px] flex items-center justify-center font-bold ring-2 ring-white dark:ring-gray-900 pulse-badge {{ $cartCount > 0 ? '' : 'hidden' }}">{{ $cartCount }}</span>
    </a>

    {{-- Wishlist --}}
    @auth
    <a href="{{ route('wishlist.index') }}" aria-label="Wishlist" class="hidden md:block p-2 rounded-full text-gray-600 dark:text-gray-300 hover:text-red-500 hover:bg-gray-100 dark:hover:bg-gray-800 active:scale-90 tap-spring transition-all duration-200">
        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"/></svg>
    </a>
    @endauth

    {{-- User Menu --}}
    @auth
        <div class="relative hidden md:block" x-data="{ open: false }">
            <button @click="open = !open" class="flex items-center gap-2 px-3 py-1.5 rounded-full hover:bg-gray-100 dark:hover:bg-gray-800 transition text-gray-700 dark:text-gray-200">
                <div class="w-7 h-7 bg-gradient-to-br from-orange-400 to-red-500 rounded-full flex items-center justify-center">
                    <span class="text-white font-bold text-xs">{{ strtoupper(substr(auth()->user()->name, 0, 1)) }}</span>
                </div>
                <span class="font-medium text-sm max-w-[100px] truncate">{{ auth()->user()->name }}</span>
                <svg class="w-3.5 h-3.5 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
            </button>
            <div x-show="open" @click.outside="open = false" x-cloak x-transition
                class="absolute right-0 mt-2 w-56 bg-white dark:bg-gray-800 rounded-xl shadow-xl py-2 z-50 border border-gray-100 dark:border-gray-700">
                <div class="px-4 py-3 border-b border-gray-100 dark:border-gray-700">
                    <p class="text-sm font-bold text-gray-900 dark:text-gray-100">{{ auth()->user()->name }}</p>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">{{ auth()->user()->email }}</p>
                </div>
                <a href="{{ route('account.dashboard') }}" class="flex items-center px-4 py-2.5 text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 hover:text-orange-600 transition gap-3">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                    {{ t('header.my_account', 'My Account', [], 'header') }}
                </a>
                <a href="{{ route('orders.index') }}" class="flex items-center px-4 py-2.5 text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 hover:text-orange-600 transition gap-3">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/></svg>
                    {{ t('header.my_orders', 'My Orders', [], 'header') }}
                </a>
                <a href="{{ route('wishlist.index') }}" class="flex items-center px-4 py-2.5 text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 hover:text-orange-600 transition gap-3">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"/></svg>
                    {{ t('header.wishlist', 'Wishlist', [], 'header') }}
                </a>
                @if(auth()->user()->isAdmin())
                    <div class="border-t border-gray-100 dark:border-gray-700 mt-1 pt-1">
                        <a href="{{ route('admin.dashboard') }}" class="flex items-center px-4 py-2.5 text-sm text-orange-600 hover:bg-gray-50 dark:hover:bg-gray-700 font-medium gap-3">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                            {{ t('header.admin_panel', 'Admin Panel', [], 'header') }}
                        </a>
                    </div>
                @endif
                <div class="border-t border-gray-100 dark:border-gray-700 mt-1 pt-1">
                    <form method="POST" action="{{ route('logout') }}" data-turbo="false">
                        @csrf
                        <button type="submit" class="flex items-center w-full px-4 py-2.5 text-sm text-red-500 hover:bg-red-50 dark:hover:bg-gray-700 transition gap-3">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                            {{ t('header.logout', 'Logout', [], 'header') }}
                        </button>
                    </form>
                </div>
            </div>
        </div>
    @else
        <a href="{{ route('login') }}" class="hidden md:block text-gray-600 dark:text-gray-300 hover:text-orange-700 font-medium text-sm px-3 py-1.5 rounded hover:bg-gray-100 dark:hover:bg-gray-800 transition">{{ t('header.login', 'Login', [], 'header') }}</a>
        <a href="{{ route('register') }}" class="hidden md:block bg-orange-700 text-white px-4 py-1.5 rounded text-sm font-medium hover:brightness-110 transition">{{ t('header.signup', 'Sign Up', [], 'header') }}</a>
    @endauth

@endunless
    {{-- Mobile Menu Toggle — the one solid-filled icon in the row on purpose: every other
         action here (theme, blog, search, cart) is a secondary/optional action, but this is
         the primary way into the rest of the site on mobile (categories, account, everything
         the desktop nav bar shows), so it reads as the row's anchor/endpoint rather than one
         more outline icon in the lineup. Swaps to the X shape in place rather than a second
         button, so there's one consistent tap target whether opening or closing. --}}
    <button @click="mobileOpen = !mobileOpen"
        class="md:hidden ml-0.5 w-10 h-10 flex items-center justify-center rounded-full bg-gray-900 dark:bg-white text-white dark:text-gray-900 hover:bg-gray-800 dark:hover:bg-gray-100 active:scale-90 tap-spring transition-all duration-200 shadow-sm" aria-label="Toggle menu">
        <svg x-show="!mobileOpen" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
        <svg x-show="mobileOpen" x-cloak class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
    </button>
</div>
