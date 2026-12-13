<?php

namespace App\Models;

use App\Support\StorefrontCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** A keyword page — see the create_seo_collections_table migration. */
class SeoCollection extends Model
{
    protected $fillable = [
        'title', 'slug', 'focus_keyword', 'meta_title', 'meta_description', 'intro', 'content',
        'rule_search', 'rule_category_ids', 'rule_brand_ids', 'pinned_product_ids',
        'min_price', 'max_price', 'in_stock_only', 'product_limit', 'faqs', 'is_active',
    ];

    protected $casts = [
        'rule_category_ids' => 'array',
        'rule_brand_ids' => 'array',
        'pinned_product_ids' => 'array',
        'faqs' => 'array',
        'in_stock_only' => 'boolean',
        'is_active' => 'boolean',
        'min_price' => 'float',
        'max_price' => 'float',
    ];

    protected static function booted(): void
    {
        $changed = function (self $c) {
            StorefrontCache::bump();
            if ($c->is_active) {
                \App\Services\IndexNow::submit($c->url);
            }
        };
        static::saved($changed);
        static::deleted(fn () => StorefrontCache::bump());
    }

    // rendered unescaped — sanitized on write, same as Page::content
    public function setIntroAttribute($v): void
    {
        $this->attributes["intro"] = $v !== null ? \App\Support\RichContent::clean($v) : null;
    }

    public function setContentAttribute($v): void
    {
        $this->attributes["content"] = $v !== null ? \App\Support\RichContent::clean($v) : null;
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }

    public function getUrlAttribute(): string
    {
        return route('collections.show', $this->slug);
    }

    /** The search phrases (comma-separated), without the "-word" exclusions. */
    public function searchTerms(): array
    {
        return collect(explode(',', (string) $this->rule_search))->map(fn ($t) => trim($t))
            ->filter(fn ($t) => mb_strlen($t) >= 2 && !str_starts_with($t, '-'))->unique()->values()->all();
    }

    /** "-wash, -shampoo" in the phrases: products whose name has one of these words are left out. */
    public function excludedWords(): array
    {
        return collect(explode(',', (string) $this->rule_search))->map(fn ($t) => trim($t))
            ->filter(fn ($t) => str_starts_with($t, '-') && mb_strlen($t) > 2)
            ->flatMap(fn ($t) => preg_split('/\s+/', ltrim($t, '- ')))->filter()->unique()->values()->all();
    }

    /**
     * Products whose NAME contains every word of a phrase as a whole word ("lip balm" finds
     * "Nivea Lip Care Balm" but not "Lipid Body Wash"; plurals count). Name only — matching the
     * description too pulled in unrelated products that merely mention the word.
     */
    public function termProductIds(): array
    {
        $words = fn (string $t) => array_values(array_filter(preg_split('/[\s\-\/]+/u', mb_strtolower($t)), fn ($w) => $w !== ''));
        $wordRe = fn (string $w) => '/(?<![\p{L}\p{N}])' . preg_quote($w, '/') . '(s|es)?(?![\p{L}\p{N}])/iu';
        $excluded = array_map($wordRe, array_map('mb_strtolower', $this->excludedWords()));
        $ids = [];
        foreach ($this->searchTerms() as $term) {
            $ws = $words($term);
            if (!$ws) {
                continue;
            }
            $q = Product::query()->active()->select(['products.id', 'products.name']);
            foreach ($ws as $w) {
                $q->where('products.name', 'like', '%' . addcslashes($w, '%_\\') . '%'); // cheap pre-filter
            }
            foreach ($q->limit(2000)->get() as $p) {
                $name = mb_strtolower($p->name);
                if (collect($ws)->every(fn ($w) => preg_match($wordRe($w), $name))
                    && !collect($excluded)->contains(fn ($re) => preg_match($re, $name))) {
                    $ids[$p->id] = true;
                }
            }
        }

        return array_keys($ids);
    }

    /** Category ids including every sub-category of the chosen ones. */
    public function categoryIds(): array
    {
        $ids = array_map('intval', $this->rule_category_ids ?? []);
        if (!$ids) {
            return [];
        }
        $children = Category::pluck('parent_id', 'id')->filter()->groupBy(fn ($parent) => $parent, true)->map->keys();
        for ($i = 0, $todo = $ids; $todo && $i < 10; $i++) {
            $todo = collect($todo)->flatMap(fn ($id) => $children[$id] ?? [])->diff($ids)->all();
            $ids = array_merge($ids, $todo);
        }

        return array_values(array_unique($ids));
    }

