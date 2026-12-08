@extends('layouts.admin')
@section('title')@yield('settings-title', 'Settings')@endsection

@section('content')
@php
$navGroups = [
    'Site' => [
        ['group' => 'business',     'label' => 'Business Profile',  'icon' => 'M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4', 'route' => 'admin.business.index'],
        ['group' => 'general',      'label' => 'General',           'icon' => 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z M15 12a3 3 0 11-6 0 3 3 0 016 0z'],
        ['group' => 'branding',     'label' => 'Branding',          'icon' => 'M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z'],
        ['group' => 'header',       'label' => 'Header',            'icon' => 'M4 6h16M4 10h16M4 14h16M4 18h16'],
        ['group' => 'footer',       'label' => 'Footer',            'icon' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
    ],
    'Regional' => [
        ['group' => 'localization', 'label' => 'Localization',      'icon' => 'M3 5h12M9 3v2m1.048 9.5A18.022 18.022 0 016.412 9m6.088 9h7M11 21l5-10 5 10M12.751 5C11.783 10.77 8.07 15.61 3 18.129'],
        ['group' => 'currency',     'label' => 'Currency',          'icon' => 'M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z'],
        ['group' => 'tax',          'label' => 'Tax',               'icon' => 'M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z'],
    ],
    'Commerce' => [
        ['group' => 'shipping',     'label' => 'Shipping',          'icon' => 'M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4'],
        ['group' => 'payment',      'label' => 'Payment Gateways',  'icon' => 'M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z'],
        ['group' => 'orders',       'label' => 'Orders',            'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2'],
        ['group' => 'invoice',      'label' => 'Invoice',           'icon' => 'M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z'],
        ['group' => 'fraud_checker', 'label' => 'Fraud Checker',    'icon' => 'M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z'],
    ],
    'Communication' => [
        ['group' => 'email',        'label' => 'Email & SMTP',      'icon' => 'M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z'],
        ['group' => 'sms',          'label' => 'SMS & WhatsApp',    'icon' => 'M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z'],
        ['group' => 'notifications','label' => 'Notifications',     'icon' => 'M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9'],
    ],
    'Content & SEO' => [
        ['group' => 'seo',          'label' => 'SEO',               'icon' => 'M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z'],
        // its own page (RedirectController), not a settings group — hence 'route'
        ['group' => 'redirects',    'label' => 'Redirects',         'icon' => 'M13 7l5 5m0 0l-5 5m5-5H6', 'route' => 'admin.redirects.index'],
        ['group' => 'social',       'label' => 'Social Media',      'icon' => 'M17 8h2a2 2 0 012 2v6a2 2 0 01-2 2h-2v4l-4-4H9a1.994 1.994 0 01-1.414-.586m0 0L11 14h4a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2v4l.586-.586z'],
        ['group' => 'pages',        'label' => 'Page Settings',     'icon' => 'M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z'],
    ],
    'Marketing' => [
        ['group' => 'facebook_pixel', 'label' => 'Facebook Pixel',    'icon' => 'M17 8h2a2 2 0 012 2v6a2 2 0 01-2 2h-2v4l-4-4H9a1.994 1.994 0 01-1.414-.586m0 0L11 14h4a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2v4l.586-.586z'],
        ['group' => 'google_ads',     'label' => 'Google Analytics & Ads', 'icon' => 'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z'],
        ['group' => 'ads',            'label' => 'Advertisements',    'icon' => 'M7 8h10M7 12h4m1 8l-4-4H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-3l-4 4z'],
    ],
    'Design' => [
        ['group' => 'watermark',    'label' => 'Watermark',         'icon' => 'M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z', 'route' => 'admin.watermark.index'],
        ['group' => 'categories_display', 'label' => 'Category Display', 'icon' => 'M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z'],
        ['group' => 'shop_ranking', 'label' => 'Shop Sorting', 'icon' => 'M13 7h8m0 0v8m0-8l-8 8-4-4-6 6'],
        ['group' => 'theme',        'label' => 'Theme & Design',   'icon' => 'M7 21a4 4 0 01-4-4V5a2 2 0 012-2h4a2 2 0 012 2v12a4 4 0 01-4 4zm0 0h12a2 2 0 002-2v-4a2 2 0 00-2-2h-2.343M11 7.343l1.657-1.657a2 2 0 012.828 0l2.829 2.829a2 2 0 010 2.828l-8.486 8.485M7 17h.01'],
    ],
    'System' => [
        ['group' => 'security',     'label' => 'Security',          'icon' => 'M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z'],
        ['group' => 'maintenance',  'label' => 'Maintenance',       'icon' => 'M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4'],
        ['group' => 'api',          'label' => 'API & Integrations','icon' => 'M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4'],
    ],
];
$currentGroup = request()->routeIs('admin.redirects.*') ? 'redirects' : (request()->routeIs('admin.watermark.*') ? 'watermark' : (request()->routeIs('admin.business.*') ? 'business' : request()->route('group', 'general')));
@endphp

{{-- flex-col on mobile — same reasoning as admin/reports/layout.blade.php: a fixed w-52
     sidebar next to a phone-width viewport left almost nothing for the actual settings
     form. Side-by-side again from lg: up. --}}
<div class="flex flex-col lg:flex-row gap-5">
    {{-- Mobile: every settings section flattened into one horizontally-scrolling pill row,
         hidden from lg: up where the full grouped sidebar takes over. --}}
    <nav class="lg:hidden -mx-4 px-4 flex gap-2 overflow-x-auto scrollbar-hide pb-1">
        @foreach($navGroups as $items)
            @foreach($items as $item)
            <a href="{{ isset($item['route']) ? route($item['route']) : route('admin.settings.show', $item['group']) }}"
               class="shrink-0 flex items-center gap-1.5 px-3 py-2 rounded-full text-xs font-medium whitespace-nowrap transition
                      {{ $currentGroup === $item['group'] ? 'bg-orange-600 text-white' : 'bg-white border border-gray-200 text-gray-600' }}">
                <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $item['icon'] }}"/>
                </svg>
                {{ $item['label'] }}
            </a>
            @endforeach
        @endforeach
    </nav>

    {{-- Settings Sidebar Nav (desktop) --}}
    <div class="hidden lg:block w-52 flex-shrink-0 space-y-1">
        @foreach($navGroups as $sectionLabel => $items)
        <div class="bg-white rounded-xl shadow-sm border overflow-hidden mb-2">
            <div class="px-3 py-2 bg-gray-50 border-b">
                <p class="text-xs font-semibold text-gray-500 uppercase tracking-wider">{{ $sectionLabel }}</p>
            </div>
            @foreach($items as $item)
            <a href="{{ isset($item['route']) ? route($item['route']) : route('admin.settings.show', $item['group']) }}"
               class="flex items-center gap-2.5 px-3 py-2 text-sm transition
                      {{ $currentGroup === $item['group'] ? 'bg-orange-600 text-white' : 'text-gray-600 hover:bg-gray-50 hover:text-orange-600' }}">
                <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $item['icon'] }}"/>
                </svg>
                <span class="font-medium">{{ $item['label'] }}</span>
            </a>
            @endforeach
        </div>
        @endforeach
    </div>

    {{-- Settings Content --}}
    <div class="flex-1 min-w-0 space-y-5">
        @if(session('success'))
        <div x-data="{ show: true }" x-show="show" x-init="setTimeout(()=>show=false,3500)"
             class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
            <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            {{ session('success') }}
        </div>
        @endif
        @if(session('error'))
        <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">{{ session('error') }}</div>
        @endif

        @yield('settings-content')
    </div>
