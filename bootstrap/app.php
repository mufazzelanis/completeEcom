<?php

use App\Listeners\RecordLoginActivityListener;
use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\ForceHttps;
use App\Http\Middleware\CustomRedirects;
use App\Http\Middleware\LegacyUrlRedirects;
use App\Http\Middleware\MaintenanceMode;
use App\Http\Middleware\PermissionMiddleware;
use App\Http\Middleware\RecordLoginActivity;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\VendorMiddleware;
use Illuminate\Auth\Events\Login;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'admin' => AdminMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'vendor' => VendorMiddleware::class,
            'record-login' => RecordLoginActivity::class,
        ]);
        // Global, not web: most legacy WooCommerce paths (/product/x, /wp-json/…) match no route,
        // so route middleware would never see them.
        $middleware->prepend(LegacyUrlRedirects::class);
        // prepended after, so it runs first: the admin's own redirects (Settings → Redirects)
        // take precedence over the built-in WooCommerce/WordPress cleanup rules
        $middleware->prepend(CustomRedirects::class);
        // Behind Cloudflare every request arrives from a Cloudflare IP; trusting only Cloudflare's
        // published ranges makes $request->ip() the real visitor again (X-Forwarded-For), so
        // per-IP rate limits, bot/fraud checks, live visitors and CAPI see the customer, not
        // Cloudflare. A request from any other address can't spoof its IP this way. Ranges:
        // https://www.cloudflare.com/ips/ — harmless when the site isn't behind Cloudflare.
        $middleware->trustProxies(
            at: [
                '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
                '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
                '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
                '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
                '2a06:98c0::/29', '2c0f:f248::/32',
            ],
            headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO,
        );
        // set by the blog reading tracker in the browser (blog/partials/tracker) when a shopper
        // clicks a product inside a post: plain "postId.readKey", read back by BlogOrderObserver
        // _fbp / _fbc: set by Meta's pixel script in the browser, never encrypted by us — without this
        // Laravel failed to decrypt them and read null, so the Conversions API never sent fbp and
        // rebuilt fbc itself (Meta Diagnostics: "missing user data", "modified fbclid in fbc")
        $middleware->encryptCookies(except: ['blg', '_fbp', '_fbc', \App\Services\AccessGuard::COOKIE]);
        // campaign emails' unsubscribe: Gmail / Apple Mail / Yahoo send the RFC 8058 one-click POST
        // themselves, with no session or CSRF token — the 32-character token in the URL is the proof
        $middleware->validateCsrfTokens(except: ['email/u/*']);
        $middleware->web(prepend: [\App\Http\Middleware\ServerTiming::class, ForceHttps::class, \App\Http\Middleware\RejectArrayQuery::class]);
        // Link: rel=preload headers for the Vite CSS/JS — Cloudflare Early Hints replays them as a
        // 103 response straight from its edge, so the browser starts fetching the (edge-cached)
        // assets while the origin is still building the page.
        $middleware->web(append: [\App\Http\Middleware\VisitorId::class, \App\Http\Middleware\BlockedVisitor::class, \App\Http\Middleware\MetaCookies::class, SetLocale::class, MaintenanceMode::class, SecurityHeaders::class, \Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets::class,
            // last: everything above has already run when a page comes ready-made from the page cache
            \App\Http\Middleware\ServeCachedPage::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // A guest sent from /account to /login gets that redirect from the exception handler,
        // past SecurityHeaders, so the private pages' noindex is added here as well.
        $exceptions->respond(function (\Symfony\Component\HttpFoundation\Response $response, \Throwable $e, Request $request) {
            if ($request->is(\App\Http\Middleware\SecurityHeaders::PRIVATE_PAGES) && !$response->headers->has('X-Robots-Tag')) {
                $response->headers->set('X-Robots-Tag', 'noindex, follow');
            }

            return $response;
        });
        // the database server is away: "try again in a moment" (503), touching neither database nor settings
        $exceptions->render(function (\Throwable $e, Request $request) {
            if (config('app.debug') || ! \App\Support\DatabaseOutage::is($e)) {
                return null;
            }
            $headers = ['Retry-After' => '60', 'Cache-Control' => 'no-store'];

            return $request->expectsJson()
                ? response()->json(['message' => 'The site is busy. Please try again in a moment.'], 503, $headers)
                : response()->view('errors.500', [], 503, $headers);
        });
        $exceptions->shouldRenderJsonWhen(
            // the photo uploader shows the reason (wrong file, signed out, too many tries) on the spot
            fn (Request $request) => $request->is('api/*')
                || ($request->expectsJson() && $request->is('account/photo', 'admin/users/*/photo')),
        );
        // Count storefront 404s (Settings → Redirects → 404 log) so broken links that still get
        // visits can be redirected; returning nothing keeps the normal 404 page.
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e, Request $request) {
            // A product/category/brand URL that no longer matches exactly (slug edited, size
            // dropped, duplicate's "-2") → 301 to the closest live one, so the old URL's Google
            // ranking and backlinks carry over instead of ending in a 404 (App\Support\SlugMatcher).
            if ($request->isMethod('GET') && preg_match('#^(products|shop/category|brand)/([^/]+)$#', trim($request->path(), '/'), $m)) {
                $target = match ($m[1]) {
                    'products' => ($p = \App\Support\SlugMatcher::product($m[2])) ? route('products.show', $p) : null,
                    'shop/category' => ($c = \App\Support\SlugMatcher::category($m[2])) ? route('shop.category', $c) : null,
                    'brand' => ($b = \App\Support\SlugMatcher::brand($m[2])) ? route('shop.brand', $b) : null,
                };
                if ($target && rtrim($target, '/') !== rtrim($request->url(), '/')) {
                    return redirect()->to($target, 301);
                }
            }

            \App\Models\NotFoundLog::record($request);

            return null;
        });
    })
    ->withSchedule(function (Schedule $schedule): void {
        $schedule->command('blog:publish-scheduled')->everyMinute();
        // AI Blog: one article at a time (a write takes 1–3 min), in the background so it never
        // holds up the other every-minute jobs
        $schedule->command('ai-blog:run')->everyMinute()->withoutOverlapping(20)->runInBackground();
        // withoutOverlapping: a batch of 30 emails occasionally takes longer than a
        // minute (slow SMTP/TLS), and without this the next tick re-selects rows this
        // run hasn't finished marking "sent" yet, re-sending the same campaign email to
        // the same customers. EmailCampaignSender::processBatch() also now claims rows
        // atomically (pending -> sending) as a second layer of protection.
        $schedule->command('email-campaigns:process')->everyMinute()->withoutOverlapping();
        // Drains the default queue (bulk product imports, Facebook Conversions API
        // events, etc.) without needing a long-running `queue:work` process, which
        // most shared hosts don't allow — this piggybacks on the same one-cron-entry
        // `schedule:run` setup as everything else above. --stop-when-empty means it
        // exits almost instantly when there's nothing queued, but when there IS a
        // backlog it was keeping a PHP process alive for up to 50 of every 60 seconds
        // (83% of the time) — on shared hosting, where the account is capped at a
        // small number of concurrent processes (CloudLinux/LVE), that was enough to
        // starve an incoming visitor's request of a process slot entirely, producing
        // exactly the "site times out, then loads fine 5-10s later" symptom. 15s
        // caps the contention window at 25% of each minute instead; a big backlog
        // just drains over a few more ticks rather than one long one. withoutOverlapping
        // still skips a run if the previous minute's worker hasn't finished.
        $schedule->command('queue:work --stop-when-empty --max-time=15')
            ->everyMinute()
            ->withoutOverlapping();
        // OrderObserver keeps sales_reports in sync in real time; this nightly run
        // just self-heals the last couple of days in case of bulk edits or direct
        // DB writes that bypass Eloquent events.
        $schedule->command('sales-report:rebuild', ['--from' => now()->subDays(2)->toDateString()])->dailyAt('00:15');
        // Report Center daily summaries: flush days marked dirty, and redo the last 3 days nightly
        $schedule->command('reports:rebuild', ['--days' => 3])->dailyAt('00:30')->withoutOverlapping();
        $schedule->command('reports:rebuild --dirty')->everyTenMinutes()->withoutOverlapping();

        $schedule->command('bulk-imports:watch-stuck')->everyFifteenMinutes()->withoutOverlapping();

        // CRM: nightly full recompute (RFM cut-offs shift as the customer base changes) + win-back tasks;
        // the hourly pass just fires reminders for tasks that have come due.
        $schedule->command('crm:refresh')->dailyAt('01:00')->withoutOverlapping();
        // plain flag in the command string — ['--reminders' => true] is passed as --reminders='1',
        // which a value-less option rejects (the hourly run failed every time)
        $schedule->command('crm:refresh --reminders')->hourly()->withoutOverlapping();
        // who's behind visitor IPs (Amazon AWS, Grameenphone, Googlebot's network …) for Blog analytics
        // and Activity Log — runs before the bot classifier needs it
        $schedule->command('visitors:resolve-ips')->everyMinute()->withoutOverlapping()->runInBackground();
        // exits at once unless a new watermark is waiting to be prepared
        $schedule->command('watermark:build')->everyMinute()->withoutOverlapping(15)->runInBackground();
        // relabel guest views from IPs that never ran the page JavaScript (scrapers posing as Chrome)
        $schedule->command('activity:classify-bots')->everyFiveMinutes()->withoutOverlapping();
        // bot / no-interaction blog views are only kept for the visitor log; readers stay
        $schedule->call(fn () => \App\Models\BlogRead::whereNull('engaged_at')->where('created_at', '<', now()->subDays(90))->delete())
            ->name('blog-reads:prune')->dailyAt('03:15');

        // Keeps the homepage personalized section's source tables (product_views,
        // search_queries) from growing forever — see the command's own docblock.
        $schedule->command('personalization:prune')->dailyAt('02:00');
        // shop "Trending" order — see App\Support\Popularity
        $schedule->command('products:popularity')->hourly()->withoutOverlapping();
        $schedule->call(fn () => \App\Models\WebVital::where('created_at', '<', now()->subDays(30))->delete())
            ->name('web-vitals:prune')->dailyAt('03:20');
        // expired cache rows, abandoned guest carts, old log rows — see PruneLogs for what is kept
        $schedule->command('maintenance:prune-logs')->dailyAt('04:30')->timezone('Asia/Dhaka')->withoutOverlapping(60);
        // weekly backup to Google Drive (Admin → Backups) — Friday night, the quietest time; skipped until Drive is connected
        $schedule->command('backup:run')->weeklyOn(5, '03:00')->timezone('Asia/Dhaka')
            ->when(fn () => \App\Services\Backup\GoogleDrive::connected() && setting('backup_enabled', '1') === '1')
            ->withoutOverlapping(180)->runInBackground();
        // Search Console → Admin → SEO Insights (no-op until connected there)
        $schedule->command('seo:search-console-sync')->dailyAt('07:30')->timezone('Asia/Dhaka')->withoutOverlapping();

        // Post-delivery review requests (SMS + email) — daytime only, Bangladesh time, so
        // nobody gets a text at night; each order is asked once (see the command's docblock).
        // 404 log (Settings → Redirects): drop addresses nobody has hit for 90 days, so the
        // list stays about links that still get traffic
        $schedule->call(fn () => \App\Models\NotFoundLog::where('last_hit_at', '<', now()->subDays(90))->delete())
            ->name('not-found-log:prune')->dailyAt('03:00');
        // ready-made pages nobody asked for again (Settings → Speed & Traffic)
        $schedule->call(fn () => \App\Support\PageCache::prune())->name('page-cache:prune')->hourly();
        // Live Visitors only ever looks back 30 minutes (visits-today: one day) — keep two days
        $schedule->call(fn () => \App\Models\LiveVisitor::where('last_seen_at', '<', now()->subDays(2))->delete())
            ->name('live-visitors:prune')->hourly();
        // Incomplete checkouts: reminder SMS (only when switched on in that admin page), and
        // old rows cleared out — unanswered after a month, finished ones after two
        $schedule->command('checkout-leads:remind')->everyFiveMinutes()->between('09:00', '21:30')->timezone('Asia/Dhaka')->withoutOverlapping();
        $schedule->call(function () {
            \App\Models\CheckoutLead::whereIn('status', ['open', 'contacted'])->where('last_activity_at', '<', now()->subDays(30))->delete();
            \App\Models\CheckoutLead::whereIn('status', ['recovered', 'dismissed'])->where('updated_at', '<', now()->subDays(60))->delete();
        })->name('checkout-leads:prune')->dailyAt('03:30');
        // "Notify me when it's back": SMS the waiting shoppers once a product is restocked (daytime only)
        $schedule->command('stock-alerts:send')->everyTenMinutes()->between('09:00', '21:30')->timezone('Asia/Dhaka')->withoutOverlapping();
        $schedule->call(fn () => \App\Models\StockAlert::where('status', '!=', 'waiting')->where('updated_at', '<', now()->subDays(90))->delete())
            ->name('stock-alerts:prune')->weekly();

        $schedule->command('reviews:send-requests')->hourly()->between('10:00', '20:00')->timezone('Asia/Dhaka')->withoutOverlapping();
    })->create();