    public function hasRules(): bool
    {
        return $this->searchTerms() || $this->rule_category_ids || $this->rule_brand_ids;
    }

    /** Products matching the rules (not pinned ones), unordered. */
    public function ruleQuery(): Builder
    {
        $q = Product::query()->active();
        $terms = $this->searchTerms();
        $cats = $this->categoryIds();
        $brands = array_map('intval', $this->rule_brand_ids ?? []);

        if (!$terms && !$cats && !$brands) {
            return $q->whereRaw('1 = 0');
        }
        // any rule may match: a product from the chosen categories OR brands OR found by a search phrase
        $q->where(function ($w) use ($terms, $cats, $brands) {
            if ($cats) {
                $w->orWhere(fn ($x) => $x->whereIn('category_id', $cats)->orWhereIn('subcategory_id', $cats));
            }
            if ($brands) {
                $w->orWhereIn('brand_id', $brands);
            }
            if ($terms) {
                $w->orWhereIn('products.id', $this->termProductIds() ?: [0]);
            }
        });
        // …and every filter must hold
        if ($this->min_price) {
            $q->where('price', '>=', $this->min_price);
        }
        if ($this->max_price) {
            $q->where('price', '<=', $this->max_price);
        }
        if ($this->in_stock_only) {
            $q->where('stock', '>', 0)->where('marked_out_of_stock', false);
        }

        return $q;
    }

    /** Pinned products first (in the admin's order), then rule matches by trending. */
    public function products(array $with = ['category', 'brand', 'activeFlashSaleProduct', 'reviews']): Collection
    {
        $limit = max(4, min(60, (int) $this->product_limit ?: 24));
        $pinnedIds = array_map('intval', $this->pinned_product_ids ?? []);
        $pinned = $pinnedIds
            ? Product::active()->with($with)->whereIn('id', $pinnedIds)->get()->sortBy(fn ($p) => array_search($p->id, $pinnedIds))->values()
            : collect();
        $rest = $this->ruleQuery()->with($with)->whereNotIn('id', $pinnedIds ?: [0])
            ->orderByDesc('popularity_score')->orderByDesc('views')
            ->limit(max(0, $limit - $pinned->count()))->get();

        return $pinned->concat($rest)->take($limit)->values();
    }

    public function plainIntro(): string
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $this->intro))));
    }

    public function wordCount(): int
    {
        $text = $this->plainIntro() . ' ' . strip_tags((string) $this->content);

        return count(preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY));
    }

    public function validFaqs(): array
    {
        return collect($this->faqs ?? [])->filter(fn ($f) => trim($f['q'] ?? '') !== '' && trim($f['a'] ?? '') !== '')->values()->all();
    }

    /** Active pages linking from a category page / product page (internal links Google follows). */
    public static function forCategoryIds(array $ids, int $limit = 8): Collection
    {
        $all = StorefrontCache::remember('seo_collections_links', fn () => self::linkRows());
        $ids = array_map('intval', array_filter($ids));

        return collect($all)->filter(fn ($c) => array_intersect($c['cats'], $ids))->take($limit)->values();
    }

    /** @return array<int, array{id:int, title:string, slug:string, cats:int[]}> */
    public static function linkRows(): array
    {
        return self::active()->orderBy('title')->get()
            ->map(fn ($c) => ['id' => $c->id, 'title' => $c->title, 'slug' => $c->slug, 'cats' => $c->categoryIds()])->all();
    }

    /** "{title} in Bangladesh" unless the title already names the country. */
    public function seoHeading(): string
    {
        return preg_match('/bangladesh|\bbd\b/i', $this->title) ? $this->title : $this->title . ' in Bangladesh';
    }

    public static function uniqueSlug(string $base, ?int $except = null): string
    {
        $base = Str::limit(Str::slug($base) ?: 'collection-' . Str::lower(Str::random(5)), 140, '');
        $slug = $base;
        for ($i = 2; self::where('slug', $slug)->when($except, fn ($q) => $q->whereKeyNot($except))->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
