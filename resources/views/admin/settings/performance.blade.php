@extends('admin.settings.layout')
@section('settings-title', 'Speed & Traffic')

{{-- The page cache's switch (App\Support\PageCache) and the server settings that matter when many people come at once. --}}
@php
    use App\Support\PageCache;
    $on = (string) setting('page_cache_enabled', '1') === '1';
    $size = PageCache::size();
    $opcache = function_exists('opcache_get_status') && filter_var(ini_get('opcache.enable'), FILTER_VALIDATE_BOOLEAN);
    $checks = [
        [! config('app.debug'), 'Debug mode is off', 'On a live site set APP_DEBUG=false in .env. Error pages can otherwise show private details.'],
        [app()->environment('production'), 'Site runs in production mode', 'On the live site set APP_ENV=production in .env.'],
        [app()->configurationIsCached() && app()->routesAreCached(), 'Settings and routes are prepared', 'Run "php artisan optimize" after every upload to the live site.'],
        [$opcache, 'PHP OPcache is on', 'Switch on OPcache in the hosting\'s PHP settings. It makes every page start much faster.'],
        [! in_array(config('cache.default'), ['database', 'array'], true), 'Fast cache store', 'The cache is kept in the database. With Redis on the server, set CACHE_STORE=redis for heavy traffic.'],
        [! in_array(config('session.driver'), ['database', 'array'], true), 'Fast session store', 'Sessions are kept in the database. With Redis on the server, set SESSION_DRIVER=redis for heavy traffic.'],
    ];
@endphp

@section('settings-content')
<form method="POST" action="{{ route('admin.settings.update', 'performance') }}" class="space-y-5">
    @csrf @method('PATCH')
    <div class="bg-white rounded-xl shadow-sm border p-6 space-y-5">
        <div class="flex items-start justify-between gap-4">
            <div>
                <h2 class="text-base font-semibold text-gray-900">Ready-made pages</h2>
                <p class="text-sm text-gray-500 mt-1">Home, shop, category, brand and product pages are kept ready for visitors who are not signed in, so many people can open them at once.</p>
            </div>
            <label class="relative inline-flex items-center cursor-pointer flex-shrink-0">
                <input type="hidden" name="page_cache_enabled" value="0">
                <input type="checkbox" name="page_cache_enabled" value="1" class="sr-only peer" aria-label="Ready-made pages" @checked($on)>
                <div class="w-11 h-6 bg-gray-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition peer-checked:bg-green-600"></div>
            </label>
        </div>
        <div>
            <label for="page_cache_seconds" class="block text-sm font-medium text-gray-700 mb-1">Make a new copy at least every</label>
            <select id="page_cache_seconds" name="page_cache_seconds" class="w-full sm:w-56 border rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-orange-500">
                @foreach(PageCache::DURATIONS as $seconds => $label)
                    <option value="{{ $seconds }}" @selected(PageCache::ttl() === $seconds)>{{ $label }}</option>
                @endforeach
            </select>
            <p class="text-xs text-gray-500 mt-1">A changed price, stock, banner or setting shows right away. This is only the longest a copy can last without any change.</p>
        </div>
        <p class="text-sm text-gray-500">Signed-in customers, visitors with something in the cart, cart and checkout always get a live page.</p>
        <p class="text-sm text-gray-700">{{ number_format($size['pages']) }} {{ Str::plural('page', $size['pages']) }} ready now · {{ number_format($size['bytes'] / 1048576, 1) }} MB</p>
    </div>

    <button type="submit" class="bg-orange-600 hover:bg-orange-700 text-white px-6 py-2.5 rounded-lg text-sm font-semibold transition">Save and refresh all pages</button>
</form>

<div class="bg-white rounded-xl shadow-sm border p-6">
    <h2 class="text-base font-semibold text-gray-900">Is this server ready for traffic?</h2>
    <ul class="mt-4 space-y-3">
        @foreach($checks as [$ok, $title, $help])
        <li class="flex items-start gap-3">
            <span class="mt-0.5 w-5 h-5 rounded-full flex items-center justify-center text-xs font-bold text-white flex-shrink-0 {{ $ok ? 'bg-green-600' : 'bg-amber-500' }}" aria-hidden="true">{{ $ok ? '✓' : '!' }}</span>
            <div class="min-w-0">
                <p class="text-sm font-medium text-gray-900">{{ $title }}<span class="sr-only">: {{ $ok ? 'yes' : 'not yet' }}</span></p>
                @unless($ok)<p class="text-sm text-gray-500">{{ $help }}</p>@endunless
            </div>
        </li>
        @endforeach
    </ul>
</div>
@endsection
