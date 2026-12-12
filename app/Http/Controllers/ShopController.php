<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\SearchQuery;
use App\Models\Tag;
use App\Support\Popularity;
use App\Support\StorefrontCache;
use Illuminate\Http\Request;

class ShopController extends Controller
{
    public function index(Request $request)
    {
        // A bare ?category=<one slug> or ?brand=<slug> (nothing else but ?page) duplicates
        // that category/brand's own page — 301 there so old links and Google consolidate
        // onto the one indexable URL.
        $filters = collect($request->except('page'))->filter(fn ($v) => $v !== null && $v !== '');
        if ($filters->keys()->all() === ['category'] && !str_contains($filters['category'], ',')
            && ($cat = Category::active()->where('slug', $filters['category'])->first())) {
            return redirect()->route('shop.category', array_filter([$cat, 'page' => $request->page]), 301);
        }
        if ($filters->keys()->all() === ['brand']
            && ($brandModel = Brand::where('is_active', true)->where('slug', $filters['brand'])->first())) {
            return redirect()->route('shop.brand', array_filter([$brandModel, 'page' => $request->page]), 301);
        }

        // Any other combination (e.g. ?category=X&sort=price_low, or picking a brand/price/tag
        // while already browsing a category) keeps its own /shop URL — sort/price/tag combos
        // aren't worth a dedicated indexable page — but still resolves that single category/
        // brand below so the page keeps ITS heading, breadcrumb and SEO fields instead of
        // "downgrading" to a generic, unbranded listing the moment any other filter is touched.
        $category = $request->filled('category') && !str_contains($request->category, ',')
            ? Category::active()->where('slug', $request->category)->first()
            : null;
        $currentBrand = $request->filled('brand')
            ? Brand::where('is_active', true)->where('slug', $request->brand)->first()
            : null;

        return $this->render($request, $category, $currentBrand);
    }

    public function categories()
    {
        // Same "same for every visitor" data as the homepage's own category grid, which
        // already caches this exact shape of query (StorefrontCache, see HomeController) —
        // this page's withCount()s were recomputed from scratch on every single request.
        // design picked in Admin → Settings → Category Display; counts include sub-category products
        $categories = \App\Support\CategoryShowcase::forPage();

        return view('shop.categories', compact('categories'));
    }

    public function brands()
    {
        $brands = StorefrontCache::remember('shop_brands_page', fn () => Brand::where('is_active', true)
            ->withCount('products')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get());

        return view('shop.brands', compact('brands'));
    }

    /**
     * The sidebar's category/brand/tag filter lists — identical for every visitor and every
     * /shop, /shop/category/*, /shop/brand/* request, so shared under one cache key rather
     * than each of those three recomputing the same withCount()s from scratch on every load.
     */
    private function sidebarFilters(): array
    {
        // Category::activeTree() populates ->children at every depth (not just one level) in
        // one query for the whole — tiny — active category table, so the sidebar can nest as
        // many levels as the catalog actually has instead of stopping after subcategories.
        $categories = StorefrontCache::remember('shop_sidebar_categories', fn () => Category::activeTree()
            ->where('parent_id', null)->values());
        $brands = StorefrontCache::remember('shop_sidebar_brands', fn () => Brand::where('is_active', true)
            ->orderBy('name')->get(['id', 'name', 'slug']));
        $tags = StorefrontCache::remember('shop_sidebar_tags', fn () => Tag::orderBy('name')->get(['id', 'name', 'slug']));
        // Bounds for the price-range slider — a fixed guess (e.g. 0–50,000) would either clip
        // real products above it or waste most of the slider's travel on an empty range no
        // product actually sits in; this reflects what's really in the catalog right now.
        $priceMax = (int) ceil(StorefrontCache::remember('shop_sidebar_price_max', fn () => Product::active()->max('price') ?? 0) / 100) * 100;

        return [$categories, $brands, $tags, $priceMax];
    }

    public function category(Category $category)
    {
        if ($category->redirect_url) {
            return redirect()->away($category->redirect_url, 301);
        }

        // Parity with brand() below — a deactivated category (with no redirect set) stayed
        // fully browsable (normal SEO metadata, breadcrumbs, JSON-LD) at its own canonical
        // URL with no guard at all.
        abort_unless($category->is_active, 404);

        // buying guide under the grid — first page only, so paginated pages don't repeat it
        $guide = request()->integer('page', 1) <= 1
            ? \App\Support\ListingGuide::forCategory($category, $this->categoryAndDescendantIds($category))
            : null;

        return $this->render(request(), $category, null, compact('guide'));
    }

    /**
     * Dedicated, indexable brand landing page (/brand/{slug}) — "<brand> price in
     * Bangladesh" style searches need a real URL with its own title/H1/description,
     * which a ?brand= filter on /shop can't give them.
     */
    public function brand(Brand $brand)
    {
        abort_unless($brand->is_active, 404);

        $guide = request()->integer('page', 1) <= 1 ? \App\Support\ListingGuide::forBrand($brand) : null;

        return $this->render(request(), null, $brand, compact('guide'));
    }

