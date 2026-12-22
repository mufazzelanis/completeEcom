<?php

namespace App\Services\EmailCampaigns;

use Illuminate\Support\Facades\Cache;

/**
 * "Will my campaign land in the inbox?" — checks what decides that and that we can see from
 * here: a real mail server is configured, and the From domain publishes SPF, DKIM and DMARC
 * (since 2024 Gmail and Yahoo reject or spam-folder bulk mail without them).
 */
class Deliverability
{
    /** Selectors the common hosts use for DKIM (cPanel/Hostinger/Google/Microsoft/Zoho/Brevo/SES…). */
    private const DKIM_SELECTORS = ['default', 'google', 'selector1', 'selector2', 'mail', 'dkim', 'k1', 's1', 's2', 'hostingermail1', 'hostingermail2', 'zmail', 'brevo1', 'mailjet', 'smtp', 'x'];

    /** @return array<int, array{key: string, label: string, ok: bool|null, detail: string}> */
    public static function check(?string $fromEmail, bool $fresh = false): array
    {
        $fromEmail = strtolower(trim((string) ($fromEmail ?: config('mail.from.address'))));
        $domain = str_contains($fromEmail, '@') ? substr(strrchr($fromEmail, '@'), 1) : '';
        $mailer = (string) config('mail.default');
        $checks = [];

        if (CampaignMailer::enabled()) {
            // campaigns use their own account: its login never matches the From domain (Brevo: …@smtp-brevo.com),
            // what counts is that the provider signs mail for your domain (its DKIM records)
            $checks[] = ['key' => 'mailer', 'label' => 'Campaign sending account', 'ok' => true,
                'detail' => 'Campaigns go through ' . CampaignMailer::label() . '. Order and OTP emails stay on your main email.'];
            $selectors = CampaignMailer::PROVIDERS[CampaignMailer::provider()]['dkim'];
            if ($domain !== '' && $selectors) {
                $found = Cache::remember('deliverability:pdkim:' . $domain, now()->addMinutes(10), fn () => collect($selectors)
                    ->first(fn ($s) => @checkdnsrr($s . '._domainkey.' . $domain, 'TXT') || @checkdnsrr($s . '._domainkey.' . $domain, 'CNAME')));
                $checks[] = ['key' => 'pdkim', 'label' => 'Provider signs for ' . $domain, 'ok' => (bool) $found,
                    'detail' => $found ? 'DKIM record "' . $found . '._domainkey" found.' : 'Add the DKIM records your provider shows (for Brevo: Senders, Domains & IPs → Domains → Authenticate) to your DNS, or campaign mail can land in spam.'];
            }
            $mailer = 'campaign';
        }

        $sends = $mailer === 'campaign' || !in_array($mailer, ['log', 'array'], true);
        if ($mailer !== 'campaign') {
            $checks[] = ['key' => 'mailer', 'label' => 'A mail server is set up', 'ok' => $sends,
                'detail' => $sends ? 'Sending through ' . strtoupper($mailer) . ($mailer === 'smtp' ? ' (' . config('mail.mailers.smtp.host') . ')' : '') . '.'
                    : 'The mail driver is "' . $mailer . '" — emails are only written to a log, nobody receives them. Set SMTP in Settings → Email.'];
        }

        $urlProblem = SiteUrl::appUrlProblem();
        $checks[] = ['key' => 'site', 'label' => 'Shop address (APP_URL)', 'ok' => $urlProblem === null,
            'detail' => $urlProblem ?? 'Logo, pictures and links in the email point to ' . SiteUrl::base() . '.'];

        if ($mailer === 'smtp') {
            $user = strtolower((string) config('mail.mailers.smtp.username'));
            $userDomain = str_contains($user, '@') ? substr(strrchr($user, '@'), 1) : null;
            $aligned = !$userDomain || $userDomain === $domain;
            $checks[] = ['key' => 'aligned', 'label' => 'From address matches the mail account', 'ok' => $aligned,
                'detail' => $aligned ? 'Mail goes out from the same domain it is sent through.'
                    : 'You log in to SMTP as ' . $user . ' but send as ' . $fromEmail . '. Many servers rewrite or reject that — use an address of ' . $userDomain . ', or SMTP for ' . $domain . '.'];
            if (in_array($domain, ['gmail.com', 'yahoo.com', 'hotmail.com', 'outlook.com'], true)) {
                $checks[] = ['key' => 'free', 'label' => 'Sending from your own domain', 'ok' => false,
                    'detail' => 'A free ' . $domain . ' address can send only ~500 emails a day and bulk mail from it is often spam-foldered. Use an address on your own domain (e.g. offers@' . parse_url(config('app.url'), PHP_URL_HOST) . ').'];
            }
        }

        if ($domain === '') {
            return $checks;
        }

        $dns = Cache::remember('deliverability:' . $domain, now()->addMinutes(10), fn () => self::dns($domain));
        if ($fresh) {
            Cache::put('deliverability:' . $domain, $dns = self::dns($domain), now()->addMinutes(10));
        }

        $checks[] = ['key' => 'mx', 'label' => 'Domain can receive replies (MX)', 'ok' => $dns['mx'],
            'detail' => $dns['mx'] ? $domain . ' has a mail server, so replies and bounces come back to you.' : $domain . ' has no MX record — replies and bounce reports are lost.'];
        $checks[] = ['key' => 'spf', 'label' => 'SPF record', 'ok' => $dns['spf'] !== null,
            'detail' => $dns['spf'] ? $dns['spf'] : 'Missing. Ask your host for the SPF TXT record for ' . $domain . ' (looks like: v=spf1 include:… ~all) and add it in your DNS.'];
        $checks[] = ['key' => 'dkim', 'label' => 'DKIM signature', 'ok' => $dns['dkim'] ? true : null,
            'detail' => $dns['dkim'] ? 'Found (selector "' . $dns['dkim'] . '").' : 'Not found under the usual names. Turn on DKIM in your email host (cPanel → Email Deliverability, Google Workspace, Zoho…) and add the TXT record it gives you. If your host uses an unusual selector it may already be fine.'];
        $checks[] = ['key' => 'dmarc', 'label' => 'DMARC policy', 'ok' => $dns['dmarc'] !== null,
            'detail' => $dns['dmarc'] ? $dns['dmarc'] : 'Missing. Add a TXT record named _dmarc.' . $domain . ' with: v=DMARC1; p=none; rua=mailto:' . $fromEmail];

        return $checks;
    }

