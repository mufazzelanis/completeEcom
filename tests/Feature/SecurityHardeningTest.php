<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Fixes from the Dec 2026 security audit. */
class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function product(array $attrs = []): Product
    {
        $cat = Category::forceCreate(['name' => 'Baby', 'slug' => 'baby-' . uniqid()]);

        return Product::forceCreate($attrs + ['category_id' => $cat->id, 'name' => 'Lotion', 'slug' => 'lotion-' . uniqid(),
            'price' => 500, 'stock' => 10, 'is_active' => true, 'approval_status' => 'approved']);
    }

    private function checkout(string $phone): \Illuminate\Testing\TestResponse
    {
        $this->post(route('cart.add'), ['product_id' => $this->product()->id, 'quantity' => 1])->assertSessionHasNoErrors();
        $this->withCookie(config('session.cookie'), session()->getId());

        return $this->post(route('checkout.store'), [
            'shipping_name' => 'Visitor', 'shipping_phone' => $phone, 'shipping_address' => 'Road 1', 'shipping_city' => 'Dhaka',
            'shipping_zone' => 'dhaka', 'payment_method' => 'cod',
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['two_factor_enabled' => '0', 'phone_check' => 'off'] as $k => $v) {
            Setting::set($k, $v);
        }
        PaymentMethod::where('slug', 'cod')->update(['is_active' => true]);
    }

    public function test_typing_an_existing_accounts_phone_at_checkout_does_not_sign_in_as_it(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'phone' => '01712345678']);

        $r = $this->checkout('01712345678');

        $this->assertGuest();
        $order = Order::latest('id')->first();
        $this->assertSame($admin->id, $order->user_id); // still filed under that customer
        $r->assertRedirect(route('checkout.success', $order->id));
        $this->get(route('checkout.success', $order->id))->assertOk()->assertDontSee('Account Created')
            ->assertSee('This phone number already has an account');
        $this->get('/admin')->assertRedirect(route('login'));

        // another browser can't open that confirmation page
        $this->flushSession();
        $this->withCookie(config('session.cookie'), \Illuminate\Support\Str::random(40))
            ->get(route('checkout.success', $order->id))->assertForbidden();
    }

    public function test_a_customer_who_verified_their_number_by_sms_is_signed_into_their_account(): void
    {
        $customer = User::factory()->create(['role' => 'customer', 'phone' => '01712345679']);
        $admin = User::factory()->create(['role' => 'admin', 'phone' => '01912345679']);

        $this->withSession(['checkout_phone_verified' => ['phone' => '01712345679', 'until' => time() + 600]]);
        $this->checkout('01712345679');
        $this->assertAuthenticatedAs($customer);

        // a staff account is never opened this way, even with a verified code
        auth()->logout();
        $this->flushSession();
        $this->withSession(['checkout_phone_verified' => ['phone' => '01912345679', 'until' => time() + 600]]);
        $this->checkout('01912345679');
        $this->assertGuest();
    }

    public function test_an_order_can_be_tracked_and_reviewed_with_order_number_and_phone(): void
    {
        $owner = User::factory()->create(['role' => 'customer', 'phone' => '01712345611']);
        $order = Order::forceCreate(['user_id' => $owner->id, 'order_number' => 'ORD-TRACK1', 'status' => 'delivered', 'subtotal' => 500,
            'discount' => 0, 'shipping' => 0, 'tax' => 0, 'total' => 500, 'payment_method' => 'cod', 'payment_status' => 'paid',
            'shipping_name' => 'Rina', 'shipping_phone' => '01712345611', 'delivered_at' => now()]);

        // wrong phone → nothing shown
        $this->post(route('guest.order.track.lookup'), ['order_number' => 'ORD-TRACK1', 'contact' => '01812345611'])
            ->assertSessionHasErrors('order_number');

        // right phone (any format), not signed in → the order and its review button
        $this->post(route('guest.order.track.lookup'), ['order_number' => 'ORD-TRACK1', 'contact' => '+880 1712-345611'])
            ->assertOk()->assertSee('ORD-TRACK1')->assertSee($order->fresh()->reviewUrl());
        $this->assertGuest();
    }

    public function test_a_new_phone_still_creates_and_signs_in_its_own_account(): void
    {
        $this->checkout('01812345678');

        $this->assertAuthenticated();
        $this->assertSame('customer', auth()->user()->role);
        $this->assertSame('01812345678', auth()->user()->phone);
        // remembered, so the customer is still signed in when they come back later on this phone
        $this->assertNotEmpty(auth()->user()->fresh()->remember_token);
    }

    public function test_admin_panel_needs_the_2fa_code_in_this_session(): void
    {
        Setting::set('two_factor_enabled', '1');
        $admin = User::factory()->create(['role' => 'admin']);
        $admin->forceFill(['two_factor_confirmed_at' => now()])->save();

        $this->actingAs($admin)->get('/admin')->assertRedirect(route('login'));
        $this->assertGuest();

        $this->actingAs($admin)->withSession(['2fa_passed' => $admin->id])->get('/admin')->assertOk();
    }

    public function test_a_manager_cannot_make_anyone_an_admin_or_edit_the_admin(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'owner@shop.test']);
        $manager = User::factory()->create(['role' => 'manager']);
        $staff = User::factory()->create(['role' => 'customer']);

        $this->actingAs($manager)->put(route('admin.users.update', $staff), ['name' => 'X', 'email' => $staff->email, 'role' => 'admin', 'is_active' => 1]);
        $this->assertSame('customer', $staff->fresh()->role);

        $this->actingAs($manager)->post(route('admin.users.store'), ['name' => 'Y', 'email' => 'y@shop.test', 'password' => 'Secret#12345', 'password_confirmation' => 'Secret#12345', 'role' => 'admin']);
        $this->assertNull(User::where('email', 'y@shop.test')->first());

        $this->actingAs($manager)->put(route('admin.users.update', $admin), ['name' => 'Owner', 'email' => 'evil@x.test', 'role' => 'admin', 'is_active' => 1]);
        $this->assertSame('owner@shop.test', $admin->fresh()->email);
    }

    public function test_switched_off_or_unapproved_products_cannot_be_bought(): void
    {
        $off = $this->product(['is_active' => false]);
        $pending = $this->product(['approval_status' => 'pending']);

        $this->post(route('cart.add'), ['product_id' => $off->id, 'quantity' => 1])->assertNotFound();
        $this->post(route('cart.add'), ['product_id' => $pending->id, 'quantity' => 1])->assertNotFound();
    }

    public function test_a_disabled_account_cannot_sign_in(): void
    {
        User::factory()->create(['email' => 'off@shop.test', 'password' => Hash::make('Secret#12345'), 'is_active' => false]);

        $this->post('/login', ['email' => 'off@shop.test', 'password' => 'Secret#12345'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_an_upload_named_html_is_never_stored_as_html(): void
    {
        $html = UploadedFile::fake()->createWithContent('x.html', '<html><script>alert(1)</script></html>');
        $this->expectException(\InvalidArgumentException::class);
        \App\Support\ImageOptimizer::fallbackExtension($html);
    }
}
