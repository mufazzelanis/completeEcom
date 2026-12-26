<?php

namespace App\Services\Notifications\Channels;

use App\Models\NotificationLog;
use App\Models\PushSubscription;
use App\Services\AdminAlerts\WebPushSender;
use App\Services\Notifications\CustomerPush;

/** Browser push to every device the customer turned notifications on for. Never throws. */
class PushChannel
{
    public function send(?int $userId, string $eventType, string $title, string $body, ?string $url = null, ?string $onlyEndpoint = null): void
    {
        if (! $userId || ! CustomerPush::enabled()) {
            return;
        }

        $devices = PushSubscription::where('scope', 'customer')->where('user_id', $userId)
            ->when($onlyEndpoint, fn ($q) => $q->where('endpoint_hash', hash('sha256', $onlyEndpoint)))
            ->get();

        if ($devices->isEmpty()) {
            $this->log($userId, $eventType, 'skipped', 'No device has notifications turned on');

            return;
        }
        if (! WebPushSender::isConfigured()) {
            $this->log($userId, $eventType, 'skipped', 'Server keys missing: run php artisan admin-alerts:setup');

            return;
        }

        $payload = [
            'title' => mb_substr($title, 0, 120),
            'body'  => mb_substr(trim(strip_tags($body)), 0, 400),
            'url'   => $url ?: route('account.notifications'),
            'icon'  => setting_file_url('favicon') ?: setting_file_url('site_logo'),
            // a newer update about the same order replaces the older one on the screen
            'tag'   => $url ? 'u' . substr(md5($url), 0, 12) : null,
        ];
        // kept for a day while the phone is off or without internet
        $result = (new WebPushSender)->send($devices->map(fn ($d) => ['subscription' => $d, 'payload' => $payload]), 'high', 86400);

        $this->log($userId, $eventType,
            $result['sent'] ? 'sent' : ($result['failed'] ? 'failed' : 'skipped'),
            $result['sent'] ? null : ($result['failed'] ? 'The browser push service refused it (see the error log)' : 'The customer removed the permission'));
    }

    private function log(int $userId, string $eventType, string $status, ?string $error = null): void
    {
        NotificationLog::create([
            'user_id' => $userId, 'channel' => 'push', 'event_type' => $eventType, 'recipient' => "user:{$userId}",
            'status' => $status, 'error' => $error, 'sent_at' => now(),
        ]);
    }
}
