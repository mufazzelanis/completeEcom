<?php

namespace App\Http\Middleware;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Support\SlugMatcher;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cleans up URLs this site never had but that search engines and SEO tools keep requesting —
 * left over from a WooCommerce/WordPress shop that used this domain before, or invented by
 * spam backlink networks (Moz showed "?add-to-cart=1312", "?filter_brand=hp" as "top pages"):
 *
 *   - WooCommerce/WordPress query parameters (?add-to-cart=, ?filter_color=, ?orderby=, ?p=…)
 *     → 301 to the same page without them, so every variant consolidates into one indexed URL
 *     instead of rendering a 200 duplicate;
 *   - /product/{slug}, /product-category/…/{slug}, /product-brand/{slug} → 301 to the matching
 *     product/category/brand here when one exists;
 *   - every other WordPress-only path (feeds, wp-json, my-account, tags, /shop/page/N…) → 410
 *     Gone, which tells Google to drop the URL faster than a 404 would.
 *
 * Only GET/HEAD requests are touched; this site's own parameters (search, q, category, sort,
 * page, filter, utm_*, …) are never stripped.
 */
class LegacyUrlRedirects
{
    /** WooCommerce/WordPress parameters this site has never used. */
    private const LEGACY_PARAMS = [
        'add-to-cart', 'add_to_wishlist', 'remove_item', 'removed_item', 'undo_item', 'wc-ajax',
        'orderby', 'product_cat', 'product_tag', 'product_brand', 'post_type', 'p', 'page_id',
        's', 'replytocom', 'rating_filter', 'min_rating', 'paged', 'amp',
        // theme listing switches and nonces (Search Console: /shop/?per_page=9&per_row=4&shop_view=grid…)
        'per_page', 'per_row', 'shop_view', '_wpnonce',
    ];

    private const LEGACY_PARAM_PREFIXES = ['filter_', 'query_type_', 'attribute_', 'pa_'];

    /** WordPress-only paths with no equivalent here → 410 Gone. */
    private const GONE_PATTERNS = [
        '#^feed(?:/|$)#', '#^comments/feed#', '#^(?:product[-_]category|product[-_]tag|tag|category|author)/.+/feed$#',
        '#^wp-json(?:/|$)#', '#^xmlrpc\.php$#', '#^wp-(?:content|includes)/#', '#^my-account(?:/|$)#',
        '#^product[-_]tag/#', '#^tag/#', '#^author/#', '#^category/#',
        '#^\d{4}/\d{2}(?:/|$)#',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->isMethod('GET') && !$request->isMethod('HEAD')) {
            return $next($request);
        }

        // 1. legacy query parameters → same URL without them
        $query = $request->query();
        $clean = array_filter($query, fn ($key) => !$this->isLegacyParam((string) $key), ARRAY_FILTER_USE_KEY);
        // ?page=1 is the listing itself — one URL for it, not two (Search Console: hundreds of
        // "…?page=1" under "Alternative page with proper canonical tag")
        if (($clean['page'] ?? null) === '1') {
            unset($clean['page']);
        }
        if (count($clean) !== count($query)) {
            $path = '/' . ltrim($request->path(), '/');

            return redirect()->to(url($path) . ($clean ? '?' . http_build_query($clean) : ''), 301);
        }

        // 2. legacy WooCommerce paths that have a real counterpart here
        $path = trim($request->path(), '/');
        if ($target = $this->counterpart($path)) {
            return redirect()->to($target, 301);
        }

        // 2b. old paginated shop / tag pages → the closest living page (keeps their link value)
        if (preg_match('#^(?:shop/)?page/\d+$#', $path)) {
            return redirect()->to(route('shop.index'), 301);
        }
        if (preg_match('#^product[-_]tag/([^/]+)$#', $path, $t)) {
            $target = ($c = SlugMatcher::category($t[1])) ? route('shop.category', $c)
                : (($b = SlugMatcher::brand($t[1])) ? route('shop.brand', $b) : null);
            if ($target) {
                return redirect()->to($target, 301);
            }
        }

        // 3. WordPress-only paths → gone
        foreach (self::GONE_PATTERNS as $pattern) {
            if (preg_match($pattern, $path)) {
                abort(410);
            }
        }

        return $next($request);
    }

    private function isLegacyParam(string $key): bool
    {
        if (in_array($key, self::LEGACY_PARAMS, true)) {
            return true;
        }
        foreach (self::LEGACY_PARAM_PREFIXES as $prefix) {
            if (str_starts_with($key, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /** Matching product/category/brand URL for an old WooCommerce path, or null. Unknown ones are gone. */
    private function counterpart(string $path): ?string
    {
        // WooCommerce themes also use underscores (/product_category/mens-collection — still in Google's index)
        if (!preg_match('#^(product|product[-_]category|product[-_]brand|brand)/(.+)$#', $path, $m)) {
            return null;
        }
        $m[1] = str_replace('_', '-', $m[1]);
        $slug = basename($m[2]);

        // exact slug first, then the closest live match (SlugMatcher — strict, sizes must agree)
        $url = match ($m[1]) {
            'product'          => ($p = Product::active()->where('slug', $slug)->first() ?? SlugMatcher::product($slug)) ? route('products.show', $p) : null,
            'product-category' => ($c = Category::where('slug', $slug)->where('is_active', true)->first() ?? SlugMatcher::category($slug)) ? route('shop.category', $c) : null,
            // /brand/{slug} is a real route here — only its nested WooCommerce form is legacy
            'product-brand', 'brand' => str_contains($m[2], '/') || $m[1] === 'product-brand'
                ? (($b = Brand::where('slug', $slug)->first() ?? SlugMatcher::brand($slug)) ? route('shop.brand', $b) : null)
                : false,
        };

        if ($url === false) {
            return null; // a real route of this site — not ours to handle
        }
        if ($url === null) {
            abort(410);
        }

        return $url;
    }
}
