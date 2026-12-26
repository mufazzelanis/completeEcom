<?php

namespace App\Support;

use App\Http\Middleware\VisitorId;
use App\Models\ActivityLog;
use App\Models\Cart;
use App\Models\FlashSale;
use App\Models\Product;
use App\Models\ProductView;
use App\Models\SearchQuery;
use App\Models\Setting;
use App\Models\Wishlist;
use App\Services\Personalization;
use App\Services\SpamGuard;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ready-made copies of the busiest storefront pages (home, shop, category, brand, product) for
 * visitors who see exactly what everybody sees — Settings → Speed & Traffic.
 *
 * What keeps it safe:
 *  - only guests with an empty cart, no message waiting, and (home) no browsing history of their own;
 *  - whatever belongs to one visitor (form token, tracking ids, times, "recently viewed") is taken out
 *    of the copy and put back fresh for each visitor; a page still holding any of it is not kept;
 *  - a copy counts only while the shop is unchanged: StorefrontCache's version (every product, stock,
 *    price, banner… change), the settings and the built CSS/JS are part of its stamp;
 *  - session, blocked visitors, language, live visitors, view counts and Meta events run as before.
 * Cart and checkout never come from here and always check price and stock again.
 */
class PageCache
{
    public const ROUTES = ['home', 'shop.index', 'shop.category', 'shop.brand', 'products.show'];
    public const DURATIONS = [60 => '1 minute', 120 => '2 minutes', 300 => '5 minutes', 600 => '10 minutes'];

    /** How long an outdated copy stays around, to answer with while one visitor's request renews it. */
    private const GRACE = 1800;
    private const SORTS = ['relevance', 'price_low', 'price_high', 'name', 'popular', 'trending', 'latest'];

    /** Request attributes the page's own code leaves for us. */
    public const PAGEVIEW_ID = 'page_cache.pv';
    public const VIEW_CONTENT_ID = 'page_cache.vc';
    public const RELATED_IDS = 'page_cache.related';

    private const T_CSRF = '@@pc:csrf@@';
    private const T_PV = '@@pc:pv@@';
    private const T_VC = '@@pc:vc@@';
    private const T_VISITOR = '@@pc:visitor@@';
    private const T_NOW = '@@pc:now@@';
    private const T_NOW_MS = '@@pc:nowms@@';
    public const RECENT_OPEN = '<!--pc:recent-->';
    public const RECENT_CLOSE = '<!--/pc:recent-->';
    public const BEACON = '<!--pc:beacon-->';

    public static function enabled(): bool
    {
        // while `npm run dev` runs, templates are being edited: always show the real thing
        return (string) setting('page_cache_enabled', '1') === '1' && ! Vite::isRunningHot();
    }

    public static function ttl(): int
    {
        $ttl = (int) setting('page_cache_seconds', 120);

        return isset(self::DURATIONS[$ttl]) ? $ttl : 120;
    }

    public static function store(): Repository
    {
        return Cache::store(config('cache.pages_store', 'pages'));
    }

    public static function flush(): void
    {
        StorefrontCache::bump(); // every kept copy is outdated from here on
        // emptying is only for the store that holds nothing else; a shared one (Redis) also has locks, limits, sessions
        if (config('cache.pages_store') === 'pages' && config('cache.default') !== 'pages') {
            self::store()->flush();
        }
    }

    /** The address part of the key, or null when this address is never kept. */
    public static function key(Request $request): ?string
    {
        if (! $request->isMethod('GET') || ! $request->routeIs(self::ROUTES) || $request->ajax()
            || $request->expectsJson() || $request->headers->has('Turbo-Frame')) {
            return null;
        }
        $query = self::ownQuery($request);
        foreach ($query as $name => $value) {
            $known = match (true) {
                ! $request->routeIs('shop.*') => false,
                $name === 'page' => preg_match('/^[1-9]\d{0,2}$/', (string) $value) === 1,
                $name === 'sort' => in_array($value, self::SORTS, true),
                default => in_array($name, ['on_sale', 'in_stock', 'featured'], true) && $value === '1',
            };
            if (! $known) {
                return null;
            }
        }
        ksort($query);

        return 'page:' . sha1(implode('|', [
            $request->getSchemeAndHttpHost(), $request->getBaseUrl(), $request->getPathInfo(), http_build_query($query), app()->getLocale(),
            ActivityLog::isBotUserAgent((string) $request->userAgent()) ? 'bot' : 'visitor', // popups are not for bots
        ]));
    }

