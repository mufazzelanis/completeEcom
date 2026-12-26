<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public const PRIVATE_PAGES = [
        'admin', 'admin/*', 'seller', 'seller/*', 'cart', 'cart/*', 'checkout', 'checkout/*', 'wishlist',
        'account', 'account/*', 'profile', 'orders', 'orders/*', 'track-order', 'track-order/*',
        'login', 'register', 'forgot-password', 'reset-password/*', 'verify-email', 'verify-email/*',
        'two-factor-challenge', 'confirm-password', 'auth/*', 'r/*', 'email/*', 'newsletter/*',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $response instanceof Response) {
            return $response;
        }

        // Per-customer and utility pages: never in Google. A header rather than a meta tag, so
        // it also covers redirects (/checkout with an empty cart → /cart) and non-HTML responses.
        if ($request->is(self::PRIVATE_PAGES) && !$response->headers->has('X-Robots-Tag')) {
            $response->headers->set('X-Robots-Tag', 'noindex, follow');
        }

        // No need to tell the world the exact PHP version.
        header_remove('X-Powered-By');

        // Clickjacking protection — this app is never meant to be framed by another site.
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        // Stops browsers guessing/executing a response as a different content type than declared.
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        // Limits how much of this site's URL leaks to external links the user clicks.
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        // Legacy header, harmless to keep for older browsers alongside CSP frame-ancestors.
        $response->headers->set('X-XSS-Protection', '0');

        // A PDF has no scripts to restrict, and the policy's object-src 'none' stops Chrome's
        // built-in viewer from showing it inline (Custom Invoices' preview / Print)
        if (str_starts_with((string) $response->headers->get('Content-Type'), 'application/pdf')) {
            return $response;
        }

        // 'unsafe-inline'/'unsafe-eval' on script-src are required by this stack (Tailwind's
        // CDN build injects styles at runtime, Alpine.js evaluates x-data/x-on expressions via
        // `new Function()`, and most pages carry inline <script> blocks rather than external
        // files) — a stricter nonce-based policy would need those rewritten across every view.
        // Even so, restricting *which domains* can be loaded at all is meaningful defense in
        // depth against injected third-party script/frame/object sources.
        // `npm run dev`: pages load CSS/JS from the Vite dev server (http://[::1]:5173 or similar)
        // and its live-reload socket. Without these the browser refused them and every page showed
        // unstyled. Only while public/hot exists, which never happens in production.
        $vite = $this->viteDevOrigin();
        $viteSrc = $vite ? " {$vite}" : '';
        $viteConnect = $vite ? ' ' . $vite . ' ' . preg_replace('#^http#', 'ws', $vite) : '';

        $response->headers->set('Content-Security-Policy', implode('; ', [
            "default-src 'self'",
            // googleads.g.doubleclick.net added for Google Ads conversion tracking
            // (resources/views/admin/settings/google_ads.blade.php) — once a Google
            // Ads Conversion ID is configured, gtag.js itself loads a remarketing
            // script from this domain; without it here that load is silently blocked.
            // pagead2.googlesyndication.com (AdSense) and the Adsterra domains were
            // missing entirely — every adsbygoogle.js and Adsterra invoke.js load was
            // being silently blocked by this exact policy on every single page, which
            // is the actual reason zero ad impressions were ever recorded (found via a
            // real-browser console-error audit, not something curl/view-source shows).
            // Adsterra serves invoke.js from a different numbered subdomain per zone
            // (e.g. pl31360937.profitableratecpmnetwork.com), hence the wildcard.
            // *.adtrafficquality.google added alongside connect-src's entry for the same
            // domain (see below) — AdSense's SODAR anti-fraud check loads an actual script
            // (ep2.adtrafficquality.google/sodar/sodar2.js) in addition to the beacon ping.
            // www.clarity.ms / *.clarity.ms: Microsoft Clarity (Settings → Google Analytics & Ads).
            // static.cloudflareinsights.com: Cloudflare Web Analytics, which Cloudflare injects
            // into every page itself now that the site is behind it (it reports to connect-src https:).
            // With Google Tag Manager switched on, any HTTPS script source is allowed: tags
            // added in the GTM container (TikTok, LinkedIn, Hotjar…) load from whatever domain
            // that vendor uses, and an allowlist here would silently block each new one.
            "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://cdn.tailwindcss.com https://cdn.jsdelivr.net https://www.googletagmanager.com https://www.google.com https://www.gstatic.com https://connect.facebook.net https://googleads.g.doubleclick.net https://pagead2.googlesyndication.com https://*.googlesyndication.com https://*.profitableratecpmnetwork.com https://*.highrevenueformat.com https://*.adtrafficquality.google https://www.clarity.ms https://*.clarity.ms https://static.cloudflareinsights.com"
                . ($this->tagManagerOn() ? ' https:' : '') . $viteSrc,
            "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://fonts.googleapis.com" . $viteSrc,
            // cdn.jsdelivr.net added for the Summernote editor's bundled icon font
            // (resources/views/partials/rich-editor.blade.php) — same CDN already
            // trusted on script-src/style-src above.
            "font-src 'self' data: https://fonts.gstatic.com https://cdn.jsdelivr.net" . $viteSrc,
            "img-src 'self' data: blob: https:",
            // Ad-tech networks (Adsterra confirmed, likely AdSense too) serve the actual
            // ad creative/tracking pixels from throwaway, constantly-rotating domain names
            // (e.g. kettledroopingcontinuation.com, protrafficinspector.com — neither is
            // Adsterra's own domain, and neither existed in any prior check) specifically to
            // survive ad-blocklists. Naming each one here is a losing game — a new domain
            // shows up the next time an ad rotates. Opened to any HTTPS origin instead, the
            // same way img-src below already is, since an ad's creative/beacon can
            // legitimately come from anywhere. script-src stays a fixed allowlist (the one
            // directive that actually matters for XSS defense) — this only affects where an
            // already-trusted script (loaded from a domain named above) is allowed to fetch
            // from or open an iframe to.
            "connect-src 'self' https:" . $viteConnect,
            // www.youtube.com added for landing page video embeds (how-it-works video,
            // testimonial videos — see embed_video_url() in app/Helpers.php, which always
            // rewrites whatever URL the admin pastes to a youtube.com/embed/... iframe src).
            // Opened to any HTTPS origin for the same rotating-ad-domain reason as
            // connect-src above — the 'iframe' format ads render their actual creative in an
            // iframe from a different domain every time, not a fixed one.
            "frame-src 'self' https:",
            "object-src 'none'",
            "base-uri 'self'",
            "frame-ancestors 'self'",
        ]));

        // Keeps this tab's window separate from pages it opens/was opened by (blocks tab-nabbing),
        // while popups we open ourselves (Facebook/Google sign-in, share windows) still work.
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin-allow-popups');

        // HSTS: browsers stop trying plain http. Sent whenever the site is already being served
        // over HTTPS (it always is behind Cloudflare), not only when "Force HTTPS" is ticked —
        // subdomains are only included when the admin has opted in with that setting.
        if (! app()->environment('local', 'testing')) {
            if (setting('force_https', '0') === '1') {
                $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
            } elseif ($request->isSecure()) {
                $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
            }
        }

        return $response;
    }

    /** The running Vite dev server's origin (from public/hot), in local only; null otherwise. */
    private function viteDevOrigin(): ?string
    {
        if (! app()->environment('local')) {
            return null;
        }
        $hot = public_path('hot');
        if (! is_file($hot)) {
            return null;
        }
        $p = parse_url(trim((string) @file_get_contents($hot)));
        if (empty($p['scheme']) || empty($p['host'])) {
            return null;
        }
        $host = str_contains($p['host'], ':') && ! str_starts_with($p['host'], '[') ? '[' . $p['host'] . ']' : $p['host'];

        return $p['scheme'] . '://' . $host . (isset($p['port']) ? ':' . $p['port'] : '');
    }

    /** Google Tag Manager is switched on with an ID (Settings → Google Analytics & Ads). */
    private function tagManagerOn(): bool
    {
        try {
            return setting('google_tag_manager_enabled', '1') === '1' && trim((string) setting('google_tag_manager_id', '')) !== '';
        } catch (\Throwable) {
            return false;
        }
    }
}
