<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\SearchConsoleRow;
use App\Models\SearchQuery;
use App\Models\SeoCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/** Admin → Keyword Pages: SEO landing pages built around one search phrase each. */
class SeoCollectionController extends Controller
{
    public function index()
    {
        $collections = SeoCollection::orderByDesc('updated_at')->get();
        $counts = $collections->mapWithKeys(fn ($c) => [$c->id => $c->hasRules() || $c->pinned_product_ids ? $c->products([])->count() : 0]);

        // Google numbers per page, last 28 days (when Search Console is connected)
        $gsc = collect();
        if (Schema::hasTable('search_console_rows')) {
            $gsc = SearchConsoleRow::where('date', '>=', now()->subDays(28)->toDateString())
                ->where('page', 'like', '%/collections/%')
                ->groupBy('page_hash')
                ->selectRaw('MIN(page) page, SUM(clicks) c, SUM(impressions) i, SUM(position*impressions)/NULLIF(SUM(impressions),0) p')
                ->get()
                ->mapWithKeys(fn ($r) => [basename(parse_url($r->page, PHP_URL_PATH) ?: '') => $r]);
        }

        return view('admin.seo-collections.index', [
            'collections' => $collections,
            'counts' => $counts,
            'gsc' => $gsc,
            'ideas' => $this->ideas($collections),
        ]);
    }

    /**
     * What to write a page for next, from real demand:
     *  - site: what visitors typed into the shop search (they wanted it — does a page exist?)
     *  - google: phrases Google already shows the site for, but past the first page (position > 8)
     */
    private function ideas(Collection $collections): array
    {
        $covered = $collections->flatMap(fn ($c) => array_merge([$c->title, (string) $c->focus_keyword], $c->searchTerms()))
            ->map(fn ($t) => mb_strtolower(trim($t)))->filter()->values();
        $isCovered = fn (string $q) => $covered->contains(fn ($c) => str_contains($c, $q) || str_contains($q, $c));

        $site = SearchQuery::where('searched_at', '>=', now()->subDays(60))
            ->selectRaw('LOWER(TRIM(query)) as q, COUNT(*) as n')
            ->groupBy('q')->orderByDesc('n')->limit(60)->get()
            ->filter(fn ($r) => mb_strlen($r->q) >= 3 && !$isCovered($r->q))
            ->take(15)
            ->map(fn ($r) => ['q' => $r->q, 'n' => (int) $r->n, 'products' => Product::active()->search($r->q)->count()])
            ->values()->all();

        $google = [];
        if (Schema::hasTable('search_console_rows')) {
            $google = SearchConsoleRow::where('date', '>=', now()->subDays(28)->toDateString())
                ->groupBy('query_hash')
                ->selectRaw('MIN(query) q, SUM(clicks) c, SUM(impressions) i, SUM(position*impressions)/NULLIF(SUM(impressions),0) p')
                ->havingRaw('SUM(impressions) >= 5')
                ->orderByDesc('i')->limit(80)->get()
                ->filter(fn ($r) => $r->p > 8 && !$isCovered(mb_strtolower($r->q)))
                ->take(15)
                ->map(fn ($r) => ['q' => $r->q, 'i' => (int) $r->i, 'c' => (int) $r->c, 'p' => round((float) $r->p, 1)])
                ->values()->all();
        }

        return compact('site', 'google');
    }

    public function create(Request $request)
    {
        $kw = trim((string) $request->get('keyword'));
        $collection = new SeoCollection([
            'title' => $kw !== '' ? \Illuminate\Support\Str::title($kw) : '',
            'focus_keyword' => $kw,
            'rule_search' => $kw,
            'product_limit' => 24,
            'is_active' => true,
            'faqs' => [],
        ]);

        return view('admin.seo-collections.form', $this->formData($collection));
    }

    public function store(Request $request)
    {
        $c = new SeoCollection();
        $this->fill($c, $request);
        $c->save();

        return redirect()->route('admin.seo-collections.edit', $c)->with('success', 'Keyword page created — it is live at ' . $c->url);
    }

    public function edit(SeoCollection $seoCollection)
    {
        return view('admin.seo-collections.form', $this->formData($seoCollection));
    }

    public function update(Request $request, SeoCollection $seoCollection)
    {
        $this->fill($seoCollection, $request);
        $seoCollection->save();

        // not back(): the address holds the slug, so after changing it the old edit page is a 404
        return redirect()->route('admin.seo-collections.edit', $seoCollection)->with('success', 'Keyword page saved.');
    }

    public function destroy(SeoCollection $seoCollection)
    {
        $seoCollection->delete();

        return redirect()->route('admin.seo-collections.index')->with('success', 'Keyword page deleted.');
    }

