<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
    <meta http-equiv="Pragma" content="no-cache">
    <meta http-equiv="Expires" content="0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Admin - @yield('title', 'Dashboard') | {{ setting('site_name', 'ShopVista') }}</title>
    @if($faviconUrl = setting_file_url('favicon'))<link rel="icon" href="{{ $faviconUrl }}">@endif

    {{-- PWA — its own manifest/identity (route: admin.manifest), separate from the customer
         storefront's, so an admin installing this to their phone gets an icon labeled for
         the dashboard, not the shop itself — see App\Http\Controllers\ManifestController. --}}
    <link rel="manifest" href="{{ route('admin.manifest') }}">
    <meta name="theme-color" content="{{ setting('primary_color', '#ea580c') }}">
    {{-- Standards-based tag (Chrome/Edge/etc.) alongside the Apple-prefixed ones — Safari/iOS
         still only recognizes the apple- versions (Apple hasn't adopted the standard name), so
         both are needed; Chrome DevTools flags the apple- one alone as deprecated without this. --}}
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="{{ setting('site_name', 'ShopVista') }} Admin">
    @if($faviconUrl)<link rel="apple-touch-icon" href="{{ $faviconUrl }}">@endif
    <script>
        // Applied before first paint so there's never a flash of the wrong theme.
        (function () {
            var stored = localStorage.getItem('admin-theme');
            var isDark = stored ? stored === 'dark' : window.matchMedia('(prefers-color-scheme: dark)').matches;
            document.documentElement.classList.toggle('dark', isDark);
        })();
    </script>
    @vite(['resources/css/app.css', 'resources/css/admin.css', 'resources/js/app.js'])
    {{-- Brand palette: primary only — orange accents follow Settings → Branding; red/pink stay
         Tailwind's own so delete buttons and error states keep their warning colors here. --}}
    <style>{!! brand_palette_css(setting('primary_color')) !!}</style>
    {{-- Loaded globally here instead of once per report/analytics page (reports/*,
         crm/analytics, crm/dashboard previously each had their own copy of this exact
         tag). Turbo Drive (resources/js/app.js) swaps the body on navigation, and a
         <script src> newly appearing there races the very next inline script that uses
         it — confirmed: the CDN fetch's network latency meant `new Chart(...)` sometimes
         ran before Chart.js had actually finished loading, throwing "Chart is not
         defined". A <head> script doesn't have that problem — Turbo's head-merging
         evaluates it correctly in order, and recognizes the identical src on every
         later admin page instead of re-fetching it. --}}
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    {{-- Chart.js draws on <canvas>, so the app.css dark retrofit can't reach it: most report
         charts (reports/*) set no colors of their own and kept Chart.js's light-theme defaults
         in dark mode — #666 labels and white doughnut separators on a gray-900 card. Swap the
         defaults while <html> is .dark (light mode keeps Chart.js's own values untouched) and
         redraw any open chart when the theme is toggled. Charts that pass their own colors
         (crm/*, blog analytics) are unaffected. --}}
    <script>
        (function () {
            if (!window.Chart || window.__adminChartTheme) return;
            window.__adminChartTheme = true;
            var d = Chart.defaults, light = { color: d.color, border: d.borderColor, arc: d.elements.arc.borderColor }, last = null;
            function apply() {
                var dark = document.documentElement.classList.contains('dark');
                if (dark === last) return;
                last = dark;
                d.color = dark ? '#9ca3af' : light.color;
                d.borderColor = dark ? 'rgba(255,255,255,0.08)' : light.border;
                d.elements.arc.borderColor = dark ? '#111827' : light.arc;
                Object.values(Chart.instances || {}).forEach(function (c) { c.update('none'); });
            }
            apply();
            new MutationObserver(apply).observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
            // Turbo swaps the body but Chart.js keeps every chart it ever made in Chart.instances
            // (and the redraw above kept updating detached ones) — free the old page's charts.
            document.addEventListener('turbo:before-render', function () {
                Object.values(Chart.instances || {}).forEach(function (c) { c.destroy(); });
            });
        })();
    </script>
    {{-- Same reasoning, same fix, for the Summernote rich-text editor (partials/rich-editor)
         used across Products/Pages/Blog/Landing Pages: jQuery+Summernote used to be pushed
         from the partial itself via @push('scripts'), which lands in the BODY — a fresh
         <script src> there on every Turbo visit, racing the x-init that calls
         editor.summernote() the moment Alpine mounts. Loading them here instead means
         Turbo's head-merging recognizes the identical src and never re-fetches it, so by
         the time any page's rich editor mounts, both are already loaded and ready. --}}
    <link href="https://cdn.jsdelivr.net/npm/summernote@0.8.20/dist/summernote-lite.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/summernote@0.8.20/dist/summernote-lite.min.js"></script>
    {{-- theme/adminSidebar stores are registered once, unconditionally, in app.js itself —
         not here behind an alpine:init listener. Alpine.start() (and the one-time
         alpine:init event it fires) only ever runs once per Turbo session, on whichever
         page happened to load first; a listener added by THIS layout's own inline script
         does nothing if a different layout's page loaded first. --}}
    {{-- Matches the HTTP no-cache headers above: this panel deals in live, often
         sensitive data, so Turbo Drive (resources/js/app.js) should never show a
         stale cached snapshot here either, on any page. --}}
    <meta name="turbo-cache-control" content="no-cache">
    <style>[x-cloak]{display:none!important}</style>
    @stack('styles')
</head>
<body data-theme-key="admin-theme" class="adm bg-gray-100 dark:bg-gray-950 bg-[radial-gradient(circle_at_top_right,rgb(var(--brand-600)/0.05),transparent_45%)] dark:bg-[radial-gradient(circle_at_top_right,rgb(var(--brand-600)/0.07),transparent_45%)] font-sans antialiased transition-colors">
{{-- Turbo Drive (resources/js/app.js) now intercepts admin nav clicks/form submits and
     swaps the page via fetch instead of a real reload, with its own built-in top
     progress bar (`.turbo-progress-bar` — see app.css) — this replaces the hand-rolled
     loader that used to live here, which was built assuming every click was a real
     full-page load. Flows that still ARE real navigations (logout, 2FA, invoice/report
     downloads — see each view's data-turbo="false") don't show a bar at all now, same
     as a normal link; that's an acceptable trade since those are one-off actions, not
     the repeated in-app browsing this was built for. --}}
@include('partials.confirm-modal')

@php
// Sidebar badge counts — computed together and cached for a minute instead of 9 separate
// COUNT queries on every admin page load (the out-of-stock one scans the whole products table).
$adminBadges = \Illuminate\Support\Facades\Cache::remember('admin_sidebar_badges', 60, fn () => [
    'pendingProducts'   => \App\Models\Product::where('approval_status', 'pending')->count(),
    'pendingVendors'    => \App\Models\Vendor::where('status', 'pending')->count(),
    'pendingCategories' => \App\Models\Category::where('approval_status', 'pending')->count(),
    'outOfStock'        => \App\Models\Product::where('is_active', true)->where('stock', 0)->count(),
    'pendingReturns'    => \App\Models\ProductReturn::where('status', 'pending')->count(),
    'liveFlash'         => \App\Models\FlashSale::where('is_active', true)->where('starts_at', '<=', now())->where('ends_at', '>=', now())->count(),
    'pendingReferrals'  => \App\Models\ReferralReward::where('status', 'pending')->count(),
    'openTickets'       => \App\Models\SupportTicket::whereIn('status', ['open', 'pending'])->count(),
    'fraudFlagged'      => \App\Models\Order::where('is_fraud_flagged', true)->count(),
]);

@endphp

<div class="admin-shell relative flex h-screen h-dvh overflow-hidden" x-data>
    <!-- Mobile Sidebar Overlay -->
    <div x-show="$store.adminSidebar.open" x-cloak
         class="fixed inset-0 bg-black/50 z-40 lg:hidden"
         @click="$store.adminSidebar.open = false"
         x-transition:enter="transition-opacity duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition-opacity duration-200"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0">
    </div>

    <!-- Sidebar -->
    {{-- sb-pre-init (app.css) puts the sidebar off-screen on mobile / in place on desktop
         via a plain CSS media query, before Alpine has even loaded — without it, the
         element has no transform at all until Alpine's :class binding below applies on
         mount, so on every full page navigation it flashed fully visible at the left
         edge for a moment and then slid away, which is the "jerk" on every nav click.
         x-init drops the helper class the instant Alpine takes over; its own binding
         evaluates to the same closed state on mobile, so there's no visible handoff. --}}
    <aside id="admin-sidebar" x-init="$el.classList.remove('sb-pre-init')" class="sb-pre-init fixed inset-y-0 left-0 z-50 w-64 bg-white dark:bg-gradient-to-b dark:from-gray-900 dark:to-gray-950 text-gray-700 dark:text-white border-r border-gray-200 dark:border-transparent flex flex-col flex-shrink-0 transform transition-transform duration-200 ease-in-out lg:translate-x-0 lg:relative lg:z-30"
           :class="$store.adminSidebar.open ? 'translate-x-0' : '-translate-x-full'">
        <!-- Logo -->
        <div class="sb-header flex items-center justify-between px-6 py-5 border-b border-gray-100 dark:border-gray-700 flex-shrink-0">
            @php $logoUrl = setting_file_url('site_logo'); $iconUrl = setting_file_url('favicon') ?: $logoUrl; @endphp
            {{-- Both logo variants link back to the dashboard — previously plain <div>s with
                 no href at all, so clicking the logo (the conventional "take me home" action
                 in any admin panel) did nothing. --}}
            <a href="{{ route('admin.dashboard') }}" class="sb-logo-full flex items-center space-x-3 min-w-0 hover:opacity-80 transition-opacity">
                @if($logoUrl)
                {{-- Logo only when one's set — the name/"Admin Panel" label was redundant
                     clutter next to an already-identifiable logo. --}}
                <img src="{{ $logoUrl }}" alt="{{ setting('site_name','ShopVista') }}" class="h-11 max-w-[170px] object-contain">
                @else
                <div class="w-8 h-8 bg-orange-500 rounded-lg flex items-center justify-center flex-shrink-0">
                    <span class="text-white font-bold">{{ strtoupper(substr(setting('site_name','S'),0,1)) }}</span>
                </div>
                <div>
                    <div class="text-gray-900 dark:text-white font-bold text-sm">{{ setting('site_name', 'ShopVista') }}</div>
                    <div class="text-gray-500 dark:text-gray-400 text-xs">Admin Panel</div>
                </div>
                @endif
            </a>
            {{-- Shown only in the collapsed icon rail (desktop) — a compact stand-in for the
                 wordmark above, which has no room once the sidebar is down to icon width. --}}
            <a href="{{ route('admin.dashboard') }}" class="sb-logo-icon hidden hover:opacity-80 transition-opacity">
                @if($iconUrl)
                    <img src="{{ $iconUrl }}" alt="{{ setting('site_name','ShopVista') }}" class="w-8 h-8 object-contain rounded">
                @else
                    <div class="w-8 h-8 bg-orange-500 rounded-lg flex items-center justify-center flex-shrink-0">
                        <span class="text-white font-bold">{{ strtoupper(substr(setting('site_name','S'),0,1)) }}</span>
                    </div>
                @endif
            </a>
            <button type="button" @click="$store.adminSidebar.open = false" aria-label="Close menu" class="lg:hidden text-gray-400 hover:text-gray-900 dark:hover:text-white">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        {{-- Collapse / expand the whole sidebar down to an icon-only rail — desktop only (the
             mobile sidebar is already an off-canvas drawer, an icon rail wouldn't gain anything
             there). Sits on the sidebar's own edge rather than floating past it, since the aside
             no longer clips overflow (see the removed overflow-y-auto above) but the click target
             still belongs visually to the sidebar, not the page content beside it. --}}
        <button type="button" data-sidebar-collapse-toggle
                class="hidden lg:flex absolute -right-3 top-[4.5rem] w-6 h-6 rounded-full bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 text-gray-500 dark:text-gray-300 items-center justify-center hover:bg-gray-100 dark:hover:bg-gray-700 hover:text-gray-900 dark:hover:text-white transition shadow-md z-10"
                aria-label="Collapse sidebar" title="Collapse sidebar">
            <svg class="sb-collapse-chev w-3.5 h-3.5 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 19l-7-7 7-7"/></svg>
        </button>

        <nav class="admin-nav-scroll flex-1 px-4 py-4 space-y-1 overflow-y-auto" data-admin-nav data-nav-init="pending" aria-label="Admin navigation">
            {{-- Sticky so it stays reachable however far the menu is scrolled --}}
            <div class="admin-nav-toolbar">
                <label class="sb-filter">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    <input type="search" data-nav-filter placeholder="Find in menu…" aria-label="Find in menu" autocomplete="off">
                </label>
                <button type="button" class="sb-tool" data-nav-expand-all title="Expand all" aria-label="Expand all"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 9l5-5 5 5M7 15l5 5 5-5"/></svg></button>
                <button type="button" class="sb-tool" data-nav-collapse-all title="Collapse all" aria-label="Collapse all"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 4l5 5 5-5M7 20l5-5 5 5"/></svg></button>
            </div>
            <p class="sb-none">No menu item matches.</p>


            {{-- Every link shows only when the user may open it (Access / PermissionCatalog); a group left
                 without links is not drawn (components/admin/nav-group). --}}
            @php
                $navReports = \App\Support\Access\Access::reports(auth()->user());
                $navSettings = \App\Support\Access\Access::firstSettings(auth()->user());
            @endphp
            {{-- Dashboard --}}
            @if(auth()->user()->canRoute('admin.dashboard'))
            <a href="{{ route('admin.dashboard') }}" title="Dashboard"
                class="sb-toplevel flex items-center space-x-3 px-3 py-2.5 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.dashboard') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                <span>Dashboard</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.live-visitors.index'))
            <a href="{{ route('admin.live-visitors.index') }}" title="Live Visitors"
                class="sb-toplevel flex items-center space-x-3 px-3 py-2.5 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.live-visitors.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <span class="sb-icon relative flex w-5 h-5 flex-shrink-0 items-center justify-center">
                    <span class="animate-ping absolute inline-flex h-2.5 w-2.5 rounded-full" style="background:#4ade80; opacity:.7"></span>
                    <span class="relative inline-flex rounded-full h-2.5 w-2.5" style="background:#22c55e"></span>
                </span>
                <span>Live Visitors</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.home-sections.index'))
            <a href="{{ route('admin.home-sections.index') }}" title="Homepage Sections"
                class="sb-toplevel flex items-center space-x-3 px-3 py-2.5 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.home-sections.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h4m0 0v6m0-6L4 18m10-6h6m-6 0v6m0-6l4 6"/></svg>
                <span>Homepage Sections</span>
            </a>
            @endif

            {{-- Catalog --}}
            <x-admin.nav-group name="catalog" title="Catalog">
            @if(auth()->user()->canRoute('admin.categories.index'))
            <a href="{{ route('admin.categories.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.categories.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/></svg>
                <span>Categories</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.subcategories.index'))
            <a href="{{ route('admin.subcategories.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.subcategories.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h10M4 18h10"/></svg>
                <span>Subcategories</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.reviews.index'))
            <a href="{{ route('admin.reviews.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.reviews.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.197-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118l-3.976-2.888c-.784-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z"/></svg>
                <span>Reviews</span>
            </a>
            @endif
            </x-admin.nav-group>

            {{-- Products --}}
            <x-admin.nav-group name="products" title="Products">
            @if(auth()->user()->canRoute('admin.products.index'))
            <a href="{{ route('admin.products.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.products.index') || request()->routeIs('admin.products.show') || request()->routeIs('admin.products.edit') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                <span class="flex-1">All Products</span>
                @php $pendingProductCount = $adminBadges['pendingProducts']; @endphp
                @if($pendingProductCount > 0)<span class="bg-yellow-500 text-white text-xs rounded-full px-1.5 py-0.5 font-semibold">{{ $pendingProductCount }}</span>@endif
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.products.create'))
            <a href="{{ route('admin.products.create') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.products.create') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                <span>Add Product</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.sale-products.index'))
            <a href="{{ route('admin.sale-products.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.sale-products.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/></svg>
                <span>Sale Products</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.products.bulk-upload'))
            <a href="{{ route('admin.products.bulk-upload') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.products.bulk-upload') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                <span>Bulk Upload</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.brands.index'))
            <a href="{{ route('admin.brands.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.brands.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z"/></svg>
                <span>Brands</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.attributes.index'))
            <a href="{{ route('admin.attributes.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.attributes.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg>
                <span>Attributes</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.tags.index'))
            <a href="{{ route('admin.tags.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.tags.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/></svg>
                <span>Tags</span>
            </a>
            @endif
            </x-admin.nav-group>

            {{-- Vendors --}}
            <x-admin.nav-group name="vendors" title="Vendors">
            @if(auth()->user()->canRoute('admin.vendors.index'))
            <a href="{{ route('admin.vendors.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.vendors.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h18v4H3V3zm0 7h18v11H3V10zm4 4h4"/></svg>
                <span class="flex-1">All Vendors</span>
                @php $pendingVendors = $adminBadges['pendingVendors']; @endphp
                @if($pendingVendors > 0)
                <span class="bg-orange-500 text-white text-xs rounded-full w-5 h-5 flex items-center justify-center flex-shrink-0">{{ $pendingVendors > 9 ? '9+' : $pendingVendors }}</span>
                @endif
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.vendor-payments.index'))
            <a href="{{ route('admin.vendor-payments.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.vendor-payments.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3v-6m-3 6v-1m1-5V4a1 1 0 00-1-1H4a1 1 0 00-1 1v16a1 1 0 001 1h16a1 1 0 001-1V8a1 1 0 00-1-1h-5a1 1 0 01-1-1V4"/></svg>
                <span>Seller Payments</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.vendors.index') && auth()->user()->canRoute('admin.products.index'))
            <a href="{{ route('admin.products.index', ['approval_status' => 'pending']) }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.products.index') && request('approval_status') === 'pending' ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                <span class="flex-1">Pending Products</span>
                @if($pendingProductCount > 0)<span class="bg-yellow-500 text-white text-xs rounded-full w-5 h-5 flex items-center justify-center flex-shrink-0">{{ $pendingProductCount > 9 ? '9+' : $pendingProductCount }}</span>@endif
            </a>
            @endif
            @php $pendingCategoryCount = $adminBadges['pendingCategories']; @endphp
            @if(auth()->user()->canRoute('admin.vendors.index') && auth()->user()->canRoute('admin.categories.index'))
            <a href="{{ route('admin.categories.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.categories.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/></svg>
                <span class="flex-1">Pending Categories</span>
                @if($pendingCategoryCount > 0)<span class="bg-yellow-500 text-white text-xs rounded-full w-5 h-5 flex items-center justify-center flex-shrink-0">{{ $pendingCategoryCount > 9 ? '9+' : $pendingCategoryCount }}</span>@endif
            </a>
            @endif
            </x-admin.nav-group>

            {{-- Inventory --}}
            <x-admin.nav-group name="inventory" title="Inventory">
            @if(auth()->user()->canRoute('admin.stock-management.index'))
            <a href="{{ route('admin.stock-management.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.stock-management.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
                <span>Stock Management</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.stock-adjustments.index'))
            <a href="{{ route('admin.stock-adjustments.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.stock-adjustments.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                <span>Stock History</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.stock-reasons.index'))
            <a href="{{ route('admin.stock-reasons.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.stock-reasons.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                <span>Stock Reasons</span>
            </a>
            @endif
            @php $lowStockCount = $adminBadges['outOfStock']; @endphp
            @if(auth()->user()->canRoute('admin.low-stock.index'))
            <a href="{{ route('admin.low-stock.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.low-stock.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                <span class="flex-1">Low Stock Alerts</span>
                @if($lowStockCount > 0)<span class="bg-red-500 text-white text-xs rounded-full px-1.5 py-0.5 font-semibold">{{ $lowStockCount }}</span>@endif
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.warehouses.index'))
            <a href="{{ route('admin.warehouses.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.warehouses.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                <span>Warehouses</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.warehouse-stock.index'))
            <a href="{{ route('admin.warehouse-stock.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.warehouse-stock.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                <span>Multi-Warehouse</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.stock-transfers.index'))
            <a href="{{ route('admin.stock-transfers.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.stock-transfers.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>
                <span>Stock Transfers</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.batches.index'))
            <a href="{{ route('admin.batches.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.batches.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                <span>Batch / Lot</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.barcodes.index'))
            <a href="{{ route('admin.barcodes.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.barcodes.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"/></svg>
                <span>Barcodes</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.sku-management.index'))
            <a href="{{ route('admin.sku-management.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.sku-management.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/></svg>
                <span>SKU Management</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.suppliers.index'))
            <a href="{{ route('admin.suppliers.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.suppliers.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                <span>Suppliers</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.purchases.index'))
            <a href="{{ route('admin.purchases.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.purchases.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/></svg>
                <span>Purchases</span>
            </a>
            @endif
            </x-admin.nav-group>

            {{-- Sales --}}
            <x-admin.nav-group name="sales" title="Sales">
            @if(auth()->user()->canRoute('admin.orders.index'))
            <a href="{{ route('admin.orders.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.orders.*') && !request()->routeIs('admin.orders.trash') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/></svg>
                <span>Orders</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.orders.trash'))
            <a href="{{ route('admin.orders.trash') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.orders.trash') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                <span>Deleted Orders</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.custom-invoices.index'))
            <a href="{{ route('admin.custom-invoices.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.custom-invoices.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 14l2 2 4-4M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                <span>Custom Invoices</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.checkout-leads.index'))
            <a href="{{ route('admin.checkout-leads.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.checkout-leads.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                <span class="flex-1">Incomplete Checkouts</span>
                @php $openLeads = \Illuminate\Support\Facades\Cache::remember('admin_badge:checkout_leads', 120, fn () => \App\Models\CheckoutLead::where('status', 'open')->where('last_activity_at', '<', now()->subMinutes(\App\Models\CheckoutLead::ACTIVE_MINUTES))->where('last_activity_at', '>', now()->subDays(3))->count()); @endphp
                @if($openLeads > 0)<span class="ml-auto bg-orange-500 text-white text-xs rounded-full px-1.5 py-0.5 font-semibold">{{ $openLeads > 99 ? '99+' : $openLeads }}</span>@endif
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.stock-alerts.index'))
            <a href="{{ route('admin.stock-alerts.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.stock-alerts.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
                <span class="flex-1">Stock Alerts</span>
                @php $waitingAlerts = \Illuminate\Support\Facades\Cache::remember('admin_badge:stock_alerts', 300, fn () => \App\Models\StockAlert::where('status', 'waiting')->count()); @endphp
                @if($waitingAlerts > 0)<span class="ml-auto bg-indigo-500 text-white text-xs rounded-full px-1.5 py-0.5 font-semibold">{{ $waitingAlerts > 99 ? '99+' : $waitingAlerts }}</span>@endif
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.returns.index'))
            <a href="{{ route('admin.returns.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.returns.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/></svg>
                <span>Returns</span>
                @php $pendingReturns = $adminBadges['pendingReturns']; @endphp
                @if($pendingReturns > 0)
                <span class="ml-auto bg-orange-500 text-white text-xs rounded-full w-5 h-5 flex items-center justify-center flex-shrink-0">{{ $pendingReturns > 9 ? '9+' : $pendingReturns }}</span>
                @endif
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.payments.index'))
            <a href="{{ route('admin.payments.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.payments.index') || request()->routeIs('admin.payments.show') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
                <span>Payments</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.payment-methods.index'))
            <a href="{{ route('admin.payment-methods.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.payment-methods.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4"/></svg>
                <span>Payment Methods</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.coupons.index'))
            <a href="{{ route('admin.coupons.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.coupons.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/></svg>
                <span>Coupons</span>
            </a>
            @endif
            </x-admin.nav-group>

            {{-- CRM --}}
            <x-admin.nav-group name="crm" title="CRM">
            @if(auth()->user()->canRoute('admin.crm.dashboard'))
            <a href="{{ route('admin.crm.dashboard') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.crm.dashboard') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                <span>CRM Dashboard</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.crm.contacts.index'))
            <a href="{{ route('admin.crm.contacts.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.crm.contacts.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                <span>Customers (360)</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.crm.leads.index'))
            <a href="{{ route('admin.crm.leads.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.crm.leads.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17V7m0 10a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2h2a2 2 0 012 2m0 10a2 2 0 002 2h2a2 2 0 002-2M9 7a2 2 0 012-2h2a2 2 0 012 2m0 10V7m0 10a2 2 0 002 2h2a2 2 0 002-2V7a2 2 0 00-2-2h-2a2 2 0 00-2 2"/></svg>
                <span>Leads Pipeline</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.crm.tasks.index'))
            <a href="{{ route('admin.crm.tasks.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.crm.tasks.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/></svg>
                <span>Tasks & Follow-ups</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.crm.segments.index'))
            <a href="{{ route('admin.crm.segments.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.crm.segments.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/></svg>
                <span>Segments</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.crm.analytics'))
            <a href="{{ route('admin.crm.analytics') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.crm.analytics') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
                <span>CRM Analytics</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.crm.settings'))
            <a href="{{ route('admin.crm.settings') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.crm.settings') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/></svg>
                <span>CRM Settings</span>
            </a>
            @endif
            </x-admin.nav-group>

            {{-- Fraud Checker — its own top-level nav group (not nested under Sales), since
                 checking a customer's courier delivery history before confirming a COD order
                 is its own frequent workflow, not just a settings/reporting sub-item. --}}
            <x-admin.nav-group name="fraud-checker" title="Fraud Checker">
            @if(auth()->user()->canRoute('admin.fraud-checker.index'))
            <a href="{{ route('admin.fraud-checker.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.fraud-checker.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                <span>Courier Fraud Check</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.blocks.index'))
            <a href="{{ route('admin.blocks.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.blocks.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/></svg>
                <span>Block Center</span>
            </a>
            @endif
            </x-admin.nav-group>

            {{-- Reports --}}
            <x-admin.nav-group name="reports" title="Reports">
            @if(auth()->user()->canRoute('admin.reports.index'))
            <a href="{{ route('admin.reports.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.reports.index') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
                <span>Overview</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.seo-insights.index'))
            <a href="{{ route('admin.seo-insights.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.seo-insights.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0zM10 7v3m0 0v3m0-3h3m-3 0H7"/></svg>
                <span>SEO Insights</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.page-speed.index'))
            <a href="{{ route('admin.page-speed.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.page-speed.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                <span>Page Speed</span>
            </a>
            @endif
            {{-- Report Center: one link per report group (each opens its first report; the
                 group's other reports are tabs on the page), built from App\Reports\ReportRegistry. --}}
            @foreach(\App\Reports\ReportRegistry::CATEGORIES as $rcSlug => [$rcLabel, , $rcIcon])
            @php $rcActive = request()->routeIs('admin.reports.show', 'admin.reports.category', 'admin.reports.' . $rcSlug) && (request()->route('category') ?? request()->route()->defaults['category'] ?? null) === $rcSlug; @endphp
            @if(isset($navReports[$rcSlug]))
            <a href="{{ route('admin.reports.category', $rcSlug) }}" @if($rcActive) aria-current="page" @endif
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ $rcActive ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $rcIcon }}"/></svg>
                <span>{{ $rcLabel }}</span>
            </a>
            @endif
            @endforeach
            @if(auth()->user()->canRoute('admin.expenses.index'))
            <a href="{{ route('admin.expenses.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.expenses.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2z"/></svg>
                <span>Expenses</span>
            </a>
            @endif
            </x-admin.nav-group>

            {{-- AI Blog — the autopilot that writes product-based posts --}}
            <x-admin.nav-group name="ai-blog" title="AI Blog">
            @if(auth()->user()->canRoute('admin.ai-blog.index'))
            <a href="{{ route('admin.ai-blog.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.ai-blog.index') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z"/></svg>
                <span>AI Dashboard</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.ai-blog.topics'))
            <a href="{{ route('admin.ai-blog.topics') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.ai-blog.topics*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/></svg>
                <span>Topic Planner</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.blog.posts.index'))
            <a href="{{ route('admin.blog.posts.index', ['status' => 'draft']) }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                <span>Drafts to Review</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.ai-blog.weak'))
            <a href="{{ route('admin.ai-blog.weak') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.ai-blog.weak') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 17h8m0 0V9m0 8l-8-8-4 4-6-6"/></svg>
                <span>Weak Posts</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.ai-blog.settings'))
            <a href="{{ route('admin.ai-blog.settings') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.ai-blog.settings') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                <span>AI Settings</span>
            </a>
            @endif
            </x-admin.nav-group>

            {{-- CMS --}}
            <x-admin.nav-group name="cms" title="CMS">
            @if(auth()->user()->canRoute('admin.blog.posts.index'))
            <a href="{{ route('admin.blog.posts.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.blog.posts.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z"/></svg>
                <span>Blog Posts</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.blog.analytics'))
            <a href="{{ route('admin.blog.analytics') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.blog.analytics*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
                <span>Blog Analytics</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.blog.categories.index'))
            <a href="{{ route('admin.blog.categories.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.blog.categories.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/></svg>
                <span>Blog Categories</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.banners.index'))
            <a href="{{ route('admin.banners.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.banners.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                <span>Banners</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.pages.index'))
            <a href="{{ route('admin.pages.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.pages.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                <span>Pages</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.seo-collections.index'))
            <a href="{{ route('admin.seo-collections.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.seo-collections.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0zM10 7v6m-3-3h6"/></svg>
                <span>Keyword Pages (SEO)</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.faqs.index'))
            <a href="{{ route('admin.faqs.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.faqs.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <span>FAQs</span>
            </a>
            @endif
            </x-admin.nav-group>

            {{-- Landing Pages --}}
            <x-admin.nav-group name="landing-pages" title="Landing Pages">
            @if(auth()->user()->canRoute('admin.landing-pages.index'))
            <a href="{{ route('admin.landing-pages.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.landing-pages.index') || request()->routeIs('admin.landing-pages.create') || request()->routeIs('admin.landing-pages.edit') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                <span>Landing Pages</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.landing-pages.report'))
            <a href="{{ route('admin.landing-pages.report') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.landing-pages.report') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
                <span>Landing Report</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.landing-pages.orders'))
            <a href="{{ route('admin.landing-pages.orders') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.landing-pages.orders') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                <span>Orders</span>
            </a>
            @endif
            </x-admin.nav-group>

            {{-- Marketing --}}
            <x-admin.nav-group name="marketing" title="Marketing">
            @if(auth()->user()->canRoute('admin.marketing.index'))
            <a href="{{ route('admin.marketing.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.marketing.index') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.488 9H15V3.512A9.025 9.025 0 0120.488 9z"/></svg>
                <span>Overview</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.flash-sales.index'))
            <a href="{{ route('admin.flash-sales.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.flash-sales.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                <span class="flex-1">Flash Sales</span>
                @php $liveFlash = $adminBadges['liveFlash']; @endphp
                @if($liveFlash > 0)<span class="w-2 h-2 bg-red-500 rounded-full animate-pulse"></span>@endif
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.promo-popups.index'))
            <a href="{{ route('admin.promo-popups.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.promo-popups.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="3" stroke-width="2"/><rect x="7" y="8" width="10" height="8" rx="1.5" stroke-width="2"/></svg>
                <span>Promo Popups</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.promo-codes.index'))
            <a href="{{ route('admin.promo-codes.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.promo-codes.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"/></svg>
                <span>Promo Codes</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.bundles.index'))
            <a href="{{ route('admin.bundles.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.bundles.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                <span>Bundles</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.cross-sell.index'))
            <a href="{{ route('admin.cross-sell.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.cross-sell.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>
                <span>Cross-Sell / Upsell</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.referrals.index'))
            <a href="{{ route('admin.referrals.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.referrals.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                <span class="flex-1">Referrals</span>
                @php $pendingRef = $adminBadges['pendingReferrals']; @endphp
                @if($pendingRef > 0)<span class="bg-orange-500 text-white text-xs rounded-full px-1.5 py-0.5 font-semibold">{{ $pendingRef }}</span>@endif
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.email-campaigns.index'))
            <a href="{{ route('admin.email-campaigns.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.email-campaigns.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                <span>Email Campaigns</span>
            </a>
            @endif
            </x-admin.nav-group>

            {{-- Notifications --}}
            <x-admin.nav-group name="notifications" title="Notifications">
            @if(auth()->user()->canRoute('admin.alerts.index'))
            <a href="{{ route('admin.alerts.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.alerts.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
                <span>Alerts (bell &amp; push)</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.notifications.index'))
            <a href="{{ route('admin.notifications.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.notifications.index') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
                <span>Overview</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.notifications.templates'))
            <a href="{{ route('admin.notifications.templates') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.notifications.templates*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                <span>Templates</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.notifications.logs'))
            <a href="{{ route('admin.notifications.logs') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.notifications.logs') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                <span>Delivery Logs</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.notifications.settings'))
            <a href="{{ route('admin.notifications.settings') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.notifications.settings') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                <span>Settings</span>
            </a>
            @endif
            </x-admin.nav-group>

            {{-- People --}}
            <x-admin.nav-group name="people" title="People">
            @if(auth()->user()->canRoute('admin.users.index'))
            <a href="{{ route('admin.users.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.users.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                <span>Users</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.roles.index'))
            <a href="{{ route('admin.roles.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.roles.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                <span>Roles & Permissions</span>
            </a>
            @endif
            </x-admin.nav-group>

            {{-- Support --}}
            <x-admin.nav-group name="support" title="Support">
            @php $openTicketCount = $adminBadges['openTickets']; @endphp
            @if(auth()->user()->canRoute('admin.support-tickets.index'))
            <a href="{{ route('admin.support-tickets.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.support-tickets.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 2a2 2 0 012 2v12a2 2 0 01-2 2H6l-4 4V4a2 2 0 012-2h14z"/></svg>
                <span class="flex-1">Support Tickets</span>
                @if($openTicketCount > 0)<span class="bg-orange-500 text-white text-xs rounded-full px-1.5 py-0.5 font-semibold">{{ $openTicketCount }}</span>@endif
            </a>
            @endif
            </x-admin.nav-group>

            {{-- Security --}}
            <x-admin.nav-group name="security" title="Security">
            @php $fraudFlagged = $adminBadges['fraudFlagged']; @endphp
            @if(auth()->user()->canRoute('admin.orders.index'))
            <a href="{{ route('admin.orders.index', ['fraud' => 1]) }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.orders.index') && request('fraud') ? 'bg-red-700 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                <span class="flex-1">Fraud Alerts</span>
                @if($fraudFlagged > 0)<span class="bg-red-500 text-white text-xs rounded-full px-1.5 py-0.5 font-semibold">{{ $fraudFlagged }}</span>@endif
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.activity-logs.index'))
            <a href="{{ route('admin.activity-logs.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.activity-logs.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                <span>Activity Log</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.audit-logs.index'))
            <a href="{{ route('admin.audit-logs.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.audit-logs.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/></svg>
                <span>Audit Logs</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.error-log.index'))
            <a href="{{ route('admin.error-log.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.error-log.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                <span>Error Log</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.backups.index'))
            <a href="{{ route('admin.backups.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.backups.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 7v10c0 2.21 3.58 4 8 4s8-1.79 8-4V7M4 7c0 2.21 3.58 4 8 4s8-1.79 8-4M4 7c0-2.21 3.58-4 8-4s8 1.79 8 4m0 5c0 2.21-3.58 4-8 4s-8-1.79-8-4"/></svg>
                <span>Backups</span>
            </a>
            @endif
            </x-admin.nav-group>

            {{-- Settings --}}
            <x-admin.nav-group name="settings" title="Settings">
            @if(auth()->user()->canRoute('admin.two-factor.show'))
            <a href="{{ route('admin.two-factor.show') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.two-factor.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                <span>Two-Factor Auth</span>
            </a>
            @endif
            @if($navSettings)
            <a href="{{ route('admin.settings.show', $navSettings) }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.settings.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                <span>General Settings</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.languages.index'))
            <a href="{{ route('admin.languages.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.languages.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5h12M9 3v2m1.048 9.5A18.022 18.022 0 016.412 9m6.088 9h7M11 21l5-10 5 10M12.751 5C11.783 10.77 8.07 15.61 3 18.129"/></svg>
                <span>Languages</span>
            </a>
            @endif
            @if(auth()->user()->canRoute('admin.translations.index'))
            <a href="{{ route('admin.translations.index') }}"
                class="flex items-center space-x-3 px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('admin.translations.*') ? 'bg-orange-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 8h10M7 12h4m1 8l-4-4H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-3l-4 4z"/></svg>
                <span>Translations</span>
            </a>
            @endif
            </x-admin.nav-group>

        </nav>

        <div class="sb-footer px-4 py-4 border-t border-gray-100 dark:border-gray-700 flex-shrink-0">
            <a href="{{ route('home') }}" title="Back to Store" class="sb-toplevel flex items-center space-x-3 px-3 py-2.5 rounded-lg text-sm text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800 transition">
                <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                <span>Back to Store</span>
            </a>
        </div>
    </aside>
    @include('partials.admin.sidebar-nav-behavior')

    <!-- Main Content -->
    <div class="flex-1 flex flex-col overflow-hidden min-w-0">
        <!-- Top Bar -->
        <header class="adm-top">

            <!-- Mobile hamburger -->
            <button type="button" @click="$store.adminSidebar.open = true" aria-label="Open menu" class="lg:hidden text-gray-600 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white -ml-1 p-1">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
            </button>

            <h1 class="text-lg font-bold text-gray-800 dark:text-gray-100 tracking-tight min-w-0 truncate hidden sm:block">@yield('title', 'Dashboard')</h1>

            <!-- Global Admin Quick Search -->
            <div class="adm-search relative flex-1 max-w-md hidden sm:block" x-data="{
                mOpen: false,
                focusBox() { this.mOpen = true; this.$nextTick(() => this.$refs.box.focus()); },
                query: '',
                products: [],
                orders: [],
                customers: [],
                categories: [],
                // Every navigable admin page/settings screen — filtered client-side so typing a
                // feature name like 'coupon' or 'tax' jumps straight there, not just DB records.
                // Fetched the first time the box is used and kept for the session (not embedded
                // in every page — it is ~20 KB the header would otherwise re-send on each click).
                allPages: window.__adminNavIndex || [],
                loadPages() {
                    if (window.__adminNavIndex || window.__adminNavIndexLoading) return;
                    window.__adminNavIndexLoading = fetch('{{ route('admin.nav-index') }}', { headers: { Accept: 'application/json' } })
                        .then(r => r.ok ? r.json() : [])
                        .then(list => { window.__adminNavIndex = list; this.allPages = list; })
                        .catch(() => {})
                        .finally(() => { window.__adminNavIndexLoading = null; });
                },
                open: false,
                loading: false,
                activeIndex: -1,
                requestSeq: 0,
                get pages() {
                    if (this.query.length < 2) return [];
                    const q = this.query.toLowerCase();
                    return this.allPages.filter(p => p.label.toLowerCase().includes(q)).slice(0, 6);
                },
                get flatResults() {
                    return [...this.products, ...this.orders, ...this.customers, ...this.categories, ...this.pages];
                },
                async fetchSuggestions() {
                    if (this.query.length < 2) { this.open = false; this.products = []; this.orders = []; this.customers = []; this.categories = []; return; }
                    this.loading = true;
                    const seq = ++this.requestSeq;
                    let data = {};
                    try {
                        const res = await fetch('{{ route('admin.search.suggest') }}?q=' + encodeURIComponent(this.query), { headers: { Accept: 'application/json' } });
                        if (res.ok) data = await res.json();
                    } catch (e) { /* offline / expired session: show no suggestions */ }
                    if (seq !== this.requestSeq) return; // a newer query already superseded this one
                    this.products = data.products || [];
                    this.orders = data.orders || [];
                    this.customers = data.customers || [];
                    this.categories = data.categories || [];
                    this.activeIndex = -1;
                    this.loading = false;
                    this.open = this.flatResults.length > 0;
                },
                go(url) { this.open = false; window.Turbo ? window.Turbo.visit(url) : (window.location.href = url); },
                onEnter() {
                    if (this.activeIndex >= 0 && this.flatResults[this.activeIndex]) {
                        this.go(this.flatResults[this.activeIndex].url);
                    }
                },
                moveActive(delta) {
                    if (!this.open) return;
                    const max = this.flatResults.length - 1;
                    this.activeIndex = Math.min(max, Math.max(0, this.activeIndex + delta));
                }
            }" :class="mOpen && 'is-m-open'" @click.outside="open = false; mOpen = false" @adm-search.window="focusBox()"
                 @keydown.window="if (($event.ctrlKey || $event.metaKey) && $event.key.toLowerCase() === 'k') { $event.preventDefault(); focusBox(); }">
                <div class="relative">
                    <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    <input type="text" x-ref="box"
                        x-model="query"
                        @input.debounce.300ms="fetchSuggestions()"
                        @focus="loadPages(); query.length > 1 && fetchSuggestions()"
                        @keydown.escape="open = false; mOpen = false; $el.blur()"
                        @keydown.down.prevent="moveActive(1)"
                        @keydown.up.prevent="moveActive(-1)"
                        @keydown.enter.prevent="onEnter()"
                        placeholder="Search products, orders, customers, pages…"
                        class="w-full pl-9 pr-4 py-2 text-sm border border-gray-200 dark:border-gray-700 rounded-full focus:outline-none focus:ring-4 focus:ring-orange-500/15 focus:border-orange-400 dark:focus:border-orange-500 bg-gray-50 dark:bg-gray-800 text-gray-800 dark:text-gray-100 transition-all"
                        autocomplete="off">
                    <span class="adm-kbd" aria-hidden="true">Ctrl K</span>
                </div>
                <div x-show="open" x-cloak
                     class="absolute top-full left-0 right-0 bg-white dark:bg-gray-800 shadow-xl rounded-xl border border-gray-100 dark:border-gray-700 z-50 mt-1 max-h-96 overflow-y-auto">

                    <!-- Products -->
                    <template x-if="products.length">
                        <div class="border-b border-gray-100 dark:border-gray-700">
                            <p class="px-3 pt-2 pb-1 text-[11px] font-semibold text-gray-400 dark:text-gray-500 uppercase tracking-wider">Products</p>
                            <template x-for="product in products" :key="'p-' + product.url">
                                <a :href="product.url" @click="open = false; query = ''"
                                   :class="flatResults.indexOf(product) === activeIndex ? 'bg-gray-50 dark:bg-gray-700' : ''"
                                   class="flex items-center px-3 py-2 hover:bg-gray-50 dark:hover:bg-gray-700 gap-3">
                                    <div class="w-8 h-8 bg-gray-100 dark:bg-gray-700 rounded-lg overflow-hidden flex-shrink-0 flex items-center justify-center">
                                        <img x-show="product.image" :src="product.image" class="w-full h-full object-cover">
                                        <svg x-show="!product.image" class="w-4 h-4 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                    </div>
                                    <div class="flex-1 min-w-0">
                                        <p class="text-sm font-medium text-gray-800 dark:text-gray-100 truncate" x-text="product.name"></p>
                                        <p class="text-xs text-gray-500 dark:text-gray-400" x-text="product.sku + ' · ' + product.price"></p>
                                    </div>
                                    <span :class="product.is_active ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'"
                                          class="text-xs px-1.5 py-0.5 rounded-full flex-shrink-0"
                                          x-text="product.is_active ? 'Active' : 'Inactive'"></span>
                                </a>
                            </template>
                        </div>
                    </template>

                    <!-- Orders -->
                    <template x-if="orders.length">
                        <div class="border-b border-gray-100 dark:border-gray-700">
                            <p class="px-3 pt-2 pb-1 text-[11px] font-semibold text-gray-400 dark:text-gray-500 uppercase tracking-wider">Orders</p>
                            <template x-for="order in orders" :key="'o-' + order.url">
                                <a :href="order.url" @click="open = false; query = ''"
                                   :class="flatResults.indexOf(order) === activeIndex ? 'bg-gray-50 dark:bg-gray-700' : ''"
                                   class="flex items-center px-3 py-2 hover:bg-gray-50 dark:hover:bg-gray-700 gap-3">
                                    <div class="w-8 h-8 bg-gray-100 dark:bg-gray-700 rounded-lg flex-shrink-0 flex items-center justify-center">
                                        <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/></svg>
                                    </div>
                                    <div class="flex-1 min-w-0">
                                        <p class="text-sm font-medium text-gray-800 dark:text-gray-100 truncate" x-text="order.order_number"></p>
                                        <p class="text-xs text-gray-500 dark:text-gray-400 truncate" x-text="(order.customer || 'Guest') + ' · ' + order.total"></p>
                                    </div>
                                    <span class="text-xs px-1.5 py-0.5 rounded-full flex-shrink-0 bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300 capitalize" x-text="order.status"></span>
                                </a>
                            </template>
                        </div>
                    </template>

                    <!-- Customers -->
                    <template x-if="customers.length">
                        <div class="border-b border-gray-100 dark:border-gray-700">
                            <p class="px-3 pt-2 pb-1 text-[11px] font-semibold text-gray-400 dark:text-gray-500 uppercase tracking-wider">Customers</p>
                            <template x-for="customer in customers" :key="'c-' + customer.url">
                                <a :href="customer.url" @click="open = false; query = ''"
                                   :class="flatResults.indexOf(customer) === activeIndex ? 'bg-gray-50 dark:bg-gray-700' : ''"
                                   class="flex items-center px-3 py-2 hover:bg-gray-50 dark:hover:bg-gray-700 gap-3">
                                    <div class="w-8 h-8 bg-orange-100 dark:bg-orange-900/40 rounded-full flex-shrink-0 flex items-center justify-center">
                                        <span class="text-orange-600 dark:text-orange-300 font-semibold text-xs" x-text="customer.name.charAt(0).toUpperCase()"></span>
                                    </div>
                                    <div class="flex-1 min-w-0">
                                        <p class="text-sm font-medium text-gray-800 dark:text-gray-100 truncate" x-text="customer.name"></p>
                                        <p class="text-xs text-gray-500 dark:text-gray-400 truncate" x-text="customer.email"></p>
                                    </div>
                                </a>
                            </template>
                        </div>
                    </template>

                    <!-- Categories & Brands -->
                    <template x-if="categories.length">
                        <div>
                            <p class="px-3 pt-2 pb-1 text-[11px] font-semibold text-gray-400 dark:text-gray-500 uppercase tracking-wider">Categories & Brands</p>
                            <template x-for="cat in categories" :key="'cat-' + cat.url">
                                <a :href="cat.url" @click="open = false; query = ''"
                                   :class="flatResults.indexOf(cat) === activeIndex ? 'bg-gray-50 dark:bg-gray-700' : ''"
                                   class="flex items-center px-3 py-2 hover:bg-gray-50 dark:hover:bg-gray-700 gap-3">
                                    <div class="w-8 h-8 bg-gray-100 dark:bg-gray-700 rounded-lg flex-shrink-0 flex items-center justify-center">
                                        <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/></svg>
                                    </div>
                                    <div class="flex-1 min-w-0">
                                        <p class="text-sm font-medium text-gray-800 dark:text-gray-100 truncate" x-text="cat.name"></p>
                                    </div>
                                    <span class="text-xs px-1.5 py-0.5 rounded-full flex-shrink-0 bg-gray-100 dark:bg-gray-700 text-gray-500 dark:text-gray-400" x-text="cat.type"></span>
                                </a>
                            </template>
                        </div>
                    </template>

                    <!-- Admin Pages & Settings -->
                    <template x-if="pages.length">
                        <div class="border-b border-gray-100 dark:border-gray-700">
                            <p class="px-3 pt-2 pb-1 text-[11px] font-semibold text-gray-400 dark:text-gray-500 uppercase tracking-wider">Pages</p>
                            <template x-for="page in pages" :key="'pg-' + page.url">
                                <a :href="page.url" @click="open = false; query = ''"
                                   :class="flatResults.indexOf(page) === activeIndex ? 'bg-gray-50 dark:bg-gray-700' : ''"
                                   class="flex items-center px-3 py-2 hover:bg-gray-50 dark:hover:bg-gray-700 gap-3">
                                    <div class="w-8 h-8 bg-gray-100 dark:bg-gray-700 rounded-lg flex-shrink-0 flex items-center justify-center">
                                        <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                                    </div>
                                    <div class="flex-1 min-w-0">
                                        <p class="text-sm font-medium text-gray-800 dark:text-gray-100 truncate" x-text="page.label"></p>
                                    </div>
                                    <span class="text-xs px-1.5 py-0.5 rounded-full flex-shrink-0 bg-gray-100 dark:bg-gray-700 text-gray-500 dark:text-gray-400" x-text="page.group"></span>
                                </a>
                            </template>
                        </div>
                    </template>

                    <div class="px-3 py-2 border-t border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-900">
                        <a :href="'{{ route('admin.products.index') }}?search=' + encodeURIComponent(query)"
                           class="text-xs text-orange-600 hover:text-orange-800 font-medium">
                            Search all products for "<span x-text="query"></span>" &rarr;
                        </a>
                    </div>
                </div>
            </div>

            <div class="flex items-center gap-3 ml-auto flex-shrink-0">
                <button type="button" class="adm-ico adm-m-only" @click="$dispatch('adm-search')" aria-label="Search">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                </button>
                @include('partials.admin.create-menu')

                @include('partials.admin.cache-menu')

                {{-- Alerts: new orders / newsletter signups — bell, toast, sound, phone push --}}
                @include('partials.admin.alerts-bell')

                {{-- Theme Toggle --}}
                @include('partials.theme-toggle')

                {{-- Previously just static text — there was no way to log out from inside
                     the admin panel at all short of navigating to /logout by hand. Same
                     Alpine dropdown pattern as the rest of this header (search, alerts
                     bell, theme toggle). --}}
                <div class="relative pl-2.5 border-l border-gray-100 dark:border-gray-800" x-data="{ open: false }" @keydown.escape.window="open = false">
                    <button type="button" @click="open = !open" :aria-expanded="open.toString()"
                            class="flex items-center space-x-2.5 rounded-lg pr-1.5 py-1 hover:bg-gray-50 dark:hover:bg-gray-800 transition-colors">
                        <div class="relative flex-shrink-0">
                            <x-avatar :user="auth()->user()" class="w-9 h-9 text-sm font-bold text-white bg-gradient-to-br from-orange-500 to-red-600 shadow-sm shadow-orange-600/20 ring-2 ring-white dark:ring-gray-900" />
                            <span class="absolute -bottom-0.5 -right-0.5 w-2.5 h-2.5 rounded-full bg-green-500 ring-2 ring-white dark:ring-gray-900" title="Online"></span>
                        </div>
                        <div class="hidden sm:block leading-tight text-left">
                            <span class="block text-sm font-semibold text-gray-700 dark:text-gray-200">{{ auth()->user()->name }}</span>
                            <span class="block text-[11px] text-gray-400 dark:text-gray-500 capitalize">{{ auth()->user()->role }}</span>
                        </div>
                        <svg class="hidden sm:block w-4 h-4 text-gray-400 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                    </button>

                    <div x-show="open" x-cloak @click.outside="open = false"
                         x-transition:enter="transition ease-out duration-150" x-transition:enter-start="opacity-0 scale-95 -translate-y-1" x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                         x-transition:leave="transition ease-in duration-100" x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-95"
                         class="absolute right-0 top-full mt-2 w-60 bg-white dark:bg-gray-800 rounded-xl shadow-xl ring-1 ring-black/5 dark:ring-white/10 overflow-hidden z-50">
                        <div class="px-4 py-3 border-b border-gray-100 dark:border-gray-700">
                            <p class="text-sm font-semibold text-gray-800 dark:text-gray-100 truncate">{{ auth()->user()->name }}</p>
                            <p class="text-xs text-gray-400 dark:text-gray-500 truncate">{{ auth()->user()->email }}</p>
                        </div>
                        <a href="{{ route('admin.profile') }}"
                           class="flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-600 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors">
                            <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                            My profile &amp; photo
                        </a>
                        <a href="{{ route('home') }}" target="_blank" rel="noopener"
                           class="flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-600 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors">
                            <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                            View Storefront
                        </a>
                        {{-- phones: the top bar has no room for its own button --}}
                        @if(auth()->user()->canRoute('admin.cache.clear'))
                            <details class="sm:hidden border-t border-gray-100 dark:border-gray-700">
                                <summary class="px-4 py-2.5 text-sm text-gray-600 dark:text-gray-300 cursor-pointer">Clear cache</summary>
                                <div class="px-1 pb-2">@include('partials.admin.cache-actions')</div>
                            </details>
                        @endif
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit"
                                    class="flex items-center gap-2.5 w-full px-4 py-2.5 text-sm text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-500/10 transition-colors border-t border-gray-100 dark:border-gray-700">
                                <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                                Log Out
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        @include('partials.admin.flash')

        <!-- Page Content -->
        {{-- Below lg the scroll box ends above the fixed bottom nav (margin, not padding), so a
             page's `sticky bottom-0` save bar sticks just above the nav instead of under it. --}}
        <main class="relative flex-1 overflow-y-auto p-4 sm:p-6 mb-[calc(4.25rem+env(safe-area-inset-bottom))] lg:mb-0" data-turbo-scroll @if($errors->any() || session('error')) data-has-errors @endif>
            {{-- Most admin forms have no @error lines of their own, so a failed validation used to
                 look like the save button did nothing. Short on purpose: forms that do list their
                 errors get only this one-line duplicate. --}}
            @if($errors->any())
            <div class="mb-4 flex items-start gap-2 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">
                <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <p class="min-w-0 break-words"><span class="font-semibold">Couldn't save:</span> {{ $errors->first() }}@if($errors->count() > 1) <span class="opacity-75">(and {{ $errors->count() - 1 }} more)</span>@endif</p>
            </div>
            @endif
            @yield('content')
        </main>
    </div>
</div>

@include('partials.admin.bottom-nav')

@stack('scripts')
</body>
</html>
