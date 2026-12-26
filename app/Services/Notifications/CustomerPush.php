<?php

namespace App\Services\Notifications;

use App\Services\AdminAlerts\WebPushSender;

/**
 * Order updates on a customer's phone or computer (browser push).
 *
 * Settings → Notifications → "Push Notifications" is the on/off switch: off means nothing is sent
 * and no page offers it, while the phones already signed up are kept for when it is on again.
 */
class CustomerPush
{
    public static function enabled(): bool
    {
        return (string) setting('push_notifications_enabled', '1') === '1';
    }

    /** Switched on, and the server has its keys (php artisan admin-alerts:setup). */
    public static function ready(): bool
    {
        return self::enabled() && WebPushSender::isConfigured();
    }
}
