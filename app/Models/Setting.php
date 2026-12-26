<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;

class Setting extends Model
{
    private const CACHE_KEY = 'app_settings_all';

    /**
     * Passwords, API keys and tokens: stored encrypted with APP_KEY, in the database and in the
     * settings cache file alike (storage/framework/cache held them as plain text — readable by
     * anything that can read the account's files). setting() returns them decrypted, so no
     * caller changes. A copy of the database or of storage/ is useless without the .env key.
     * (AI Blog keys are encrypted by AiBlog\Settings already and are not listed here.)
     */
    public const SECRET_KEYS = [
        'mail_password', 'campaign_smtp_password', 'recaptcha_secret_key', 'telegram_bot_token', 'facebook_capi_access_token',
        'courier_steadfast_api_key', 'courier_steadfast_secret_key', 'courier_bdcourier_api_key',
        'courier_paperfly_api_key', 'courier_ecourier_api_key',
        'mailchimp_api_key', 'meta_whatsapp_token', 'twilio_token', 'webhook_secret',
        'google_client_secret', 'facebook_client_secret', 'linkedin_client_secret',
        'bkash_app_secret', 'bkash_password', 'nagad_private_key', 'sslcommerz_store_password',
        'stripe_secret_key', 'stripe_webhook_secret', 'paypal_secret',
    ];

    private const SEALED = 'enc:';

    protected $fillable = ['key', 'value', 'group'];

    /**
     * Backed by the app's cache store (persists across requests — see allFresh()),
     * busted on every write via the model events below and the explicit bust() call
     * already made after every admin Settings save. setting() is called dozens of
     * times on every single page (header, footer, every section on the homepage,
     * ...), so this is the difference between one query-or-cache-hit per request
     * total, versus one every single time any page used to load.
     */
    protected static ?array $requestCache = null;

    /** Secrets already decrypted during this request. */
    protected static array $opened = [];

    protected static function booted(): void
    {
        static::saving(function (Setting $setting) {
            if (static::isSecret((string) $setting->key)) {
                $setting->attributes['value'] = static::seal($setting->attributes['value'] ?? null);
            }
        });
        static::created(fn () => static::bust());
        static::updated(fn () => static::bust());
        static::deleted(fn () => static::bust());
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $value = static::allFresh()[$key] ?? null;
        if ($value !== null && static::isSecret($key)) {
            $value = static::$opened[$key] ??= static::unseal($value);
        }

        return $value ?? $default;
    }

    public static function isSecret(string $key): bool
    {
        return in_array($key, self::SECRET_KEYS, true);
    }

    /** Eloquent reads ($setting->value) see the plain secret too. */
    public function getValueAttribute($value)
    {
        return $value !== null && static::isSecret((string) ($this->attributes['key'] ?? '')) ? static::unseal($value) : $value;
    }

    /** "enc:" + APP_KEY ciphertext; empty values and already-sealed ones stay as they are. */
    public static function seal(mixed $value): mixed
    {
        if ($value === null || $value === '' || static::isSealed((string) $value)) {
            return $value;
        }

        return self::SEALED . Crypt::encryptString((string) $value);
    }

    /** The plain secret; a value saved before encryption is returned as it is; null when APP_KEY changed. */
    public static function unseal(mixed $value): ?string
    {
        $value = (string) $value;
        if (!str_starts_with($value, self::SEALED)) {
            return $value;
        }
        try {
            return Crypt::decryptString(substr($value, strlen(self::SEALED)));
        } catch (\Throwable) {
            report(new \RuntimeException('A secret setting could not be decrypted — was APP_KEY changed? Save it again in the admin panel.'));

            return null;
        }
    }

    private static function isSealed(string $value): bool
    {
        if (!str_starts_with($value, self::SEALED)) {
            return false;
        }
        try {
            Crypt::decryptString(substr($value, strlen(self::SEALED)));

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    public static function set(string $key, mixed $value, string $group = 'general'): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value, 'group' => $group]);
    }

    public static function setMany(array $data, string $group = 'general'): void
    {
        foreach ($data as $key => $value) {
            static::set($key, $value, $group);
        }
    }

    public static function bust(): void
    {
        static::$requestCache = null;
        static::$opened = [];
        Cache::forget(self::CACHE_KEY);
    }

    public static function fileUrl(string $key, ?string $default = null): ?string
    {
        $path = static::get($key);
        if ($path && Storage::disk('public')->exists($path)) {
            return Storage::url($path);
        }
        return $default;
    }

    /** Changes with any setting a page can show; the time stamps background jobs save here don't count. */
    public static function fingerprint(): string
    {
        $skip = array_flip(['backup_started_at', 'backup_last_success_at', 'backup_last_status', 'backup_last_message', 'backup_last_at',
            'gsc_last_sync', 'gsc_last_error', 'error_log_solved_at', \App\Support\Popularity::STAMP]);

        return md5(serialize(array_diff_key(static::allFresh(), $skip)));
    }

    private static function allFresh(): array
    {
        if (static::$requestCache === null) {
            static::$requestCache = Cache::rememberForever(
                self::CACHE_KEY,
                fn () => static::query()->toBase()->pluck('value', 'key')->all() // secrets stay sealed in the cache
            );
        }

        return static::$requestCache;
    }
}
