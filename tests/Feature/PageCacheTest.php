<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Cart;
use App\Models\Category;
use App\Models\FlashSale;
use App\Models\Product;
use App\Models\ProductView;
use App\Models\Setting;
use App\Models\User;
use App\Support\PageCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Settings → Speed & Traffic: ready-made pages must be fast, and never someone else's or out of date. */
class PageCacheTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        \Illuminate\Support\Facades\Vite::useHotFile(storage_path('framework/testing/no-hot')); // the cache is off while `npm run dev` runs
        $this->category = Category::create(['name' => 'Toys', 'slug' => 'toys', 'is_active' => true]);
        $this->product = $this->product('Blue Robot', 500);
        Setting::set('page_cache_enabled', '1');
        Setting::set(\App\Support\Popularity::STAMP, (string) now()->timestamp); // no rescoring in the middle of a test
    }

    private function product(string $name, float $price): Product
    {
        return Product::create(['name' => $name, 'slug' => Str::slug($name), 'sku' => Str::upper(Str::random(8)), 'price' => $price, 'stock' => 20,
            'category_id' => $this->category->id, 'description' => 'x', 'is_active' => true, 'approval_status' => 'approved']);
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $admin->forceFill(['two_factor_confirmed_at' => now()])->save();

        return $admin;
    }

    /** A page view by somebody new: no session, no cookies. */
    private function visitor(string $url, array $headers = []): TestResponse
    {
        $this->flushSession();
        $this->app['session']->driver()->setId(null);
        $this->app['session']->driver()->regenerateToken();
        $this->app['auth']->forgetGuards();
        $p = new \ReflectionProperty(\App\Services\Personalization::class, 'views');
        $p->setValue(null, null);

        return $this->get($url, $headers + ['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/130.0 Safari/537.36']);
    }

    private function assertCache(string $how, TestResponse $r): TestResponse
    {
        $r->assertOk();
        $this->assertSame($how, $r->headers->get('X-Page-Cache'));

        return $r;
    }

    public function test_every_kept_page_is_the_same_for_the_next_visitor_with_a_token_of_their_own(): void
    {
        foreach (['/', '/shop', '/shop?sort=price_low', '/shop/category/toys', '/products/blue-robot'] as $url) {
            $first = $this->assertCache('MISS', $this->visitor($url));
            $token = csrf_token();
            $second = $this->assertCache('HIT', $this->visitor($url));

            $this->assertNotSame($token, csrf_token());
            $this->assertStringNotContainsString($token, $second->getContent(), "$url shows another visitor's token");
            $this->assertStringContainsString(csrf_token(), $second->getContent());
            $this->assertStringNotContainsString('@@pc:', $second->getContent());
            $same = fn ($html) => preg_replace(['/[A-Za-z0-9]{40}/', '/[0-9a-f]{8}-[0-9a-f-]{27}/', '/value="\d{10}"/', '/skew: \d+/', '/<!--.*?-->/'], '', $html);
            $this->assertSame($same($first->getContent()), $same($second->getContent()), $url);
        }
    }

    public function test_a_new_price_sold_stock_or_setting_shows_at_once(): void
    {
        $this->visitor('/products/blue-robot');
        $this->product->update(['price' => 777]);
        $this->assertCache('MISS', $this->visitor('/products/blue-robot'))->assertSee('777');

        $this->product->decrement('stock', 3);
        $this->assertCache('MISS', $this->visitor('/products/blue-robot'));

        Setting::set('site_name', 'Renamed Shop');
        $this->assertCache('MISS', $this->visitor('/products/blue-robot'))->assertSee('Renamed Shop');
        $this->assertCache('HIT', $this->visitor('/products/blue-robot'))->assertSee('777');

        $this->product->update(['is_active' => false, 'approval_status' => 'pending']);
        $this->visitor('/products/blue-robot')->assertNotFound();
    }

    public function test_a_bulk_change_in_the_admin_panel_shows_at_once(): void
    {
        $this->visitor('/products/blue-robot');
        DB::table('products')->update(['price' => 888]); // announces nothing
        $this->assertCache('HIT', $this->visitor('/products/blue-robot'));

        $admin = $this->admin();
        $this->actingAs($admin)->withSession(['2fa_passed' => $admin->id])->patch('/admin/settings/maintenance', ['maintenance_message' => null])->assertRedirect();
        $this->assertCache('MISS', $this->visitor('/products/blue-robot'))->assertSee('888');
    }

    public function test_signed_in_customers_carts_and_messages_always_get_a_live_page(): void
    {
        $this->visitor('/shop');
        $this->assertCache('HIT', $this->visitor('/shop'));

        $this->actingAs(User::factory()->create(['name' => 'Rahima Private']))->get('/shop')->assertOk()->assertHeaderMissing('X-Page-Cache');
        $this->assertCache('HIT', $this->visitor('/shop'))->assertDontSee('Rahima Private');

        $this->app['auth']->forgetGuards();
        $this->withSession(['success' => 'Added just now', '_flash' => ['old' => [], 'new' => ['success']]])->get('/shop')
            ->assertHeaderMissing('X-Page-Cache')->assertSee('Added just now');
        $this->assertCache('HIT', $this->visitor('/shop'))->assertDontSee('Added just now');

        $this->flushSession();
        $id = $this->app['session']->driver()->getId();
        Cart::create(['session_id' => $id, 'product_id' => $this->product->id, 'quantity' => 2]);
        $this->withCookie(config('session.cookie'), $id)->get('/shop')->assertOk()->assertHeaderMissing('X-Page-Cache');
        $this->get('/cart')->assertHeaderMissing('X-Page-Cache');
    }

    public function test_views_are_still_counted_and_recently_viewed_is_the_visitors_own(): void
    {
        $other = $this->product('Red Kite', 300);
        foreach (range(1, 5) as $i) { // enough others to keep Red Kite out of "related"
            $this->product("Filler $i", 100);
        }
        $this->visitor('/products/blue-robot');
        $views = (int) $this->product->fresh()->views;
        $logs = ActivityLog::where('event', 'product.view')->count();
        $this->assertCache('HIT', $this->visitor('/products/blue-robot'))->assertDontSee('Pick up where you left off');
        $this->assertSame($views + 1, (int) $this->product->fresh()->views);
        $this->assertSame($logs + 1, ActivityLog::where('event', 'product.view')->count());

        $id = str_repeat('a', 40);
        ProductView::create(['session_id' => $id, 'product_id' => Product::where('slug', 'filler-5')->value('id'), 'viewed_at' => now()->subMinute()]);
        $this->visitor('/shop');
        $this->app['session']->driver()->setId($id);
        $this->assertCache('HIT', $this->withCookie(config('session.cookie'), $id)->get('/products/blue-robot'))
            ->assertSee('Pick up where you left off')->assertSee('Filler 5');
        $this->defaultCookies = [];
        $this->assertCache('HIT', $this->visitor('/products/blue-robot'))->assertDontSee('Pick up where you left off');
    }

    public function test_ad_clicks_share_the_page_but_leave_nothing_of_themselves_in_it(): void
    {
        $this->assertCache('MISS', $this->visitor('/shop?utm_source=fbsecret&fbclid=IwAR0clicksecret'));
        $this->assertCache('HIT', $this->visitor('/shop'))->assertDontSee('fbsecret')->assertDontSee('clicksecret');
        $this->assertCache('HIT', $this->visitor('/shop?gclid=another'));

        foreach (['/shop?search=robot', '/shop?min_price=100', '/shop?page=x', '/shop?on_sale=2'] as $url) {
            $this->visitor($url)->assertHeaderMissing('X-Page-Cache');
        }
    }

    public function test_each_visitor_gets_a_meta_event_of_their_own(): void
    {
        Setting::set('facebook_pixel_id', '123456789');
        Setting::set('facebook_advanced_matching_enabled', '1');
        $ids = function (TestResponse $r) {
            preg_match('/data-pv="([^"]+)"/', $r->getContent(), $pv);
            preg_match('/eventID: (?:\'|")([0-9a-f-]{36})/', $r->getContent(), $vc);
            preg_match('/external_id.*?u0022([0-9a-f]{64})(?![0-9a-f])/', $r->getContent(), $who);

            return [$pv[1] ?? '', $vc[1] ?? '', $who[1] ?? ''];
        };
        $a = $ids($this->assertCache('MISS', $this->visitor('/products/blue-robot')));
        $b = $ids($this->assertCache('HIT', $this->visitor('/products/blue-robot')));

        foreach ([0, 1, 2] as $i) {
            $this->assertNotSame('', $a[$i], "id $i missing");
            $this->assertNotSame('', $b[$i], "id $i missing on the kept page");
            $this->assertNotSame($a[$i], $b[$i], "id $i was reused");
        }
    }

    public function test_a_flash_price_never_outlives_its_sale(): void
    {
        FlashSale::create(['name' => 'Night', 'starts_at' => now()->subHour(), 'ends_at' => now()->addSeconds(30), 'is_active' => true]);
        $this->visitor('/shop');
        $this->assertCache('HIT', $this->visitor('/shop'));
        $this->travel(31)->seconds();
        $this->assertCache('MISS', $this->visitor('/shop'));
    }

    public function test_only_one_request_renews_an_outdated_page(): void
    {
        $this->visitor('/shop');
        $key = null;
        $this->product->update(['price' => 650]);
        $request = \Illuminate\Http\Request::create(url('/shop'), 'GET', server: ['HTTP_USER_AGENT' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/130.0 Safari/537.36']);
        $request->setRouteResolver(fn () => app('router')->getRoutes()->getByName('shop.index'));
        $key = PageCache::key($request);
        $this->assertNotNull(PageCache::find($key));

        $lock = PageCache::store()->lock('renew:' . $key, 10);
        $this->assertTrue($lock->get());
        $this->assertCache('STALE', $this->visitor('/shop'));
        $lock->release();
        $this->assertCache('MISS', $this->visitor('/shop'))->assertSee('650');
        $this->assertCache('HIT', $this->visitor('/shop'));
    }

    public function test_the_admin_can_switch_it_off_and_on(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->withSession(['2fa_passed' => $admin->id])->get('/admin/settings/performance')->assertOk()->assertSee('Ready-made pages');

        $this->visitor('/shop');
        Setting::set('page_cache_enabled', '0');
        $this->visitor('/shop')->assertOk()->assertHeaderMissing('X-Page-Cache');
        Setting::set('page_cache_enabled', '1');
        PageCache::flush();
        $this->assertCache('MISS', $this->visitor('/shop'));
        $this->assertCache('HIT', $this->visitor('/shop'));
    }
}
