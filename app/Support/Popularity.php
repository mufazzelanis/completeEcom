<?php

namespace App\Support;

use App\Models\Product;
use App\Models\SearchQuery;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * "Trending" ranking for the shop: one number per product (products.popularity_score) built
 * from what shoppers actually do — buy, add to cart, wishlist, look at, search for, rate —
 * with recent activity counting far more than old activity, so the order keeps moving
 * instead of the same newest products sitting on top forever.
 *
 * Recomputed hourly by `products:popularity` (bootstrap/app.php) and, on sites without a
 * cron, lazily after a shop response once the last run is over 2 hours old (refreshIfStale).
 */
class Popularity
{
    /** Points per signal. Recent sales are the strongest proof a product is wanted. */
    public const WEIGHTS = [
        'sold_30'    => 12,  // units sold, last 30 days (not cancelled/refunded)
        'sold_90'    => 4,   // units sold, 31–90 days ago
        'carts'      => 5,   // added to a cart, last 14 days
        'wish_30'    => 4,   // wishlisted, last 30 days
        'wish_all'   => 1,   // wishlisted, ever
        'viewers'    => 2,   // different visitors who opened it, last 14 days
        'searched'   => 3,   // per search in the last 30 days whose results include it
        'views_log'  => 8,   // × ln(1 + lifetime views) — long-run popularity, flattened
        'reviews'    => 3,   // per approved review, when the average is 4★ or more
        'featured'   => 15,
        'new_max'    => 40,  // brand-new product boost, fading to 0 over 21 days
    ];

    public const STAMP = 'popularity_scored_at';

    /** @return array<int, array<string, float>> product id => signal => raw value */
    public static function signals(): array
    {
        $now = now();
        $s = [];
        $add = function ($rows, string $key) use (&$s) {
            foreach ($rows as $id => $v) {
                $s[(int) $id][$key] = ($s[(int) $id][$key] ?? 0) + (float) $v;
            }
        };

        $sold = fn ($from, $to) => DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereNotIn('orders.status', ['cancelled', 'refunded'])
            ->whereBetween('orders.created_at', [$from, $to])
            ->groupBy('order_items.product_id')
            // aliased: pluck() can't read a raw "SUM(order_items.quantity)" column back (it looks
            // for a property named after the part after the dot → "Undefined property $quantity")
            ->selectRaw('order_items.product_id AS pid, SUM(order_items.quantity) AS n')
            ->pluck('n', 'pid');
        $add($sold($now->copy()->subDays(30), $now), 'sold_30');
        $add($sold($now->copy()->subDays(90), $now->copy()->subDays(30)), 'sold_90');

        $add(DB::table('carts')->where('created_at', '>=', $now->copy()->subDays(14))
            ->groupBy('product_id')->selectRaw('product_id AS pid, COUNT(*) AS n')->pluck('n', 'pid'), 'carts');
        $add(DB::table('wishlists')->where('created_at', '>=', $now->copy()->subDays(30))
            ->groupBy('product_id')->selectRaw('product_id AS pid, COUNT(*) AS n')->pluck('n', 'pid'), 'wish_30');
        $add(DB::table('wishlists')->groupBy('product_id')->selectRaw('product_id AS pid, COUNT(*) AS n')->pluck('n', 'pid'), 'wish_all');
        $add(DB::table('product_views')->where('viewed_at', '>=', $now->copy()->subDays(14))
            ->groupBy('product_id')->selectRaw('product_id AS pid, COUNT(*) AS n')->pluck('n', 'pid'), 'viewers');

        // What people search for: the 60 most-searched terms of the month, each crediting the
        // products its results page would show first.
        $terms = SearchQuery::where('searched_at', '>=', $now->copy()->subDays(30))
            ->selectRaw('LOWER(TRIM(query)) as q, COUNT(*) as n')
            ->groupBy('q')->orderByDesc('n')->limit(60)->pluck('n', 'q');
        foreach ($terms as $term => $n) {
            if (mb_strlen((string) $term) < 2) {
                continue;
            }
            $ids = Product::active()->search((string) $term)->limit(12)->pluck('products.id');
            $add($ids->mapWithKeys(fn ($id) => [$id => $n]), 'searched');
        }

        $add(DB::table('reviews')->where('is_approved', true)->groupBy('product_id')
            ->havingRaw('AVG(rating) >= 4')->selectRaw('product_id AS pid, COUNT(*) AS n')->pluck('n', 'pid'), 'reviews');

        return $s;
    }

