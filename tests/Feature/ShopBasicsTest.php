<?php

namespace Tests\Feature;

use App\Models\Faq;
use App\Models\Page;
use App\Models\Setting;
use App\Support\SteadyFilesystem;
use App\Support\StorefrontCache;
use Database\Seeders\InfoPageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Information pages, their links and the small things around them. */
class ShopBasicsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_return_policy_is_linked_only_once_it_exists(): void
    {
        $this->get('/')->assertOk()->assertDontSee('/pages/return-policy');

        $this->seed(InfoPageSeeder::class);
        StorefrontCache::bump();

        $this->get('/')->assertOk()->assertSee('/pages/return-policy');
    }

    public function test_starter_pages_open_and_follow_the_settings(): void
    {
        Setting::set('return_days', '10');
        $this->seed(InfoPageSeeder::class);

        foreach (['/about', '/terms', '/privacy', '/faq', '/pages/return-policy'] as $url) {
            $this->get($url)->assertOk()->assertDontSee('{return_days}')->assertDontSee('{delivery_');
        }
        $this->get('/pages/return-policy')->assertSee('within 10 days');
    }

    public function test_the_seeder_never_touches_what_the_shop_wrote(): void
    {
        Page::create(['type' => 'static', 'template' => 'default', 'slug' => 'about', 'title' => 'Our story', 'content' => '<p>Mine</p>', 'is_active' => true]);
        Faq::create(['question' => 'Mine?', 'answer' => 'Yes', 'is_active' => true]);

        $this->seed(InfoPageSeeder::class);
        $this->seed(InfoPageSeeder::class);

        $this->assertSame('<p>Mine</p>', Page::where('slug', 'about')->value('content'));
        $this->assertFalse(Page::where('slug', 'about-us')->exists());
        $this->assertSame(4, Page::count());
        $this->assertSame(1, Faq::count());
    }

    public function test_a_page_not_found_carries_the_shops_own_name(): void
    {
        Setting::set('site_name', 'Rupali Store');

        $this->get('/no-such-page-here')->assertNotFound()->assertSee('Rupali Store')->assertDontSee('Mitavin');
    }

    public function test_writing_a_compiled_page_replaces_the_old_file(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'view');
        (new SteadyFilesystem)->replace($file, 'new');

        $this->assertSame('new', file_get_contents($file));
        $this->assertCount(1, glob($file . '*') ?: []);
        unlink($file);
    }
}
