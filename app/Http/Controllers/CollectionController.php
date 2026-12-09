<?php

namespace App\Http\Controllers;

use App\Models\SeoCollection;
use App\Support\StorefrontCache;

/** Public keyword pages: /collections and /collections/{slug}. */
class CollectionController extends Controller
{
    public function index()
    {
        $collections = SeoCollection::active()->orderBy('title')->get(['id', 'title', 'slug', 'intro']);

        return view('collections.index', compact('collections'));
    }

    public function show(SeoCollection $collection)
    {
        abort_unless($collection->is_active || auth()->user()?->isAdmin(), 404);

        $products = $collection->products();
        // the same list for everyone, so it can be cached with the rest of the storefront data
        // plain arrays in the cache (models don't survive this cache's unserialize)
        $related = collect(StorefrontCache::remember('seo_collections_links', fn () => SeoCollection::linkRows()))
            ->where('id', '!=', $collection->id);
        $mine = $collection->categoryIds();
        $related = $related->sortByDesc(fn ($c) => count(array_intersect($mine, $c['cats'])))->take(10)->values();

        // people, not crawlers
        if (!preg_match('/bot|crawl|spider|slurp|lighthouse/i', (string) request()->userAgent())) {
            SeoCollection::whereKey($collection->id)->toBase()->increment('views');
        }

        return view('collections.show', compact('collection', 'products', 'related'));
    }
}