    public static function score(array $sig, Product|\stdClass $p): int
    {
        $w = self::WEIGHTS;
        $score = 0.0;
        foreach (['sold_30', 'sold_90', 'carts', 'wish_30', 'wish_all', 'viewers', 'searched', 'reviews'] as $k) {
            $score += ($sig[$k] ?? 0) * $w[$k];
        }
        $score += $w['views_log'] * log(1 + max(0, (int) $p->views));
        if ($p->is_featured) {
            $score += $w['featured'];
        }
        $ageDays = $p->created_at ? now()->diffInDays($p->created_at, true) : 999;
        if ($ageDays < 21) {
            $score += $w['new_max'] * (1 - $ageDays / 21);
        }
        // out of stock: still listed, but well below things people can actually buy
        if ((int) $p->stock <= 0 || $p->marked_out_of_stock) {
            $score *= 0.2;
        }

        return (int) round($score);
    }

    /** Recompute every product's score. Returns how many rows changed. */
    public static function recompute(): int
    {
        $signals = self::signals();
        $changed = 0;

        DB::table('products')->select(['id', 'views', 'is_featured', 'created_at', 'stock', 'marked_out_of_stock', 'popularity_score'])
            ->orderBy('id')->chunk(500, function ($rows) use ($signals, &$changed) {
                $cases = [];
                foreach ($rows as $p) {
                    $p->created_at = $p->created_at ? \Illuminate\Support\Carbon::parse($p->created_at) : null;
                    $new = self::score($signals[$p->id] ?? [], $p);
                    if ($new !== (int) $p->popularity_score) {
                        $cases[$p->id] = $new;
                    }
                }
                if (!$cases) {
                    return;
                }
                $sql = 'CASE id ' . implode(' ', array_map(fn ($id) => "WHEN {$id} THEN ?", array_keys($cases))) . ' END';
                DB::table('products')->whereIn('id', array_keys($cases))
                    ->update(['popularity_score' => DB::raw(self::bind($sql, array_values($cases)))]);
                $changed += count($cases);
            });

        Setting::set(self::STAMP, (string) now()->timestamp);
        self::$hot = null;
        if ($changed) {
            StorefrontCache::bump(); // cached listings + badge pick up the new order
        }

        return $changed;
    }

    /** Ints only — safe to inline. */
    private static function bind(string $sql, array $values): string
    {
        foreach ($values as $v) {
            $sql = preg_replace('/\?/', (string) (int) $v, $sql, 1);
        }

        return $sql;
    }

    /** For sites with no cron: rescore after the response once the last run is > 2 h old. */
    public static function refreshIfStale(): void
    {
        if (now()->timestamp - (int) setting(self::STAMP, '0') < 7200) {
            return;
        }
        if (!Cache::add('popularity_refreshing', 1, 600)) {
            return; // another request is already on it
        }
        app()->terminating(function () {
            try {
                self::recompute();
            } finally {
                Cache::forget('popularity_refreshing');
            }
        });
    }

    /** IDs of the current top trending products — for the "Trending" badge on cards. */
    private static ?array $hot = null;

    public static function hotIds(): array
    {
        if (setting('shop_trending_badge', '1') !== '1') {
            return [];
        }

        // asked once per product card — keep the answer for the rest of the request
        $limit = max(0, min(50, (int) setting('shop_trending_badge_count', '10')));

        return self::$hot ??= StorefrontCache::remember('popularity_hot_ids_' . $limit, function () use ($limit) {

            return Product::active()->where('popularity_score', '>=', 30)
                ->orderByDesc('popularity_score')->limit($limit)
                ->pluck('id')->flip()->map(fn () => true)->all();
        });
    }

    public static function defaultSort(): string
    {
        $v = setting('shop_default_sort', 'trending');

        return in_array($v, ['trending', 'latest'], true) ? $v : 'trending';
    }
}
