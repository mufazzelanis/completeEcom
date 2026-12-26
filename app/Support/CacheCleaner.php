<?php

namespace App\Support;

use App\Models\Redirect;
use App\Models\Setting;
use App\Support\Access\Access;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The admin's "Clear cache" button. Only copies that are made again by themselves are dropped, by name.
 * Never Cache::flush(): the same store holds sign-in limits, locks of running jobs, visitors' ad and
 * location details, Google tokens, and (on Redis) possibly everybody's session and cart.
 */
class CacheCleaner
{
    public const SCOPES = [
        'storefront' => ['Storefront', 'Pages, menus, banners, search and sitemap'],
        'admin' => ['Admin panel', 'Counters, report lists and permissions'],
        'all' => ['Everything', 'Storefront and admin panel together'],
    ];

    private const STOREFRONT_KEYS = ['sitemap_xml', 'search:trending', 'personalization:category_slugs', 'live:landing_slugs', 'watermark:excluded', 'email_site_url'];

    private const ADMIN_KEYS = ['admin_sidebar_badges', 'admin_badge:checkout_leads', 'admin_badge:stock_alerts',
        'activity_log:event_types', 'activity_log:user_ids', 'popularity_signals_admin'];

    /** Keys with a changing end; found by name only where the store can be searched (they last minutes anyway). */
    private const PREFIXES = ['storefront' => ['google_feed:', 'slugmatch:', 'notfound:', 'fbt:'], 'admin' => ['report-filter:']];

    public static function clear(string $scope): void
    {
        $scopes = $scope === 'all' ? ['storefront', 'admin'] : [$scope];

        Setting::bust();
        if (in_array('storefront', $scopes, true)) {
            PageCache::flush();
            array_map(Cache::forget(...), [...self::STOREFRONT_KEYS, Redirect::CACHE_KEY]);
        }
        if (in_array('admin', $scopes, true)) {
            Access::flush();
            array_map(Cache::forget(...), self::ADMIN_KEYS);
        }
        foreach ($scopes as $s) {
            self::forgetPrefixes(self::PREFIXES[$s]);
        }

        // templates and code just uploaded; both are prepared again on the next page view
        Artisan::call('view:clear');
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
    }

    private static function forgetPrefixes(array $prefixes): void
    {
        if (config('cache.stores.' . config('cache.default') . '.driver') !== 'database') {
            return;
        }
        $table = config('cache.stores.' . config('cache.default') . '.table', 'cache');
        foreach ($prefixes as $prefix) {
            DB::table($table)->where('key', 'like', addcslashes(Cache::getPrefix() . $prefix, '%_\\') . '%')->delete();
        }
    }
}
