<?php

use App\Models\SeoCollection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Applies database/data/seo_content_2026_12.php — content written from Search Console data:
 *  - 5 keyword pages (only if that address doesn't exist yet)
 *  - full descriptions for 10 product pages Google left out as thin (only while the live
 *    description is still under 120 words, so nothing written since is overwritten)
 *  - FAQs on 20 product pages (only for products that have no FAQs yet)
 *  - the "Food Supplements" category under Food Item merged into the main Food Supplements
 *    category (two pages with the same name were competing for the same Google search)
 * Products are matched by slug; a slug the database doesn't have is skipped. Safe to re-run.
 */
return new class extends Migration
{
    public function up(): void
    {
        $data = require database_path('data/seo_content_2026_12.php');

        foreach ($data['collections'] as $c) {
            if (SeoCollection::where('slug', $c['slug'])->exists()) {
                continue;
            }
            SeoCollection::create([
                'title' => $c['title'],
                'slug' => $c['slug'],
                'focus_keyword' => $c['focus_keyword'],
                'meta_description' => $c['meta_description'],
                'intro' => $c['intro'],
                'content' => $c['content'],
                'rule_search' => $c['rule_search'],
                'product_limit' => 24,
                'faqs' => array_map(fn ($f) => ['q' => $f[0], 'a' => $f[1]], $c['faqs']),
                'is_active' => true,
            ]);
        }

        foreach ($data['descriptions'] as $slug => $d) {
            $p = DB::table('products')->where('slug', $slug)->first(['id', 'description']);
            if (!$p) {
                continue;
            }
            if (str_word_count(strip_tags(html_entity_decode((string) $p->description))) < 120) {
                DB::table('products')->where('id', $p->id)->update(['description' => $d['html'], 'updated_at' => now()]);
            }
            $this->faqs($p->id, $d['faqs']);
        }

        foreach ($data['faqs'] as $slug => $faqs) {
            if ($id = DB::table('products')->where('slug', $slug)->value('id')) {
                $this->faqs($id, $faqs);
            }
        }

        foreach ($data['merges'] as [$dupSlug, $parentSlug, $keepSlug]) {
            $this->merge($dupSlug, $parentSlug, $keepSlug);
        }

        \App\Support\StorefrontCache::bump();
    }

    private function faqs(int $productId, array $faqs): void
    {
        if (DB::table('product_faqs')->where('product_id', $productId)->exists()) {
            return;
        }
        foreach (array_values($faqs) as $i => [$q, $a]) {
            DB::table('product_faqs')->insert(['product_id' => $productId, 'question' => $q, 'answer' => $a, 'sort_order' => $i, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /** Same as the checklist migration's merge, but only when the duplicate still sits under the expected parent. */
    private function merge(string $dupSlug, string $parentSlug, string $keepSlug): void
    {
        $parentId = DB::table('categories')->where('slug', $parentSlug)->value('id');
        $dup = DB::table('categories')->where('slug', $dupSlug)->first(['id', 'parent_id', 'is_active', 'redirect_url']);
        $keep = DB::table('categories')->where('slug', $keepSlug)->first(['id', 'parent_id']);
        if (!$dup || !$keep || !$parentId || (int) $dup->parent_id !== (int) $parentId || $dup->id === $keep->id || (!$dup->is_active && $dup->redirect_url)) {
            return; // missing, moved since, or already merged
        }

        if ($keep->parent_id) {
            DB::table('products')->where('category_id', $dup->id)->orWhere('subcategory_id', $dup->id)
                ->update(['category_id' => $keep->parent_id, 'subcategory_id' => $keep->id]);
        } else {
            DB::table('products')->where('subcategory_id', $dup->id)->update(['subcategory_id' => null, 'category_id' => $keep->id]);
            DB::table('products')->where('category_id', $dup->id)->update(['category_id' => $keep->id]);
        }
        DB::table('categories')->where('parent_id', $dup->id)->update(['parent_id' => $keep->id]);
        DB::table('categories')->where('id', $dup->id)->update([
            'is_active' => false,
            'redirect_url' => '/shop/category/' . $keepSlug,
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // content — keyword pages can be deleted from Admin → Keyword Pages if ever needed
    }
};
