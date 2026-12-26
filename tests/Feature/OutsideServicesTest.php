<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Language;
use App\Models\NotificationLog;
use App\Models\NotificationTemplate;
use App\Models\SeoCollection;
use App\Models\Setting;
use App\Models\User;
use App\Services\CourierFraudCheckService;
use App\Services\Notifications\Channels\SmsChannel;
use App\Services\Notifications\Channels\WhatsAppChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialUser;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** SMS, WhatsApp, courier check and social sign-in against stand-in servers, plus the bugs a click-through of every page found. */
class OutsideServicesTest extends TestCase
{
    use RefreshDatabase;

    public static function numbers(): array
    {
        return [['01712345678'], ['8801712345678'], ['+880 1712-345678']];
    }

    #[DataProvider('numbers')]
    public function test_sms_gateway_gets_the_number_and_a_bangla_message(string $phone): void
    {
        Http::fake(['sms.test/*' => Http::response('ok')]);
        foreach (['GET', 'POST'] as $method) {
            config(['notifications.sms.driver' => 'http', 'notifications.sms.http_method' => $method,
                'notifications.sms.http_url' => 'https://sms.test/send?key=K&a={to}&b={to88}&m={message}']);
            (new SmsChannel())->send(null, 'otp', $phone, 'কোড 1234 & ধন্যবাদ');
            Http::assertSent(fn (Request $r) => $r->method() === $method && $r['a'] === '01712345678'
                && $r['b'] === '8801712345678' && $r['m'] === 'কোড 1234 & ধন্যবাদ' && $r['key'] === 'K');
        }
        $this->assertSame(2, NotificationLog::where('status', 'sent')->count());
    }

    public function test_a_failing_gateway_is_logged_and_never_breaks_the_page(): void
    {
        Http::fake(['*' => Http::response('no balance', 402)]);
        config(['notifications.sms.driver' => 'http', 'notifications.sms.http_url' => 'https://sms.test/send?n={to}&m={message}', 'notifications.whatsapp.driver' => 'meta']);
        (new SmsChannel())->send(null, 'otp', '01712345678', 'x');
        (new WhatsAppChannel())->send(null, 'otp', '01712345678', 'x');
        $this->assertSame(2, NotificationLog::where('status', 'failed')->count());
    }

    public function test_steadfast_courier_check(): void
    {
        Setting::set('courier_steadfast_api_key', 'A');
        Setting::set('courier_steadfast_secret_key', 'S');
        Http::fake(['portal.packzy.com/*' => Http::sequence()->push(['success_parcel' => 8, 'cancelled_parcel' => 2])->push('down', 503)]);
        $ok = app(CourierFraudCheckService::class)->check('+8801712345678', null, true);
        $this->assertTrue((bool) $ok->success);
        $this->assertSame([10, 8, 2], [(int) $ok->total_orders, (int) $ok->total_delivered, (int) $ok->total_cancelled]);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/fraud_check/01712345678') && $r->hasHeader('Api-Key', 'A') && $r->hasHeader('Secret-Key', 'S'));
        $this->assertFalse((bool) app(CourierFraudCheckService::class)->check('01712345678', null, true)->success);
    }

    #[DataProvider('providers')]
    public function test_social_sign_in(string $provider): void
    {
        config(["services.{$provider}.client_id" => 'id', "services.{$provider}.client_secret" => 'secret']);
        $this->get("/auth/{$provider}/redirect")->assertRedirectContains($provider . '.com');

        $current = null;
        Socialite::shouldReceive('driver->user')->andReturnUsing(function () use (&$current) { return $current; });
        $as = function (string $id, string $email, array $raw = []) use ($provider, &$current) {
            $current = (new SocialUser())->setRaw($raw)->map(['id' => $id, 'name' => 'Rina', 'email' => $email]);

            return $this->get("/auth/{$provider}/callback?code=x");
        };
        $as('77', 'rina@example.com')->assertRedirect();
        $this->assertAuthenticatedAs(User::where('email', 'rina@example.com')->where("{$provider}_id", '77')->firstOrFail());
        auth()->logout();

        // an address the provider says is NOT verified never opens the existing account
        User::factory()->create(['email' => 'victim@example.com']);
        $as('88', 'victim@example.com', ['email_verified' => false])->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public static function providers(): array
    {
        return [['google'], ['facebook']];
    }

    public function test_bugs_found_by_using_every_form(): void
    {
        Setting::set('two_factor_enabled', '0');
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        // a language code that isn't one used to take the whole storefront down
        $lang = ['name' => 'Bangla', 'native_name' => 'বাংলা', 'direction' => 'ltr'];
        $this->post(route('admin.languages.store'), $lang + ['code' => 'bangla bd'])->assertSessionHasErrors('code');
        $this->post(route('admin.languages.store'), $lang + ['code' => 'pt_BR'])->assertSessionHasNoErrors();
        $this->assertTrue(Language::where('code', 'pt_br')->exists());

        // the same notification template twice was a 500
        NotificationTemplate::query()->delete();
        $tpl = ['event_type' => 'order_placed', 'channel' => 'email', 'recipient' => 'customer', 'body' => 'Hi'];
        $this->post(route('admin.notifications.templates.store'), $tpl)->assertSessionHasNoErrors();
        $this->post(route('admin.notifications.templates.store'), $tpl)->assertSessionHasErrors('event_type');

        // the landing page live preview was a 500
        foreach (\App\Support\LandingThemes::keys() as $theme) {
            $this->post(route('admin.landing-pages.preview'), ['title' => 'Offer', 'theme' => $theme, 'status' => 'draft'])->assertOk();
        }

        // changing a keyword page's slug sent the admin to a 404
        $page = SeoCollection::create(['title' => 'Eye Cream', 'slug' => 'eye-cream', 'is_active' => true]);
        $this->from(route('admin.seo-collections.edit', $page))->put(route('admin.seo-collections.update', $page), ['title' => 'Eye Cream', 'slug' => 'best-eye-cream'])
            ->assertRedirect('/admin/seo-collections/best-eye-cream/edit');
    }
}
