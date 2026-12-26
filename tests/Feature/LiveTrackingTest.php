<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\LiveVisitor;
use App\Models\Setting;
use App\Models\User;
use App\Models\VisitorSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

/** The storefront heartbeat → Admin › Live Visitors and the dashboard's live count. */
class LiveTrackingTest extends TestCase
{
    use RefreshDatabase;

    private const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/143.0.0.0 Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();
        Setting::set('two_factor_enabled', '0');
    }

    private function ping(string $vk, string $path = '/', array $headers = [], array $body = [], string $scheme = 'http')
    {
        $host = parse_url(url('/'), PHP_URL_HOST);

        return $this->withHeaders($headers + ['User-Agent' => self::UA, 'Accept-Language' => 'bn-BD'])
            ->postJson("$scheme://$host/live/ping", $body + ['vk' => $vk, 'url' => "$scheme://$host$path", 'title' => 'Page']);
    }

    private function summary(): array
    {
        return $this->actingAs(User::factory()->create(['role' => 'admin']))->getJson(route('admin.live-visitors.summary'))->assertOk()->json();
    }

    public function test_a_real_browser_on_plain_http_is_counted(): void
    {
        // browsers send no Sec-Fetch-* headers to an http:// site
        $this->ping('visitor-aaaaaaaa-1')->assertNoContent();
        $this->assertSame(1, LiveVisitor::live()->count());
        $this->assertSame(1, VisitorSession::count());
        $s = $this->summary();
        $this->assertSame([1, 0, 1], [$s['count'], $s['team'], $s['today']]);
    }

    public function test_on_https_a_script_without_browser_headers_is_still_left_out(): void
    {
        $this->ping('visitor-aaaaaaaa-1', '/', [], [], 'https')->assertNoContent();
        $this->assertSame(0, LiveVisitor::count());
        $this->ping('visitor-aaaaaaaa-1', '/', ['Sec-Fetch-Mode' => 'cors'], [], 'https')->assertNoContent();
        $this->assertSame(1, LiveVisitor::count());
        $this->flushHeaders();
        $this->ping('visitor-bbbbbbbb-2', '/', ['User-Agent' => 'Googlebot/2.1'])->assertNoContent();
        $this->assertSame(1, LiveVisitor::count());
    }

    public function test_a_visitor_is_live_for_a_minute_and_a_return_after_a_break_is_a_new_visit(): void
    {
        $this->ping('visitor-aaaaaaaa-1', '/');
        $this->ping('visitor-aaaaaaaa-1', '/shop');
        $this->ping('visitor-aaaaaaaa-1', '/shop');
        $this->assertSame(2, VisitorSession::first()->pages);
        $this->assertCount(2, LiveVisitor::first()->path);
        $this->travel(59)->seconds();
        $this->assertSame(1, LiveVisitor::live()->count());
        $this->travel(5)->seconds();
        $this->assertSame(0, LiveVisitor::live()->count());
        // back 40 minutes later on the very page they left
        $this->travel(40)->minutes();
        $this->ping('visitor-aaaaaaaa-1', '/shop');
        $this->assertSame(2, VisitorSession::count());
        $this->assertSame(1, VisitorSession::latest('id')->first()->pages);
        $v = LiveVisitor::first();
        $this->assertCount(1, $v->path);
        $this->assertTrue($v->page_started_at->diffInSeconds(now(), true) < 5);
    }

    public function test_many_phones_behind_one_ip_are_all_counted(): void
    {
        for ($i = 0; $i < 70; $i++) {
            $this->ping(sprintf('phone-%012d', $i))->assertNoContent();
        }
        $this->assertSame(70, LiveVisitor::live()->count());
        // one browser gone wild is slowed down on its own
        for ($i = 0; $i < 39; $i++) {
            $this->ping('phone-000000000000');
        }
        $this->ping('phone-000000000000')->assertStatus(429);
        $this->ping('phone-000000000001')->assertNoContent();
    }

    public function test_the_team_is_shown_apart(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);
        $this->ping('team-aaaaaaaaaaa-1');
        $s = $this->summary();
        $this->assertSame([0, 1, 0], [$s['count'], $s['team'], $s['today']]);
    }

    public function test_the_heartbeat_does_not_need_a_fresh_form_token(): void
    {
        $route = app('router')->getRoutes()->match(Request::create(route('live.ping'), 'POST'));
        $this->assertContains(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, $route->excludedMiddleware());
    }

    public function test_source_is_read_from_ad_links_when_the_app_sends_no_referrer(): void
    {
        foreach ([
            ['', '/?fbclid=abc', 'Facebook'], ['', '/?utm_source=ig&fbclid=abc', 'Instagram'], ['', '/shop?gclid=1', 'Google'], ['', '/?ttclid=1', 'TikTok'],
            ['', '/?utm_source=newsletter', 'Email'], ['https://www.google.com/', '/', 'Google'], ['https://l.facebook.com/', '/?fbclid=1', 'Facebook'],
            ['https://www.bing.com/', '/?utm_source=something', 'Bing'], ['', '/', 'Direct / App'], ['', '/?utm_source[]=x', 'Direct / App'],
        ] as [$ref, $path, $want]) {
            $this->assertSame($want, ActivityLog::channelFor($ref, 'http://shop.test' . $path), $path);
        }
    }

    public function test_live_page_opens_with_broken_dates(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get(route('admin.live-visitors.index', ['range' => 'custom', 'from' => 'abc', 'to' => '99-99']))->assertOk();
        $this->get(route('admin.live-visitors.index', ['range' => 'custom', 'from' => '2026-12-01', 'to' => '2026-12-05']))->assertOk();
    }
}
