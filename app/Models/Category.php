<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Category extends Model
{
    protected $fillable = [
        'name', 'slug', 'description', 'image', 'parent_id', 'sort_order', 'is_active',
        'meta_title', 'meta_description', 'meta_keywords', 'canonical_url', 'og_image',
        'approval_status', 'rejection_reason', 'vendor_id',
        'noindex', 'nofollow', 'nosnippet', 'noimageindex', 'robots_meta', 'redirect_url',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'noindex' => 'boolean',
        'nofollow' => 'boolean',
        'nosnippet' => 'boolean',
        'noimageindex' => 'boolean',
    ];

    protected static function boot()
    {
        parent::boot();
        static::creating(function ($category) {
            if (empty($category->slug)) {
                $category->slug = Str::slug($category->name);
            }
        });
    }

    public function products()
    {
        return $this->hasMany(Product::class);
    }

    public function parent()
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(Category::class, 'parent_id');
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }

    /**
     * Root-to-self chain (inclusive) — unlimited depth, one query per level. Used for
     * breadcrumbs and for building an indented "choose a parent" option list in admin.
     */
    public function ancestorsAndSelf(): \Illuminate\Support\Collection
    {
        $chain = collect([$this]);
        $node = $this;
        while ($node->parent) {
            $node = $node->parent;
            $chain->prepend($node);
        }

        return $chain;
    }

    /**
     * This category's id plus every descendant's, at any depth, regardless of is_active —
     * admin-only use (e.g. a parent picker must exclude a category's own descendants, active
     * or not, or choosing one would wire the tree into a loop). Storefront browsing uses its
     * own active-only version (ShopController::categoryAndDescendantIds()) instead.
     */
    public function allDescendantIds(): array
    {
        $ids = collect([$this->id]);
        $frontier = $ids;
        while ($frontier->isNotEmpty()) {
            $frontier = static::whereIn('parent_id', $frontier)->whereNotIn('id', $ids)->pluck('id');
            $ids = $ids->merge($frontier);
        }

        return $ids->all();
    }

    /** Walks parent_id to the top — the category this one is ultimately filed under. */
    public function rootAncestor(): self
    {
        $node = $this;
        while ($node->parent) {
            $node = $node->parent;
        }

        return $node;
    }

    /**
     * Every active category, flat, with ->children already populated at every depth (not
     * just one level) — one query for the whole table (a few dozen rows, not products) rather
     * than a fixed number of eager-loaded `with('children.children...')` levels, which could
     * only ever show as many levels deep as someone remembered to chain. Storefront nav/sidebar
     * callers grab the top-level roots (->where('parent_id', null)); NavPanelController grabs
     * one specific node by slug, at any depth, and renders from its already-populated children.
     */
    public static function activeTree(): \Illuminate\Support\Collection
    {
        $all = static::active()->withCount('products')->orderBy('sort_order')->orderBy('name')->get();
        $byParent = $all->groupBy('parent_id');
        foreach ($all as $node) {
            $node->setRelation('children', ($byParent->get($node->id) ?? collect())->values());
        }

        return $all;
    }

    /**
     * Same dual-gate shape as Product::scopeActive() — is_active is the
     * admin show/hide toggle, approval_status is the separate vendor-proposal
     * gate, so an admin hiding an already-approved category can't be confused
     * with one still awaiting review.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true)->where('approval_status', 'approved');
    }

    public function getRouteKeyName()
    {
        return 'slug';
    }

    public function resolveRouteBinding($value, $field = null)
    {
        if ($field === null && ctype_digit((string) $value)) {
            return $this->where('id', $value)->first();
        }

        return parent::resolveRouteBinding($value, $field);
    }
}
