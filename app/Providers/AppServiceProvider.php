<?php

namespace App\Providers;

use App\Listeners\RecordLoginActivityListener;
use App\Listeners\RecordLogoutActivityListener;
use App\Models\Order;
use App\Models\User;
use App\Observers\CrmOrderObserver;
use App\Observers\CrmUserObserver;
use App\Observers\OrderAlertObserver;
use App\Observers\OrderObserver;
use App\Observers\TelegramOrderObserver;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // two tabs opening a page for the first time on Windows must not give one of them a 500
        if (PHP_OS_FAMILY === 'Windows') {
            $this->app->singleton('files', fn () => new \App\Support\SteadyFilesystem);
        }
        // wait-and-retry when the hosting's 30-connection MySQL limit is momentarily full
        $this->app->bind('db.connector.mysql', \App\Database\RetryingMySqlConnector::class);
    }

    /**
     * Bootstrap any application services.
     */
    /**
     * Local only: `npm run dev` leaves public/hot behind when its terminal is closed or it crashes,
     * and Laravel then keeps sending every page to a dev server that isn't there (unstyled pages).
     * If nothing answers on the hot address, use the built files in public/build instead.
     */
    private function ignoreDeadViteDevServer(): void
    {
        $hot = public_path('hot');
        if (! $this->app->environment('local') || $this->app->runningInConsole() || ! is_file($hot)) {
            return;
        }
        $p = parse_url(trim((string) @file_get_contents($hot)));
        $host = trim($p['host'] ?? '', '[]');
        $port = (int) ($p['port'] ?? 5173);
        $socket = $host !== '' ? @fsockopen($host, $port, $errno, $errstr, 0.3) : false;
        if ($socket) {
            fclose($socket);

            return;
        }
        \Illuminate\Support\Facades\Vite::useHotFile(storage_path('framework/vite-dev-server-not-running'));
    }

    public function boot(): void
    {
        // a non-numeric {id} is a 404, not a TypeError (500) in an int-typed controller argument
        \Illuminate\Support\Facades\Route::pattern('id', '[0-9]+');

        $this->ignoreDeadViteDevServer();

        // http://completeecom.localhost opens without the Windows hosts file; its pictures must not
        // point back at the .test name, which stops working whenever that file is emptied
        if ($this->app->environment('local') && ! $this->app->runningInConsole() && str_ends_with(request()->getHost(), '.localhost')) {
            config(['filesystems.disks.public.url' => request()->getSchemeAndHttpHost() . '/storage']);
        }

        // app.js (Alpine + Turbo, ~40 KB): no high-priority <link rel=modulepreload> and a
        // low-priority <script>, so on a slow phone connection the stylesheet and the hero
        // banner (the LCP image) get the bandwidth first. A module script never blocks
        // rendering, so nothing waits on it — it simply arrives a moment later.
        \Illuminate\Support\Facades\Vite::usePreloadTagAttributes(fn ($src) => str_ends_with($src, '.js') ? false : []);
        \Illuminate\Support\Facades\Vite::useScriptTagAttributes(['fetchpriority' => 'low']);

        // Build every generated URL (links, canonical tags, sitemap, redirects) from APP_URL
        // in production, never from the incoming request's path. On the live host the site
        // root internally rewrites into public/, and a request that reached Laravel as
        // /public/… made it treat "/public" as the base path — every canonical then pointed
        // at a /public/… duplicate of the whole site. (public/.htaccess also 301s those away.)
        if ($this->app->environment('production') && str_starts_with((string) config('app.url'), 'https://')) {
            \Illuminate\Support\Facades\URL::forceRootUrl(config('app.url'));
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }

        // Any change to something the homepage caches orphans all of its cached blocks at once
        // (HomeController reads keys under this version) — so admin edits, new reviews, stock
        // changes on product save, etc. appear on the next page view, not after the TTL.
        // (also the storefront header/footer data — see App\Support\StorefrontCache)
        $bumpHomeCache = fn () => \App\Support\StorefrontCache::bump();
        foreach ([
            \App\Models\Category::class, \App\Models\Brand::class, \App\Models\Tag::class,
            \App\Models\Banner::class, \App\Models\HomeSection::class, \App\Models\Review::class,
            \App\Models\Page::class, \App\Models\PaymentMethod::class, \App\Models\PromoPopup::class,
        ] as $model) {
            $model::saved($bumpHomeCache);
            $model::deleted($bumpHomeCache);
        }
        // shown on product pages and listings too. created/updated rather than saved: a variant's stock and a
        // flash sale's sold count change through increment()/decrement(), which fire only `updated`
        foreach ([
            \App\Models\FlashSale::class, \App\Models\FlashSaleProduct::class, \App\Models\ProductImage::class,
            \App\Models\ProductFaq::class, \App\Models\ProductSpec::class, \App\Models\ProductColor::class, \App\Models\ProductSize::class,
            \App\Models\ProductVariantCombination::class, \App\Models\ProductRecommendation::class, \App\Models\BundleItem::class,
            \App\Models\Language::class, \App\Models\Translation::class, \App\Models\Vendor::class,
        ] as $model) {
            // t() writes a text's row itself the first time it is shown: nothing on the page changes by that
            if ($model !== \App\Models\Translation::class) {
                $model::created($bumpHomeCache);
            }
            $model::updated($bumpHomeCache);
            $model::deleted($bumpHomeCache);
        }
        // $product->decrement('stock') (orders, stock adjustments, returns) fires only
        // `updated`, not `saved` — catch it too so stock shows correctly right away. But not
        // the views counter, which every product page visit increments; bumping on that would
        // wipe the homepage cache on every visit and make it useless.
        \App\Models\Product::created($bumpHomeCache);
        \App\Models\Product::deleted($bumpHomeCache);
        \App\Models\Product::updated(function ($product) use ($bumpHomeCache) {
            if (array_diff(array_keys($product->getChanges()), ['views', 'updated_at'])) {
                $bumpHomeCache();
            }
        });

        Password::defaults(function () {
            $rule = Password::min(10)->mixedCase()->numbers()->symbols();

            // The breach-corpus check calls an external API (api.pwnedpasswords.com);
            // skip it outside production so registration/reset never breaks in an
            // offline dev/test environment, but keep it where it matters most.
            return $this->app->environment('production') ? $rule->uncompromised() : $rule;
        });

        Order::observe(OrderObserver::class);
        Order::observe(OrderAlertObserver::class);
        Order::observe(TelegramOrderObserver::class);
        Order::observe(CrmOrderObserver::class);
        Order::observe(\App\Observers\BlogOrderObserver::class);
        // an order placed within a day of clicking a promo popup is credited to that popup
        Order::created(fn (Order $order) => \App\Models\PromoPopup::attributeOrder($order));
        User::observe(CrmUserObserver::class);

        // Named limiters, one per purpose. The unnamed `throttle:N,M` form keys every route
        // by the signed-in user alone, so ALL of them share ONE counter — the bell polls the
        // feed every few seconds, and that traffic silently used up the tiny quota of the
        // "turn phone alerts on/off" buttons, which then failed with 429 for no visible reason.
        RateLimiter::for('admin-alerts-feed', fn (Request $request) => Limit::perMinute(120)->by('aa-feed:' . ($request->user()?->id ?? $request->ip())));
        RateLimiter::for('admin-alerts-action', fn (Request $request) => Limit::perMinute(30)->by('aa-action:' . ($request->user()?->id ?? $request->ip())));
        RateLimiter::for('admin-alerts-test', fn (Request $request) => Limit::perMinute(10)->by('aa-test:' . ($request->user()?->id ?? $request->ip())));
        // order forms: the per-session limit inside the controllers is reset by a bot that drops its
        // cookies — this one is per IP, and generous because mobile networks share IPs (CGNAT)
        RateLimiter::for('place-order', fn (Request $request) => Limit::perMinute(20)->by('order-ip:' . $request->ip()));

        // Live-visitor heartbeat: 3 a minute per browser plus page changes. Counted per browser, because
        // hundreds of phones on one mobile network share an IP and used to push each other out of the
        // live count; the per-IP figure only stops a flood.
        RateLimiter::for('live-ping', fn (Request $request) => [
            Limit::perMinute(40)->by('live-vk:' . $request->ip() . '|' . mb_substr(is_string($request->input('vk')) ? $request->input('vk') : '', 0, 40)),
            Limit::perMinute(1500)->by('live-ip:' . $request->ip()),
        ]);

        Event::listen(Login::class, RecordLoginActivityListener::class);
        Event::listen(Logout::class, RecordLogoutActivityListener::class);
        // a real sign-in starts the admin idle window afresh; a remember-cookie sign-in must NOT
        // (that's exactly what happens after an idle gap, and AdminIdleLogout has to see the gap)
        Event::listen(Login::class, function (Login $event) {
            if ($event->user && !\Illuminate\Support\Facades\Auth::guard($event->guard)->viaRemember()
                && method_exists($event->user, 'canAccessAdmin') && $event->user->canAccessAdmin()) {
                \App\Http\Middleware\AdminIdleLogout::touch($event->user->getAuthIdentifier());
                $event->user->admin_last_active_at = now(); // the signed-in instance too, not only the row
            }
        });

        // Google and Facebook are built into Socialite itself; LinkedIn isn't (LinkedIn
        // retired the old API Socialite's core driver used), so socialiteproviders/linkedin
        // registers itself as a driver via this event instead — see Auth\SocialAuthController.
        Event::listen(function (\SocialiteProviders\Manager\SocialiteWasCalled $event) {
            $event->extendSocialite('linkedin', \SocialiteProviders\LinkedIn\Provider::class);
        });

        $this->applyMailSettings();
        $this->applySocialLoginSettings();
    }

    private ?bool $settingsAvailable = null;

    /**
     * Whether settings can be read yet (false before the first migration). Answered by reading
     * a setting — served from the settings cache — instead of Schema::hasTable(), which ran an
     * information_schema query twice on every single request.
     */
    private function settingsAvailable(): bool
    {
        if ($this->settingsAvailable === null) {
            try {
                setting('site_name');
                $this->settingsAvailable = true;
            } catch (\Throwable) {
                $this->settingsAvailable = false;
            }
        }

        return $this->settingsAvailable;
    }

    /**
     * Settings → Email & SMTP saves into the settings table, but nothing previously
     * read those columns back — every mail always used whatever was hardcoded in
     * .env, silently ignoring the admin panel. Wired here instead of at the .env
     * level so the panel (and its "Send Test" button) actually does something.
     */
    protected function applyMailSettings(): void
    {
        try {
            if (!$this->settingsAvailable()) {
                return;
            }
        } catch (\Throwable $e) {
            return;
        }

        $mailer = setting('mail_mailer');
        if ($mailer) {
            config(['mail.default' => $mailer]);
        }

        if ($mailer === 'smtp' && setting('mail_host')) {
            config([
                'mail.mailers.smtp.host' => setting('mail_host'),
                'mail.mailers.smtp.port' => (int) setting('mail_port', 587),
                'mail.mailers.smtp.username' => setting('mail_username') ?: null,
                'mail.mailers.smtp.password' => setting('mail_password') ?: null,
                // Laravel infers STARTTLS ("smtp") vs implicit TLS ("smtps") from the
                // scheme; port 465 already implies smtps on its own, so this only needs
                // to force it for the "SSL" choice on a non-465 port.
                'mail.mailers.smtp.scheme' => setting('mail_encryption', 'tls') === 'ssl' ? 'smtps' : null,
            ]);
        }

        if ($from = setting('mail_from_address')) {
            config(['mail.from.address' => $from]);
        }
        if ($fromName = setting('mail_from_name')) {
            config(['mail.from.name' => $fromName]);
        }
    }

    /**
     * Settings → API & Integrations → "Social Login" saves into the settings table — same
     * "DB value wins over .env when present" approach as applyMailSettings() above, so an
     * admin without server access can fill these in from the panel instead of needing
     * someone to edit .env for them. config/services.php's env() calls stay as the fallback
     * default for anyone who still prefers setting it there.
     */
    protected function applySocialLoginSettings(): void
    {
        try {
            if (!$this->settingsAvailable()) {
                return;
            }
        } catch (\Throwable $e) {
            return;
        }

        foreach (['google', 'facebook', 'linkedin'] as $provider) {
            if ($clientId = setting("{$provider}_client_id")) {
                config(["services.{$provider}.client_id" => $clientId]);
            }
            if ($clientSecret = setting("{$provider}_client_secret")) {
                config(["services.{$provider}.client_secret" => $clientSecret]);
            }
        }
    }
}
