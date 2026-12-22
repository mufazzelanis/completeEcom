<?php

namespace App\Services\EmailCampaigns;

use Illuminate\Mail\Mailer;
use Illuminate\Support\Facades\Mail;

/**
 * An optional second SMTP account just for campaigns (Brevo, Amazon SES, Zoho…).
 *
 * Shared hosting caps mail per domain (Namecheap Stellar: 50 an hour, order and OTP mail
 * included), so a campaign there crawls and can starve order emails. With an account set,
 * campaigns go through it at its own limits; order mail stays on the main SMTP.
 */
class CampaignMailer
{
    public const PROVIDERS = [
        'brevo'  => ['label' => 'Brevo (free: 300 a day)', 'host' => 'smtp-relay.brevo.com', 'port' => 587, 'encryption' => 'tls', 'daily' => 300, 'hourly' => null, 'dkim' => ['brevo1', 'brevo2']],
        'ses'    => ['label' => 'Amazon SES', 'host' => 'email-smtp.ap-south-1.amazonaws.com', 'port' => 587, 'encryption' => 'tls', 'daily' => 200, 'hourly' => null, 'dkim' => []],
        'zoho'   => ['label' => 'Zoho Mail', 'host' => 'smtp.zoho.com', 'port' => 587, 'encryption' => 'tls', 'daily' => 500, 'hourly' => null, 'dkim' => ['zmail']],
        'custom' => ['label' => 'Other SMTP', 'host' => '', 'port' => 587, 'encryption' => 'tls', 'daily' => null, 'hourly' => null, 'dkim' => []],
    ];

    private static bool $configured = false;

    public static function enabled(): bool
    {
        return setting('campaign_smtp_enabled') === '1' && (string) setting('campaign_smtp_host') !== '';
    }

    public static function provider(): string
    {
        $p = (string) setting('campaign_smtp_provider', 'custom');

        return isset(self::PROVIDERS[$p]) ? $p : 'custom';
    }

    /** The mailer campaigns (and their test emails) go through. */
    public static function mailer(): Mailer
    {
        if (!self::enabled()) {
            return Mail::mailer();
        }
        // config('mail.mailers.campaign') already defined (tests) is left as it is
        if (!self::$configured && !config('mail.mailers.campaign')) {
            config(['mail.mailers.campaign' => [
                'transport' => 'smtp',
                'host' => setting('campaign_smtp_host'),
                'port' => (int) setting('campaign_smtp_port', 587),
                'username' => setting('campaign_smtp_username') ?: null,
                'password' => setting('campaign_smtp_password') ?: null,
                'scheme' => setting('campaign_smtp_encryption', 'tls') === 'ssl' ? 'smtps' : null,
                'timeout' => 30,
            ]]);
            self::$configured = true;
        }

        return Mail::mailer('campaign');
    }

    /** Forget the built mailer (after the settings were saved in this same request). */
    public static function reset(): void
    {
        self::$configured = false;
        config(['mail.mailers.campaign' => null]);
        app('mail.manager')->purge('campaign');
    }

    /** The account's own hourly / daily sending limits (null = none). */
    public static function hourlyCap(): ?int
    {
        return self::enabled() && (int) setting('campaign_smtp_hourly') > 0 ? (int) setting('campaign_smtp_hourly') : null;
    }

    public static function dailyCap(): ?int
    {
        return self::enabled() && (int) setting('campaign_smtp_daily') > 0 ? (int) setting('campaign_smtp_daily') : null;
    }

    /** "Brevo (smtp-relay.brevo.com)" or "Main email (mail.host.com)". */
    public static function label(): string
    {
        if (self::enabled()) {
            return explode(' (', self::PROVIDERS[self::provider()]['label'])[0] . ' — ' . setting('campaign_smtp_host');
        }

        return 'Main email — ' . (config('mail.default') === 'smtp' ? config('mail.mailers.smtp.host') : config('mail.default'));
    }
}
