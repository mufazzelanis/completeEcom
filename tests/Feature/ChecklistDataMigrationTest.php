<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** database/migrations/2026_12_07_110000_apply_site_checklist_data_fixes.php against data shaped like live. */
class ChecklistDataMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function runIt(): void
    {
        (require database_path('migrations/2026_12_07_110000_apply_site_checklist_data_fixes.php'))->up();
        Setting::bust();
    }

    private function cat(string $name, string $slug, ?int $parent = null): Category
    {
        return Category::forceCreate(['name' => $name, 'slug' => $slug, 'parent_id' => $parent, 'is_active' => true]);
    }

    private function product(string $slug, int $cat, ?int $sub = null): Product
    {
        return Product::forceCreate(['name' => $slug, 'slug' => $slug, 'category_id' => $cat, 'subcategory_id' => $sub, 'price' => 100, 'stock' => 5, 'is_active' => true, 'approval_status' => 'approved']);
    }

    public function test_it_applies_the_checklist_and_leaves_admin_edits_alone(): void
    {
        Setting::set('return_days', '10');
        Setting::set('delivery_days', '3-7');

        $food = $this->cat("Food's Item", 'foods-item');
        $this->cat('love & attraction', 'love-attraction');
        $this->cat('Brand-mvn', 'brand-mvn');
        $supp = $this->cat('Food Supplements', 'food-supplements-2');
        $this->cat('Eye care', 'eye-care', $supp->id);
        $med = $this->cat('MEDICATED CARE', 'medicated-care');
        $this->cat('Eye Care', 'eye-care-2', $med->id);
        $this->cat('Hair Care', 'hair-care-3', $med->id);
        $skin = $this->cat('Skin care', 'skin-care');
        $this->cat('My Eyes', 'eye-care-3', $skin->id); // an admin already renamed this one

        $hair = $this->cat('Hair care', 'hair-care');
        $hairDup = $this->cat('hair care', 'hair-care-2', $hair->id);
        $p1 = $this->product('biotin', $hair->id, $hairDup->id);

        $shave = $this->cat('Shaving Gel', 'shaving-gel', $skin->id);
        $personal = $this->cat('Personal care', 'personal-care');
        $shaveDup = $this->cat('Shaving Gel', 'shaving-gel-2', $personal->id);
        $p2 = $this->product('satin-care', $personal->id, $shaveDup->id);

        DB::table('flash_sales')->insert(['name' => 'Winter Warmup', 'slug' => 'winter', 'banner_text' => '⏰ Limited Time: Flat 10% OFF on Winter Wear!',
            'starts_at' => now(), 'ends_at' => now()->addDay(), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        $this->runIt();

        // one return period, one delivery promise
        $this->assertSame('7', setting('return_days'));
        $this->assertSame('1-3', setting('delivery_days_dhaka'));
        $this->assertSame('2-5', setting('delivery_days_outside'));
        $this->assertSame('1-5', setting('delivery_days'));

        // names
        $name = fn ($slug) => Category::where('slug', $slug)->value('name');
        $this->assertSame('Food Item', $name('foods-item'));
        $this->assertSame('Love & Attraction', $name('love-attraction'));
        $this->assertSame('Mitavin Own Brand', $name('brand-mvn'));
        $this->assertSame('Eye Health Supplements', $name('eye-care'));
        $this->assertSame('Medicated Eye Care', $name('eye-care-2'));
        $this->assertSame('Medicated Hair Care', $name('hair-care-3'));
        $this->assertSame('My Eyes', $name('eye-care-3')); // untouched

        // merges: products moved, duplicate hidden and redirecting
        $this->assertSame([$hair->id, null], [$p1->fresh()->category_id, $p1->fresh()->subcategory_id]);
        $this->assertSame([$skin->id, $shave->id], [$p2->fresh()->category_id, $p2->fresh()->subcategory_id]);
        $this->assertFalse((bool) $hairDup->fresh()->is_active);
        $this->get('/shop/category/hair-care-2')->assertRedirect('/shop/category/hair-care');
        $this->get('/shop/category/shaving-gel-2')->assertRedirect('/shop/category/shaving-gel');

        // flash sale banner
        $this->assertSame('⏰ Limited Time: Flat 10% OFF on Winter Skin & Health Care!', DB::table('flash_sales')->value('banner_text'));

        // running it again changes nothing and doesn't fail
        $this->runIt();
        $this->assertSame('Food Item', $name('foods-item'));
    }

    public function test_product_page_shows_dhaka_and_outside_delivery(): void
    {
        Setting::set('delivery_days_dhaka', '1-3');
        Setting::set('delivery_days_outside', '2-5');
        $p = $this->product('biotin', $this->cat('Hair', 'hair')->id);

        $this->get(route('products.show', $p))->assertOk()->assertSee('Dhaka 1-3 · outside 2-5 days');
    }
}