    /** Live preview for the form: how many products the rules find + the first few; or a product lookup for pinning. */
    public function preview(Request $request)
    {
        if ($request->filled('find')) {
            $found = Product::active()->search((string) $request->find)->limit(8)->get(['id', 'name', 'image', 'price']);

            return response()->json(['found' => $found->map(fn ($p) => ['id' => $p->id, 'name' => $p->name])]);
        }

        $c = new SeoCollection();
        $this->fill($c, $request, validate: false);
        $products = $c->products([]);

        return response()->json([
            'count' => $products->count(),
            'matched' => $c->hasRules() ? $c->ruleQuery()->count() : 0,
            'items' => $products->take(8)->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'price' => (float) $p->final_price, 'image' => $p->image ? \App\Support\Watermark::publicUrl($p->image) : null])->values(),
            'pinned' => Product::whereIn('id', $c->pinned_product_ids ?: [0])->get(['id', 'name'])->sortBy(fn ($p) => array_search($p->id, $c->pinned_product_ids ?? []))->values(),
        ]);
    }

    private function fill(SeoCollection $c, Request $request, bool $validate = true): void
    {
        $data = $validate ? $request->validate([
            'title' => 'required|string|max:255',
            'slug' => ['nullable', 'string', 'max:150', 'regex:/^[A-Za-z0-9\s_-]+$/'],
            'focus_keyword' => 'nullable|string|max:255',
            'meta_title' => 'nullable|string|max:255',
            'meta_description' => 'nullable|string|max:500',
            'intro' => 'nullable|string|max:20000',
            'content' => 'nullable|string|max:200000',
            'rule_search' => 'nullable|string|max:500',
            'rule_category_ids' => 'nullable|array',
            'rule_category_ids.*' => 'integer',
            'rule_brand_ids' => 'nullable|array',
            'rule_brand_ids.*' => 'integer',
            'pinned_product_ids' => 'nullable|string|max:2000',
            'min_price' => 'nullable|numeric|min:0',
            'max_price' => 'nullable|numeric|min:0',
            'product_limit' => 'nullable|integer|min:4|max:60',
            'faqs' => 'nullable|array|max:20',
            'faqs.*.q' => 'nullable|string|max:300',
            'faqs.*.a' => 'nullable|string|max:3000',
        ], ['slug.regex' => 'The slug can only use English letters, numbers and hyphens.']) : $request->all();

        $c->fill([
            'title' => trim((string) ($data['title'] ?? '')),
            'focus_keyword' => trim((string) ($data['focus_keyword'] ?? '')) ?: null,
            'meta_title' => trim((string) ($data['meta_title'] ?? '')) ?: null,
            'meta_description' => trim((string) ($data['meta_description'] ?? '')) ?: null,
            'intro' => $data['intro'] ?? null,
            'content' => $data['content'] ?? null,
            'rule_search' => trim((string) ($data['rule_search'] ?? '')) ?: null,
            'rule_category_ids' => array_values(array_map('intval', (array) ($data['rule_category_ids'] ?? []))),
            'rule_brand_ids' => array_values(array_map('intval', (array) ($data['rule_brand_ids'] ?? []))),
            'pinned_product_ids' => array_values(array_unique(array_filter(array_map('intval', explode(',', (string) ($data['pinned_product_ids'] ?? '')))))),
            'min_price' => ($data['min_price'] ?? '') !== '' ? $data['min_price'] : null,
            'max_price' => ($data['max_price'] ?? '') !== '' ? $data['max_price'] : null,
            'in_stock_only' => (bool) ($data['in_stock_only'] ?? $request->boolean('in_stock_only')),
            'product_limit' => (int) ($data['product_limit'] ?? 24) ?: 24,
            'faqs' => collect($data['faqs'] ?? [])->map(fn ($f) => ['q' => trim((string) ($f['q'] ?? '')), 'a' => trim((string) ($f['a'] ?? ''))])
                ->filter(fn ($f) => $f['q'] !== '' || $f['a'] !== '')->values()->all(),
            'is_active' => $request->boolean('is_active'),
        ]);

        if ($validate) {
            $c->slug = SeoCollection::uniqueSlug((string) ($data['slug'] ?? '') ?: ($c->focus_keyword ?: $c->title), $c->id);
        }
    }

    private function formData(SeoCollection $c): array
    {
        return [
            'collection' => $c,
            'categories' => Category::orderBy('name')->get(['id', 'name', 'parent_id']),
            'brands' => Brand::orderBy('name')->get(['id', 'name']),
        ];
    }
}
