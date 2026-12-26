<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Support\PageCache;
use App\Support\StorefrontCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ClearCacheTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::set('two_factor_enabled', '0');
        $views = sys_get_temp_dir() . '/qa-views-' . getmypid(); // the tests running beside this one keep their templates
        @mkdir($views);
        config(['view.compiled' => $views]);
    }

    private function clear(string $scope, string $role = 'admin')
    {
        return $this->actingAs(User::factory()->create(['role' => $role]))->postJson("/admin/cache/clear/{$scope}");
    }

    public function test_storefront_and_admin_are_cleared_separately_and_nothing_else_goes(): void
    {
        $fill = function () {
            foreach (['sitemap_xml', 'admin_sidebar_badges', 'capi_who:visitor', 'login-limit', 'gsc:token:oauth'] as $k) {
                Cache::put($k, 'x', 600);
            }
            PageCache::store()->put('page:x', 'x', 600);
        };
        $left = fn () => array_values(array_filter(['sitemap_xml', 'admin_sidebar_badges', 'capi_who:visitor', 'login-limit', 'gsc:token:oauth'], fn ($k) => Cache::has($k)));

        $fill();
        $version = StorefrontCache::version();
        $this->clear('storefront')->assertOk()->assertJson(['message' => 'Storefront cache cleared.']);
        $this->assertSame(['admin_sidebar_badges', 'capi_who:visitor', 'login-limit', 'gsc:token:oauth'], $left());
        $this->assertGreaterThan($version, StorefrontCache::version());

        $fill();
        $this->clear('admin')->assertOk();
        $this->assertSame(['sitemap_xml', 'capi_who:visitor', 'login-limit', 'gsc:token:oauth'], $left());
        $this->assertSame('x', PageCache::store()->get('page:x'));

        $fill();
        $this->clear('all')->assertOk();
        $this->assertSame(['capi_who:visitor', 'login-limit', 'gsc:token:oauth'], $left());
    }

    public function test_a_setting_changed_straight_in_the_database_shows_after_clearing(): void
    {
        Setting::set('site_name', 'Before');
        setting('site_name');
        DB::table('settings')->where('key', 'site_name')->update(['value' => 'After']);
        $this->assertSame('Before', setting('site_name'));

        $this->clear('all')->assertOk();
        $this->assertSame('After', setting('site_name'));
        $this->get('/admin')->assertOk()->assertSee('Clear cache');
    }

    public function test_only_people_with_the_permission_can_clear(): void
    {
        $this->clear('nonsense')->assertNotFound();
        $this->clear('all', 'customer')->assertForbidden();
    }
}
