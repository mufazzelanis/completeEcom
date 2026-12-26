<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The Email / SMS / WhatsApp switches and the "Admin Alert Events" ticks used to be saved but never
 * read, so a shop could be sending SMS with the switch showing "off". They count from now on: whatever
 * has really been going out stays on, so nothing stops because of the update. The owner can then
 * switch it off for real.
 */
return new class extends Migration
{
    private const CHANNEL_EVENTS = ['order_placed', 'order_status_changed', 'return_status_changed', 'ticket_replied',
        'new_order', 'low_stock', 'fraud_flagged', 'new_ticket', 'ticket_reply_received', 'new_return'];

    public function up(): void
    {
        $going = fn (array $events, string $channel) => DB::table('notification_logs')->where('channel', $channel)
            ->where('status', 'sent')->whereIn('event_type', $events)->where('sent_at', '>=', now()->subDays(90))->exists();

        foreach (['email', 'sms', 'whatsapp'] as $channel) {
            $this->keepOn("{$channel}_notifications_enabled", fn () => $going(self::CHANNEL_EVENTS, $channel));
        }
        foreach (['new_order', 'low_stock', 'fraud_flagged', 'new_ticket', 'new_return'] as $event) {
            $this->keepOn("notify_{$event}", fn () => $going($event === 'new_ticket' ? ['new_ticket', 'ticket_reply_received'] : [$event], 'email'));
        }
    }

    private function keepOn(string $key, Closure $going): void
    {
        $row = Setting::where('key', $key)->first();
        if ($row && (string) $row->value !== '1' && $going()) {
            $row->update(['value' => '1']);
        }
    }

    public function down(): void
    {
        // the earlier "off" had no effect, so there is nothing to put back
    }
};
