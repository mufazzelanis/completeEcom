<?php

namespace App\Support;

use App\Models\BlogPost;
use App\Models\LandingPage;
use App\Models\Product;
use App\Models\ProductView;
use App\Services\ActivityLogger;
use App\Services\Facebook\ConversionsApi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

/**
 * Side effects of viewing a page (view counters, activity log, recently-viewed history,
 * Meta CAPI ViewContent) — recorded only when a person actually sees the page.
 *
 * Turbo prefetches a link's page as soon as the mouse rests on it (X-Sec-Purpose: prefetch),
 * and the visitor may never click. For such a request record() returns a short-lived token
 * instead; the page posts it back (partials/page-view-beacon) the moment it's displayed, and
 * consume() runs the same side effects then — with the original URL and referrer.
 */
class PageView
{
    private const TOKEN_TTL = 900; // seconds a prefetched page can wait to be shown

    public static function isPrefetch(?Request $request = null): bool
    {
        $request ??= request();
        $purpose = strtolower((string) ($request->header('X-Sec-Purpose') ?? $request->header('Sec-Purpose') ?? $request->header('Purpose')));

        return str_contains($purpose, 'prefetch');
    }

    /**
     * PageView, browser + server, with one shared event id (Meta dedupes the pair): sends the server's
     * half after the response and returns the id for <body data-pv>; null while the pixel is off.
     */
    public static function metaPageView(): ?string
    {
        $pixelId = setting('facebook_pixel_id', '');
        if (! $pixelId || setting('facebook_pixel_enabled', '1') != '1') {
            return null;
        }
        $id = (string) \Illuminate\Support\Str::uuid();
        $request = request();
        if (! self::isPrefetch($request)) {
            $user = auth()->user();
            $fields = $user ? ['name' => $user->name, 'email' => $user->email, 'phone' => $user->phone] : [];
            $url = $request->fullUrl();
            after_response(fn () => ConversionsApi::track('PageView', $id, [], $fields, $request, $url));
        }

        return $id;
    }

    /** Records the view now, or returns the beacon token when this render is only a prefetch. */
    public static function record(string $type, int $id, array $data = []): ?string
    {
        $request = request();
        $data += ['url' => $request->fullUrl(), 'ref' => $request->header('referer')];

        if (!self::isPrefetch($request)) {
            self::run($type, $id, $data, live: true);

            return null;
        }

        return Crypt::encryptString(json_encode(['t' => $type, 'id' => $id, 'd' => $data, 'at' => time()]));
    }

    /** Beacon side: validates the token (once only — a Back-button re-render posts it again). */
    public static function consume(string $token): bool
    {
        try {
            $p = json_decode(Crypt::decryptString($token), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return false;
        }
        if (!is_array($p) || time() - (int) ($p['at'] ?? 0) > self::TOKEN_TTL) {
            return false;
        }
        if (!Cache::add('pv:' . md5($token), 1, self::TOKEN_TTL)) {
            return false;
        }

        self::run((string) $p['t'], (int) $p['id'], (array) $p['d'], live: false);

        return true;
    }

    private static function run(string $type, int $id, array $data, bool $live): void
    {
        $url = $live ? null : ($data['url'] ?? null);
        $ref = $data['ref'] ?? null;

        match ($type) {
            'product' => self::product($id, $data, $url, $ref),
            // toBase(): a view isn't an edit — leave updated_at (the sitemap's <lastmod>) alone
            // crawlers / scripted clients don't add to a post's public "N views"
            'blog'    => \App\Models\ActivityLog::automationSignal(request()) === null
                ? BlogPost::whereKey($id)->toBase()->increment('views') : null,
            'landing' => self::landing($id, $data, $url),
            default   => null,
        };
    }

    /**
     * Previously just the view counter — the client-side fbq('track','ViewContent') on a
     * landing page (layouts/landing.blade.php) had no server-side counterpart at all, unlike
     * the product-page equivalent just above, so an ad-blocked/ITP-affected visitor's
     * ViewContent was invisible to Meta entirely for this page type.
     */
    private static function landing(int $id, array $data, ?string $url): void
    {
        LandingPage::whereKey($id)->toBase()->increment('views_count');

        if (empty($data['event'])) {
            return;
        }
        $landingPage = LandingPage::find($id);
        if (!$landingPage) {
            return;
        }

        after_response(function () use ($landingPage, $data, $url) {
            ConversionsApi::track(
                eventName: 'ViewContent',
                eventId: (string) $data['event'],
                customData: [
                    'content_ids'  => [$landingPage->product_id ? (string) $landingPage->product_id : $landingPage->slug],
                    'content_type' => 'product',
                    'content_name' => $landingPage->title,
                    'value'        => (float) ($landingPage->effective_price ?? 0),
                    'currency'     => setting('currency_code', 'BDT'),
                ],
                eventSourceUrl: $url,
                pixelIdOverride: $landingPage->fb_pixel_id ?: null,
                accessTokenOverride: $landingPage->fb_capi_access_token ?: null,
                landingPageId: $landingPage->id,
                testEventCodeOverride: $landingPage->fb_capi_test_event_code ?: null,
            );
        });
    }

    private static function product(int $id, array $data, ?string $url, ?string $ref): void
    {
        $product = Product::with('category', 'activeFlashSaleProduct')->find($id);
        if (!$product) {
            return;
        }

        // not $product->increment(): that also bumps updated_at, so every visit (bots included)
        // made the sitemap claim ~2,300 products changed today and Google learns to ignore <lastmod>
        $userId = auth()->id();
        $sessionId = session()->getId();

        // after the response: the visitor never waits on these writes / the CAPI dispatch
        after_response(function () use ($product, $data, $url, $ref, $userId, $sessionId) {
            // here too: the hourly Trending update locks product rows for a moment
            Product::whereKey($product->id)->toBase()->increment('views');
            ActivityLogger::log('product.view', "Viewed product: {$product->name}", $product, [], $url, $ref);
            // Per-visitor history behind the homepage personalized section
            ProductView::record($product->id, $userId, $sessionId);

            if (!empty($data['event'])) {
                // eventID shared with the page's fbq('track', 'ViewContent') so Meta dedupes the pair
                $user = auth()->user();
                ConversionsApi::track(
                    eventName: 'ViewContent',
                    eventId: (string) $data['event'],
                    customData: [
                        'content_ids'      => [(string) $product->id], // raw product ID, same as the pixel
                        'content_type'     => 'product',
                        'content_name'     => $product->name,
                        'content_category' => $product->category->name ?? null,
                        'value'            => (float) $product->final_price,
                        'currency'         => setting('currency_code', 'BDT'),
                    ],
                    rawUserFields: $user ? ['name' => $user->name, 'email' => $user->email, 'phone' => $user->phone] : [],
                    eventSourceUrl: $url,
                );
            }
        });
    }
}
