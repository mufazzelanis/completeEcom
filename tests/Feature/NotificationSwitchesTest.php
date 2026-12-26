<?php

namespace Tests\Feature;

use App\Models\NotificationLog;
use App\Models\NotificationPreference;
use App\Models\NotificationTemplate;
use App\Models\Setting;
use App\Models\User;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Settings → Notifications: a switch that is off stops that channel, and only that. */
class NotificationSwitchesTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        config(['notifications.sms.driver' => 'log', 'notifications.whatsapp.driver' => 'log', 'notifications.admin_email' => 'shop@example.test']);
        $this->customer = User::factory()->create(['role' => 'customer', 'phone' => '01738264915', 'email' => 'buyer@example.test']);
        NotificationPreference::forUser($this->customer->id)->update(['sms_order' => true, 'whatsapp_order' => true]);
        foreach (['email', 'sms', 'whatsapp'] as $channel) {
            $this->template('order_status_changed', $channel, 'customer');
        }
        foreach (['new_order', 'low_stock', 'new_ticket', 'ticket_reply_received'] as $event) {
            $this->template($event, 'email', 'admin');
        }
    }

    private function template(string $event, string $channel, string $to): void
    {
        NotificationTemplate::updateOrCreate(['event_type' => $event, 'channel' => $channel, 'recipient' => $to], ['subject' => 'S', 'body' => 'Hello', 'is_active' => true]);
    }

    private function sentByOrderUpdate(): array
    {
        NotificationLog::query()->delete();
        NotificationDispatcher::customer('order_status_changed', $this->customer, ['order_number' => 'ORD-1']);

        return NotificationLog::where('status', 'sent')->orderBy('channel')->pluck('channel')->all();
    }

    public function test_each_switch_stops_its_own_channel_only(): void
    {
        $this->assertSame(['email', 'sms', 'whatsapp'], $this->sentByOrderUpdate());

        foreach (['email', 'sms', 'whatsapp'] as $channel) {
            Setting::set("{$channel}_notifications_enabled", '0');
            $this->assertSame(array_values(array_diff(['email', 'sms', 'whatsapp'], [$channel])), $this->sentByOrderUpdate());
            Setting::set("{$channel}_notifications_enabled", '1');
        }
    }

    public function test_the_shops_own_emails_follow_the_ticks(): void
    {
        Setting::set('notify_new_order', '0');
        Setting::set('notify_new_ticket', '0');
        foreach (['new_order', 'low_stock', 'new_ticket', 'ticket_reply_received'] as $event) {
            NotificationDispatcher::admin($event, ['order_number' => 'ORD-1']);
        }

        $this->assertSame(['low_stock'], NotificationLog::where('status', 'sent')->pluck('event_type')->all());
    }

    public function test_the_phone_code_at_checkout_goes_out_even_with_sms_switched_off(): void
    {
        Setting::set('sms_notifications_enabled', '0');
        Setting::set('phone_check', 'otp');

        $this->postJson('/checkout/phone/send', ['phone' => '01738264915']);

        $this->assertSame('sent', NotificationLog::where('event_type', 'checkout_phone_otp')->sole()->status);
    }

    public function test_the_update_keeps_on_what_was_really_being_sent(): void
    {
        Setting::set('sms_notifications_enabled', '0');
        Setting::set('whatsapp_notifications_enabled', '0');
        Setting::set('notify_low_stock', '0');
        NotificationLog::create(['channel' => 'sms', 'event_type' => 'order_status_changed', 'recipient' => '01738264915', 'status' => 'sent']);
        NotificationLog::create(['channel' => 'whatsapp', 'event_type' => 'order_status_changed', 'recipient' => '01738264915', 'status' => 'failed']);

        (require database_path('migrations/2026_12_25_000004_keep_working_notification_channels_on.php'))->up();

        $this->assertSame(['1', '0', '0'], [(string) setting('sms_notifications_enabled'), (string) setting('whatsapp_notifications_enabled'), (string) setting('notify_low_stock')]);
    }
}