    /** The query without advertising marks: they change where a visit is counted, not what the page shows. */
    public static function ownQuery(Request $request): array
    {
        return array_filter($request->query(), fn ($name) => ! preg_match(
            '/^(utm_\w+|fbclid|gclid|gbraid|wbraid|gad_\w+|dclid|msclkid|ttclid|twclid|igshid|srsltid|mc_cid|mc_eid|_ga|_gl|fb_\w+)$/', (string) $name
        ), ARRAY_FILTER_USE_KEY);
    }

    /** Does this visitor see the page everybody sees? */
    public static function sharedView(Request $request): bool
    {
        if (auth()->check() || ! $request->hasSession()) {
            return false;
        }
        $session = $request->session();
        if ($session->get('_flash.old') || $session->get('_flash.new') || $session->has('errors')) {
            return false; // "Added to cart", a form error…
        }
        if (setting('facebook_pixel_id', '') && ($vid = VisitorId::of($request)) && is_array(Cache::get('capi_who:' . $vid))) {
            return false; // a returning customer: the pixel carries their own (hashed) details
        }
        if (! filled($request->cookie(config('session.cookie')))) {
            return true; // first page of a visit: nothing can be stored under this session yet
        }
        $id = $session->getId();
        if (Cart::where('session_id', $id)->exists()) {
            return false;
        }
        if ($request->routeIs('home')) {
            return ! ProductView::where('session_id', $id)->exists() && ! SearchQuery::where('session_id', $id)->exists();
        }

        return ! $request->routeIs('products.show') || ! Wishlist::where('session_id', $id)->exists();
    }

    /** Changes whenever anything the pages show changes. */
    public static function stamp(): string
    {
        $manifest = public_path('build/manifest.json');

        return StorefrontCache::version() . '.' . Setting::fingerprint() . '.' . (is_file($manifest) ? filemtime($manifest) : 0);
    }

    /** @return array{body: string, stamp: string, until: int}|null */
    public static function find(string $key): ?array
    {
        $entry = self::store()->get($key);

        return is_array($entry) && isset($entry['body'], $entry['stamp'], $entry['until']) ? $entry : null;
    }

    public static function isFresh(array $entry, string $stamp): bool
    {
        return $entry['stamp'] === $stamp && $entry['until'] > now()->getTimestamp();
    }

    /** Keeps a neutral copy of the page; false when it holds something of this visitor's. */
    public static function keep(string $key, string $stamp, Request $request, Response $response): bool
    {
        if ($response->getStatusCode() !== 200 || $response->headers->getCookies()
            || ! str_starts_with((string) $response->headers->get('Content-Type', 'text/html'), 'text/html')) {
            return false;
        }
        $html = self::neutral((string) $response->getContent(), $request);
        if ($html === null) {
            return false;
        }

        $now = now()->getTimestamp();
        // a flash price must not outlive its sale (nor hide the start of one)
        $edge = FlashSale::where('is_active', true)->get(['starts_at', 'ends_at'])
            ->flatMap(fn ($s) => [$s->starts_at?->getTimestamp(), $s->ends_at?->getTimestamp()])
            ->filter(fn ($t) => $t && $t > $now)->min();
        $until = min($now + self::ttl(), $edge ?? PHP_INT_MAX);

        self::store()->put($key, [
            'body' => gzencode($html, 5),
            'stamp' => $stamp,
            'until' => $until,
            'related' => (array) $request->attributes->get(self::RELATED_IDS, []),
            'link' => collect(Vite::preloadedAssets())->map(fn ($a, $url) => "<{$url}>; " . implode('; ', $a))->join(', '),
        ], self::ttl() + self::GRACE);

        return true;
    }