    /** A 0–100 summary for the badge. */
    public static function score(array $checks): int
    {
        $weights = ['mailer' => 30, 'aligned' => 10, 'free' => 10, 'mx' => 5, 'spf' => 20, 'dkim' => 15, 'dmarc' => 10];
        $max = 0;
        $got = 0;
        foreach ($checks as $c) {
            $w = $weights[$c['key']] ?? 0;
            $max += $w;
            $got += $c['ok'] === true ? $w : ($c['ok'] === null ? $w / 2 : 0);
        }

        return $max ? (int) round($got / $max * 100) : 0;
    }

    private static function dns(string $domain): array
    {
        $txt = fn (string $host) => collect(@dns_get_record($host, DNS_TXT) ?: [])->map(fn ($r) => $r['txt'] ?? implode('', $r['entries'] ?? []));
        $spf = $txt($domain)->first(fn ($t) => stripos($t, 'v=spf1') === 0);
        $dmarc = $txt('_dmarc.' . $domain)->first(fn ($t) => stripos($t, 'v=DMARC1') === 0);
        $dkim = collect(self::DKIM_SELECTORS)->first(fn ($s) => $txt($s . '._domainkey.' . $domain)->contains(fn ($t) => stripos($t, 'p=') !== false)
            || !empty(@dns_get_record($s . '._domainkey.' . $domain, DNS_CNAME)));

        return ['mx' => (bool) @checkdnsrr($domain, 'MX'), 'spf' => $spf, 'dmarc' => $dmarc, 'dkim' => $dkim];
    }
}
