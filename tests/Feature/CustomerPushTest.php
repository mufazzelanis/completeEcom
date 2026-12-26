<?php

namespace Tests\Feature;

use App\Models\NotificationLog;
use App\Models\NotificationTemplate;
use App\Models\PushSubscription;
use App\Models\Setting;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Order notifications in the customer's browser, and the admin's switch for them. */
class CustomerPushTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin_alerts.vapid' => ['subject' => 'mailto:shop@example.test', 'public_key' => 'BPub', 'private_key' => 'priv']]);
        Setting::set('push_notifications_enabled', '1');
        $this->customer = User::factory()->create(['role' => 'customer']);
    }

    private function device(string $id = 'one'): array
    {
        return ['endpoint' => 'https://fcm.googleapis.com/fcm/send/' . $id, 'keys' => ['p256dh' => 'key', 'auth' => 'auth']];
    }

    private function stored(User $user, string $scope = 'customer', string $id = 'one'): PushSubscription
    {
        $url = 'https://fcm.googleapis.com/fcm/send/' . $id;

        return PushSubscription::create(['user_id' => $user->id, 'scope' => $scope, 'type' => 'web', 'endpoint' => $url,
            'endpoint_hash' => hash('sha256', $url), 'p256dh' => 'key', 'auth' => 'auth']);
    }

    private function orderUpdate(): void
    {
        NotificationTemplate::updateOrCreate(['event_type' => 'order_status_changed', 'channel' => 'push', 'recipient' => 'customer'],
            ['push_title' => 'Order Update', 'body' => 'Order {{order_number}} → {{new_status}}', 'is_active' => true]);
        NotificationDispatcher::customer('order_status_changed', $this->customer, ['order_number' => 'ORD-1', 'new_status' => 'Shipped']);
    }

    public function test_a_customer_turns_it_on_and_off_for_their_own_device(): void
    {
        $this->actingAs($this->customer)->postJson('/push/subscribe', $this->device())->assertOk()->assertJson(['ok' => true]);
        $this->assertSame(['customer', $this->customer->id], [PushSubscription::sole()->scope, PushSubscription::sole()->user_id]);

        // nobody else can remove it; signing up on the same browser as somebody else moves it
        $other = User::factory()->create(['role' => 'customer']);
        $this->actingAs($other)->postJson('/push/unsubscribe', $this->device())->assertOk();
        $this->assertSame(1, PushSubscription::count());
        $this->actingAs($other)->postJson('/push/subscribe', $this->device())->assertOk();
        $this->assertSame($other->id, PushSubscription::sole()->user_id);

        $this->actingAs($other)->postJson('/push/unsubscribe', $this->device())->assertOk();
        $this->assertSame(0, PushSubscription::count());
    }

    public function test_guests_and_addresses_that_are_not_a_browser_push_service_are_refused(): void
    {
        $this->post('/push/subscribe', $this->device())->assertRedirect();
        foreach (['http://127.0.0.1/admin', 'https://evil.example/x', 'https://fcm.googleapis.com.evil.example/x'] as $url) {
            $this->actingAs($this->customer)->postJson('/push/subscribe', ['endpoint' => $url] + $this->device())->assertStatus(422);
        }
        $this->assertSame(0, PushSubscription::count());
    }

    public function test_switching_it_off_stops_everything_but_keeps_the_devices(): void
    {
        $this->stored($this->customer);
        $this->actingAs($this->customer)->get('/account/notifications')->assertOk()->assertSee('mvPush()', false);

        Setting::set('push_notifications_enabled', '0');

        $this->get('/account/notifications')->assertOk()->assertDontSee('mvPush()', false);
        $this->postJson('/push/subscribe', $this->device('two'))->assertStatus(409);
        $this->orderUpdate();
        $this->assertSame(0, NotificationLog::where('channel', 'push')->count());
        $this->assertSame(1, PushSubscription::count());
        // the message inside the shop still arrives
        $this->assertSame('Order ORD-1 → Shipped', UserNotification::where('user_id', $this->customer->id)->latest('id')->value('message'));
    }

    public function test_the_admin_switch_saves_and_shows_the_state(): void
    {
        Setting::set('two_factor_enabled', '0');
        $admin = User::factory()->create(['role' => 'admin']);
        $this->stored($this->customer);
        $this->stored($admin, 'admin', 'admin-phone');

        $this->actingAs($admin)->get(route('admin.settings.show', 'notifications'))->assertOk()->assertSee('1 customer device signed up');
        $this->patch(route('admin.settings.update', 'notifications'), ['push_notifications_enabled' => '0'])->assertRedirect();
        $this->assertSame('0', (string) setting('push_notifications_enabled'));
    }

    public function test_without_server_keys_nothing_is_offered_and_nothing_breaks(): void
    {
        config(['admin_alerts.vapid' => ['subject' => null, 'public_key' => null, 'private_key' => null]]);
        $this->stored($this->customer);

        $this->actingAs($this->customer)->get('/account/notifications')->assertOk()->assertDontSee('mvPush()', false);
        $this->orderUpdate();
        $this->assertStringContainsString('keys missing', NotificationLog::where('channel', 'push')->sole()->error);
    }

    public function test_a_broken_device_never_stops_the_order(): void
    {
        $this->stored($this->customer); // its keys are nonsense, so encrypting the message fails
        $this->orderUpdate();
        $log = NotificationLog::where('channel', 'push')->sole();
        $this->assertSame('failed', $log->status, (string) $log->error);
    }

    public function test_a_new_customers_first_order_is_not_taken_for_switched_off(): void
    {
        $prefs = \App\Models\NotificationPreference::forUser($this->customer->id);
        $this->assertTrue($prefs->allows('email', 'order'));
        $this->assertTrue($prefs->allows('push', 'order'));
        $this->assertFalse($prefs->allows('sms', 'order'));
    }

    public function test_an_admins_phone_never_gets_customer_messages(): void
    {
        $this->stored($this->customer, 'admin');
        $this->orderUpdate();
        $this->assertStringContainsString('No device', NotificationLog::where('channel', 'push')->sole()->error);
    }

    public function test_deleting_the_account_takes_its_devices_along(): void
    {
        $this->stored($this->customer);
        $this->customer->delete();
        $this->assertSame(0, PushSubscription::count());
    }

    public function test_the_worker_is_public_and_leaves_the_shops_pages_alone(): void
    {
        $body = $this->get('/push/sw.js')->assertOk()->assertHeader('Content-Type', 'application/javascript; charset=utf-8')
            ->assertHeaderMissing('Service-Worker-Allowed')->getContent();
        $this->assertStringNotContainsString("addEventListener('fetch'", $body);
    }
}
