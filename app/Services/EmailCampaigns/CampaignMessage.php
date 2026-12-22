<?php

namespace App\Services\EmailCampaigns;

use App\Models\EmailCampaign;

/**
 * One campaign email for one person: the designed body with their name filled in, every link
 * routed through the click tracker, an open pixel, the branded layout with an unsubscribe line,
 * and a plain-text twin (mail without one scores worse with spam filters).
 */
class CampaignMessage
{
    private ?string $body = null;

    public function __construct(private readonly EmailCampaign $campaign)
    {
    }

    /** The designed (or hand-written) body before personalization — built once per batch. */
    public function body(): string
    {
        if ($this->body !== null) {
            return $this->body;
        }
        $design = $this->campaign->design;

        return $this->body = is_array($design) && $design !== []
            ? (new EmailDesign())->render($design)
            : (string) $this->campaign->content;
    }

    /**
     * @param string $token the recipient's tracking token ('preview' / 'test' = no real recipient)
     * @return array{html: string, text: string, unsubscribe: string}
     */
    public function build(string $email, ?string $name, string $token, bool $track = true): array
    {
        // SiteUrl::fix — pictures, logo and links on the real https address even if APP_URL is wrong
        $html = SiteUrl::fix(self::personalize($this->body(), $email, $name));
        $unsubscribe = SiteUrl::fix(route('email.campaign.unsubscribe', $token));

        if ($track) {
            $html = self::trackLinks($html, $token);
            $html .= '<img src="' . e(route('email.open', $token)) . '" width="1" height="1" alt="" style="display:block; width:1px; height:1px; border:0; opacity:0;">';
        }

        $footer = 'You\'re receiving this because you shop with or subscribed to ' . e(setting('site_name', config('app.name'))) . '. '
            . '<a href="' . e($unsubscribe) . '" style="color:#6b7280; text-decoration:underline;">Unsubscribe</a>';
        $full = SiteUrl::fix(wrap_branded_email($html, $footer, $this->campaign->preheader ? self::personalize($this->campaign->preheader, $email, $name, false) : null));

        return ['html' => $full, 'text' => self::plainText($html) . "\n\n—\nUnsubscribe: " . $unsubscribe, 'unsubscribe' => $unsubscribe];
    }

    public function subject(string $email, ?string $name): string
    {
        return self::personalize($this->campaign->subject, $email, $name, false);
    }

    /** {{name}}, {{first_name}}, {{email}} (and the old {{ $name }} / {{ $email }} spelling). */
    public static function personalize(string $text, string $email, ?string $name, bool $html = true): string
    {
        $name = trim((string) $name);
        $first = $name !== '' ? explode(' ', $name)[0] : '';
        $esc = fn ($v) => $html ? e($v) : $v;

        return preg_replace_callback('/\{\{\s*\$?(first_name|name|email)\s*\}\}/i', fn ($m) => $esc(match (strtolower($m[1])) {
            'first_name' => $first !== '' ? $first : 'there',
            'name'       => $name !== '' ? $name : 'there',
            'email'      => $email,
        }), $text);
    }

    /** Every http(s) link → our click tracker, which counts it and forwards to the real address. */
    public static function trackLinks(string $html, string $token): string
    {
        return preg_replace_callback('/href="(https?:\/\/[^"]+)"/i', function ($m) use ($token) {
            $url = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5);
            if (str_contains($url, '/email/u/')) {
                return $m[0]; // the unsubscribe link stays direct
            }

            return 'href="' . e(self::clickUrl($token, $url)) . '"';
        }, $html);
    }

    public static function clickUrl(string $token, string $url): string
    {
        return route('email.click', ['token' => $token, 'sig' => self::sign($token, $url)]) . '?u=' . rtrim(strtr(base64_encode($url), '+/', '-_'), '=');
    }

    /** So the tracker only ever forwards to links that were really in our email (no open redirect). */
    public static function sign(string $token, string $url): string
    {
        return substr(hash_hmac('sha256', $token . '|' . $url, (string) config('app.key')), 0, 20);
    }

    /** Which kind of link was clicked, for the "what worked" table. */
    public static function label(string $url): string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return match (true) {
            in_array($host, ['wa.me', 'api.whatsapp.com', 'whatsapp.com', 'www.whatsapp.com'], true) => 'whatsapp',
            str_contains((string) parse_url($url, PHP_URL_PATH), '/products/') => 'product',
            default => 'link',
        };
    }

    /** A readable text version of the HTML body: links kept as "text (url)". */
    public static function plainText(string $html): string
    {
        $text = preg_replace('/<(style|script)\b[^>]*>.*?<\/\1>/is', '', $html);
        $text = preg_replace_callback('/<a\b[^>]*href="([^"]+)"[^>]*>(.*?)<\/a>/is', function ($m) {
            $label = trim(strip_tags($m[2]));
            $url = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5);

            return $label !== '' && $label !== $url ? $label . ' (' . $url . ')' : $url;
        }, $text);
        $text = preg_replace('/<br\s*\/?>/i', "\n", $text);
        $text = preg_replace('/<\/(p|div|h[1-6]|tr|table|li)>/i', "\n\n", $text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5);
        $text = preg_replace("/[ \t\x{00A0}]+/u", ' ', $text);
        $text = preg_replace("/\n[ \t]+/", "\n", $text);

        return trim(preg_replace("/\n{3,}/", "\n\n", $text));
    }
}
