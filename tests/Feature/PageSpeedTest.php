<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Models\WebVital;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Real-visitor INP: the browser's beacon is stored and the admin sees what is slow. */
class PageSpeedTest extends TestCase
{
    use RefreshDatabase;

    private function beacon(array $data)
    {
        return $this->call('POST', '/vitals', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($data));
    }

    public function test_pages_carry_the_collector_and_the_tracker_queue(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('window.mvAfterPaint', false)
            ->assertSee('w.mvLoadLater = function', false)
            ->assertSee("type: 'event', durationThreshold: 40", false)
            ->assertSee('/vitals', false);
    }

    public function test_beacon_is_stored_cleanly_and_junk_is_ignored(): void
    {
        $this->beacon(['path' => '/products/cerave-cream?x=1', 'inp' => 440, 'event' => 'pointerup', 'target' => 'a.hk-item > img [<b>Cream</b>]',
            'inputDelay' => 300, 'processing' => 60, 'presentation' => 80, 'script' => '210ms https://www.clarity.ms/s/0.8/clarity.js', 'mobile' => true])->assertNoContent();
        $this->beacon(['path' => '/', 'inp' => 0])->assertNoContent();
        $this->call('POST', '/vitals', [], [], [], ['CONTENT_TYPE' => 'application/json'], 'not json')->assertNoContent();

        $this->assertSame(1, WebVital::count());
        $v = WebVital::first();
        $this->assertSame('/products/cerave-cream', $v->path);
        $this->assertSame('product', $v->page_type);
        $this->assertSame(440, $v->inp);
        $this->assertStringNotContainsString('<b>', $v->target);
    }

    public function test_admin_report_shows_p75_slow_taps_and_scripts(): void
    {
        foreach ([120, 150, 180, 450, 520] as $i => $ms) {
            WebVital::create(['path' => '/', 'page_type' => 'home', 'inp' => $ms, 'event' => 'pointerup', 'target' => $ms > 200 ? 'a.hk-item' : 'button.x',
                'input_delay' => 100, 'processing' => 50, 'presentation' => 40, 'script' => $ms > 200 ? '300ms https://www.clarity.ms/x.js' : null, 'mobile' => true]);
        }
        Setting::set('two_factor_enabled', '0');
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('admin.page-speed.index'))->assertOk()
            ->assertSee('450 ms')          // p75 of the five
            ->assertSee('Needs improvement')
            ->assertSee('a.hk-item')
            ->assertSee('https://www.clarity.ms/x.js');
    }
}
