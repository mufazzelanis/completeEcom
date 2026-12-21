<?php

namespace Tests\Feature;

use App\Models\Faq;
use App\Models\Page;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The fixes from the "Mitavin Website Fix Checklist". */
class SiteChecklistFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_common_info_page_addresses_redirect_instead_of_404(): void
    {
        $this->get('/about-us')->assertStatus(301)->assertRedirect('/about');
        $this->get('/terms-conditions')->assertRedirect('/terms');
        $this->get('/privacy-policy')->assertRedirect('/privacy');
        $this->get('/return-policy')->assertRedirect('/pages/return-policy');
        // the old WordPress theme's contact pages (still in Google's index)
        $this->get('/our-contacts')->assertStatus(301)->assertRedirect('/contact');
        $this->get('/contact-us')->assertStatus(301)->assertRedirect('/contact');
    }

    public function test_woocommerce_underscore_category_urls_reach_the_category(): void
    {
        $category = \App\Models\Category::forceCreate(['name' => "Men's Collection", 'slug' => 'mens-collection', 'is_active' => true]);

        $this->get('/product_category/mens-collection')->assertStatus(301)->assertRedirect(route('shop.category', $category));
        $this->get('/product_category/gone-forever-xyz')->assertStatus(410);
        $this->get('/product_tag/gone-forever-xyz')->assertStatus(410);
    }

    public function test_escaped_links_in_page_content_are_repaired(): void
    {
        $this->assertSame('<a href="/contact/">Contact Us</a>', Page::fixLinks('<a href="\/contact\/">Contact Us</a>'));
        $this->assertSame('<a href="/contact/">x</a>', Page::fixLinks('<a href="%5C/contact%5C/">x</a>'));

        $page = Page::forceCreate(['title' => 'Return Policy', 'slug' => 'return-policy', 'is_active' => true,
            'content' => '<p>Questions? <a href="\/contact\/">Contact Us</a></p>']);
        $this->get('/pages/return-policy')->assertOk()->assertSee('href="/contact/"', false)->assertDontSee('%5C', false);
    }

    public function test_policy_numbers_come_from_settings(): void
    {
        Setting::set('return_days', '7');
        Setting::set('delivery_days', '2-4');
        Page::forceCreate(['title' => 'Return Policy', 'slug' => 'return-policy', 'is_active' => true,
            'content' => '<p>Return within {return_days} days. Delivery in {delivery_days} days.</p>']);
        Faq::forceCreate(['question' => 'How long is delivery?', 'answer' => 'Usually {delivery_days} days.', 'category' => 'Delivery', 'is_active' => true, 'sort_order' => 1]);

        $this->get('/pages/return-policy')->assertSee('Return within 7 days. Delivery in 2-4 days.');
        $this->get('/faq')->assertSee('Usually 2-4 days.');
        $this->get('/')->assertSee('7 Days');
    }

    public function test_the_logo_link_names_the_shop_once(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        preg_match('/<a href="[^"]*" class="flex-shrink-0 flex items-center gap-2"[^>]*>/', $html, $m);
        $this->assertStringContainsString('aria-label="', $m[0] ?? '');
    }
}