    /**
     * A parent category (e.g. "Women's Shop") usually has no products of its own — they're all
     * filed under its subcategories — so its page used to come up completely empty (and sat in
     * the sitemap as a thin page). Include every descendant's products too.
     */
    private function categoryAndDescendantIds(Category $category): array
    {
        $ids = collect([$category->id]);
        $frontier = $ids;
        while ($frontier->isNotEmpty()) {
            $frontier = Category::active()->whereIn('parent_id', $frontier)->whereNotIn('id', $ids)->pluck('id');
            $ids = $ids->merge($frontier);
        }

        return $ids->all();
    }

    /**
     * Shared by /shop (with any mix of ?search=&category=&brand=&tag=&min_price=&max_price=&
     * featured=&in_stock=&on_sale=&sort=) and the dedicated /shop/category/{category} and
     * /brand/{brand} pages — every filter and sort option works identically everywhere, and
     * landing on a category/brand page never loses that filtering just because $category or
     * $currentBrand came from a bound route model instead of the query string.
     */
    /** Most-wanted first (Popularity score: sales, carts, wishlists, views, searches, ratings). */
    private function trending($query)
    {
        return $query->orderByDesc('products.popularity_score')->orderByDesc('products.views')->latest('products.created_at');
    }

    private function render(Request $request, ?Category $category, ?Brand $currentBrand, array $extra = [])
    {
        // 'reviews' is needed by every product-card partial for its star rating
        // (avg) and count — without it, each card lazy-loads its own reviews query,
        // turning a 12-24-product listing page into 12-24+ extra DB round-trips.
        $query = Product::with(['category', 'brand', 'activeFlashSaleProduct', 'reviews'])->active();

        $searchMode = null;
        if ($request->filled('search')) {
            $s = trim($request->search);
            // Every word, in any order (Product::scopeSearch). Only when that finds nothing at
            // all, fall back to products matching most of the words — shown with a "closest
            // matches" note — instead of an empty "No products found" page.
            if ((clone $query)->search($s)->exists()) {
                $query->search($s);
                $searchMode = 'exact';
            } else {
                $query->search($s, loose: true);
                $searchMode = 'close';
            }
            // An actually-submitted search (landed here), not every autosuggest keystroke —
            // see SearchQuery::record()'s own docblock. Feeds the homepage personalized
            // section (HomeSection::getPersonalizedProducts()).
            SearchQuery::record($s, auth()->id(), session()->getId());
        }

        if ($category) {
            $ids = $this->categoryAndDescendantIds($category);
            $query->where(fn ($q) => $q->whereIn('category_id', $ids)->orWhereIn('subcategory_id', $ids));
        } elseif ($request->filled('category')) {
            // Comma-separated so a homepage section scoped to several categories at
            // once (see HomeSection::getViewAllUrl()) can still deep-link its
            // "VIEW ALL" here — a single slug works the same as before.
            $slugs = explode(',', $request->category);
            $query->where(fn($q) => $q
                ->whereHas('category', fn($q2) => $q2->whereIn('slug', $slugs))
                ->orWhereHas('subcategory', fn($q2) => $q2->whereIn('slug', $slugs))
            );
        }

        if ($currentBrand) {
            $query->where('brand_id', $currentBrand->id);
        } elseif ($request->filled('brand')) {
            $query->whereHas('brand', fn($q) => $q->where('slug', $request->brand));
        }

        if ($request->filled('tag')) {
            $query->whereHas('tags', fn($q) => $q->where('slug', $request->tag));
        }

        if ($request->filled('min_price')) {
            $query->where('price', '>=', (float) $request->min_price);
        }

        if ($request->filled('max_price')) {
            $query->where('price', '<=', (float) $request->max_price);
        }

        if ($request->boolean('featured')) {
            $query->where('is_featured', true);
        }

        if ($request->boolean('in_stock')) {
            $query->where('stock', '>', 0)->where('marked_out_of_stock', false);
        }

        if ($request->boolean('on_sale')) {
            $query->whereNotNull('sale_price');
        }

        if ($request->filled('sort')) {
            // a search with no sort picked is ordered by how well each product matches it
            match($request->sort) {
                // "Best match" is always in the sort menu — without a search there is nothing to match, so newest
                'relevance'  => is_string($request->search) && trim($request->search) !== '' ? $query->orderByRelevance($request->search) : $query->latest(),
                'price_low'  => $query->orderBy('price', 'asc'),
                'price_high' => $query->orderBy('price', 'desc'),
                'name'       => $query->orderBy('name', 'asc'),
                'popular', 'trending' => $this->trending($query),
                default      => $query->latest(),
            };
        } elseif ($searchMode) {
            $query->orderByRelevance($request->search);
        } elseif ($category || $currentBrand) {
            // admin-curated display order first (Admin → Categories/Brands), then what shoppers want
            $query->orderBy('sort_order');
            Popularity::defaultSort() === 'trending' ? $this->trending($query) : $query->latest();
        } else {
            Popularity::defaultSort() === 'trending' ? $this->trending($query) : $query->latest();
        }
        Popularity::refreshIfStale();

        $products = $query->paginate(12)->withQueryString();
        abort_past_last_page($products);
        [$categories, $brands, $tags, $priceMax] = $this->sidebarFilters();

        return view('shop.index', compact('products', 'categories', 'brands', 'tags', 'priceMax', 'searchMode', 'category')
            + ['currentBrand' => $currentBrand] + $extra);
    }
}
