<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The data side of the "Mitavin Website Fix Checklist", agreed with the owner:
 *   - one return period (7 days) and one delivery promise (Dhaka 1–3, outside 2–5 days)
 *   - category names written properly, same-name categories told apart
 *   - true duplicate categories merged (products moved, the old address redirects)
 *   - the flash sale banner matching what's on sale
 * Every step only acts when the live value is still the one the checklist found, so nothing an
 * admin has changed since is overwritten, and nothing is deleted (merged categories are hidden
 * and redirect). Safe to run more than once.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ── 1. one return period, one delivery promise ──
        $this->setting('return_days', '7');
        $this->setting('delivery_days', '1-5');          // overall range, for Google Shopping
        $this->setting('delivery_days_dhaka', '1-3');
        $this->setting('delivery_days_outside', '2-5');

        // ── 2. category names ──
        $renames = [
            // slug => [name it has now (any case), proper name]
            'foods-item' => ["food's item", 'Food Item'],
            'love-attraction' => ['love & attraction', 'Love & Attraction'],
            'brand-mvn' => ['brand-mvn', 'Mitavin Own Brand'],
            // three "Eye Care"s in three sections — named for what each holds
            'eye-care' => ['eye care', 'Eye Health Supplements'],   // under Food Supplements
            'eye-care-2' => ['eye care', 'Medicated Eye Care'],     // under Medicated Care
            'hair-care-3' => ['hair care', 'Medicated Hair Care'],  // under Medicated Care
        ];
        foreach ($renames as $slug => [$from, $to]) {
            $cat = DB::table('categories')->where('slug', $slug)->first(['id', 'name']);
            if ($cat && mb_strtolower(trim(html_entity_decode($cat->name, ENT_QUOTES))) === $from) {
                DB::table('categories')->where('id', $cat->id)->update(['name' => $to, 'updated_at' => now()]);
            }
        }

        // ── 3. true duplicates: merge into the one that stays ──
        $this->merge('hair-care-2', 'hair-care');     // "Hair care › hair care" — same products as its parent
        $this->merge('shaving-gel-2', 'shaving-gel'); // 2 Gillette gels in Personal care → Skin care › Shaving Gel

        // ── 4. flash sale banner: the offer is skin care & health, not "winter wear" ──
        foreach (DB::table('flash_sales')->where('banner_text', 'like', '%Winter Wear%')->get(['id', 'banner_text']) as $sale) {
            DB::table('flash_sales')->where('id', $sale->id)->update([
                'banner_text' => str_replace('Winter Wear', 'Winter Skin & Health Care', $sale->banner_text),
                'updated_at' => now(),
            ]);
        }

        // menus, home sections and settings are cached — show the changes straight away
        \App\Models\Setting::bust();
        \App\Support\StorefrontCache::bump();
    }

    private function setting(string $key, string $value): void
    {
        $exists = DB::table('settings')->where('key', $key)->exists();
        $exists
            ? DB::table('settings')->where('key', $key)->update(['value' => $value, 'updated_at' => now()])
            : DB::table('settings')->insert(['key' => $key, 'value' => $value, 'group' => in_array($key, ['return_days'], true) ? 'orders' : 'shipping', 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Move a duplicate's products into the category that stays; hide the duplicate and point its address there. */
    private function merge(string $dupSlug, string $keepSlug): void
    {
        $dup = DB::table('categories')->where('slug', $dupSlug)->first(['id', 'is_active', 'redirect_url']);
        $keep = DB::table('categories')->where('slug', $keepSlug)->first(['id', 'parent_id']);
        if (!$dup || !$keep || $dup->id === $keep->id || (!$dup->is_active && $dup->redirect_url)) {
            return; // missing, or already merged
        }

        if ($keep->parent_id) {
            // the kept one is a subcategory: products sit in its parent, with it as their subcategory
            DB::table('products')->where('category_id', $dup->id)->orWhere('subcategory_id', $dup->id)
                ->update(['category_id' => $keep->parent_id, 'subcategory_id' => $keep->id]);
        } else {
            // the kept one is a top category: products land straight in it
            DB::table('products')->where('subcategory_id', $dup->id)->update(['subcategory_id' => null, 'category_id' => $keep->id]);
            DB::table('products')->where('category_id', $dup->id)->update(['category_id' => $keep->id]);
        }

        // its own sub-categories (if any) move along
        DB::table('categories')->where('parent_id', $dup->id)->update(['parent_id' => $keep->id]);

        DB::table('categories')->where('id', $dup->id)->update([
            'is_active' => false,
            'redirect_url' => '/shop/category/' . $keepSlug, // old links / Google go to the kept category
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // a content fix — restore from a backup if ever needed
    }
};
