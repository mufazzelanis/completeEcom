<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Settings → Header → Layout "Clean" (partials/storefront/header-clean). */
class CleanHeaderTest extends TestCase
{
    use RefreshDatabase;

    public function test_clean_header_renders_its_rows_with_one_cart_badge(): void
    {
        Setting::set('header_layout', 'clean');
        Category::forceCreate(['name' => 'Skin care', 'slug' => 'skin-care', 'is_active' => true]);

        $html = $this->get('/')->assertOk()
            ->assertSee('chx-strip', false)
            ->assertSee('Delivery to')
            ->assertSee('href="' . route('shop.category', 'skin-care') . '"', false) // crawlable category link
            ->assertSee('href="' . route('shop.index', ['on_sale' => 1]) . '"', false)
            ->getContent();

        $this->assertSame(1, substr_count($html, 'id="header-cart-count"'));
        $this->assertStringNotContainsString('bg-orange-700 hidden md:block', $html); // the classic category bar is gone
    }

    public function test_logged_in_shopper_sees_their_name_and_the_classic_layout_still_works(): void
    {
        Setting::set('two_factor_enabled', '0');
        Setting::set('header_layout', 'clean');
        $this->actingAs(User::factory()->create(['name' => 'Rahim Uddin']));
        $this->get('/')->assertOk()->assertSee('Rahim');

        Setting::set('header_layout', 'default');
        $html = $this->get('/')->assertOk()->assertDontSee('chx-strip', false)->getContent();
        $this->assertSame(1, substr_count($html, 'id="header-cart-count"'));
    }

    public function test_phone_rows_show_on_listings_but_not_on_cart(): void
    {
        Setting::set('header_layout', 'clean');

        $this->get('/')->assertOk()->assertSee('chm-top', false)->assertSee('chm-quick', false);
        $this->get('/shop')->assertOk()->assertSee('chm-quick', false);
        $this->get('/cart')->assertOk()->assertSee('chm-top', false)->assertDontSee('class="md:hidden chm-rows"', false);
    }

    public function test_migration_switches_to_clean_and_back(): void
    {
        Setting::set('header_layout', 'centered');
        $m = require database_path('migrations/2026_12_07_130000_switch_to_clean_header.php');

        $m->up();
        $this->assertSame('clean', setting('header_layout'));
        $m->down();
        $this->assertSame('centered', setting('header_layout'));
    }
}
