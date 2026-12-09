<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\SearchConsole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Admin → SEO Insights: connecting Search Console with "Sign in with Google" instead of a service account. */
class SearchConsoleOauthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        Cache::flush();
    }

    private function admin(): User
    {
        \App\Models\Setting::set('two_factor_enabled', '0');

        return User::factory()->create(['role' => 'admin']);
    }

    public function test_sign_in_with_google_connects_and_reads_search_console(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.seo-insights.index'))->assertOk()
            ->assertSee('Sign in with Google')->assertSee(route('admin.seo-insights.oauth.callback'));

        // 1) save the client → off to Google's consent page
        $r = $this->actingAs($admin)->post(route('admin.seo-insights.oauth.start'), [
            'client_id' => '123-abc.apps.googleusercontent.com', 'client_secret' => 'GOCSPX-secret', 'site_url' => 'sc-domain:mitavin.com',
        ]);
        $url = $r->headers->get('Location');
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $url);
        parse_str(parse_url($url, PHP_URL_QUERY), $q);
        $this->assertSame('offline', $q['access_type']);
        $this->assertSame(route('admin.seo-insights.oauth.callback'), $q['redirect_uri']);
        $this->assertStringContainsString('webmasters.readonly', $q['scope']);
        $this->assertFalse(SearchConsole::connected());

        // 2) Google comes back with a code
        $idToken = 'x.' . rtrim(strtr(base64_encode(json_encode(['email' => 'owner@gmail.com'])), '+/', '-_'), '=') . '.y';
        Http::fake([
            'oauth2.googleapis.com/token' => Http::sequence()
                ->push(['access_token' => 'at1', 'refresh_token' => 'rt1', 'id_token' => $idToken])
                ->push(['access_token' => 'at2']),
            'www.googleapis.com/webmasters/v3/sites' => Http::response(['siteEntry' => [['siteUrl' => 'sc-domain:mitavin.com', 'permissionLevel' => 'siteOwner']]]),
        ]);

        $this->actingAs($admin)->get(route('admin.seo-insights.oauth.callback', ['state' => 'wrong', 'code' => 'c']))
            ->assertRedirect(route('admin.seo-insights.index'))->assertSessionHas('error');
        $this->assertFalse(SearchConsole::connected());

        $this->actingAs($admin)->withSession(['gsc_oauth_state' => $q['state']])
            ->get(route('admin.seo-insights.oauth.callback', ['state' => $q['state'], 'code' => 'the-code']))
            ->assertRedirect(route('admin.seo-insights.index'))->assertSessionHas('success');

        $this->assertTrue(SearchConsole::connected());
        $this->assertTrue(SearchConsole::usesOauth());
        $this->assertSame('owner@gmail.com', SearchConsole::identity());
        Http::assertSent(fn ($req) => str_contains($req->url(), 'oauth2.googleapis.com/token') && $req['grant_type'] === 'authorization_code' && $req['code'] === 'the-code');
        Http::assertSent(fn ($req) => str_contains($req->url(), 'oauth2.googleapis.com/token') && $req['grant_type'] === 'refresh_token' && $req['refresh_token'] === 'rt1');
        Http::assertSent(fn ($req) => str_contains($req->url(), 'webmasters/v3/sites') && $req->hasHeader('Authorization', 'Bearer at2'));

        $this->actingAs($admin)->get(route('admin.seo-insights.index'))->assertOk()->assertSee('owner@gmail.com');

        // 3) disconnect forgets the sign-in
        $this->actingAs($admin)->post(route('admin.seo-insights.disconnect'));
        $this->assertFalse(SearchConsole::connected());
    }

    public function test_client_id_is_validated_and_secret_required(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.seo-insights.oauth.start'), ['client_id' => 'nope', 'client_secret' => 'x', 'site_url' => 'sc-domain:mitavin.com'])
            ->assertSessionHasErrors('client_id');
        $this->actingAs($admin)->post(route('admin.seo-insights.oauth.start'), ['client_id' => '1.apps.googleusercontent.com', 'site_url' => 'sc-domain:mitavin.com'])
            ->assertSessionHas('error');
    }
}
