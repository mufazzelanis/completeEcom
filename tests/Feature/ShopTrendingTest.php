<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Support\Popularity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Shop default order = trending (App\Support\Popularity). */
class ShopTrendingTest extends TestCase
{
    use RefreshDatabase;

    private function product(string $name, array $extra = []): Product
    {
        $cat = Category::first() ?? Category::forceCreate(['name' => 'Care', 'slug' => 'care', 'is_active' => true]);

        return Product::forceCreate(array_merge([
            'name' => $name, 'slug' => \Illuminate\Support\Str::slug($name), 'price' => 100, 'category_id' => $cat->id, 'stock' => 10, 'views' => 0,
            'is_active' => true, 'approval_status' => 'approved', 'created_at' => now()->subDays(60),
        ], $extra));
    }

    public function test_wanted_products_outrank_newer_ones(): void
    {
        $old = $this->product('Old Favourite Serum');
        $newer = $this->product('Brand New Cream', ['created_at' => now()->subDays(30)]);
        // shoppers want the old one: carts + wishlists
        $u = User::factory()->create();
        DB::table('carts')->insert(['user_id' => $u->id, 'product_id' => $old->id, 'quantity' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('wishlists')->insert(['user_id' => $u->id, 'product_id' => $old->id, 'created_at' => now(), 'updated_at' => now()]);

        Popularity::recompute();
        $this->assertGreaterThan($newer->fresh()->popularity_score, $old->fresh()->popularity_score);

        $this->get('/shop')->assertOk()->assertSeeInOrder(['Old Favourite Serum', 'Brand New Cream']);

        // admin can switch back to newest-first
        Setting::set('shop_default_sort', 'latest');
        $this->get('/shop')->assertOk()->assertSeeInOrder(['Brand New Cream', 'Old Favourite Serum']);
    }

    public function test_searched_terms_and_stock_affect_the_score(): void
    {
        $serum = $this->product('Vitamin C Serum');
        $gone = $this->product('Vitamin C Tablets', ['stock' => 0]);
        foreach (range(1, 5) as $i) {
            DB::table('search_queries')->insert(['session_id' => "s{$i}", 'query' => 'vitamin c', 'searched_at' => now()]);
        }

        Popularity::recompute();
        $this->assertGreaterThan(0, $serum->fresh()->popularity_score);
        $this->assertLessThan($serum->fresh()->popularity_score, $gone->fresh()->popularity_score);
    }

    public function test_trending_badge_and_admin_page(): void
    {
        $p = $this->product('Hot Seller Lotion', ['views' => 5000, 'is_featured' => true]);
        Popularity::recompute();

        $this->get('/shop')->assertOk()->assertSee('TRENDING');
        Setting::set('shop_trending_badge', '0');
        $this->get('/shop')->assertOk()->assertDontSee('🔥 TRENDING');

        $admin = User::factory()->create(['role' => 'admin']);
        Setting::set('two_factor_enabled', '0');
        $this->actingAs($admin)->get(route('admin.settings.show', 'shop_ranking'))
            ->assertOk()->assertSee('Trending right now')->assertSee('Hot Seller Lotion');
    }
}
