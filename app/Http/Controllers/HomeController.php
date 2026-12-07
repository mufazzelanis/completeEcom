<?php

namespace App\Http\Controllers;

use App\Models\Banner;
use App\Models\Brand;
use App\Models\Category;
use App\Models\FlashSale;
use App\Models\HomeSection;
use App\Models\Product;
use App\Models\Review;
use App\Support\StorefrontCache;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    /**
     * Bumped (see AppServiceProvider) whenever a model the homepage shows is saved or deleted,
     * which orphans every cached homepage block at once — admin edits show up immediately,
     * and the TTL below only bounds staleness from changes that bypass model events.
     */
    public const CACHE_VERSION_KEY = StorefrontCache::VERSION_KEY;

    // 5 min TTL (StorefrontCache): edits invalidate instantly anyway, so it only bounds
    // time-based changes no save event announces — a banner reaching its starts_at/ends_at.
    private function remember(string $key, \Closure $callback)
    {
        return StorefrontCache::remember($key, $callback);
    }

    public function index()
    {
        // Everything on the homepage that's the same for every visitor is cached (short TTL,
        // plus version-bump invalidation on edits) — the page ran ~20 queries per visit for
        // data that changes a few times a day. Per-visitor parts (personalized section, flash
        // sale countdown) stay live.
        $categories = $this->remember('categories_v2', fn () => Category::where('is_active', true)
            ->withCount('products')
            // the home category cards name a few of each one's sub-categories
            ->with(['children' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order')->select('id', 'parent_id', 'name', 'slug')])
            ->whereNull('parent_id')
            ->orderBy('sort_order')
            ->take(12)
            ->get());

        $subcategories = $this->remember('subcategories', fn () => Category::where('is_active', true)
            ->whereNotNull('parent_id')
            ->withCount('products')
            ->orderBy('sort_order')
            ->take(20)
            ->get());

        // Homepage product sections (Featured, Top Selling, New Arrivals, On Sale, and any
        // custom sections) are admin-managed via Admin → Homepage Sections, each with its
        // own product source, optional category filter, and display limit. Only product_limit
        // + 1 products are kept per section — the +1 just tells the view "See More" has
        // something to load; the overflow itself comes from sectionProducts() on demand.
        $sharedSections = $this->remember('sections', fn () => HomeSection::with('category')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->map(fn ($section) => $section->source_type === 'personalized' ? ['section' => $section] : [
                'section' => $section,
                'products' => $section->getProducts()->take($section->product_limit + 1)->values(),
                'totalCount' => $section->getTotalAvailableCount(),
            ]));

        $homeSections = $sharedSections
            ->map(fn ($entry) => isset($entry['products']) ? $entry : [
                'section' => $entry['section'],
                'products' => $entry['section']->getProducts(),
                'totalCount' => $entry['section']->getTotalAvailableCount(),
            ])
            ->filter(fn ($entry) => $entry['products']->isNotEmpty())
            ->values();

        // "Just For You" reuses the New Arrivals section's overflow (whatever comes after
        // what that section itself displays) so the two blocks never repeat products.
        $justForYou = $this->justForYouProducts($homeSections);

        // A lighter home page: the first few product sections in full (Settings → Homepage
        // Sections order), the rest as one row of "explore" chips to their own pages — it was
        // eleven ~700 px shelves one after another (a 13,000 px page on a phone).
        $maxSections = max(1, (int) setting('home_max_sections', 5));
        $moreSections = $homeSections->slice($maxSections)
            ->map(fn ($entry) => ['title' => $entry['section']->title, 'url' => $entry['section']->getViewAllUrl(), 'count' => $entry['totalCount'] ?? null])
            ->values();
        $homeSections = $homeSections->take($maxSections)->values();

        $banners = $this->remember('banners', fn () => Banner::active()
            ->position('hero')
            ->orderBy('sort_order')
            ->get());

        $promoBanners = $this->remember('promo_banners', fn () => Banner::active()
            ->position('top')
            ->orderBy('sort_order')
            ->take(4)
            ->get());

        // ten brands on the home page (the full list is one tap away) — was twenty logos
        $brands = $this->remember('brands_10', fn () => Brand::where('is_active', true)
            ->withCount('products')
            ->orderBy('sort_order')
            ->take(10)
            ->get());

        $testimonials = $this->remember('testimonials', fn () => Review::with('user', 'product')
            ->where('is_approved', true)
            // account reviews, plus verified buyers who reviewed from a post-delivery link
            ->where(fn ($q) => $q->whereHas('user')->orWhereNotNull('reviewer_name'))
            ->latest()
            ->take(15)
            ->get());

        // Per visitor (never cached): their own categories' banners first, and what they were looking at
        $banners = \App\Services\Personalization::orderBanners($banners);
        $recentlyViewed = \App\Services\Personalization::recentlyViewed(null, 12);

        // Live sale first; otherwise tease the next one (if the admin allowed it) with a "starts in" countdown
        $flashSale = FlashSale::current() ?? FlashSale::nextUpcoming();
        if ($flashSale && ! $flashSale->show_on_home) {
            $flashSale = null;
        }
        $flashSaleProducts = collect();
        if ($flashSale) {
            // the flash card shows no rating/brand/category — just the product row itself
            $flashSaleProducts = $flashSale->products()
                ->with('product')
                ->get()
                ->filter(fn ($fsp) => $fsp->product && $fsp->product->is_active)
                ->sortBy(fn ($fsp) => $fsp->isAvailable() ? 0 : 1)
                ->values();
        }

        return view('home', compact(
            'categories',
            'subcategories',
            'homeSections',
            'moreSections',
            'justForYou',
            'banners',
            'promoBanners',
            'brands',
            'flashSale',
            'flashSaleProducts',
            'testimonials',
            'recentlyViewed',
        ));
    }

    /** "Just For You" reuses the New Arrivals section's overflow, so the two blocks never repeat products. */
    private function justForYouProducts($homeSections = null)
    {
        $newArrivals = $homeSections
            ? $homeSections->first(fn ($entry) => $entry['section']->source_type === 'new_arrivals')['section'] ?? null
            : HomeSection::where('is_active', true)->where('source_type', 'new_arrivals')->orderBy('sort_order')->first();
        if (!$newArrivals) {
            return collect();
        }

        return $this->remember('just_for_you', fn () => Product::with('category', 'brand', 'reviews', 'activeFlashSaleProduct')
            ->active()
            ->latest()
            ->skip($newArrivals->product_limit)
            ->take(10)
            ->get());
    }

    /** "Just For You" cards, fetched as the visitor scrolls near the bottom of the homepage. */
    public function justForYou()
    {
        return response()->json([
            'html' => $this->justForYouProducts()->map(fn ($product) => view('partials.product-card', ['product' => $product])->render())->implode(''),
        ])->header('X-Robots-Tag', 'noindex');
    }

    /**
     * "See More" on a homepage section: the next batch of that section's product cards as
     * HTML. The homepage used to render every section's full 40-product batch up front and
     * just hide the overflow — ~280 cards / 1.7 MB of HTML for a first view showing a few
     * dozen — so the overflow is now fetched only when someone actually asks for it.
     */
    public function sectionProducts(Request $request, HomeSection $section)
    {
        abort_unless($section->is_active, 404);

        $offset = max(0, $request->integer('offset'));
        $count = min(24, max(1, $request->integer('count', 8)));
        // Lazy-loaded homepage sections call this for their first cards as the visitor scrolls
        // (see home.blade.php), so the product list is cached exactly like the homepage's own —
        // except personalized sections, which differ per visitor.
        $all = $section->source_type === 'personalized'
            ? $section->getProducts()
            : $this->remember("section-products:{$section->id}", fn () => $section->getProducts());
        $products = $all->slice($offset, $count)->values();
        // mobile_cap: cards past this index are desktop-only until "More" (home-section-card)
        $mobileCap = $request->filled('mobile_cap') ? max(0, $request->integer('mobile_cap')) : null;

        return response()->json([
            'html' => $products->map(fn ($product, $i) => view('partials.home-section-card', [
                'product' => $product,
                'hideOnMobile' => $mobileCap !== null && $offset + $i >= $mobileCap,
            ])->render())->implode(''),
            'next' => $offset + $products->count(),
            'hasMore' => $offset + $products->count() < $all->count(),
        ])->header('X-Robots-Tag', 'noindex'); // Googlebot fetches it to render the homepage, never indexes it
    }
}
