<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\SeoCollection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** database/migrations/2026_12_09_110000_apply_gsc_seo_content.php */
class GscSeoContentMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function applyMigration(): void
    {
        (require database_path('migrations/2026_12_09_110000_apply_gsc_seo_content.php'))->up();
    }

    private function product(string $slug, string $description, ?int $cat = null, ?int $sub = null): Product
    {
        $cat ??= (Category::where('slug', 'misc')->first() ?? Category::forceCreate(['name' => 'Misc', 'slug' => 'misc', 'is_active' => true]))->id;

        return Product::forceCreate(['name' => $slug, 'slug' => $slug, 'price' => 100, 'stock' => 5, 'category_id' => $cat, 'subcategory_id' => $sub,
            'description' => $description, 'is_active' => true, 'approval_status' => 'approved']);
    }

    public function test_it_fills_thin_pages_only_and_is_safe_to_rerun(): void
    {
        $thin = $this->product('avamys-nasal-spray-120-spray', '<p>Short text.</p>');
        $rich = $this->product('aveeno-cracked-skin-relief-cica-balm-312g', '<p>' . str_repeat('Owner written words here. ', 60) . '</p>');
        $faqOnly = $this->product('noreva-aquareva-lip-balm-4gm', '<p>Long enough.</p>');
        $hasFaq = $this->product('ethisun-sunscreen-200gm', '<p>x</p>');
        DB::table('product_faqs')->insert(['product_id' => $hasFaq->id, 'question' => 'Mine?', 'answer' => 'Yes', 'sort_order' => 0]);

        $this->applyMigration();
        $this->applyMigration(); // twice: nothing doubles

        $this->assertStringContainsString('fluticasone furoate', $thin->fresh()->description);
        $this->assertStringContainsString('Owner written words', $rich->fresh()->description); // not overwritten
        $this->assertSame(3, DB::table('product_faqs')->where('product_id', $thin->id)->count());
        $this->assertSame(4, DB::table('product_faqs')->where('product_id', $faqOnly->id)->count());
        $this->assertSame(1, DB::table('product_faqs')->where('product_id', $hasFaq->id)->count()); // kept the admin's own

        $this->assertSame(5, SeoCollection::count());
        $this->get('/collections/best-sunscreen-in-bangladesh')->assertOk()->assertSee('Best Sunscreen in Bangladesh')->assertSee('"@type":"FAQPage"', false);
    }

    public function test_it_merges_the_duplicate_food_supplements_category(): void
    {
        $foodItem = Category::forceCreate(['name' => 'Food Item', 'slug' => 'foods-item', 'is_active' => true]);
        $dup = Category::forceCreate(['name' => 'Food Supplements', 'slug' => 'food-supplements', 'parent_id' => $foodItem->id, 'is_active' => true]);
        $main = Category::forceCreate(['name' => 'Food Supplements', 'slug' => 'food-supplements-2', 'is_active' => true]);
        $p = $this->product('melatonin', 'x', $foodItem->id, $dup->id);

        $this->applyMigration();

        $p->refresh();
        $this->assertSame($main->id, (int) $p->category_id);
        $this->assertNull($p->subcategory_id);
        $this->assertFalse((bool) $dup->fresh()->is_active);
        $this->get('/shop/category/food-supplements')->assertRedirect('/shop/category/food-supplements-2');
    }
}
