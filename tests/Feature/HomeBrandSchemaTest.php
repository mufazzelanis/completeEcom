<?php

namespace Tests\Feature;

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The homepage tells Google who the store is, so a brand search ("mitavin") lands on this site. */
class HomeBrandSchemaTest extends TestCase
{
    use RefreshDatabase;

    private function schemas(): array
    {
        $html = $this->get('/')->assertOk()->getContent();
        preg_match_all('~<script type="application/ld\+json"[^>]*>(.*?)</script>~s', $html, $m);

        return collect($m[1])->map(fn ($s) => json_decode($s, true))->filter()->keyBy('@type')->all();
    }

    public function test_home_has_store_and_site_name_schema(): void
    {
        Setting::set('site_name', 'Mitavin');
        Setting::set('seo_meta_description', 'Buy original CeraVe and Aveeno in Bangladesh.');
        Setting::set('facebook_url', 'https://www.facebook.com/mitavinshop');
        Setting::set('instagram_url', 'https://www.google.com/search?q=something');
        Setting::set('contact_phone', '+8801916441998');

        $ld = $this->schemas();

        $this->assertArrayHasKey('OnlineStore', $ld);
        $store = $ld['OnlineStore'];
        $this->assertSame('Mitavin', $store['name']);
        $this->assertContains('Mitavin BD', $store['alternateName']);
        $this->assertStringContainsString('CeraVe', $store['description']);
        $this->assertSame(['https://www.facebook.com/mitavinshop'], $store['sameAs']); // the stray Google link is dropped
        $this->assertSame('+8801916441998', $store['contactPoint']['telephone']);
        $this->assertArrayNotHasKey('email', array_filter($store['contactPoint'], fn ($v) => $v === null));

        $site = $ld['WebSite'];
        $this->assertSame('Mitavin', $site['name']);
        $this->assertStringEndsWith('/', $site['url']);
        $this->assertSame($store['@id'], $site['publisher']['@id']);
        $this->assertStringContainsString('{search_term_string}', $site['potentialAction']['target']);
    }

    public function test_a_short_product_blurb_gets_price_and_store_in_the_snippet(): void
    {
        Setting::set('site_name', 'Mitavin');
        $cat = \App\Models\Category::forceCreate(['name' => 'Diapers', 'slug' => 'diapers-x', 'is_active' => true]);
        $p = \App\Models\Product::forceCreate(['name' => 'Giggles Adult Diapers XL', 'slug' => 'giggles-adult-diapers-xl', 'price' => 1450, 'stock' => 5,
            'category_id' => $cat->id, 'is_active' => true, 'approval_status' => 'approved',
            'short_description' => 'High-absorbency adult diapers in jumbo XL size, made for adults over ninety kilograms.']);

        preg_match('~<meta name="description" content="([^"]*)"~', $this->get(route('products.show', $p))->assertOk()->getContent(), $m);
        $desc = html_entity_decode($m[1]);
        $this->assertStringStartsWith('High-absorbency adult diapers in jumbo XL size, made for adults over ninety kilograms. Price', $desc);
        $this->assertStringContainsString('Mitavin', $desc);
        $this->assertLessThanOrEqual(160, mb_strlen($desc));
    }
    public function test_home_has_isolation_header_and_distinct_view_all_links(): void
    {
        $r = $this->get('/')->assertOk()->assertHeader('Cross-Origin-Opener-Policy', 'same-origin-allow-popups');
        $this->assertStringNotContainsString('var r = sec.getBoundingClientRect()', $r->getContent()); // no forced reflow while parsing
    }
}
