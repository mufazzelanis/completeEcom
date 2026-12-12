<?php

namespace Tests\Feature;

use App\Models\AccessBlock;
use App\Models\AccessBlockHit;
use App\Models\Category;
use App\Models\CheckoutLead;
use App\Models\LiveVisitor;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\BlockTargets;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Admin → Block Center: what is refused, what must never be, and the admin side. */
class BlockCenterTest extends TestCase
{
    use RefreshDatabase;

    private const VID = 'abcdefghij0123456789abcdef';
    private const KEY = '11111111-2222-3333-4444-555555555555';
    private const FP = 'fp00aa11bb22cc';
    private const UA = 'Mozilla/5.0 (Linux; Android 16; CPH2687 Build/AP3A; wv) AppleWebKit/537.36 Version/4.0 Chrome/131.0 Mobile Safari/537.36 [FB_IAB/FB4A;FBAV/490.0;]';

    private User $admin;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['two_factor_enabled' => '0', 'phone_check' => 'off', 'company_phone' => '01700000000'] as $k => $v) {
            Setting::set($k, $v);
        }
        PaymentMethod::where('slug', 'cod')->update(['is_active' => true]);
        $this->admin = User::factory()->create(['role' => 'admin']);
        $cat = Category::forceCreate(['name' => 'Care', 'slug' => 'care', 'is_active' => true]);
        $this->product = Product::forceCreate(['category_id' => $cat->id, 'name' => 'Serum', 'slug' => 'serum', 'price' => 300, 'stock' => 50, 'is_active' => true, 'approval_status' => 'approved']);
    }

    /** A fresh browser (its own session) on this device and network. */
    private function browser(string $ip = '103.10.10.5', ?string $vid = self::VID, ?string $key = self::KEY, string $fp = self::FP): static
    {
        auth()->logout();
        $this->flushSession();
        $this->defaultCookies = $this->unencryptedCookies = [];

        return $this->withServerVariables(['REMOTE_ADDR' => $ip, 'HTTP_USER_AGENT' => self::UA])
            ->withCookies(array_filter(['mv_vid' => $vid]))
            ->withUnencryptedCookie('mv_fp', $fp . ($key ? ".{$key}" : ''));
    }

    private function order(string $phone = '01812345678'): TestResponse
    {
        $this->post(route('cart.add'), ['product_id' => $this->product->id, 'quantity' => 1]);
        $this->withCookie(config('session.cookie'), session()->getId());

        return $this->post(route('checkout.store'), ['shipping_name' => 'Visitor', 'shipping_phone' => $phone, 'shipping_address' => 'Road 1',
            'shipping_city' => 'Dhaka', 'shipping_zone' => 'dhaka', 'payment_method' => 'cod']);
    }

    private function block(array $attrs): AccessBlock
    {
        return AccessBlock::create($attrs + ['scope' => 'orders']);
    }

    private function deviceBlock(array $attrs = []): AccessBlock
    {
        return $this->block($attrs + ['type' => 'device', 'value' => self::VID, 'device_key' => self::KEY, 'device_fp' => self::FP, 'seen_ip' => '103.10.10.5', 'label' => 'CPH2687']);
    }

    private function assertRefused(TestResponse $r, int $orders = 0): void
    {
        $r->assertSessionHasErrors('error');
        $this->assertSame($orders, Order::count());
    }

    public function test_an_order_remembers_its_device_and_staff_entered_ones_do_not(): void
    {
        $this->browser();
        $this->order()->assertSessionHasNoErrors();

        $o = Order::first();
        $this->assertSame(['103.10.10.5', self::VID, self::KEY, self::FP], [$o->ip_address, $o->visitor_id, $o->device_key, $o->device_fp]);
        $this->assertSame('CPH2687 · Android 16 · Facebook app', BlockTargets::who($o)['label']);

        $this->browser()->actingAs($this->admin)->post(route('admin.orders.store'), ['shipping_name' => 'Rina', 'shipping_phone' => '01711111111',
            'product_id' => [$this->product->id], 'quantity' => [1], 'price' => [300], 'payment_method' => 'cod', 'payment_status' => 'pending', 'status' => 'pending'])->assertSessionHasNoErrors();
        $this->assertNull(Order::where('source', 'phone')->first()->visitor_id);
    }

    public function test_a_blocked_device_cannot_order_from_another_ip_number_or_after_clearing_cookies(): void
    {
        $block = $this->deviceBlock();

        $this->browser('37.111.200.9');
        $r = $this->order('01912345678');
        $this->assertRefused($r);
        $this->assertStringContainsString('01700000000', session('errors')->first('error'));

        // cookies cleared: a new visitor id, but the same localStorage id
        $this->browser('58.145.1.1', 'zzzzzzzzzz0123456789zzzzzz');
        $this->assertRefused($this->order('01512345678'));

        $this->assertSame(2, $block->fresh()->hits);
        $this->assertSame(['order', 'device', '01912345678', '37.111.200.9'], array_values(AccessBlockHit::first()->only(['kind', 'matched_by', 'phone', 'ip_address'])));

        // it can still look around
        $this->browser()->get('/shop')->assertOk();
    }

    public function test_a_similar_phone_is_refused_only_on_the_same_network_unless_strict(): void
    {
        $block = $this->deviceBlock();
        $other = ['yyyyyyyyyy0123456789yyyyyy', '99999999-2222-3333-4444-555555555555'];

        $this->browser('103.10.10.77', ...$other);
        $this->assertRefused($this->order('01912345678'));

        // a real customer with the same phone model elsewhere: order accepted, but flagged for the admin
        $this->browser('37.111.200.9', ...$other);
        $this->order('01912345678')->assertSessionHasNoErrors();
        $this->assertStringContainsString('Same phone model', implode(' ', app(\App\Services\FraudDetectionService::class)->analyze(Order::first())['flags']));

        $block->update(['strict' => true]);
        $this->browser('58.145.1.1', 'xxxxxxxxxx0123456789xxxxxx', '88888888-2222-3333-4444-555555555555');
        $this->assertRefused($this->order('01612345678'), 1);
    }

    public function test_phone_and_ip_blocks_refuse_orders_and_run_out(): void
    {
        $phone = $this->block(['type' => 'phone', 'value' => '01812345678']);
        $this->browser();
        $this->assertRefused($this->order('+8801812345678'));
        $phone->update(['expires_at' => now()->addDay()]);
        $this->travel(2)->days();
        $this->browser();
        $this->order('01812345678')->assertSessionHasNoErrors();

        $this->block(['type' => 'ip', 'value' => '58.145.0.0/24']);
        $this->browser('58.145.0.200', 'zzzzzzzzzz0123456789zzzzzz', null, 'other0fp0000');
        $this->assertRefused($this->order('01912345678'), 1);
        $this->browser('58.145.1.200', 'zzzzzzzzzz0123456789zzzzzz', null, 'other0fp0000');
        $this->order('01912345678')->assertSessionHasNoErrors();
    }

    public function test_a_blocked_person_leaves_no_checkout_lead(): void
    {
        $this->block(['type' => 'phone', 'value' => '01812370541']);
        $headers = ['Accept-Language' => 'bn', 'Sec-Fetch-Mode' => 'cors'];
        foreach ([['01812370541', 0], ['01912370541', 1]] as [$number, $leads]) {
            $this->browser();
            $this->post(route('cart.add'), ['product_id' => $this->product->id, 'quantity' => 1]);
            $this->withCookie(config('session.cookie'), session()->getId())->post(route('checkout.lead'), ['phone' => $number], $headers);
            $this->assertSame($leads, CheckoutLead::count());
        }
    }

    public function test_whole_site_block_closes_the_shop_but_never_login_or_staff(): void
    {
        $block = $this->deviceBlock(['scope' => 'site']);

        $this->browser()->get('/')->assertForbidden()->assertSee('available')->assertDontSee('blocked', false)->assertHeader('X-Robots-Tag', 'noindex');
        $this->browser()->get('/shop')->assertForbidden();
        $this->assertSame(1, $block->fresh()->hits); // the same person reloading counts once a minute
        $this->browser()->get(route('login'))->assertOk();
        $this->browser()->actingAs($this->admin)->get('/')->assertOk();
        $this->actingAs($this->admin)->get('/admin')->assertOk();

        // only a similar phone: the site stays open, even on the same Wi-Fi
        $this->browser('103.10.10.5', 'zzzzzzzzzz0123456789zzzzzz', null)->get('/')->assertOk();

        $block->delete();
        $this->browser()->get('/')->assertOk();
    }

    public function test_admin_blocks_device_phone_and_ip_from_an_order(): void
    {
        $this->browser();
        $this->order();
        $order = Order::first();

        $as = fn () => $this->browser('115.127.10.100', 'adminadmin0123456789admina', null, 'adminfp00000')->actingAs($this->admin);
        $as()->get(route('admin.orders.show', $order))->assertOk()->assertSee('CPH2687 · Android 16 · Facebook app');
        $as()->post(route('admin.blocks.store'), ['order' => $order->id, 'targets' => ['device', 'phone', 'ip'], 'scope' => 'site', 'days' => 30, 'reason' => 'fake'])
            ->assertSessionHas('success');

        $this->assertEqualsCanonicalizing(['device:site', 'phone:orders', 'ip:site'], AccessBlock::all()->map(fn ($b) => "{$b->type}:{$b->scope}")->all());
        $this->assertSame($order->id, AccessBlock::first()->order_id);
        $this->assertTrue(AccessBlock::first()->expires_at->between(now()->addDays(29), now()->addDays(31)));

        // pressing Block again renews the same rows
        $as()->post(route('admin.blocks.store'), ['order' => $order->id, 'targets' => ['device'], 'scope' => 'orders', 'days' => 0]);
        $this->assertSame(3, AccessBlock::count());
        $this->assertNull(AccessBlock::where('type', 'device')->first()->expires_at);

        foreach (['', '?tab=device', '?tab=phone', '?tab=ip', '?tab=attempts', '?show=expired', '?q=CPH', "?order={$order->id}"] as $q) {
            $as()->get('/admin/blocks' . $q)->assertOk();
        }
    }

    public function test_connected_orders_are_listed_with_the_reason(): void
    {
        $this->browser();
        $this->order('01812345678');
        $this->browser('37.111.200.9');
        $this->order('01912345678');
        $this->browser('58.145.1.1', 'zzzzzzzzzz0123456789zzzzzz', null, 'other0fp0000');
        $this->order('01612345678'); // unrelated

        $related = BlockTargets::related(Order::orderBy('id')->first());
        $this->assertSame(['01912345678'], $related->pluck('shipping_phone')->all());
        $this->assertSame(['Same device'], $related->first()->link_reasons);
    }

    public function test_the_admin_cannot_block_themselves_or_a_huge_range(): void
    {
        $as = fn () => $this->browser('115.127.10.100', 'adminadmin0123456789admina', null)->actingAs($this->admin);
        foreach (['115.127.10.100', '115.127.10.0/24', '10.0.0.0/8', 'abc'] as $value) {
            $as()->post(route('admin.blocks.store'), ['type' => 'ip', 'value' => $value, 'scope' => 'site', 'days' => 7])->assertSessionHas('error');
        }
        $mine = LiveVisitor::create(['visitor_key' => self::KEY, 'visitor_id' => 'adminadmin0123456789admina', 'ip_address' => '115.127.10.100', 'url' => '/', 'page_type' => 'home', 'first_seen_at' => now(), 'last_seen_at' => now()]);
        $as()->post(route('admin.blocks.store'), ['live' => $mine->id, 'targets' => ['device'], 'scope' => 'site', 'days' => 7])->assertSessionHas('error');
        $this->assertSame(0, AccessBlock::count());
    }

    public function test_blocking_a_live_visitor_stops_that_browser(): void
    {
        $this->browser()->withCredentials()->postJson(route('live.ping'), ['vk' => self::KEY, 'url' => url('/shop'), 'title' => 'Shop'], ['Accept-Language' => 'bn', 'Sec-Fetch-Mode' => 'cors'])->assertNoContent();
        $visitor = LiveVisitor::first();
        $this->assertSame([self::VID, self::FP], [$visitor->visitor_id, $visitor->device_fp]);

        $as = fn () => $this->browser('115.127.10.100', 'adminadmin0123456789admina', null)->actingAs($this->admin);
        $as()->get(route('admin.blocks.index', ['live' => $visitor->id]))->assertOk()->assertSee('a visitor on the site');
        $as()->get(route('admin.live-visitors.index'))->assertOk()->assertSee(route('admin.blocks.index', ['live' => $visitor->id]));
        $as()->post(route('admin.blocks.store'), ['live' => $visitor->id, 'targets' => ['device'], 'scope' => 'site', 'days' => 7])->assertSessionHas('success');

        $this->browser('37.111.200.9')->get('/shop')->assertForbidden();
    }

    public function test_neighbouring_ips_combine_and_bulk_unblock_takes_effect_at_once(): void
    {
        foreach ([64, 65, 66] as $n) {
            $this->block(['type' => 'ip', 'value' => "103.154.49.{$n}", 'scope' => $n === 64 ? 'orders' : 'site']);
        }
        $as = fn () => $this->browser('115.127.10.100', 'adminadmin0123456789admina', null)->actingAs($this->admin);
        $as()->get('/admin/blocks')->assertSee('103.154.49.0/24');
        $as()->post(route('admin.blocks.merge'), ['range' => '103.154.49.0/24'])->assertSessionHas('success');
        $range = AccessBlock::sole();
        $this->assertSame(['103.154.49.0/24', 'orders'], [$range->value, $range->scope]);

        $as()->patch(route('admin.blocks.update', $range), ['scope' => 'site'])->assertSessionHas('success');
        $this->browser('103.154.49.200', null, null)->get('/')->assertForbidden();
        $as()->post(route('admin.blocks.bulk'), ['action' => 'unblock', 'ids' => [$range->id]]);
        $this->browser('103.154.49.200', null, null)->get('/')->assertOk();
    }

    public function test_only_staff_allowed_to_change_orders_can_block(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $this->actingAs($customer)->post(route('admin.blocks.store'), ['type' => 'phone', 'value' => '01812345678', 'scope' => 'orders', 'days' => 7]);
        $this->assertSame(0, AccessBlock::count());
    }
}
