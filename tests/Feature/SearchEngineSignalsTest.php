<?php

namespace Tests\Feature;

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** What every search engine needs to tie a search for just the brand ("mitavin") to the homepage. */
class SearchEngineSignalsTest extends TestCase
{
    use RefreshDatabase;

    public function test_homepage_heading_leads_with_the_brand(): void
    {
        Setting::set('site_name', 'Mitavin');
        Setting::set('seo_meta_title', 'Original CeraVe, Aveeno & Health Supplements in BD | Mitavin');
        $this->get('/')->assertOk()->assertSee('<h1 class="sr-only">Mitavin – Original CeraVe, Aveeno &amp; Health Supplements in BD</h1>', false);

        Setting::set('seo_meta_title', 'Mitavin – Original Skincare in Bangladesh');
        $this->get('/')->assertOk()->assertSee('<h1 class="sr-only">Mitavin – Original Skincare in Bangladesh</h1>', false);
    }

    public function test_bing_and_yandex_verification_tags_accept_a_code_or_the_whole_tag(): void
    {
        Setting::set('bing_site_verification', '<meta name="msvalidate.01" content="ABC123DEF" />');
        Setting::set('yandex_verification', 'y4nd3x');
        Setting::set('google_site_verification', 'g00gle');

        $this->get('/')->assertOk()
            ->assertSee('<meta name="msvalidate.01" content="ABC123DEF">', false)
            ->assertSee('<meta name="yandex-verification" content="y4nd3x">', false)
            ->assertSee('<meta name="google-site-verification" content="g00gle">', false);
    }

    public function test_crawlers_can_read_the_sitemap_and_indexnow_key(): void
    {
        $this->get('/robots.txt')->assertOk()->assertSee('Sitemap:');
        $this->get('/indexnow.txt')->assertOk();
    }
}
