<?php

namespace Tests\Feature;

use App\Models\AdminAlert;
use App\Models\Setting;
use App\Models\User;
use App\Services\Backup\GoogleDrive;
use App\Services\Backup\SiteBackup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SiteBackupTest extends TestCase
{
    use RefreshDatabase;

    private array $uploaded = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        Cache::flush();
        Setting::set('two_factor_enabled', '0');
        Setting::set('site_name', 'Mitavin');
    }

    private function connect(): void
    {
        GoogleDrive::saveOauth(['client_id' => 'x.apps.googleusercontent.com', 'client_secret' => 's', 'refresh_token' => 'r', 'email' => 'owner@example.com', 'folder_id' => 'F1']);
    }

    /** A fake Google: token, folder, resumable upload and a folder holding 6 older database backups. */
    private function fakeGoogle(): void
    {
        $old = collect(range(1, 6))->map(fn ($i) => ['id' => "old{$i}", 'name' => "mitavin-database-2026-11-0{$i}_0300.sql.gz", 'size' => '100', 'createdTime' => "2026-11-0{$i}T00:00:00Z"]);
        Http::fake(function (Request $r) use ($old) {
            $url = $r->url();
            if (str_contains($url, 'oauth2.googleapis.com/token')) {
                return Http::response(['access_token' => 'tok', 'expires_in' => 3600]);
            }
            if (str_contains($url, '/drive/v3/files/F1')) {
                return Http::response(['id' => 'F1', 'trashed' => false]);
            }
            if (str_contains($url, 'uploadType=resumable')) {
                return Http::response([], 200, ['Location' => 'https://upload.example/session/' . md5($r->body())]);
            }
            if (str_contains($url, 'upload.example/session')) {
                $this->uploaded[] = strlen($r->body());

                return Http::response(['id' => 'new', 'name' => 'x']);
            }
            if ($r->method() === 'DELETE') {
                $this->uploaded[] = 'deleted:' . basename(parse_url($url, PHP_URL_PATH));

                return Http::response(null, 204);
            }
            if (str_contains($url, '/drive/v3/files')) {
                $new = ['id' => 'new', 'name' => 'mitavin-database-2026-12-12_0300.sql.gz', 'size' => '2000', 'createdTime' => '2026-12-12T00:00:00Z'];

                return Http::response(['files' => $old->reverse()->prepend($new)->values()->all()]);
            }

            return Http::response(['error' => ['message' => 'unexpected ' . $url]], 500);
        });
    }

    public function test_backup_dumps_the_database_uploads_it_and_keeps_the_newest_four(): void
    {
        $this->connect();
        $this->fakeGoogle();
        Setting::set('backup_include_files', '0');
        \App\Models\Category::forceCreate(['name' => "Baby's \"Care\" \\ ক্রিম", 'slug' => 'baby-care-x', 'is_active' => true]);

        $summary = SiteBackup::run();

        $this->assertStringContainsString('Database:', $summary);
        $this->assertSame('ok', setting('backup_last_status'));
        $this->assertGreaterThan(1000, $this->uploaded[0]); // the gzipped dump was sent
        // 7 database files in Drive, keep 4 → the 3 oldest go
        $this->assertSame(['deleted:old3', 'deleted:old2', 'deleted:old1'], array_values(array_filter($this->uploaded, 'is_string')));
        $this->assertSame([], glob(storage_path('app/private/backups/tmp/*'))); // nothing left on the server
    }

    public function test_the_dump_restores_rows_with_quotes_and_bangla_exactly(): void
    {
        $name = "Baby's \"Care\" \\ ক্রিম";
        \App\Models\Category::forceCreate(['name' => $name, 'slug' => 'baby-care-x', 'is_active' => true]);
        $file = tempnam(sys_get_temp_dir(), 'dump');
        \App\Services\Backup\DatabaseDumper::dump($file);
        $sql = gzdecode(file_get_contents($file));
        @unlink($file);

        $this->assertStringContainsString('CREATE TABLE `products`', $sql);
        $this->assertStringContainsString('DROP TABLE IF EXISTS `categories`', $sql);
        $this->assertStringNotContainsString('INSERT INTO `sessions`', $sql);
        // the INSERT line for the category, run back through MySQL, gives the same text
        preg_match("/INSERT INTO `categories` \\(([^)]*)\\) VALUES\n(.*?);\n/s", $sql, $m);
        $row = collect(explode("),\n(", trim($m[2], '()')))->first(fn ($r) => str_contains($r, 'baby-care-x'));
        $cols = array_map(fn ($c) => trim($c, '` '), explode(',', $m[1]));
        $values = \Illuminate\Support\Facades\DB::selectOne('SELECT ' . $row . ' FROM DUAL');
        $this->assertSame($name, array_values((array) $values)[array_search('name', $cols)]);
    }

    public function test_a_failed_backup_is_shown_and_rings_the_admin_bell(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->connect();
        Http::fake(['*' => Http::response(['error' => 'invalid_grant', 'error_description' => 'Token has been expired or revoked.'], 400)]);
        Setting::set('backup_include_files', '0');

        try {
            SiteBackup::run();
            $this->fail('should have thrown');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Connect Google Drive', $e->getMessage());
        }
        $this->assertSame('failed', setting('backup_last_status'));
        $this->assertTrue(AdminAlert::where('user_id', $admin->id)->where('type', 'backup')->exists());
        $this->actingAs($admin)->get(route('admin.backups.index'))->assertOk()->assertSee('Last backup failed');
    }

    public function test_admin_page_setup_and_scheduled_weekly(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        \App\Services\SearchConsole::saveOauth(['client_id' => 'abc.apps.googleusercontent.com', 'client_secret' => 'sec', 'refresh_token' => 'r']);

        $this->actingAs($admin)->get(route('admin.backups.index'))->assertOk()
            ->assertSee('Connect Google Drive')->assertSee(route('admin.backups.drive.callback'));
        $r = $this->actingAs($admin)->post(route('admin.backups.drive.connect'));
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $r->headers->get('Location'));
        $this->assertStringContainsString('drive.file', urldecode($r->headers->get('Location')));
        $this->assertStringContainsString('client_id=abc.apps.googleusercontent.com', $r->headers->get('Location'));

        $this->actingAs($admin)->patch(route('admin.backups.settings'), ['keep' => 6, 'include_files' => '1', 'enabled' => '1'])->assertRedirect();
        $this->assertSame('6', setting('backup_keep'));

        // Friday 03:00 in Dhaka = Thursday 21:00 UTC (schedule:list shows the app's UTC)
        \Illuminate\Support\Facades\Artisan::call('schedule:list');
        $this->assertMatchesRegularExpression('/0\s+21 \* \* 4\s+php artisan backup:run/', \Illuminate\Support\Facades\Artisan::output());
    }
}