    private static function neutral(string $html, Request $request): ?string
    {
        if ($html === '' || str_contains($html, '@@pc:') || ! str_contains($html, '</html>')) {
            return null;
        }
        $vid = (string) VisitorId::of($request);
        $html = strtr($html, array_filter([
            (string) $request->session()->token() => self::T_CSRF,
            (string) $request->attributes->get(self::PAGEVIEW_ID) => self::T_PV,
            (string) $request->attributes->get(self::VIEW_CONTENT_ID) => self::T_VC,
            hash('sha256', 'v:' . $vid) => self::T_VISITOR,
        ], fn ($k) => $k !== '', ARRAY_FILTER_USE_KEY));
        $html = preg_replace(
            ['/(name="' . preg_quote(SpamGuard::timestampField(), '/') . '" value=")\d+"/', '/(skew: )\d{13}( - Date\.now\(\))/',
                '/' . preg_quote(self::RECENT_OPEN, '/') . '.*?' . preg_quote(self::RECENT_CLOSE, '/') . '/s'],
            ['${1}' . self::T_NOW . '"', '${1}' . self::T_NOW_MS . '${2}', self::RECENT_OPEN . self::RECENT_CLOSE],
            $html
        );
        if ($html === null) {
            return null;
        }

        // the last check: nothing that names this visitor, or the ad they came from, may be left
        $own = array_filter([$request->session()->getId(), $vid, (string) $request->cookie('_fbp'), (string) $request->cookie('_fbc')]);
        foreach (array_diff_key($request->query(), self::ownQuery($request)) as $name => $value) {
            $own[] = $name . '=';
        }
        foreach ($own as $text) {
            if (str_contains($html, $text)) {
                return null;
            }
        }

        return $html;
    }

    /** The kept page made this visitor's own, with everything a normal page view records. */
    public static function respond(array $entry, Request $request): ?Response
    {
        $html = @gzdecode($entry['body']);
        if (! is_string($html) || $html === '') {
            return null;
        }

        $viewContentId = (string) \Illuminate\Support\Str::uuid();
        $recent = $beacon = '';
        $product = $request->route('product');
        if ($request->routeIs('products.show')) {
            if (! $product instanceof Product) {
                return null;
            }
            // read before this view is recorded, like the page itself does
            $related = $entry['related'] ?? [];
            $items = filled($request->cookie(config('session.cookie')))
                ? Personalization::recentlyViewed($product->id, 12)->reject(fn ($p) => in_array($p->id, $related, true))->values()
                : collect();
            $recent = $items->isEmpty() ? '' : view('partials.recently-viewed', ['items' => $items, 'class' => 'mt-12'])->render();
            $token = PageView::record('product', $product->id, ['event' => $viewContentId]);
            $beacon = $token ? view('partials.page-view-beacon', ['pageViewToken' => $token])->render() : '';
        }

        $html = strtr($html, [
            self::T_CSRF => $request->session()->token(),
            self::T_PV => (string) (str_contains($html, self::T_PV) ? PageView::metaPageView() : ''),
            self::T_VC => $viewContentId,
            self::T_VISITOR => hash('sha256', 'v:' . VisitorId::of($request)),
            self::T_NOW => (string) now()->getTimestamp(),
            self::T_NOW_MS => (string) (int) round(microtime(true) * 1000),
            self::RECENT_OPEN . self::RECENT_CLOSE => $recent,
            self::BEACON => $beacon,
        ]);

        $response = response($html);
        if (! empty($entry['link'])) {
            $response->headers->set('Link', $entry['link']);
        }

        return $response;
    }

    /** Removes files of copies nobody asked for again (the file store only drops a file when it is read). */
    public static function prune(): int
    {
        $removed = 0;
        foreach (self::files() as $file) {
            if ($file->getMTime() < time() - max(array_keys(self::DURATIONS)) - self::GRACE && @unlink($file->getPathname())) {
                $removed++;
            }
        }

        return $removed;
    }

    /** @return array{pages: int, bytes: int} */
    public static function size(): array
    {
        $size = ['pages' => 0, 'bytes' => 0];
        foreach (self::files() as $file) {
            $size['pages']++;
            $size['bytes'] += $file->getSize();
        }

        return $size;
    }

    /** @return iterable<\SplFileInfo> */
    private static function files(): iterable
    {
        $dir = config('cache.stores.pages.path');
        if (! is_dir($dir)) {
            return [];
        }

        return new \CallbackFilterIterator(
            new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)),
            fn (\SplFileInfo $f) => $f->isFile() && $f->getFilename()[0] !== '.'
        );
    }
}
