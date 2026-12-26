<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\SearchConsole;
use App\Support\DatabaseOutage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/** The problems the live site's Error Log showed in December 2026. */
class LiveErrorsTest extends TestCase
{
    use RefreshDatabase;

    private function connectGoogle(): void
    {
        Storage::fake('private');
        Sleep::fake();
        SearchConsole::saveOauth(['client_id' => 'a', 'client_secret' => 'b', 'refresh_token' => 'r', 'email' => 'x@example.test']);
        Setting::set('gsc_site_url', 'sc-domain:example.test');
        Cache::forget('gsc:token:oauth');
    }

    public function test_a_failed_google_sync_says_why_and_the_next_good_one_clears_it(): void
    {
        $this->connectGoogle();
        Http::fake(['oauth2.googleapis.com/*' => Http::sequence()
            ->push(['error' => 'invalid_grant', 'error_description' => 'Token has been expired or revoked.'], 400)
            ->push(['access_token' => 't'])]);
        Http::fake(['www.googleapis.com/*' => Http::response(['rows' => []])]);

        $this->artisan('seo:search-console-sync')->assertSuccessful();
        $this->assertStringContainsString('Token has been expired or revoked', setting('gsc_last_error'));
        $admin = User::factory()->create(['role' => 'admin']);
        Setting::set('two_factor_enabled', '0');
        $this->actingAs($admin)->get(route('admin.seo-insights.index'))->assertOk()->assertSee('Token has been expired or revoked');

        $this->artisan('seo:search-console-sync')->assertSuccessful();
        $this->assertSame('', (string) setting('gsc_last_error'));
    }

    public function test_a_busy_google_and_a_withdrawn_token_are_tried_again(): void
    {
        $this->connectGoogle();
        Http::fake([
            'oauth2.googleapis.com/*' => Http::sequence()->pushStatus(503)->push(['access_token' => 'one'])->push(['access_token' => 'two']),
            'www.googleapis.com/*' => Http::sequence()->push(['error' => ['message' => 'old token']], 401)->pushStatus(500)->push(['rows' => []]),
        ]);

        $this->artisan('seo:search-console-sync')->assertSuccessful();

        $this->assertSame('', (string) setting('gsc_last_error', ''));
        $this->assertNotNull(setting('gsc_last_sync'));
    }

    public function test_a_database_outage_is_a_come_back_later_not_a_server_error(): void
    {
        config(['app.debug' => false]);
        $fail = fn (string $m) => fn () => throw new \Illuminate\Database\QueryException('mysql', 'select 1', [], new \PDOException($m));
        Route::get('/zz/qa/down', $fail('SQLSTATE[HY000] [2002] Connection refused'));
        Route::get('/zz/qa/bug', $fail("SQLSTATE[42S22]: Column not found: 1054 Unknown column 'x'"));

        $this->get('/zz/qa/down')->assertStatus(503)->assertHeader('Retry-After', '60')->assertSee('আবার চেষ্টা করুন');
        $this->getJson('/zz/qa/down')->assertStatus(503)->assertJsonMissing(['exception']);
        $this->get('/zz/qa/bug')->assertStatus(500);
        $this->assertFalse(DatabaseOutage::is(new \RuntimeException('Connection refused')));
    }

    public function test_solved_errors_are_hidden_until_something_new_happens(): void
    {
        Setting::set('two_factor_enabled', '0');
        $admin = User::factory()->create(['role' => 'admin']);
        $file = storage_path('logs/zz-solved-test.log');
        $line = fn ($at, $text) => '[' . $at->format('Y-m-d H:i:s') . "] production.ERROR: {$text}\n";
        try {
            file_put_contents($file, $line(now()->subHour(), 'Old trouble'));
            touch($file, time() + 60);
            $this->actingAs($admin)->get(route('admin.error-log.index'))->assertSee('Old trouble')->assertSee('Mark all as solved');
            $this->post(route('admin.error-log.solved'))->assertRedirect(route('admin.error-log.index'));
            $this->get(route('admin.error-log.index'))->assertOk()->assertDontSee('Old trouble')->assertSee('No new problems');
            $this->get(route('admin.error-log.index', ['all' => 1]))->assertSee('Old trouble');

            file_put_contents($file, $line(now()->addMinute(), 'New trouble'), FILE_APPEND);
            touch($file, time() + 60);
            $this->get(route('admin.error-log.index'))->assertSee('New trouble')->assertDontSee('Old trouble');
            $this->actingAs(User::factory()->create(['role' => 'customer']))->post(route('admin.error-log.solved'))->assertForbidden();
        } finally {
            @unlink($file);
        }
    }

    public function test_a_huge_log_is_put_aside_and_three_old_ones_are_kept(): void
    {
        $real = $this->app->storagePath();
        $dir = sys_get_temp_dir() . '/logs-' . uniqid();
        mkdir($dir . '/logs', 0777, true);
        foreach (['2026-01-01-000000', '2026-01-02-000000', '2026-01-03-000000'] as $d) {
            file_put_contents("$dir/logs/laravel-old-$d.log", 'x');
        }
        $fh = fopen("$dir/logs/laravel.log", 'w');
        ftruncate($fh, 11 * 1048576);
        fclose($fh);
        try {
            $this->app->useStoragePath($dir);
            $this->artisan('maintenance:prune-logs')->assertSuccessful();
            $left = array_map('basename', glob("$dir/logs/*.log"));
            $this->assertCount(3, $left);
            $this->assertNotContains('laravel.log', $left);
            $this->assertNotContains('laravel-old-2026-01-01-000000.log', $left);
        } finally {
            $this->app->useStoragePath($real);
            array_map('unlink', glob("$dir/logs/*"));
            rmdir("$dir/logs");
            rmdir($dir);
        }
    }
}