</div>
@endsection

@push('scripts')
<script>
    // Every settings group's "Save ... Settings" form posts to the same
    // admin.settings.update route (identified by its PATCH-spoof field) — intercept
    // it here once instead of editing all ~24 group views individually. Forms with a
    // file input are left alone (normal full-page submit) because their previews
    // (logos, signature image, etc.) are rendered from the reloaded page's own HTML,
    // not updated via JS.
    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('form').forEach((form) => {
            if (!form.querySelector('input[name="_method"][value="PATCH"]')) return;
            if (form.querySelector('input[type="file"]')) return;

            const submitBtn = form.querySelector('button[type="submit"]');
            if (!submitBtn) return;
            const originalLabel = submitBtn.innerHTML;

            form.addEventListener('submit', async (e) => {
                e.preventDefault();
                submitBtn.disabled = true;
                submitBtn.innerHTML = `
                    <svg class="animate-spin -ml-1 mr-1.5 h-4 w-4 inline" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                    </svg>Saving...`;

                try {
                    const res = await fetch(form.action, {
                        method: 'POST',
                        body: new FormData(form),
                        headers: { 'Accept': 'application/json' },
                    });
                    const data = await res.json().catch(() => ({}));
                    settingsToast(res.ok, data.message || (res.ok ? 'Settings saved successfully.' : 'Something went wrong — please try again.'));
                } catch (err) {
                    settingsToast(false, 'Network error — please try again.');
                } finally {
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = originalLabel;
                }
            });
        });
    });

    function settingsToast(success, message) {
        document.getElementById('settings-ajax-toast')?.remove();
        const toast = document.createElement('div');
        toast.id = 'settings-ajax-toast';
        toast.className = `fixed top-20 right-5 z-[100] px-4 py-3 rounded-xl text-sm font-medium shadow-lg flex items-center gap-2 text-white ${success ? 'bg-green-600' : 'bg-red-600'}`;
        toast.textContent = message;
        document.body.appendChild(toast);
        setTimeout(() => toast.remove(), 3500);
    }
</script>
@endpush
