<?php

namespace Tests\Feature;

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Passwords / API keys in Settings are stored encrypted, and read back plain. */
class SecretSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_secret_is_encrypted_at_rest_and_plain_through_setting(): void
    {
        Setting::set('mail_password', 'hunter2-plain', 'mail');

        $raw = DB::table('settings')->where('key', 'mail_password')->value('value');
        $this->assertStringStartsWith('enc:', $raw);
        $this->assertStringNotContainsString('hunter2-plain', $raw);

        $this->assertSame('hunter2-plain', setting('mail_password'));
        $this->assertSame('hunter2-plain', Setting::where('key', 'mail_password')->first()->value);

        // the settings cache (a file on the live host) holds only the sealed value
        $this->assertStringNotContainsString('hunter2-plain', serialize(Cache::get('app_settings_all')));
    }

    public function test_saving_again_does_not_double_encrypt_and_empty_stays_empty(): void
    {
        Setting::set('telegram_bot_token', 'tok-1');
        Setting::where('key', 'telegram_bot_token')->first()->touch();
        $this->assertSame('tok-1', setting('telegram_bot_token'));

        Setting::set('telegram_bot_token', 'tok-2');
        $this->assertSame('tok-2', setting('telegram_bot_token'));

        Setting::set('stripe_secret_key', '');
        $this->assertSame('', DB::table('settings')->where('key', 'stripe_secret_key')->value('value'));
        $this->assertSame('fallback', setting('missing_secret_key', 'fallback'));
    }

    public function test_ordinary_settings_are_untouched(): void
    {
        Setting::set('site_name', 'Mitavin');
        $this->assertSame('Mitavin', DB::table('settings')->where('key', 'site_name')->value('value'));
        $this->assertSame('Mitavin', setting('site_name'));
    }

    public function test_the_migration_encrypts_secrets_saved_before(): void
    {
        DB::table('settings')->insert(['key' => 'recaptcha_secret_key', 'value' => 'old-plain', 'group' => 'security', 'created_at' => now(), 'updated_at' => now()]);
        Setting::bust();
        $this->assertSame('old-plain', setting('recaptcha_secret_key')); // still readable before migrating

        $migration = require database_path('migrations/2026_12_21_100000_encrypt_secret_settings.php');
        $migration->up();

        $this->assertStringStartsWith('enc:', DB::table('settings')->where('key', 'recaptcha_secret_key')->value('value'));
        $this->assertSame('old-plain', setting('recaptcha_secret_key'));

        $migration->down();
        $this->assertSame('old-plain', DB::table('settings')->where('key', 'recaptcha_secret_key')->value('value'));
    }
}
