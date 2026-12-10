<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Every Settings tab opens — /admin/settings/{group} has a URL parameter, so the all-pages smoke test never reached them. */
class AdminSettingsPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_settings_tab_opens_with_products_in_the_shop(): void
    {
        Setting::set('two_factor_enabled', '0');
        $admin = User::factory()->create(['role' => 'admin']);
        $cat = Category::forceCreate(['name' => 'Creams', 'slug' => 'creams', 'is_active' => true]);
        Product::forceCreate(['name' => 'Night Cream', 'slug' => 'night-cream', 'price' => 500, 'stock' => 3,
            'category_id' => $cat->id, 'is_active' => true, 'approval_status' => 'approved', 'popularity_score' => 10]);

        $groups = (fn () => $this->groups)->call(new \App\Http\Controllers\Admin\SettingController);
        foreach ($groups as $group) {
            $r = $this->actingAs($admin)->get("/admin/settings/{$group}");
            $this->assertSame(200, $r->getStatusCode(), "settings/{$group}: " . ($r->exception?->getMessage() ?? ''));
        }
    }

    /** Live crash: with real orders in the last 30 days, "Undefined property: stdClass::$quantity". */
    public function test_recent_sales_are_counted_and_shown(): void
    {
        Setting::set('two_factor_enabled', '0');
        $admin = User::factory()->create(['role' => 'admin']);
        $cat = Category::forceCreate(['name' => 'Creams', 'slug' => 'creams', 'is_active' => true]);
        $p = Product::forceCreate(['name' => 'Night Cream', 'slug' => 'night-cream', 'price' => 500, 'stock' => 3,
            'category_id' => $cat->id, 'is_active' => true, 'approval_status' => 'approved']);
        $order = \App\Models\Order::withoutEvents(fn () => \App\Models\Order::forceCreate([
            'order_number' => 'ORD-POP1', 'status' => 'delivered', 'subtotal' => 1000, 'discount' => 0, 'shipping' => 80, 'tax' => 0,
            'total' => 1080, 'payment_method' => 'cod', 'payment_status' => 'paid', 'shipping_name' => 'A',
            'shipping_phone' => '01344504924', 'shipping_address' => 'Dhaka', 'shipping_country' => 'Bangladesh']));
        \App\Models\OrderItem::withoutEvents(fn () => \App\Models\OrderItem::forceCreate(['order_id' => $order->id, 'product_id' => $p->id,
            'product_name' => $p->name, 'price' => 500, 'quantity' => 2, 'subtotal' => 1000]));

        $this->assertEquals(2, \App\Support\Popularity::signals()[$p->id]['sold_30']);
        \App\Support\Popularity::recompute();
        $this->assertGreaterThan(0, $p->fresh()->popularity_score);
        $this->actingAs($admin)->get('/admin/settings/shop_ranking')->assertOk()->assertDontSee('could not be loaded');
    }

    public function test_shop_sorting_still_opens_when_the_signal_breakdown_fails(): void
    {
        Setting::set('two_factor_enabled', '0');
        $admin = User::factory()->create(['role' => 'admin']);
        $cat = Category::forceCreate(['name' => 'Creams', 'slug' => 'creams', 'is_active' => true]);
        Product::forceCreate(['name' => 'Night Cream', 'slug' => 'night-cream', 'price' => 500, 'stock' => 3,
            'category_id' => $cat->id, 'is_active' => true, 'approval_status' => 'approved']);
        \Illuminate\Support\Facades\Schema::rename('wishlists', 'wishlists_gone');

        try {
            $this->actingAs($admin)->get('/admin/settings/shop_ranking')
                ->assertOk()->assertSee('Default product order')->assertSee('could not be loaded')->assertSee('Night Cream');
        } finally {
            \Illuminate\Support\Facades\Schema::rename('wishlists_gone', 'wishlists');
        }
    }
}
