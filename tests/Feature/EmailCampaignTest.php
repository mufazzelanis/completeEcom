<?php

namespace Tests\Feature;

use App\Models\EmailCampaign;
use App\Models\EmailCampaignClick;
use App\Models\EmailCampaignLog;
use App\Models\EmailSuppression;
use App\Models\Setting;
use App\Models\User;
use App\Services\EmailCampaignSender;
use App\Services\EmailCampaigns\CampaignMessage;
use App\Services\EmailCampaigns\EmailDesign;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

class EmailCampaignTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::set('two_factor_enabled', '0');
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    private function design(): array
    {
        return [
            ['type' => 'heading', 'text' => 'Hi {{first_name}}!', 'size' => 'xl'],
            ['type' => 'text', 'text' => "Big **winter** sale.\n\nSee [all offers](https://shop.example/offers)."],
            ['type' => 'whatsapp', 'label' => 'Order on WhatsApp', 'number' => '01712345678', 'message' => 'I saw your email'],
            ['type' => 'coupon', 'code' => 'winter10', 'title' => '10% off'],
            ['type' => 'bogus', 'text' => 'dropped'],
        ];
    }

    private function payload(array $extra = []): array
    {
        return array_merge([
            'name' => 'Winter', 'subject' => 'Hello {{first_name}}, winter deals', 'preheader' => 'Up to 40% off',
            'design' => json_encode($this->design()), 'recipient_type' => 'custom',
            'custom_emails' => "rahim@example.com, Karim@Example.com\nnot-an-email\nghost@nowhere.invalid",
            'per_minute' => 30,
        ], $extra);
    }

    /** @return Collection<int, \Symfony\Component\Mime\Email> */
    private function sentEmails(): Collection
    {
        return collect(app('mail.manager')->mailer('array')->getSymfonyTransport()->messages())
            ->map(fn ($m) => $m->getOriginalMessage());
    }

    public function test_design_is_sanitized_and_rendered_with_a_whatsapp_button(): void
    {
        $blocks = EmailDesign::normalize($this->design());
        $this->assertCount(4, $blocks); // the unknown block is dropped
        $this->assertSame('01712345678', $blocks[2]['number']);
        $this->assertSame('WINTER10', $blocks[3]['code']);

        $html = (new EmailDesign())->render($blocks);
        $this->assertStringContainsString('https://wa.me/8801712345678?text=I%20saw%20your%20email', $html);
        $this->assertStringContainsString('#25D366', $html);
        $this->assertStringContainsString('whatsapp-icon.png', $html);
        $this->assertStringContainsString('>winter</strong>', $html);
        $this->assertStringContainsString('href="https://shop.example/offers"', $html);
        $this->assertStringContainsString('WINTER10', $html);

        // javascript: links never get in
        $bad = EmailDesign::normalize([['type' => 'button', 'label' => 'x', 'url' => 'javascript:alert(1)']]);
        $this->assertSame('', $bad[0]['url']);
        $this->assertFileExists(public_path('images/email/whatsapp-icon.png'));
    }

    public function test_pages_render(): void
    {
        $this->actingAs($this->admin);
        $this->get(route('admin.email-campaigns.index'))->assertOk()->assertSee('Start from a template');
        $this->get(route('admin.email-campaigns.create', ['template' => 'promo']))->assertOk()->assertSee('campaignDesigner', false);

        $this->post(route('admin.email-campaigns.store'), $this->payload())->assertSessionHasNoErrors();
        $campaign = EmailCampaign::first();
        $this->assertSame('draft', $campaign->status);
        $this->assertCount(4, $campaign->design);
        $this->assertStringContainsString('wa.me/8801712345678', $campaign->content);

        $this->get(route('admin.email-campaigns.edit', $campaign))->assertOk()->assertSee('Order on WhatsApp');
        $this->get(route('admin.email-campaigns.show', $campaign))->assertOk()->assertSee('Ready to send to');
        $this->get(route('admin.email-campaigns.view', $campaign))->assertOk()->assertSee('Order on WhatsApp');
        $this->get(route('admin.email-campaigns.suppressions'))->assertOk()->assertSee('Do-not-email list');
        $this->getJson(route('admin.email-campaigns.deliverability'))->assertOk();
    }

    public function test_an_empty_email_is_refused(): void
    {
        $this->actingAs($this->admin)->post(route('admin.email-campaigns.store'), $this->payload(['design' => '[]']))
            ->assertSessionHasErrors('design');
    }

    public function test_preview_and_test_send(): void
    {
        $this->actingAs($this->admin);
        $res = $this->postJson(route('admin.email-campaigns.preview'), $this->payload())->assertOk();
        $this->assertStringContainsString('Order on WhatsApp', $res->json('html'));
        $this->assertStringNotContainsString('/email/o/', $res->json('html')); // no tracking in a preview

        $this->postJson(route('admin.email-campaigns.test'), $this->payload(['test_emails' => 'me@example.com']))
            ->assertOk()->assertJson(['ok' => true]);
        $mail = $this->sentEmails()->sole();
        $this->assertStringStartsWith('[TEST] Hello', $mail->getSubject());
        $this->assertSame('me@example.com', $mail->getTo()[0]->getAddress());
        $this->assertStringNotContainsString('/email/o/', $mail->getHtmlBody());
        $this->assertNotEmpty($mail->getTextBody());
        $this->assertSame(0, EmailCampaign::count()); // a test never saves the campaign
    }

    public function test_sending_skips_bad_and_suppressed_addresses_and_adds_deliverability_headers(): void
    {
        EmailSuppression::add('karim@example.com', 'unsubscribed');
        User::factory()->create(['email' => 'rahim@example.com', 'name' => 'Rahim Uddin']);

        $this->actingAs($this->admin)->post(route('admin.email-campaigns.store'), $this->payload());
        $campaign = EmailCampaign::first();

        // the do-not-email list is applied before the list is even made
        $this->assertEqualsCanonicalizing(['rahim@example.com', 'ghost@nowhere.invalid'], $campaign->resolveRecipients()->keys()->all());

        $this->post(route('admin.email-campaigns.send', $campaign))->assertSessionHas('success');
        $campaign->refresh();
        $this->assertSame('sent', $campaign->status);
        $this->assertSame(2, $campaign->recipient_count);
        $this->assertSame(1, $campaign->sent_count);
        $this->assertSame(1, $campaign->failed_count);

        $failed = EmailCampaignLog::where('status', 'failed')->sole();
        $this->assertSame('ghost@nowhere.invalid', $failed->email);
        $this->assertStringContainsString('does not receive email', $failed->error);

        $mail = $this->sentEmails()->sole();
        $this->assertSame('Hello Rahim, winter deals', $mail->getSubject());
        $headers = $mail->getHeaders();
        $this->assertStringContainsString('/email/u/', $headers->get('List-Unsubscribe')->getBodyAsString());
        $this->assertSame('List-Unsubscribe=One-Click', $headers->get('List-Unsubscribe-Post')->getBodyAsString());
        $html = $mail->getHtmlBody();
        $this->assertStringContainsString('Hi Rahim!', $html);
        $this->assertStringContainsString('/email/o/', $html);          // open pixel
        $this->assertStringContainsString('/email/c/', $html);          // tracked links
        $this->assertStringNotContainsString('href="https://wa.me', $html); // …WhatsApp included
        $this->assertStringContainsString('Hi Rahim!', $mail->getTextBody());
        // the WhatsApp icon travels inside the email (the live host bot-checks image downloads)…
        $this->assertStringNotContainsString('whatsapp-icon.png"', $html);
        $this->assertMatchesRegularExpression('~<img[^>]+src="cid:[^"]+"[^>]+width="22"~', $html);
        $this->assertCount(1, $mail->getAttachments());
        $this->assertTrue($mail->getAttachments()[0]->hasContentId());
        // …while the open pixel has to stay a link
        $this->assertMatchesRegularExpression('~src="[^"]*/email/o/[a-zA-Z0-9]{32}\.gif"~', $html);

        // retry never re-sends to a domain that can't take mail
        $this->assertSame(0, EmailCampaignSender::retryFailed($campaign));
    }

    public function test_open_click_and_one_click_unsubscribe_are_tracked(): void
    {
        $user = User::factory()->create(['email' => 'rahim@example.com']);
        $campaign = EmailCampaign::create(['name' => 'T', 'subject' => 'S', 'content' => '<p>x</p>', 'recipient_type' => 'custom', 'custom_emails' => 'rahim@example.com', 'status' => 'draft']);
        EmailCampaignSender::startSending($campaign);
        EmailCampaignSender::processBatch($campaign->fresh());
        $log = EmailCampaignLog::sole();
        $this->assertSame($user->id, $log->user_id);

        $this->get(route('email.open', $log->token))->assertOk()->assertHeader('Content-Type', 'image/gif');
        $this->get(route('email.open', $log->token));
        $this->assertSame(2, $log->fresh()->open_count);
        $this->assertSame(1, $campaign->fresh()->opened_count); // people, not opens

        $wa = 'https://wa.me/8801712345678?text=Hi';
        $this->get(CampaignMessage::clickUrl($log->token, $wa))->assertRedirect($wa);
        $this->assertSame(1, $campaign->fresh()->clicked_count);
        $this->assertSame('whatsapp', EmailCampaignClick::sole()->label);

        // a forged link can't be used to redirect anywhere
        $forged = str_replace(CampaignMessage::sign($log->token, $wa), str_repeat('a', 20), CampaignMessage::clickUrl($log->token, $wa));
        $this->get($forged)->assertRedirect(route('home'));
        $this->assertSame(1, EmailCampaignClick::count());

        // opening the link (or a scanner doing so) does not unsubscribe…
        $this->get(route('email.campaign.unsubscribe', $log->token))->assertOk();
        $this->assertNull($log->fresh()->unsubscribed_at);
        // …the mail app's one-click POST does — with no CSRF token
        $this->post(route('email.campaign.unsubscribe.confirm', $log->token), ['List-Unsubscribe' => 'One-Click'])->assertNoContent();
        $this->assertNotNull($log->fresh()->unsubscribed_at);
        $this->assertTrue(EmailSuppression::where('email', 'rahim@example.com')->where('reason', 'unsubscribed')->exists());
        $this->assertSame(1, $campaign->fresh()->unsubscribed_count);

        // and the next campaign leaves them out
        $next = new EmailCampaign(['recipient_type' => 'all']);
        $this->assertFalse($next->resolveRecipients()->has('rahim@example.com'));
    }

    public function test_sending_is_throttled_and_can_be_paused(): void
    {
        $emails = collect(range(1, 25))->map(fn ($i) => "person{$i}@example.com")->implode("\n");
        $campaign = EmailCampaign::create(['name' => 'Big', 'subject' => 'S', 'content' => '<p>x</p>', 'recipient_type' => 'custom', 'custom_emails' => $emails, 'per_minute' => 10, 'status' => 'draft']);

        $this->actingAs($this->admin)->post(route('admin.email-campaigns.send', $campaign));
        $campaign->refresh();
        $this->assertSame('sending', $campaign->status);
        $this->assertSame(25, $campaign->recipient_count);
        $this->assertSame(10, $campaign->sent_count); // first minute's batch only

        $this->post(route('admin.email-campaigns.pause', $campaign));
        $this->artisan('email-campaigns:process');
        $this->assertSame(10, $campaign->fresh()->sent_count);

        $this->post(route('admin.email-campaigns.resume', $campaign));
        $this->artisan('email-campaigns:process');
        $this->artisan('email-campaigns:process');
        $campaign->refresh();
        $this->assertSame('sent', $campaign->status);
        $this->assertSame(25, $campaign->sent_count);
        $this->assertCount(25, $this->sentEmails());
        $this->getJson(route('admin.email-campaigns.stats', $campaign))->assertJson(['sent' => 25, 'waiting' => 0]);
    }

    public function test_hourly_speed_keeps_all_campaigns_under_the_hosts_hourly_limit(): void
    {
        $this->actingAs($this->admin)->get(route('admin.email-campaigns.create'))->assertOk()
            ->assertSee('<option value="h40" selected', false); // Stellar-safe default

        $list = fn ($p) => collect(range(1, 30))->map(fn ($i) => "{$p}{$i}@example.com")->implode("\n");
        $this->post(route('admin.email-campaigns.store'), $this->payload(['name' => 'A', 'custom_emails' => $list('a'), 'speed' => 'h40']))->assertSessionHasNoErrors();
        $this->post(route('admin.email-campaigns.store'), $this->payload(['name' => 'B', 'custom_emails' => $list('b'), 'speed' => 'h40']))->assertSessionHasNoErrors();
        [$a, $b] = EmailCampaign::orderBy('id')->get()->all();
        $this->assertSame([40, 1], [$a->per_hour, $a->per_minute]);
        $this->assertSame('h40', $a->speedKey());
        $this->assertSame('about 45 min', $a->sendingTime(30));

        EmailCampaignSender::startSending($a);
        EmailCampaignSender::startSending($b);
        EmailCampaignSender::processBatch($a->fresh(), 100); // even a big batch stops at the hourly cap
        EmailCampaignSender::processBatch($b->fresh(), 100);
        $this->assertSame(30, $a->fresh()->sent_count);
        $this->assertSame(10, $b->fresh()->sent_count); // 40 in the hour, both together
        $this->artisan('email-campaigns:process');
        $this->assertSame(10, $b->fresh()->sent_count);
        $this->assertSame('sending', $b->fresh()->status); // waits, doesn't fail

        $this->travel(61)->minutes();
        $this->artisan('email-campaigns:process'); // per_minute 1: one a minute again
        $this->assertSame(11, $b->fresh()->sent_count);
        $this->get(route('admin.email-campaigns.show', $b))->assertOk()->assertSee('40 / hour');
    }

    private function campaignAccountOn(array $extra = []): void
    {
        Setting::setMany(array_merge([
            'campaign_smtp_enabled' => '1', 'campaign_smtp_provider' => 'brevo', 'campaign_smtp_host' => 'smtp-relay.brevo.com',
            'campaign_smtp_port' => '587', 'campaign_smtp_encryption' => 'tls', 'campaign_smtp_username' => 'x@smtp-brevo.com',
        ], $extra), 'email');
        config(['mail.mailers.campaign' => ['transport' => 'array']]); // stands in for Brevo's SMTP
    }

    /** @return Collection<int, \Symfony\Component\Mime\Email> */
    private function sentThroughAccount(): Collection
    {
        return collect(app('mail.manager')->mailer('campaign')->getSymfonyTransport()->messages())->map(fn ($m) => $m->getOriginalMessage());
    }

    public function test_the_sending_account_is_saved_with_the_password_encrypted(): void
    {
        $this->actingAs($this->admin)->get(route('admin.email-campaigns.account'))->assertOk()->assertSee('Set up Brevo');

        $this->post(route('admin.email-campaigns.account.save'), [
            'enabled' => '1', 'provider' => 'brevo', 'host' => 'smtp-relay.brevo.com', 'port' => 587, 'encryption' => 'tls',
            'username' => 'x@smtp-brevo.com', 'password' => 'xsmtpsib-secret', 'daily' => 300,
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertSame('xsmtpsib-secret', setting('campaign_smtp_password'));
        $this->assertStringStartsWith('enc:', \Illuminate\Support\Facades\DB::table('settings')->where('key', 'campaign_smtp_password')->value('value'));
        $this->assertSame(300, \App\Services\EmailCampaigns\CampaignMailer::dailyCap());

        // an empty password box keeps the saved key
        $this->post(route('admin.email-campaigns.account.save'), ['enabled' => '1', 'provider' => 'brevo', 'host' => 'smtp-relay.brevo.com', 'port' => 587, 'encryption' => 'tls', 'password' => '']);
        $this->assertSame('xsmtpsib-secret', setting('campaign_smtp_password'));
        $this->get(route('admin.email-campaigns.account'))->assertOk()->assertDontSee('xsmtpsib-secret');

        config(['mail.mailers.campaign' => ['transport' => 'array']]);
        $this->postJson(route('admin.email-campaigns.account.test'), ['to' => 'me@example.com'])->assertOk()->assertJson(['ok' => true]);
        $this->assertCount(1, $this->sentThroughAccount());

        $this->post(route('admin.email-campaigns.account.save'), ['provider' => 'brevo', 'host' => '', 'port' => 587, 'encryption' => 'tls'])->assertSessionHasNoErrors();
        $this->assertFalse(\App\Services\EmailCampaigns\CampaignMailer::enabled());
    }

    public function test_campaigns_go_through_the_account_and_wait_at_its_daily_limit(): void
    {
        $this->campaignAccountOn(['campaign_smtp_daily' => '3']);
        $emails = collect(range(1, 5))->map(fn ($i) => "p{$i}@example.com")->implode("\n");
        $campaign = EmailCampaign::create(['name' => 'T', 'subject' => 'S', 'content' => '<p>x</p>', 'recipient_type' => 'custom', 'custom_emails' => $emails, 'per_minute' => 60, 'status' => 'draft']);

        EmailCampaignSender::startSending($campaign);
        EmailCampaignSender::processBatch($campaign->fresh());
        $this->assertSame(3, $campaign->fresh()->sent_count);
        $this->assertCount(3, $this->sentThroughAccount());
        $this->assertCount(0, $this->sentEmails()); // order-mail SMTP untouched

        $pace = EmailCampaignSender::pace($campaign->fresh());
        $this->assertSame('day', $pace['waiting_for']);
        $this->assertSame(0, $pace['allowed']);
        $this->assertTrue($pace['next_at']->gt(now()->addHours(23)));

        $checks = collect(\App\Services\EmailCampaigns\Deliverability::check('offers@example.com'))->keyBy('key');
        $this->assertSame('Campaign sending account', $checks['mailer']['label']);
        $this->assertArrayNotHasKey('aligned', $checks->all()); // a Brevo login never matches the From domain

        $this->travel(25)->hours();
        EmailCampaignSender::processBatch($campaign->fresh());
        $this->assertSame('sent', $campaign->fresh()->status);
    }

    public function test_the_live_panel_gets_progress_timing_feed_and_providers(): void
    {
        $emails = "a1@gmail.com\na2@gmail.com\nb@yahoo.com\nc@bad.invalid\nd1@gmail.com\nd2@gmail.com";
        $campaign = EmailCampaign::create(['name' => 'Live', 'subject' => 'S', 'content' => '<p>x</p>', 'recipient_type' => 'custom', 'custom_emails' => $emails, 'per_minute' => 1, 'per_hour' => 40, 'status' => 'draft']);
        EmailCampaignSender::startSending($campaign);
        EmailCampaignSender::processBatch($campaign->fresh(), 4);

        $json = $this->actingAs($this->admin)->getJson(route('admin.email-campaigns.stats', $campaign))->assertOk()->json();
        $this->assertSame(['sending', 6, 3, 1, 2], [$json['status'], $json['recipients'], $json['sent'], $json['failed'], $json['waiting']]);
        $this->assertSame([3, 40], [$json['hour_used'], $json['hour_cap']]);
        $this->assertGreaterThan($json['now'], $json['next_at']);
        $this->assertNotNull($json['finish_label']);
        $this->assertCount(4, $json['recent']);
        $this->assertCount(12, $json['timeline']);
        $this->assertSame(3, $json['timeline'][11]);
        $this->assertSame(['domain' => 'gmail.com', 'total' => 4, 'sent' => 2, 'failed' => 0, 'opened' => 0], $json['domains'][0]);

        $this->get(route('admin.email-campaigns.show', $campaign))->assertOk()
            ->assertSee('Sending live')->assertSee('Inbox safety')->assertSee('campaignLive', false);
    }

    public function test_rows_left_by_a_crashed_batch_are_sent_later_and_the_campaign_finishes(): void
    {
        $campaign = EmailCampaign::create(['name' => 'T', 'subject' => 'S', 'content' => '<p>x</p>', 'recipient_type' => 'custom', 'custom_emails' => "a@example.com\nb@example.com", 'per_minute' => 60, 'status' => 'draft']);
        EmailCampaignSender::startSending($campaign);
        // the batch claimed both rows, then the database went away before it sent anything
        EmailCampaignLog::query()->update(['status' => 'sending']);

        $this->travel(3)->minutes();
        $this->artisan('email-campaigns:process');
        $this->assertSame(0, $campaign->fresh()->sent_count); // still within a slow batch's time: left alone

        $this->travel(10)->minutes();
        $this->artisan('email-campaigns:process');
        $this->assertSame(2, $campaign->fresh()->sent_count);
        $this->assertSame('sent', $campaign->fresh()->status);
    }

    public function test_pasted_bounces_are_suppressed_and_shown_on_the_report(): void
    {
        $campaign = EmailCampaign::create(['name' => 'T', 'subject' => 'S', 'content' => '<p>x</p>', 'recipient_type' => 'custom', 'custom_emails' => "a@example.com\nb@example.com", 'status' => 'draft']);
        EmailCampaignSender::startSending($campaign);
        EmailCampaignSender::processBatch($campaign->fresh());

        $this->actingAs($this->admin)->post(route('admin.email-campaigns.suppressions.store'), ['emails' => 'B@example.com', 'reason' => 'bounced'])
            ->assertSessionHas('success');
        $campaign->refresh();
        $this->assertSame(1, $campaign->sent_count);
        $this->assertSame(1, $campaign->failed_count);
        $this->assertSame('failed', EmailCampaignLog::where('email', 'b@example.com')->value('status'));
        $this->get(route('admin.email-campaigns.show', $campaign))->assertOk()->assertSee('Bounced: reported after sending');

        $row = EmailSuppression::sole();
        $this->delete(route('admin.email-campaigns.suppressions.destroy', $row))->assertSessionHas('success');
        $this->assertSame(0, EmailSuppression::count());
    }

    public function test_a_wrong_app_url_is_corrected_inside_emails(): void
    {
        // the live .env still says http://localhost; the admin panel was last opened on https://shop.example
        config(['app.url' => 'http://localhost', 'filesystems.disks.public.url' => 'http://localhost/storage']);
        \Illuminate\Support\Facades\URL::forceRootUrl('http://localhost');
        \Illuminate\Support\Facades\Cache::forever('email_site_url', 'https://shop.example');

        $html = \App\Services\EmailCampaigns\SiteUrl::fix('<img src="http://localhost/storage/a.png"><a href="http://localhost/p?x=1">x</a><a href="http://localhost.org/x">y</a>');
        $this->assertSame('<img src="https://shop.example/storage/a.png"><a href="https://shop.example/p?x=1">x</a><a href="http://localhost.org/x">y</a>', $html);

        $campaign = EmailCampaign::create(['name' => 'T', 'subject' => 'S', 'content' => '<p><a href="http://localhost/offers">Offers</a></p>', 'recipient_type' => 'custom', 'custom_emails' => 'a@example.com', 'status' => 'draft']);
        EmailCampaignSender::startSending($campaign);
        EmailCampaignSender::processBatch($campaign->fresh());
        $mail = $this->sentEmails()->sole();
        $this->assertStringNotContainsString('http://localhost', $mail->getHtmlBody());
        $this->assertStringContainsString('https://shop.example/email/c/', $mail->getHtmlBody());
        $this->assertStringContainsString('https://shop.example/email/u/', $mail->getHeaders()->get('List-Unsubscribe')->getBodyAsString());

        $checks = collect(\App\Services\EmailCampaigns\Deliverability::check('hello@example.com'))->keyBy('key');
        $this->assertFalse($checks['site']['ok']);
        $this->assertStringContainsString('APP_URL=https://shop.example', $checks['site']['detail']);
    }

    public function test_a_webp_logo_gets_a_png_copy_for_emails(): void
    {
        if (!function_exists('imagewebp')) {
            $this->markTestSkipped('GD without WebP');
        }
        \Illuminate\Support\Facades\Storage::fake('public');
        $im = imagecreatetruecolor(400, 100);
        ob_start(); imagewebp($im); \Illuminate\Support\Facades\Storage::disk('public')->put('settings/logo.webp', ob_get_clean());
        Setting::set('site_logo', 'settings/logo.webp');

        $url = \App\Services\EmailCampaigns\SiteUrl::logo();
        $this->assertStringEndsWith('.png', $url);
        $this->assertStringContainsString('/storage/email-logo/', $url);
        $this->assertStringContainsString($url, wrap_branded_email('<p>x</p>'));
        [$w, $h] = getimagesizefromstring(\Illuminate\Support\Facades\Storage::disk('public')->get(preg_replace('#^.*/storage/#', '', $url)));
        $this->assertSame([400, 100], [$w, $h]); // never enlarged

        Setting::set('site_logo', 'settings/logo.svg');
        \Illuminate\Support\Facades\Storage::disk('public')->put('settings/logo.svg', '<svg/>');
        $this->assertNull(\App\Services\EmailCampaigns\SiteUrl::logo()); // shop name is printed instead
    }

    public function test_duplicate_makes_an_editable_copy(): void
    {
        $this->actingAs($this->admin)->post(route('admin.email-campaigns.store'), $this->payload());
        $campaign = EmailCampaign::first();
        $campaign->update(['status' => 'sent', 'sent_count' => 5]);

        $this->post(route('admin.email-campaigns.duplicate', $campaign))->assertRedirect();
        $copy = EmailCampaign::latest('id')->first();
        $this->assertNotSame($campaign->id, $copy->id);
        $this->assertSame('draft', $copy->status);
        $this->assertSame(0, $copy->sent_count);
        $this->assertSame($campaign->design, $copy->design);
    }
}
