<?php

namespace App\Support;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The category tree as the storefront shows it: the home "Shop by Category" section and the
 * All Categories page. Admin → Settings → Category Display picks the design, which categories
 * show and what each card says.
 *
 * Product counts are real: a product sits in a category through category_id OR subcategory_id
 * (the sub-category pills used to say "(0)" because only category_id was counted), and a
 * parent's count covers its sub-categories. Only products a shopper can actually see count.
 */
class CategoryShowcase
{
    public const HOME_STYLES = [
        'cards' => 'Photo cards',
        'bento' => 'Magazine (bento)',
        'circles' => 'Story circles',
        'chips' => 'Compact chips',
    ];

    public const PAGE_STYLES = [
        'showcase' => 'Showcase',
        'classic' => 'Classic list',
    ];

    private const COLORS = ['#0d9488', '#f43f5e', '#f59e0b', '#8b5cf6', '#0ea5e9', '#22c55e', '#ec4899', '#6366f1', '#f97316', '#14b8a6', '#e11d48', '#a855f7'];

    /**
     * Every active top-level category with its active sub-categories, as plain arrays (cache-safe):
     * [id, name, slug, image, total, color, icon, kids => [[id, name, slug, total], …]].
     */
    public static function tree(): Collection
    {
        return StorefrontCache::remember('category_showcase_tree', function () {
            $all = Category::active()->orderBy('sort_order')->orderBy('name')
                ->get(['id', 'parent_id', 'name', 'slug', 'image']);

            // product counts per (category_id, subcategory_id) pair — one grouped query
            $pairs = Product::active()
                ->select('category_id', 'subcategory_id', DB::raw('COUNT(*) as n'))
                ->groupBy('category_id', 'subcategory_id')
                ->get();

            $countFor = function (array $ids) use ($pairs): int {
                $ids = array_flip($ids);

                return (int) $pairs->filter(fn ($p) => isset($ids[$p->category_id]) || isset($ids[$p->subcategory_id]))->sum('n');
            };

            $byParent = $all->groupBy('parent_id');
            $descendants = function (int $id) use (&$descendants, $byParent): array {
                $ids = [$id];
                foreach ($byParent->get($id, collect()) as $child) {
                    $ids = array_merge($ids, $descendants($child->id));
                }

                return $ids;
            };

            return $all->whereNull('parent_id')->values()->map(function ($cat, $i) use ($byParent, $descendants, $countFor) {
                $kids = $byParent->get($cat->id, collect())->map(fn ($k) => [
                    'id' => $k->id,
                    'name' => $k->name,
                    'slug' => $k->slug,
                    'total' => $countFor($descendants($k->id)),
                ])->values()->all();

                return [
                    'id' => $cat->id,
                    'name' => $cat->name,
                    'slug' => $cat->slug,
                    'image' => $cat->image,
                    'total' => $countFor($descendants($cat->id)),
                    'color' => self::COLORS[$i % count(self::COLORS)],
                    'icon' => self::icon($cat->name),
                    'kids' => $kids,
                ];
            });
        });
    }

    /** The categories the home section shows, after the admin's choices. */
    public static function forHome(): Collection
    {
        $tree = self::tree();

        if (setting('home_categories_source', 'auto') === 'manual') {
            $ids = self::selectedIds();
            if ($ids) {
                // the admin's own order
                $tree = collect($ids)->map(fn ($id) => $tree->firstWhere('id', $id))->filter()->values();
            }
        }
        if (setting('home_categories_hide_empty', '1') === '1') {
            $tree = $tree->filter(fn ($c) => $c['total'] > 0)->values();
        }

        return $tree->take(max(4, min(24, (int) setting('home_categories_limit', 12))))->values();
    }

    /** The All Categories page: every category, empty ones last (or hidden). */
    public static function forPage(): Collection
    {
        $tree = self::tree();

        return setting('home_categories_hide_empty', '1') === '1'
            ? $tree->filter(fn ($c) => $c['total'] > 0)->values()
            : $tree;
    }

    /** @return int[] the hand-picked categories, in the admin's order */
    public static function selectedIds(): array
    {
        return collect(explode(',', (string) setting('home_categories_ids', '')))
            ->map(fn ($id) => (int) trim($id))->filter()->unique()->values()->all();
    }

    public static function homeStyle(): string
    {
        $style = (string) setting('home_categories_style', 'cards');

        return array_key_exists($style, self::HOME_STYLES) ? $style : 'cards';
    }

    public static function pageStyle(): string
    {
        $style = (string) setting('categories_page_style', 'showcase');

        return array_key_exists($style, self::PAGE_STYLES) ? $style : 'showcase';
    }

    /** A matching icon for a category with no photo (or whose photo fails to load). */
    public static function icon(string $name): string
    {
        $n = mb_strtolower($name);
        foreach ([
            'supplement' => '💊', 'vitamin' => '💊', 'baby' => '👶', 'diaper' => '👶', 'kid' => '🧒', 'food' => '🥗', 'diabet' => '🩸',
            'women' => '👩', 'men' => '🧔', 'medical equip' => '🩺', 'medica' => '💊', 'eye' => '👁️',
            'hair' => '💇', 'derma' => '🧴', 'skin' => '🧴',
            'personal' => '🧼', 'hand wash' => '🧼', 'soap' => '🧼', 'fragrance' => '🌸', 'perfume' => '🌸',
            'makeup' => '💄', 'beauty' => '💅', 'rare' => '💎', 'own brand' => '⭐', 'brand' => '⭐',
            'love' => '❤️', 'pain' => '🩹', 'nasal' => '👃', 'oral' => '🦷', 'aerosol' => '🫧',
            'nourish' => '🌿', 'electronic' => '📱', 'fashion' => '👗', 'book' => '📚', 'home' => '🏠',
            'fitness' => '🏋️', 'gym' => '🏋️', 'sleep' => '😴', 'heart' => '❤️', 'other' => '🧺',
        ] as $key => $icon) {
            if (str_contains($n, $key)) {
                return $icon;
            }
        }

        return '🛍️';
    }
}
