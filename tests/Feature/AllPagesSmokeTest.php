<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Every page that needs no URL parameter opens without a server error — for guests and for the admin. */
class AllPagesSmokeTest extends TestCase
{
    use RefreshDatabase;

    /** Pages that do something on GET (log out, downloads, external sign-in, long syncs) rather than show a page. */
    private const SKIP = '~(logout|export|download|oauth|callback|impersonat|backup|sitemap|feed|\.xml|\.txt|cron|webhook|stream|sse|heartbeat|print|pdf|invoice|manifest|verify|unsubscribe|test-|run)~i';

    private function pages(string $prefix = ''): array
    {
        return collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($r) => in_array('GET', $r->methods(), true) && ! str_contains($r->uri(), '{'))
            ->map(fn ($r) => '/' . ltrim($r->uri(), '/'))
            ->filter(fn ($u) => ($prefix === '' ? ! str_starts_with($u, '/admin') : str_starts_with($u, $prefix)) && ! preg_match(self::SKIP, $u))
            ->unique()->values()->all();
    }

    public function test_admin_pages_open(): void
    {
        Setting::set('two_factor_enabled', '0');
        $admin = User::factory()->create(['role' => 'admin']);
        $broken = [];
        foreach ($this->pages('/admin') as $url) {
            $status = $this->actingAs($admin)->get($url)->getStatusCode();
            if ($status >= 500) {
                $broken[] = "$status $url";
            }
        }
        $this->assertSame([], $broken);
    }

    public function test_storefront_pages_open(): void
    {
        $broken = [];
        foreach ($this->pages() as $url) {
            $status = $this->get($url)->getStatusCode();
            if ($status >= 500) {
                $broken[] = "$status $url";
            }
        }
        $this->assertSame([], $broken);
    }
}
