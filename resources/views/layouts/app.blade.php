@php
$siteName     = setting('site_name', 'ShopVista');
$siteTagline  = setting('site_tagline', 'Your one-stop shop for everything you need.');
$logoUrl      = setting_file_url('site_logo');
$logoMobileUrl = setting_file_url('site_logo_mobile');
$faviconUrl   = setting_file_url('favicon');
$primaryColor   = setting('primary_color', '#ea580c');
$secondaryColor = setting('secondary_color', '#ec4899');
$accentColor    = setting('accent_color', '#dc2626');
// Contrast-checked (see custom_text_color()) — null when default or too pale to read.
$textColor       = custom_text_color();
$textColorChanged = $textColor !== null;
$gaId         = setting('google_analytics_id', '');
$adsConversionId = setting('google_ads_conversion_id', '');
$googleEnhancedOn = setting('google_enhanced_conversions_enabled', '0') == '1';
$pixelId      = setting('facebook_pixel_id', '');
$pixelOn      = $pixelId && setting('facebook_pixel_enabled', $pixelId ? '1' : '0') == '1';
$fbAdvancedMatchingOn = setting('facebook_advanced_matching_enabled', '0') == '1';
$customCss    = setting('custom_css', '');

// Site-wide default for Advanced Matching / Enhanced Conversions: whatever we
// know about the logged-in visitor. checkout/success.blade.php refreshes this
// with the order's own (often more complete, and the only source for guest
// checkouts) shipping details right before the Purchase event fires.
$trackedUser = auth()->check() ? auth()->user() : null;
$trackingData = $trackedUser ? pixel_advanced_matching_data($trackedUser->name, $trackedUser->email, $trackedUser->phone) : ['fb' => [], 'google' => []];

// PageView, browser + server, with one shared event id (Meta dedupes the pair). Server-side it
// carries what the pixel alone can't: the visitor id, the ad click, city / region / postcode
// (Cloudflare) and a returning customer's details — Events Manager's PageView match quality was
// 6.2 with only IP / browser / fbp on most events. Not for hover-prefetches nor bots (the
// Conversions API skips those itself).
$pvEventId = $pixelOn ? (string) \Illuminate\Support\Str::uuid() : null;
if ($pvEventId && !\App\Support\PageView::isPrefetch(request())) {
    $pvUserFields = $trackedUser ? ['name' => $trackedUser->name, 'email' => $trackedUser->email, 'phone' => $trackedUser->phone] : [];
    after_response(fn () => \App\Services\Facebook\ConversionsApi::track('PageView', $pvEventId, [], $pvUserFields, request(), request()->fullUrl()));
}
// The pixel's Advanced Matching for guests too: this browser's visitor id, and a returning
// customer's (already hashed) details remembered from their last order — the same values the
// server sends, so browser and server events describe the same person.
$fbPixelMatch = $trackingData['fb'];
if ($pixelOn && $fbAdvancedMatchingOn) {
    $vid = \App\Http\Middleware\VisitorId::of(request());
    $fbPixelMatch['external_id'] = hash('sha256', $trackedUser ? (string) $trackedUser->id : 'v:' . $vid);
    if (!$trackedUser && $vid && is_array($known = \Illuminate\Support\Facades\Cache::get('capi_who:' . $vid))) {
        $fbPixelMatch += $known;
    }
}

// Theme & Design (Settings → Theme & Design) — same "override the literal Tailwind
// utility classes already hardcoded throughout the storefront" approach as brand colors.
$fontFamily      = setting('font_family', 'Inter, sans-serif');
$isSystemFont    = str_contains($fontFamily, 'system-ui');
$googleFontName  = trim(explode(',', $fontFamily)[0]);
// Bengali text (product names, descriptions, UI strings) renders alongside English on the
// very same line throughout this site — there's no single "Bangla mode" toggle, both
// scripts just appear together wherever they occur. Rather than detecting language per
// element, the font STACK itself does the work: browsers fall back per-glyph, not per-
// element, so listing the Bengali font right after the English one makes every Bengali
// character automatically render in it while English characters stay in the English font,
// even mid-sentence — no JS, no per-component changes, anywhere this stack is applied.
$fontFamilyBn    = setting('font_family_bn', 'Hind Siliguri, sans-serif');
$isSystemFontBn  = str_contains($fontFamilyBn, 'system-ui');
$googleFontNameBn = trim(explode(',', $fontFamilyBn)[0]);
$fontStack = collect([
    $isSystemFont ? null : "'{$googleFontName}'",
    $isSystemFontBn ? null : "'{$googleFontNameBn}'",
])->filter()->push('sans-serif')->implode(', ');
$buttonStyle     = setting('button_style', 'rounded');
$borderRadius    = setting('border_radius', 'soft');
$shadowStyle     = setting('shadow_style', 'soft');
$containerWidth  = setting('container_width', 'standard');
$darkModeDefault = setting('dark_mode_default', 'system');

$radiusScale = [
    'sharp'  => ['rounded' => '0px',   'rounded-md' => '2px',  'rounded-lg' => '4px',  'rounded-xl' => '6px',  'rounded-2xl' => '8px'],
    'soft'   => null, // Tailwind's own defaults — nothing to override
    'round'  => ['rounded' => '8px',   'rounded-md' => '12px', 'rounded-lg' => '16px', 'rounded-xl' => '24px', 'rounded-2xl' => '32px'],
    'xround' => ['rounded' => '16px',  'rounded-md' => '20px', 'rounded-lg' => '28px', 'rounded-xl' => '40px', 'rounded-2xl' => '48px'],
][$borderRadius] ?? null;

// Every shadow SIZE the storefront actually uses (not just shadow-sm) gets a value per
// intensity level, so picking "None"/"Strong" here visibly changes dropdowns, hero images,
// and the sticky header too — not only the one class product cards happen to rest on.
// 'soft' (the default) intentionally stays null/uncovered — that's Tailwind's own untouched
// shadow scale, i.e. the site's current hand-tuned look, pixel-identical unless changed.
$shadowScale = [
    'none' => [
        'shadow-sm' => 'none', 'shadow' => 'none', 'shadow-md' => 'none',
        'shadow-lg' => 'none', 'shadow-xl' => 'none', 'shadow-2xl' => 'none',
    ],
    'soft' => null,
    'medium' => [
        'shadow-sm' => '0 2px 4px 0 rgb(0 0 0 / 0.08)',
        'shadow'    => '0 4px 8px -1px rgb(0 0 0 / 0.12), 0 2px 4px -2px rgb(0 0 0 / 0.08)',
        'shadow-md' => '0 6px 10px -2px rgb(0 0 0 / 0.12), 0 3px 5px -3px rgb(0 0 0 / 0.08)',
        'shadow-lg' => '0 12px 18px -4px rgb(0 0 0 / 0.14), 0 5px 8px -5px rgb(0 0 0 / 0.1)',
        'shadow-xl' => '0 22px 30px -8px rgb(0 0 0 / 0.16), 0 10px 12px -8px rgb(0 0 0 / 0.1)',
        'shadow-2xl'=> '0 30px 45px -10px rgb(0 0 0 / 0.2)',
    ],
    'strong' => [
        'shadow-sm' => '0 3px 6px 0 rgb(0 0 0 / 0.12)',
        'shadow'    => '0 6px 12px -1px rgb(0 0 0 / 0.18), 0 3px 6px -2px rgb(0 0 0 / 0.12)',
        'shadow-md' => '0 10px 15px -3px rgb(0 0 0 / 0.18), 0 4px 6px -4px rgb(0 0 0 / 0.12)',
        'shadow-lg' => '0 20px 25px -5px rgb(0 0 0 / 0.2), 0 8px 10px -6px rgb(0 0 0 / 0.14)',
        'shadow-xl' => '0 30px 40px -8px rgb(0 0 0 / 0.24), 0 12px 16px -8px rgb(0 0 0 / 0.15)',
        'shadow-2xl'=> '0 35px 60px -12px rgb(0 0 0 / 0.3)',
    ],
][$shadowStyle] ?? null;

$containerScale = [
    'compact'  => '1040px',
    'standard' => null, // matches the hardcoded max-w-[1200px] already in use — nothing to override
    'wide'     => '1400px',
][$containerWidth] ?? null;

$buttonRadiusValue = ['square' => '0px', 'pill' => '9999px'][$buttonStyle] ?? null; // null = 'rounded' (default, no override)
// Brand-colored elements are the storefront's actual buttons; this list of Tailwind
// radius classes covers every corner style real buttons use across the site.
$buttonRadiusClasses = ['rounded', 'rounded-md', 'rounded-lg', 'rounded-xl', 'rounded-2xl', 'rounded-full', 'rounded-r-md', 'rounded-l-md'];
$buttonColorSteps = ['400', '500', '600', '700', '800'];
$announcementEnabled = setting('announcement_enabled', '0') === '1';
$announcementText    = setting('announcement_text', '');
$announcementBg      = setting('announcement_bg', '#6366f1');
$announcementColor   = setting('announcement_color', '#ffffff');
$headerLayout        = setting('header_layout', 'default');
$stickyHeader         = setting('sticky_header', '1') === '1';
$topbarPhone          = setting('topbar_phone', '');
$topbarEmail          = setting('topbar_email', '');
$topbarText           = setting('topbar_text', '');
// Auto-show whenever the admin has actually filled in contact info — so forgetting
// the separate "Enable Top Bar" checkbox doesn't silently hide already-saved content.
$topBarEnabled        = setting('top_bar_enabled', '0') === '1' || $topbarPhone || $topbarEmail || $topbarText;
// $currentLanguage / $activeLanguages are shared globally by App\Http\Middleware\SetLocale.
$showLanguageSwitcher = setting('multi_language_enabled', '0') === '1' && isset($activeLanguages) && $activeLanguages->count() > 1;
$htmlLang  = $currentLanguage->code ?? setting('default_language', 'en');
$htmlDir   = $currentLanguage->direction ?? 'ltr';

// Site-wide SEO fallback — individual pages override via @section('title'), @section('og_image'),
// etc. (see products/show, shop/index, pages/show, blog/show) so every page gets unique meta
// tags instead of the whole site sharing one description, while pages that don't bother to
// override still get sensible non-empty tags for social shares and search snippets.
// yieldContent() HTML-escapes both an inline @section('title', $value) and its own default,
// and the <title>/<meta> tags below escape again with {{ }} — so "Hand & Foot Cream" went out
// as "Hand &amp;amp; Foot" (og:title even &amp;amp;amp;). Decode once here; the tags escape once.
$meta = fn (string $section, $default = '') => html_entity_decode(trim($__env->yieldContent($section, $default)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
// a page written in one language says so (a Bangla blog post on an English-UI site → lang="bn")
$htmlLang = $meta('html_lang', $htmlLang);
$pageTitle       = $meta('title', (setting('seo_meta_title') ?: $siteName . ' – Online Shopping in Bangladesh'));
// Default description for pages that don't set their own. The admin's Settings → SEO
// "Default Meta Description" wins when it's a real sentence; otherwise each page type gets
// its own — every listing page used to share the same 44-char site tagline ("Your one-stop
// shop for everything you need."), i.e. duplicate, uninformative snippets in Google.
// Page-type texts come first: the admin's site-wide default is for the homepage (and any
// page without a text of its own) — when it overrode these, six different pages went out
// with the identical description (duplicate snippets in Google).
$defaultDescription = match (true) {
    request()->routeIs('shop.index')       => "Shop all original products at {$siteName} — baby care, skin care, health and food items with the best price, cash on delivery and fast delivery across Bangladesh.",
    request()->routeIs('categories.index') => "Browse every product category at {$siteName}: baby care, skin care, health, food and more — original products, cash on delivery, fast delivery across Bangladesh.",
    request()->routeIs('brands.index')     => "Shop original products from trusted international brands at {$siteName} — best prices, cash on delivery and fast delivery across Bangladesh.",
    request()->routeIs('faq')              => "Answers to common questions about ordering, delivery, payment, returns and refunds at {$siteName}.",
    request()->routeIs('contact')          => "Contact {$siteName} — call, message or email us about orders, delivery, products and returns. We're happy to help.",
    default => meaningful_seo(setting('seo_meta_description'), [$siteName], 50)
        ?? meaningful_seo($siteTagline, [$siteName], 50)
        ?? "{$siteName} — shop original products online in Bangladesh with the best prices, cash on delivery and fast delivery nationwide.",
};
// Google cuts snippets at about 160 characters; an admin's or blog post's longer text ends on a whole word here.
$pageDescription = \Illuminate\Support\Str::limit($meta('meta_description', $defaultDescription), 159, '…', true); // 159 + the ellipsis = Google's 160
$pageKeywords    = $meta('meta_keywords', setting('seo_keywords', ''));
// paginated lists keep their page number (page 2's canonical is page 2 — Google's own guidance)
// query() only — request('page') falls back to a {page} route parameter (the Page model on /pages/{page})
$pageNo          = (int) request()->query('page');
$pageCanonical   = $meta('canonical', url()->current() . ($pageNo > 1 ? '?page=' . $pageNo : ''));
$pageOgType      = $meta('og_type', 'website');
$pageOgImage     = $meta('og_image', $logoUrl ?: '');
$pageOgTitle     = $meta('og_title', $pageTitle);
$pageOgDesc      = $meta('og_description', $pageDescription);
$pageRobots      = $meta('robots', 'index, follow');
$ogSiteName      = setting('og_site_name') ?: $siteName;
$twitterSite     = setting('og_twitter_user', '');
$pageTwitterCard  = $meta('twitter_card', $pageOgImage ? 'summary_large_image' : 'summary');
$pageTwitterTitle = $meta('twitter_title', $pageTitle);
$pageTwitterDesc  = $meta('twitter_description', $pageDescription);
$pageTwitterImage = $meta('twitter_image', $pageOgImage);
@endphp
<!DOCTYPE html>
<html lang="{{ $htmlLang }}" dir="{{ $htmlDir }}" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    {{-- don't paint until the header, the page content and the phone tab bar have arrived: the server
         streams the page, and a page painted piece by piece (header, then a blank body, then the content)
         flickered on every reload. Meanwhile the browser keeps showing the previous page. The footer and
         the scripts after the marker don't hold the paint. --}}
    <link rel="expect" href="#mv-page-end" blocking="render">
    @include('partials.after-paint')
    @include('partials.tracking.vitals')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $pageTitle }}</title>
    <meta name="description" content="{{ $pageDescription }}">
    @if($pageKeywords)<meta name="keywords" content="{{ $pageKeywords }}">@endif
    <meta name="robots" content="{{ $pageRobots }}">
    <link rel="canonical" href="{{ $pageCanonical }}">
    @if($faviconUrl)<link rel="icon" href="{{ $faviconUrl }}">@endif
    {{-- Search-engine ownership checks. The admin may paste the whole <meta> tag the engine shows
         instead of just its code — only the content="…" part is used either way. --}}
    @foreach(['google-site-verification' => 'google_site_verification', 'msvalidate.01' => 'bing_site_verification', 'yandex-verification' => 'yandex_verification'] as $vName => $vKey)
        @php $vCode = trim((string) setting($vKey, '')); if (preg_match('/content=["\']([^"\']+)["\']/i', $vCode, $vm)) $vCode = $vm[1]; @endphp
        @if($vCode !== '' && ! str_contains($vCode, '<'))<meta name="{{ $vName }}" content="{{ $vCode }}">@endif
    @endforeach
    @if(setting('facebook_domain_verification'))<meta name="facebook-domain-verification" content="{{ setting('facebook_domain_verification') }}">@endif

    {{-- AdSense site verification is satisfied by this meta tag on every page (one of the
         three methods AdSense accepts), so it works the moment a Publisher ID is saved. The
         loader script itself (~250 KB, ~450 ms of main-thread blocking on a phone per
         PageSpeed) only goes on blog pages — the only place ad units are ever rendered
         (partials/adsense-unit) — instead of slowing every shop/product page for nothing. --}}
    @if(setting('adsense_publisher_id', ''))
    <meta name="google-adsense-account" content="{{ setting('adsense_publisher_id') }}">
    @if(request()->routeIs('blog.*'))
    <script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client={{ setting('adsense_publisher_id') }}" crossorigin="anonymous"></script>
    @endif
    @endif
    {{-- Ad code (Adsterra's atOptions + invoke.js, AdSense's push) only works on a real page
         load: after a Turbo visit the scripts re-run async, so units share one atOptions and
         render empty. Blog pages with ads therefore always load in full (back/forward too). --}}
    @php
        $blogAds = (setting('ads_enabled', '0') === '1' && setting('adsense_publisher_id', '')) || setting('adsterra_enabled', '0') === '1';
    @endphp
    @if($blogAds && request()->routeIs('blog.*'))
    <meta name="turbo-visit-control" content="reload">
    <meta name="turbo-cache-control" content="no-cache">
    @endif

    {{-- PWA — lets a phone browser offer "Add to Home Screen" and, once installed, launch
         full-screen under the store's own name/icon/color instead of inside browser chrome. --}}
    <link rel="manifest" href="{{ route('manifest') }}">
    <meta name="theme-color" content="{{ $primaryColor }}">
    {{-- Standards-based tag (Chrome/Edge/etc.) alongside the Apple-prefixed ones — Safari/iOS
         still only recognizes the apple- versions (Apple hasn't adopted the standard name), so
         both are needed; Chrome DevTools flags the apple- one alone as deprecated without this. --}}
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="{{ $siteName }}">
    @if($faviconUrl)<link rel="apple-touch-icon" href="{{ $faviconUrl }}">@endif
    @if(!$isSystemFont || !$isSystemFontBn)
    @php
        // One request for both families — fewer round-trips than loading them separately,
        // and each family only appears in the URL when it isn't "System Default".
        $fontFamilies = collect([
            $isSystemFont ? null : 'family=' . str_replace(' ', '+', $googleFontName) . ':wght@400;500;600;700;800',
            $isSystemFontBn ? null : 'family=' . str_replace(' ', '+', $googleFontNameBn) . ':wght@400;500;600;700',
        ])->filter()->implode('&');
        $fontHref = 'https://fonts.googleapis.com/css2?' . $fontFamilies . '&display=swap';
    @endphp
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    {{-- Non-render-blocking: loads with low priority (media="print" isn't relevant to a
         screen render, so the browser doesn't wait on it), then swaps to apply once ready.
         display=swap in the URL already means fallback-font text shows immediately either
         way — this just stops the font request itself from delaying first paint. --}}
    <link rel="stylesheet" href="{{ $fontHref }}" media="print" onload="this.media='all'; this.onload=null;">
    <noscript><link rel="stylesheet" href="{{ $fontHref }}"></noscript>
    @endif

    {{-- Open Graph --}}
    <meta property="og:site_name" content="{{ $ogSiteName }}">
    <meta property="og:type" content="{{ $pageOgType }}">
    <meta property="og:title" content="{{ $pageOgTitle }}">
    <meta property="og:description" content="{{ $pageOgDesc }}">
    <meta property="og:url" content="{{ $pageCanonical }}">
    @if($pageOgImage)<meta property="og:image" content="{{ $pageOgImage }}">@endif

    {{-- Twitter Card --}}
    <meta name="twitter:card" content="{{ $pageTwitterCard }}">
    @if($twitterSite)<meta name="twitter:site" content="{{ '@' . ltrim($twitterSite, '@') }}">@endif
    <meta name="twitter:title" content="{{ $pageTwitterTitle }}">
    <meta name="twitter:description" content="{{ $pageTwitterDesc }}">
    @if($pageTwitterImage)<meta name="twitter:image" content="{{ $pageTwitterImage }}">@endif

    @stack('meta') {{-- JSON-LD / structured data pushed by individual pages --}}
    {{-- First interaction → html.mv-live, which lets the decorative loops start (see the
         .mv-live rules in the <style> below). Stays set across Turbo page changes. --}}
    <script>
    (function (d, w) {
        var h = d.documentElement; if (h.classList.contains('mv-live')) return;
        var ev = ['scroll', 'pointerdown', 'keydown', 'touchstart', 'mousemove'];
        var go = function () { h.classList.add('mv-live'); ev.forEach(function (e) { w.removeEventListener(e, go, true); }); };
        ev.forEach(function (e) { w.addEventListener(e, go, { passive: true, capture: true }); });
    })(document, window);
    </script>
    <script>
        // Applied before first paint so there's never a flash of the wrong theme.
        (function () {
            var stored = localStorage.getItem('site-theme');
            var adminDefault = {{ Js::from($darkModeDefault) }}; // admin's Theme & Design → Dark Mode Default
            var isDark;
            if (stored) {
                isDark = stored === 'dark';
            } else if (adminDefault === 'dark') {
                isDark = true;
            } else if (adminDefault === 'light') {
                isDark = false;
            } else {
                isDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
            }
            document.documentElement.classList.toggle('dark', isDark);
        })();
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {{-- Brand Colors (Settings → Branding): the orange / pink / red Tailwind palettes are CSS
         variables (tailwind.config.js), so this one :root block re-themes every button, badge,
         gradient, shadow, hover and dark-mode tint built from them — Primary → orange,
         Secondary → pink, Accent → red. Text → gray-800 (light mode only, contrast-checked). --}}
    @if($brandPaletteCss = brand_palette_css($primaryColor, $secondaryColor, $accentColor))
    <style>{!! $brandPaletteCss !!}</style>
    @endif
    @if($textColorChanged)
    <style>
        {{-- Light mode only: a dark text color chosen for white cards would vanish on the
             dark-mode surfaces, which keep app.css's own light-gray text instead. --}}
        html:not(.dark) .text-gray-800 { color: {{ $textColor }} !important; }
    </style>
    @endif
    @if(!$isSystemFont || !$isSystemFontBn || $radiusScale || $shadowScale || $containerScale || $buttonRadiusValue)
    {{-- Theme & Design (Settings → Theme & Design): same literal-class-override approach
         as brand colors above — font/radius/shadow/width are hardcoded Tailwind utility
         classes throughout the storefront, so re-theming them means overriding those
         generated classes directly rather than templating every view. --}}
    <style>
        @if(!$isSystemFont || !$isSystemFontBn)
        .font-sans { font-family: {{ $fontStack }} !important; }
        @endif
        @if($radiusScale)
        @foreach($radiusScale as $class => $px)
        .{{ $class }} { border-radius: {{ $px }} !important; }
        @endforeach
        @endif
        @if($shadowScale)
        @foreach($shadowScale as $shadowClass => $shadowValue)
        .{{ $shadowClass }} { box-shadow: {{ $shadowValue }} !important; }
        .hover\:{{ $shadowClass }}:hover { box-shadow: {{ $shadowValue }} !important; }
        @endforeach
        @endif
        @if($containerScale)
        .max-w-\[1200px\] { max-width: {{ $containerScale }} !important; }
        @endif
        @if($buttonRadiusValue)
        {{-- Scoped to brand-colored elements (the site's actual buttons) so circular
             avatars/badges — which use gradient backgrounds, not a plain bg-{color}-{step}
             class — are never affected. --}}
        @foreach(['orange', 'pink', 'red'] as $color)
        @foreach($buttonColorSteps as $step)
        @foreach($buttonRadiusClasses as $radiusClass)
        .bg-{{ $color }}-{{ $step }}.{{ $radiusClass }} { border-radius: {{ $buttonRadiusValue }} !important; }
        @endforeach
        @endforeach
        @endforeach
        {{-- The pink→fuchsia→orange gradient "Buy Now"/"Select Options" quick-action button
             (partials.product-card, used on every product listing sitewide) has no plain
             bg-{color}-{step} class for the loop above to match — it's brand-colored too,
             just via a gradient, so it gets its own explicit selector here. --}}
        @foreach($buttonRadiusClasses as $radiusClass)
        .bg-gradient-to-r.from-pink-500.via-fuchsia-500.to-orange-400.{{ $radiusClass }} { border-radius: {{ $buttonRadiusValue }} !important; }
        @endforeach
        @endif
    </style>
    @endif
    {{-- theme store is registered once, unconditionally, in app.js itself — see the
         comment there, and the matching note in layouts/admin.blade.php. --}}
    <style>
        [x-cloak]{display:none!important}
        /* the scrollbar's space is reserved from the first paint, so the page doesn't jump sideways
           when a streamed page grows past one screen (or a menu locks the scroll) */
        html{scrollbar-gutter:stable}
        /* full page loads between our own pages (the blog opens without Turbo, for its ads) cross-fade
           instead of cutting hard from one page to the next; browsers without it just navigate */
        @media (prefers-reduced-motion: no-preference){@view-transition{navigation:auto}}
        ::view-transition-old(root),::view-transition-new(root){animation-duration:.22s}
        .scrollbar-hide::-webkit-scrollbar{display:none}
        .scrollbar-hide{-ms-overflow-style:none;scrollbar-width:none}
        .carousel-container{scroll-snap-type:x mandatory;-webkit-overflow-scrolling:touch}
        .carousel-container > *{scroll-snap-align:start}
        @keyframes slideIn{from{opacity:0;transform:translateX(30px)}to{opacity:1;transform:translateX(0)}}
        .animate-slide-in{animation:slideIn .4s ease-out}
        @keyframes pulse-badge{0%,100%{transform:scale(1)}50%{transform:scale(1.05)}}
        .pulse-badge{animation:pulse-badge 2s infinite}
        .fade-in{animation:fadeIn .3s ease-in}
        @keyframes fadeIn{from{opacity:0}to{opacity:1}}
        @keyframes marquee{from{transform:translateX(0)}to{transform:translateX(-50%)}}
        .animate-marquee{animation:marquee 45s linear infinite}
        .marquee-pause:hover .animate-marquee{animation-play-state:paused}

        /* ── Scroll-reveal system ────────────────────────────────────────────
           `.reveal` fades/slides a single element in once it enters the
           viewport; `.reveal-group` does the same to each of its direct
           children with a staggered delay (nth-child, capped at 10 — a grid
           with more items than that just has its tail arrive together with
           the 10th, which reads fine since they're already close together).
           JS (resources/js/scroll-reveal.js) does only one job: add
           `.is-visible` the first time each `.reveal`/`.reveal-group` enters
           view. Everything else — timing, distance, stagger — lives here so
           designers can retune it without touching JS. */
        /* Visible by default: only html.sr-on (set by the JS once it has marked whatever is
           already on screen .is-visible) hides the rest, so a reload never paints content
           and then blanks it out to fade it back in. Hiding is instant (transition:none);
           the fade runs only on the way in. */
        .reveal{transition:opacity .6s cubic-bezier(.22,1,.36,1),transform .6s cubic-bezier(.22,1,.36,1)}
        html.sr-on .reveal:not(.is-visible){opacity:0;transform:translateY(22px);transition:none}
        .reveal-group > *{transition:opacity .5s cubic-bezier(.22,1,.36,1),transform .5s cubic-bezier(.22,1,.36,1)}
        html.sr-on .reveal-group:not(.is-visible) > *{opacity:0;transform:translateY(18px);transition:none}
        @for ($i = 1; $i <= 10; $i++)
        .reveal-group.is-visible > *:nth-child({{ $i }}){transition-delay:{{ $i * 0.06 }}s}
        @endfor
        @media (prefers-reduced-motion: reduce){
            html.sr-on .reveal,html.sr-on .reveal-group > *{opacity:1!important;transform:none!important;transition:none!important}
        }

        /* Hero content's one-shot entrance on first paint — no observer needed,
           it's above the fold so "scrolled into view" is immediate anyway. */
        @keyframes fadeInUp{from{opacity:0;transform:translateY(16px)}to{opacity:1;transform:translateY(0)}}
        .animate-fade-in-up{animation:fadeInUp .7s cubic-bezier(.22,1,.36,1) both}

        /* Slow-panning gradient for the default (no-banner-configured) hero — used via
           Tailwind's arbitrary `animate-[gradientPan_8s_ease_infinite]` on home.blade.php,
           which only emits the `animation:` declaration and expects this keyframe to
           already exist (Tailwind doesn't generate @keyframes from arbitrary values). */
        @keyframes gradientPan{0%,100%{background-position:0% 50%}50%{background-position:100% 50%}}
        @media (prefers-reduced-motion: reduce){ .animate-\[gradientPan_8s_ease_infinite\]{animation:none} }

        /* Soft breathing glow for the one hero CTA that should feel "alive"
           without every button on the page competing for attention. */
        /* A soft ring expanding out behind the button, drawn by ::after and animated with
           transform/opacity only (GPU-composited) — the old box-shadow keyframes repainted on
           the main thread every frame (PageSpeed "non-composited animation"). */
        @keyframes ctaGlow{0%{transform:scale(1);opacity:.7}100%{transform:scale(1.18,1.55);opacity:0}}
        .btn-glow{position:relative;isolation:isolate}
        .btn-glow::after{content:'';position:absolute;inset:0;z-index:-1;border-radius:inherit;background:rgba(255,255,255,.6);pointer-events:none;animation:ctaGlow 2.2s ease-out infinite}
        @media (prefers-reduced-motion: reduce){ .btn-glow::after{animation:none;opacity:0} }

        /* Decorative loops (announcement stripes/shine, floating service icons, spinning
           category rings, CTA glow, reviews marquee, hero slow zoom) hold still until the
           visitor's first scroll/tap/key/mouse move (the .mv-live class, set by the small
           script in <head>). Until then the screen is already complete — a page that keeps
           moving on its own reads to PageSpeed as still loading (Speed Index), and nobody is
           looking at the motion before they've touched the page anyway. */
        html:not(.mv-live) .announcement-drift, html:not(.mv-live) .announcement-glint,
        html:not(.mv-live) .icon-float, html:not(.mv-live) .category-ring::before,
        html:not(.mv-live) .btn-glow::after, html:not(.mv-live) .animate-marquee { animation-play-state: paused; }
        html:not(.mv-live) .btn-glow::after { opacity: 0; }

        /* Home hero: the active dot's fill is the autoplay timer (its animationend advances the slide). */
        .hero-prog { width: 0; animation: heroProg 5.5s linear forwards; }
        @keyframes heroProg { to { width: 100%; } }

        /* Shared "acknowledged" micro-interaction for the wishlist heart and quick-add-
           to-cart button — a quick overshoot pop on activation rather than a flat color
           swap, so the click feels registered. */
        @keyframes popBounce{0%{transform:scale(1)}30%{transform:scale(1.35)}55%{transform:scale(.9)}100%{transform:scale(1)}}
        .pop-bounce{animation:popBounce .45s ease-out}
        @media (prefers-reduced-motion: reduce){ .pop-bounce{animation:none} }

        /* Gentle, continuous float for the trust-bar icon circles (Free Shipping/Secure
           Payment/Easy Returns/24-7 Support) — an "always alive" idle animation instead of
           one that only reacts to hover. Staggered per icon via .icon-float-1..4 so they
           drift slightly out of phase rather than bobbing in unison, which reads as more
           organic than four icons moving in lockstep. */
        @keyframes iconFloat{0%,100%{transform:translateY(0)}50%{transform:translateY(-5px)}}
        .icon-float{animation:iconFloat 3s ease-in-out infinite}
        .icon-float-1{animation-delay:0s}
        .icon-float-2{animation-delay:.3s}
        .icon-float-3{animation-delay:.6s}
        .icon-float-4{animation-delay:.9s}
        @media (prefers-reduced-motion: reduce){ .icon-float{animation:none} }

        /* Continuously-rotating gradient ring for the homepage "Shop by Category" circles
           — a conic-gradient spun via an animated custom property (not a `transform:
           rotate()` on the whole ring, which would spin the photo inside it too) so only
           the colored border itself appears to revolve. @property is what makes the angle
           animatable/interpolated at all; browsers without it (very old Safari/Firefox)
           just see a static gradient at 0deg — a harmless fallback, not a broken one. */
        /* Performance: the gradient sits on a ::before layer that's rotated with `transform`
           (GPU-composited) — animating the custom property directly forced a style recalc +
           repaint of every ring on every frame, on the main thread, for as long as the page
           was open (Lighthouse: non-composited animation). Only the layer behind the white
           inner disc spins, so the photo stays still exactly as before; overflow + the
           ring's own rounded-full clip the spinning square to the circle. */
        @keyframes categoryRingSpin { to { transform: rotate(360deg); } }
        .category-ring { overflow: hidden; isolation: isolate; }
        .category-ring::before {
            content: ''; position: absolute; inset: 0; z-index: -1;
            background: conic-gradient(rgb(var(--brand-400)), rgb(var(--secondary-400)), rgb(var(--secondary-500)), rgb(var(--brand-400)));
            animation: categoryRingSpin 4s linear infinite;
            will-change: transform;
        }
        @media (prefers-reduced-motion: reduce){ .category-ring::before{animation:none} }

        /* iOS-style "spring" release on tap — used together with an active:scale-* utility
           (Tailwind handles the :active state itself; this only swaps the easing curve for
           the snap-back so it overshoots slightly instead of a flat ease, the small detail
           that makes a tap feel tactile rather than just a a plain size change). */
        .tap-spring{transition-timing-function:cubic-bezier(.34,1.56,.64,1)}

        /* showToast() entrance/exit — slides in from the right and fades, reverses
           on the way out (class added by the same setTimeout that schedules removal). */
        @keyframes toastIn{from{opacity:0;transform:translateX(24px)}to{opacity:1;transform:translateX(0)}}
        @keyframes toastOut{from{opacity:1;transform:translateX(0)}to{opacity:0;transform:translateX(24px)}}
        .toast-pop{animation:toastIn .35s cubic-bezier(.22,1,.36,1) both}
        .toast-pop-out{animation:toastOut .25s ease-in both}
        @media (prefers-reduced-motion: reduce){ .toast-pop,.toast-pop-out{animation:none} }

        /* Tailwind's built-in animate-ping/animate-bounce/animate-pulse don't come with a
           reduced-motion guard out of the box — added once here so every use of them
           site-wide (the floating contact widget included) respects the preference. */
        @media (prefers-reduced-motion: reduce){
            .animate-ping,.animate-bounce,.animate-pulse{animation:none!important}
        }
        @if(setting('image_protection_enabled', '1') == '1')
        /* Content protection (Admin > Settings > Security) — pairs with the contextmenu/
           dragstart JS below. Only removes the *drag-to-save* affordance; pointer-events
           stays default so images are still clickable (product links, the zoom lens, etc).
           Doesn't touch text selection anywhere else on the page. */
        img{-webkit-user-drag:none;-moz-user-select:none;user-select:none}
        @endif
    </style>
    {{-- Raw, not escaped — this is admin-entered CSS source, not user content. {{ }} would
         HTML-entity-escape every quote (font-family: 'Georgia' → &#039;Georgia&#039;), which
         a <style> tag never decodes back — silently corrupting any real-world CSS that uses
         quotes at all (which is most of it: quoted font names, content:"", url("...")). --}}
    {{-- page/section CSS pushed from the views (@push('head-styles')): in <head>, so a streamed page
         never paints those parts unstyled first; data-turbo-track=dynamic lets Turbo drop it on the next page --}}
    @stack('head-styles')
    @if($customCss)<style>{!! $customCss !!}</style>@endif
    {{-- Turbo Drive (resources/js/app.js) swaps <body> on navigation instead of doing a
         real browser load, so these external tracking scripts only ever execute once —
         Turbo's own head-merging correctly recognizes the unchanged <script src> and
         skips re-running it. The page-view calls below are moved into a turbo:load
         listener instead of firing inline, so every virtual navigation (not just the
         very first real one) still counts as a page view, with nothing double-counted. --}}
    @if($gaId || $adsConversionId)
    {{-- gtag.js (~176 KB) is fetched once the page has finished loading, or at the visitor's
         first scroll/tap/key, whichever is first — not from <head>, where on a phone it competed
         with the hero banner for bandwidth (PageSpeed: LCP image waited 1.6 s to even start).
         Nothing is lost: gtag() below only queues into dataLayer, and gtag.js sends the whole
         queue (config, page_view, ecommerce events) when it arrives. --}}
    <script>
    (function (w, d) {
        if (w.__mvGtagQueued) return;
        w.__mvGtagQueued = true;
        // one at a time with the other trackers, in idle time (partials/after-paint: mvLoadLater)
        w.mvLoadLater(function () {
            var s = d.createElement('script'); s.async = true;
            s.src = 'https://www.googletagmanager.com/gtag/js?id={{ $gaId ?: $adsConversionId }}';
            d.head.appendChild(s);
        });
    })(window, document);
    </script>
    <script>
        window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());
        @if($googleEnhancedOn && $trackingData['google'])gtag('set','user_data',{!! Js::from($trackingData['google']) !!});@endif
        {{-- Configured once with automatic page views off, then exactly one page_view per
             Turbo navigation (turbo:load also fires for the first load). Re-running config on
             every navigation re-sent a page view each time, on top of GA4's own history-change
             tracking — double-counted views. In GA4 → Data streams → Enhanced measurement →
             Page views → advanced settings, turn OFF "Page changes based on browser history
             events" so GA4 doesn't add its own on top of these. --}}
        @if($gaId)gtag('config','{{ $gaId }}',{send_page_view:false});@endif
        @if($adsConversionId)gtag('config','{{ $adsConversionId }}');@endif
        @if($gaId)
        document.addEventListener('turbo:load', function () {
            gtag('event', 'page_view', { send_to: '{{ $gaId }}', page_location: location.href, page_title: document.title, page_referrer: window.mvLastUrl || document.referrer });
            window.mvLastUrl = location.href;
        });
        @endif
    </script>
    @endif
    {{-- The page before this one: after a Turbo visit document.referrer still names the site the
         visitor first came from, so on-page trackers (blog/partials/tracker) read window.mvCurUrl —
         at the time body scripts run it still holds the previous page (turbo:load comes after). --}}
    <script>if(!window.__mvNav){window.__mvNav=1;document.addEventListener('turbo:load',function(){window.mvCurUrl=location.href;});}</script>
    @if($blogAds)
    {{-- a click into the blog goes straight to a normal page load (one request, not Turbo's
         fetch + the reload the meta above would then ask for), so its ads render --}}
    <script>if(!window.__mvAdNav){window.__mvAdNav=1;var mvBlog=function(h){try{var u=new URL(h,location.href);return u.origin===location.origin&&/^\/blog(\/|$)/.test(u.pathname)?u:null;}catch(x){return null;}};document.addEventListener('turbo:before-visit',function(e){var u=mvBlog(e.detail.url);if(u){e.preventDefault();location.href=u.href;}});document.addEventListener('turbo:before-prefetch',function(e){if(mvBlog(e.target.href))e.preventDefault();});}</script>
    @endif
    <script>
    /*
     * Ecommerce analytics — one sender for every GA4 event (gtag) and its GTM twin (dataLayer),
     * so all of them share one shape and one product ID (see tracking_item() in helpers):
     *
     *   view_item_list  a product grid (homepage section, shop/category/brand page, related
     *                   products) scrolls into view — every [data-track-list] container
     *   select_item     a product card is clicked
     *   add_to_cart / remove_from_cart / view_item / begin_checkout / purchase — fired by the
     *                   pages that own them, through mvTrack()
     *
     * The list a product was picked from is remembered per product (sessionStorage) and attached
     * as item_list_name to its later add_to_cart / checkout / purchase events — so GA4's
     * "Item list name" dimension shows which homepage section or page actually sells.
     * Guarded: Turbo re-runs <body> scripts on each visit; the listeners must exist only once.
     */
    if (!window.mvTrack) (function () {
        var currency = {!! Js::from(setting('currency_code', 'BDT')) !!};
        function listOf(id) { try { return sessionStorage.getItem('mv_list:' + id) || ''; } catch (e) { return ''; } }
        function remember(id, list) { try { if (list) sessionStorage.setItem('mv_list:' + id, list); } catch (e) {} }
        function cardItem(el) { try { return JSON.parse(el.getAttribute('data-track-item')); } catch (e) { return null; } }
        function listName(el) { var c = el && el.closest('[data-track-list]'); return c ? c.getAttribute('data-track-list') : ''; }

        window.mvTrack = function (event, data) {
            data = Object.assign({ currency: currency }, data || {});
            if (data.items) {
                data.items = data.items.map(function (it) {
                    var o = Object.assign({}, it);
                    o.item_id = String(o.item_id);
                    if (!o.item_list_name && listOf(o.item_id)) o.item_list_name = listOf(o.item_id);
                    return o;
                });
            }
            // sent after the screen has answered the tap: gtag and a GTM dataLayer push run every
            // matching tag synchronously, which used to sit between a tap and the next frame (INP)
            window.mvAfterPaint(function () {
                if (typeof gtag === 'function') gtag('event', event, data);
                window.dataLayer = window.dataLayer || [];
                window.dataLayer.push({ ecommerce: null }); // GTM: clear the previous ecommerce object
                window.dataLayer.push({ event: event, ecommerce: data });
            });
        };
        // GA4 item for a product card (its data-track-item JSON), tagged with the list it sits in
        window.mvCardItem = function (el) {
            var card = el && el.closest('[data-track-item]');
            var it = card && cardItem(card);
            if (it && listName(card)) it.item_list_name = listName(card);
            return it;
        };

        var io = 'IntersectionObserver' in window ? new IntersectionObserver(function (entries) {
            entries.forEach(function (en) {
                if (!en.isIntersecting) return;
                var list = en.target.getAttribute('data-track-list');
                var items = [].slice.call(en.target.querySelectorAll('[data-track-item]'), 0, 30)
                    .map(function (card, i) { var it = cardItem(card); if (it) { it.item_list_name = list; it.index = i; } return it; })
                    .filter(Boolean);
                if (!items.length) return; // a lazy section still loading — reported once its cards are in
                io.unobserve(en.target);
                window.mvTrack('view_item_list', { item_list_name: list, items: items });
            });
        }, { threshold: 0.25 }) : null;
        document.addEventListener('turbo:load', function () {
            if (io) document.querySelectorAll('[data-track-list]').forEach(function (c) { io.observe(c); });
        });

        document.addEventListener('click', function (e) {
            var a = e.target.closest && e.target.closest('a[href]');
            var it = a && window.mvCardItem(a);
            if (!it) return;
            remember(it.item_id, it.item_list_name);
            window.mvTrack('select_item', { item_list_name: it.item_list_name || undefined, items: [it] });
        }, true);
        window.mvRememberList = remember;
    })();
    </script>
    @include('partials.tracking.tag-manager-clarity')
    @include('partials.tracking.live-heartbeat', ['turbo' => true])
    @include('partials.tracking.device-id')
    @if($pixelOn)
    <script>
        {{-- Facebook's standard snippet, except fbevents.js (~200 KB, ~400 ms of main-thread
             blocking on a mid-range phone per Lighthouse) is fetched only after the page has
             finished loading (+4 s) or on the visitor's first scroll/tap/keypress, whichever
             comes first. The fbq() stub below exists immediately and queues every call
             (init, PageView, AddToCart, Purchase…) — fbevents.js replays the queue when it
             arrives, so no event is dropped, they're just sent a moment later. --}}
        !function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];
            f.mvLoadLater(function(){if(t)return;t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)});
        }(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');
        {{-- The pixel fires its own PageView (with its own id) whenever the URL changes through the
             History API — i.e. on every Turbo navigation — so the page's PageView went out twice /
             without the id the server's copy carries. Off: the turbo:load PageView below is the one. --}}
        fbq.disablePushState = true;
        fbq.allowDuplicatePageViews = true; // …and lets that one through on every Turbo page, not only the first
        fbq('set','autoConfig',false,'{{ $pixelId }}');
        fbq('init','{{ $pixelId }}'@if($fbAdvancedMatchingOn && $fbPixelMatch), {!! Js::from($fbPixelMatch) !!}@endif);
        {{-- each page's own event id rides on <body data-pv> (Turbo swaps the body), matching the server's PageView --}}
        document.addEventListener('turbo:load', function () { var id = document.body.dataset.pv; fbq('track','PageView',{},id ? {eventID:id} : undefined); });
    </script>
    @endif
</head>
{{-- mobileOpen/its body-scroll-lock effect live here (not on a div wrapping just the
     header) on purpose: position:sticky only has room to "stick" within its own
     containing block, and a wrapper div holding nothing but the ~70px-tall header
     would make THAT the containing block — sticky would run out of room and start
     scrolling away almost immediately. <body> spans the whole page, so the header
     (now a direct child of it, see below) has the full page height to stick within,
     same as before the off-canvas drawer was introduced. Confirmed by reproducing the
     broken behavior with the old wrapper and fixing it by removing it. --}}
<body data-theme-key="site-theme" @if($pvEventId) data-pv="{{ $pvEventId }}" @endif x-data="{ mobileOpen: false }" x-effect="document.documentElement.style.overflow = mobileOpen ? 'hidden' : ''; document.documentElement.classList.toggle('menu-open', mobileOpen)" class="{{ request()->routeIs('cart.index', 'checkout.index') ? 'shop-focus' : '' }} bg-gray-100 dark:bg-gray-950 font-sans antialiased transition-colors pb-[calc(4.9rem_+_env(safe-area-inset-bottom))] md:pb-0">

@include('partials.delivery-loader')
@include('partials.confirm-modal')

@php
// withCount (one extra query per level, not one per child) rather than $child->products()->count()
// in the dropdown below — this header renders on every storefront page, so an N+1 there would
// mean dozens of extra COUNT queries on every single page load.
// Same for every visitor, so cached (StorefrontCache resets it whenever a category changes).
$navCategories = \App\Support\StorefrontCache::remember('nav_categories', fn () => \App\Models\Category::with(['children' => fn($q) => $q->active()->orderBy('sort_order')->withCount('products')])
    ->whereNull('parent_id')->active()->orderBy('sort_order')->take(12)->get());
@endphp

{{-- Top Utility Bar (the Clean header has its own strip with these links) --}}
@if($topBarEnabled && $headerLayout !== 'clean')
<div class="bg-gray-800 text-gray-300 text-xs hidden md:block">
    <div class="max-w-[1200px] mx-auto px-4 flex items-center justify-between h-8">
        <div class="flex items-center gap-4">
            <span>{{ $topbarText ?: t('header.welcome_default', 'Welcome to :site', ['site' => $siteName], 'header') }}</span>
            <span class="text-gray-600">|</span>
            <a href="{{ auth()->check() ? route('vendor.apply') : route('register', ['intent' => 'vendor']) }}" class="hover:text-white transition">{{ t('header.sell_on', 'Sell on :site', ['site' => $siteName], 'header') }}</a>
        </div>
        <div class="flex items-center gap-4">
            @if($topbarPhone)
                <a href="tel:{{ preg_replace('/[^0-9+]/', '', $topbarPhone) }}" class="hover:text-white transition flex items-center gap-1.5">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
                    {{ $topbarPhone }}
                </a>
                <span class="text-gray-600">|</span>
            @endif
            @if($topbarEmail)
                {{-- email_off: otherwise Cloudflare scrambles the address and adds a render-blocking
                     decoder script near the top of every page (PageSpeed: ~150 ms). --}}
                <!--email_off--><a href="mailto:{{ $topbarEmail }}" class="hover:text-white transition flex items-center gap-1.5">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                    {{ $topbarEmail }}
                </a><!--/email_off-->
                <span class="text-gray-600">|</span>
            @endif
            <a href="{{ route('guest.order.track.form') }}" class="hover:text-white transition">{{ t('header.track_order', 'Track Order', [], 'header') }}</a>
            <span class="text-gray-600">|</span>
            <a href="{{ route('faq') }}" class="hover:text-white transition">{{ t('header.help_center', 'Help Center', [], 'header') }}</a>
        </div>
    </div>
</div>
@endif

{{-- Announcement Bar — a pulsing dot + continuous "flowing" motion (drift + glint, see
     the <style> block above) over whatever bg/text color the admin picked (Settings ->
     Header), so a plain promo line reads as a living, attention-grabbing banner rather
     than inert text, without touching the admin's own color choices. --}}
@if($announcementEnabled && $announcementText && request()->routeIs('home')) {{-- the offer bar only on the home page: on product / cart / checkout pages it just pushes the product down --}}
@php
    // a coupon in the admin's text ("Use code SAVE02 …") becomes a tap-to-copy ticket
    $annPlain = trim(html_entity_decode(strip_tags($announcementText)));
    $annCode = preg_match('/\bcode\b\s*[:\-–]?\s*["“\']?([A-Z0-9][A-Z0-9_-]{2,19})\b/iu', $annPlain, $annM) ? strtoupper($annM[1]) : null;
@endphp
{{-- 2026-11 redesign: an animated offer ticket — the admin's colours with a soft light sweep, a
     wiggling gift, the text gliding by when it's longer than the screen, and the coupon code as a
     perforated "ticket" chip: tap → copied (with a little confetti), and the cart / checkout
     coupon box fills it in by itself (partials/coupon-box). Dismissed = gone for this visit. --}}
<style>
    .ann { position: relative; overflow: hidden; display: flex; align-items: center; gap: .55rem; min-height: 2.6rem; padding: .35rem .5rem .35rem .75rem; color: var(--ann-fg);
        background: linear-gradient(110deg, var(--ann-bg), color-mix(in srgb, var(--ann-bg) 70%, #000) 55%, var(--ann-bg)); font-size: .82rem; font-weight: 700; }
    .ann-sweep { position: absolute; inset: 0; pointer-events: none; background: linear-gradient(100deg, transparent 30%, rgba(255, 255, 255, .22) 45%, transparent 60%); transform: translateX(-100%); animation: annSweep 3.8s ease-in-out infinite; }
    @keyframes annSweep { 0%, 35% { transform: translateX(-100%); } 75%, 100% { transform: translateX(100%); } }
    .ann-gift { position: relative; font-size: 1.15rem; line-height: 1; flex-shrink: 0; transform-origin: 50% 90%; animation: annWiggle 2.6s ease-in-out infinite; }
    @keyframes annWiggle { 0%, 60%, 100% { transform: rotate(0) scale(1); } 66% { transform: rotate(-14deg) scale(1.12); } 72% { transform: rotate(12deg) scale(1.12); } 78% { transform: rotate(-8deg); } 84% { transform: rotate(5deg); } }
    .ann-box { position: relative; flex: 1; min-width: 0; overflow: hidden; white-space: nowrap; }
    .ann-box:has(.is-ticker) { -webkit-mask-image: linear-gradient(90deg, transparent, #000 6%, #000 90%, transparent); mask-image: linear-gradient(90deg, transparent, #000 6%, #000 90%, transparent); }
    .ann-track { display: inline-block; }
    .ann-track.is-ticker { animation: annTick var(--ann-dur, 14s) linear infinite; }
    .ann:hover .ann-track.is-ticker, .ann:focus-within .ann-track.is-ticker { animation-play-state: paused; }
    .ann-gap { display: inline-block; padding: 0 1.2rem; opacity: .7; }
    @keyframes annTick { to { transform: translateX(-50%); } }
    /* the coupon "ticket": perforated edge, notches, a light glint running over it */
    .ann-code { position: relative; flex-shrink: 0; display: flex; flex-direction: column; align-items: center; line-height: 1; padding: .32rem .7rem .28rem; border-radius: .55rem;
        background: #fff; color: var(--ann-bg); border: 1.5px dashed color-mix(in srgb, var(--ann-bg) 55%, #fff); box-shadow: 0 4px 14px -4px rgba(0, 0, 0, .35); overflow: visible;
        animation: annPulse 2.6s ease-in-out infinite; }
    .ann-code::before, .ann-code::after { content: ''; position: absolute; top: 50%; width: .6rem; height: .6rem; border-radius: 999px; background: var(--ann-bg); transform: translateY(-50%); }
    .ann-code::before { left: -.36rem; } .ann-code::after { right: -.36rem; }
    @keyframes annPulse { 0%, 100% { transform: scale(1); } 50% { transform: scale(1.06); } }
    .ann-code:active { transform: scale(.94); }
    .ann-code-val { font-size: .86rem; font-weight: 900; letter-spacing: .06em; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
    .ann-code-tip { font-size: .55rem; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; opacity: .75; margin-top: .14rem; }
    .ann-bit { position: absolute; left: 50%; top: 50%; width: 6px; height: 6px; border-radius: 2px; pointer-events: none; animation: annBit .85s cubic-bezier(.2, .7, .3, 1) forwards; }
    @keyframes annBit { 0% { transform: translate(-50%, -50%) scale(1) rotate(0); opacity: 1; } 100% { transform: translate(calc(-50% + var(--dx)), calc(-50% + var(--dy))) scale(.6) rotate(220deg); opacity: 0; } }
    .ann-x { position: relative; flex-shrink: 0; width: 1.6rem; height: 1.6rem; border-radius: 999px; display: flex; align-items: center; justify-content: center; color: var(--ann-fg); opacity: .75; }
    .ann-x:hover { opacity: 1; background: rgba(255, 255, 255, .15); }
    @media (min-width: 768px) { .ann { justify-content: center; } .ann-box { flex: 0 1 auto; } }
    @media (prefers-reduced-motion: reduce) { .ann-sweep, .ann-gift, .ann-code, .ann-track.is-ticker { animation: none; } }
</style>
<div class="ann" style="--ann-bg: {{ $announcementBg }}; --ann-fg: {{ $announcementColor }};" role="region" aria-label="Offer"
     x-data="{
        show: true, copied: false, ticker: false,
        init() {
            try { if (sessionStorage.getItem('ann-closed') === @js(md5($announcementText))) this.show = false; } catch (e) {}
            this.$nextTick(() => {
                const box = this.$refs.box, track = this.$refs.track;
                if (!box || !track || track.scrollWidth <= box.clientWidth + 2 || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
                track.innerHTML = track.innerHTML + '<span class=&quot;ann-gap&quot; aria-hidden=&quot;true&quot;>✦</span>' + track.innerHTML;
                track.style.setProperty('--ann-dur', Math.max(9, track.scrollWidth / 45) + 's');
                this.ticker = true;
            });
        },
        close() { this.show = false; try { sessionStorage.setItem('ann-closed', @js(md5($announcementText))); } catch (e) {} },
        copy(code) {
            const done = () => {
                this.copied = true;
                try { localStorage.setItem('mv-coupon', code); } catch (e) {}
                this.burst(); try { navigator.vibrate && navigator.vibrate(10); } catch (e) {}
                setTimeout(() => this.copied = false, 2200);
            };
            if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(code).then(done, done); else done();
        },
        burst() {
            if (matchMedia('(prefers-reduced-motion: reduce)').matches) return;
            const chip = this.$refs.chip; if (!chip) return;
            const colors = ['#fde047', '#f472b6', '#60a5fa', '#34d399', '#fb923c', '#ffffff'];
            for (let i = 0; i < 14; i++) {
                const s = document.createElement('i');
                const a = (Math.PI * 2 * i) / 14 + Math.random() * .4, d = 28 + Math.random() * 26;
                s.className = 'ann-bit';
                s.style.cssText = `--dx:${Math.cos(a) * d}px;--dy:${Math.sin(a) * d}px;background:${colors[i % colors.length]}`;
                chip.appendChild(s); setTimeout(() => s.remove(), 900);
            }
        },
     }"
     x-show="show" x-transition.opacity.duration.300ms>
    <span class="ann-sweep" aria-hidden="true"></span>
    <span class="ann-gift" aria-hidden="true">🎁</span>
    <div class="ann-box" x-ref="box">
        <span class="ann-track" :class="ticker && 'is-ticker'" x-ref="track">{!! $announcementText !!}</span>
    </div>
    @if($annCode)
        <button type="button" class="ann-code" x-ref="chip" @click="copy(@js($annCode))">{{-- named by its own visible text ("SAVE02 Tap to copy"): an aria-label that didn't start with it failed Lighthouse --}}
            <span class="ann-code-val" x-text="copied ? '✓ Copied' : @js($annCode)">{{ $annCode }}</span>
            <span class="ann-code-tip" x-text="copied ? 'Auto-filled at checkout' : 'Tap to copy'">Tap to copy</span>
        </button>
    @endif
    <button type="button" class="ann-x" @click="close()" aria-label="Dismiss offer">
        <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
    </button>
</div>
@endif

{{-- Main Header --}}
{{-- Frosted-glass header when sticky — content actually scrolls underneath it, so the
     translucency + blur reads as real depth (iOS navigation-bar style) rather than a flat
     opaque bar; a non-sticky header has nothing moving under it to blur, so it stays solid. --}}
{{-- mobileOpen lives on <body> (see the <body> tag above), not on a div wrapping just
     the header: that also conveniently solves the drawer's own positioning need —
     the drawer below is `position: fixed`, and a sticky header has `backdrop-blur-xl`
     (a CSS filter, which like `transform` makes its element a containing block for
     fixed descendants); as a sibling of <header> rather than nested inside it, the
     drawer isn't affected by that at all. --}}
<header class="{{ $stickyHeader ? 'bg-white/75 dark:bg-gray-900/75 backdrop-blur-xl backdrop-saturate-150 sticky top-0' : 'bg-white dark:bg-gray-900' }} {{ $headerLayout === 'clean' ? 'chx-header' : '' }} shadow-sm z-50 transition-colors">
    @if($headerLayout === 'clean')
    {{-- Clean layout: phones get partials/storefront/header-clean-mobile, desktop partials/storefront/header-clean --}}
    @include('partials.storefront.header-clean-mobile', ['part' => 'top'])
    <div class="hidden md:block">@include('partials.storefront.header-clean')</div>
    @else
    {{-- pt-2 on mobile only (zeroed again at md:) is the gap that lets the capsule below
         read as floating off the top, rather than filling the strip edge-to-edge — the
         translucent/blurred header background shows through that gap. No matching pb-2: a
         gap at the BOTTOM too left a sliver where the header's own blurred backdrop sat
         between the capsule and whatever's first on the page — fine over plain white, but
         visibly off wherever the page opens on a colored section (a hero banner's red/orange
         bleeding faintly through the blur right under the capsule, reading as a stray line).
         Flush at the bottom avoids that regardless of what color the page starts with. --}}
    {{-- px-2 (was px-4) on mobile — this outer inset plus the capsule's own inner padding
         below stack together, and on the narrowest common phone widths (320-375px) the
         combined total left too little room for the logo + full action-icon row; see
         header-logo.blade.php for the matching logo-size reduction. --}}
    <div class="max-w-[1200px] mx-auto px-2 md:px-4 pt-2 md:pt-0">
        {{-- Floating capsule on mobile: a near-opaque rounded card with its own warm-tinted
             shadow, sitting on top of the translucent blurred header strip above — one layer
             floating on another, rather than everything living flush in a single flat bar.
             `md:contents` makes this div generate no box at all from md: up, so desktop's
             layout (and every class on the row inside) is completely untouched — this is
             purely a mobile presentation wrapper, not a structural change. --}}
        <div class="md:contents rounded-2xl md:rounded-none bg-white/95 dark:bg-gray-900/95 md:bg-transparent shadow-[0_4px_20px_-2px_rgb(var(--brand-500)/0.18)] dark:shadow-[0_4px_20px_-2px_rgba(0,0,0,0.5)] md:shadow-none ring-1 ring-orange-100/70 dark:ring-gray-800/80 md:ring-0 px-2 md:px-0 transition-colors">
        @if($headerLayout === 'centered')
            {{-- Centered layout: logo on its own row, search + actions below --}}
            <div class="flex flex-col items-center py-3 gap-2">
                @include('partials.storefront.header-logo')
                <div class="flex items-center justify-between w-full gap-4">
                    @include('partials.storefront.header-search')
                    @include('partials.storefront.header-actions')
                </div>
            </div>
        @else
            {{-- Default / minimal layout: single row. gap-2 (was gap-4) on mobile — every
                 pixel here was part of the same narrow-phone overflow this section's other
                 edits address. --}}
            <div class="flex items-center justify-between h-16 md:h-20 gap-2 md:gap-4">
                @include('partials.storefront.header-logo')
                @if($headerLayout !== 'minimal')
                    @include('partials.storefront.header-search')
                @endif
                @include('partials.storefront.header-actions')
            </div>
        @endif
        </div>
    </div>

    {{-- Category Navigation Bar --}}
    @if($headerLayout !== 'minimal')
    <div class="bg-orange-700 hidden md:block border-t border-orange-600">
        {{-- Used to just overflow-x-auto scroll when there were too many categories to fit —
             no visible scrollbar/affordance on desktop meant the tail end (often "All
             Products") just looked cut off at the window edge, easy to miss entirely.
             Now measures each category pill's own width once on load (their widths are
             fixed regardless of container size, so that measurement never goes stale),
             and on every resize works out how many fit before "Blogs"/"All Products" at
             the end — whatever doesn't fit collapses into a "More" dropdown instead of
             silently disappearing off-screen. --}}
        <div class="max-w-[1200px] mx-auto px-4 flex items-center"
             x-data="{
                cutoffIndex: 9999,
                itemWidths: [],
                init() {
                    this.$nextTick(() => {
                        this.itemWidths = Array.from(this.$refs.track.children).map(el => el.offsetWidth);
                        this.recalc();
                    });
                    let t;
                    // removed again on the next Turbo visit — otherwise every page visited left one
                    // behind, measuring a menu that's no longer on the page (a JS error on resize,
                    // which on phones includes the keyboard opening)
                    const onResize = () => { clearTimeout(t); t = setTimeout(() => this.recalc(), 150); };
                    window.addEventListener('resize', onResize);
                    document.addEventListener('turbo:before-render', () => window.removeEventListener('resize', onResize), { once: true });
                },
                recalc() {
                    if (!this.itemWidths.length || !this.$refs.track || !this.$refs.track.isConnected) return;
                    const containerWidth = this.$refs.track.clientWidth;
                    // Everything fits with room to spare — show it all, no 'More' needed
                    // (checked before reserving space for a button that wouldn't even show).
                    const total = this.itemWidths.reduce((a, b) => a + b, 0);
                    if (total <= containerWidth) { this.cutoffIndex = this.itemWidths.length; return; }
                    const moreReserve = 90; // enough room for the 'More N' trigger itself
                    let used = 0, cutoff = this.itemWidths.length;
                    for (let i = 0; i < this.itemWidths.length; i++) {
                        if (used + this.itemWidths[i] + moreReserve > containerWidth) { cutoff = i; break; }
                        used += this.itemWidths[i];
                    }
                    this.cutoffIndex = cutoff;
                },
             }">
            {{-- flex-1 + min-w-0 (not the items-'natural size' default) is what makes
                 clientWidth below actually mean "space left after the More button, Blogs,
                 and All Products" instead of this track's own unconstrained content width. --}}
            <div class="flex items-center flex-1 min-w-0 overflow-hidden" x-ref="track">
            @foreach($navCategories as $navCat)
                {{-- The panel below is x-teleport'd to <body> rather than left in place —
                     <header> gets backdrop-blur-xl when sticky (frosted-glass effect), and
                     backdrop-filter, like transform, makes its element the containing block for
                     `position:fixed` descendants. Left in place, this panel's top/left (computed
                     from getBoundingClientRect(), i.e. viewport-relative) would land relative to
                     <header>'s own box instead of the viewport — rendering the whole panel
                     shifted down by however tall the bars above <header> are, with a gap where
                     the hero content shows through underneath. Same fix already used for the
                     mobile drawer and the admin orders inline-status dropdown. top/left are
                     recomputed on every open (not just once) since window width (and so which
                     categories are even visible vs. collapsed into "More") can change between
                     opens — a stale position from an earlier open would drift as the trigger's
                     own position changes. 256 below is w-64 in px (the panel's own fixed width)
                     — clamping against it keeps a category near the right edge from rendering
                     partly off screen. --}}
                @php $isActiveCat = request()->is('shop/category/'.$navCat->slug); @endphp
                {{-- seen: the panel's contents (sub-category rows, images, icons — ~145 KB across all
                     menus) are only built on the first hover. Before, x-teleport built every menu
                     into the page at startup, even on phones where these menus never show. --}}
                <div class="relative flex-shrink-0" x-data="{ open: false, top: 0, left: 0, panel: '', loading: false,
                        async load() {
                            if (this.panel || this.loading) return;
                            this.loading = true;
                            try { const r = await fetch('{{ route('nav.panel', $navCat->slug) }}'); if (r.ok) this.panel = await r.text(); } catch (e) {}
                            this.loading = false;
                        } }" x-show="{{ $loop->index }} < cutoffIndex" x-cloak>
                    <a href="{{ route('shop.category', $navCat->slug) }}"
                       @mouseenter="
                            @if($navCat->children->count() > 0) load(); @endif
                            open = true;
                            const r = $el.getBoundingClientRect();
                            top = r.bottom;
                            left = Math.max(12, Math.min(r.left, window.innerWidth - 256 - 12));
                       "
                       @mouseleave="open = false"
                       class="group relative inline-flex items-center gap-1 text-sm text-white whitespace-nowrap px-3 py-2.5 font-medium active:scale-95 tap-spring">
                        {{-- Animated hover pill — scales in behind the label from nothing rather
                             than an abrupt flat background swap, and stays lightly on for
                             whichever category page is currently open ("you are here"). --}}
                        <span class="absolute inset-x-1 inset-y-1 rounded-lg bg-white/15 transition-transform duration-200 ease-out {{ $isActiveCat ? 'scale-100' : 'scale-0 group-hover:scale-100' }}"></span>
                        <span class="relative group-hover:-translate-y-0.5 transition-transform duration-200 ease-out">{{ $navCat->name }}</span>
                        @if($navCat->children->count() > 0)
                            <svg class="relative w-3 h-3 opacity-75 transition-transform duration-200" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                        @endif
                        {{-- Underline sweep — grows from the center on hover (or stays grown
                             for the active category), a second "this is clickable" signal
                             beyond the pill alone. --}}
                        <span class="absolute left-1/2 bottom-1 h-0.5 bg-white dark:bg-white rounded-full -translate-x-1/2 transition-all duration-300 ease-out {{ $isActiveCat ? 'w-5' : 'w-0 group-hover:w-5' }}"></span>
                    </a>
                    @if($navCat->children->count() > 0)
                    <template x-teleport="body">
                        <div x-show="open" x-cloak
                             @mouseenter="open = true" @mouseleave="open = false"
                             x-transition:enter="transition ease-out duration-150"
                             x-transition:enter-start="opacity-0 -translate-y-1"
                             x-transition:enter-end="opacity-100 translate-y-0"
                             x-transition:leave="transition ease-in duration-100"
                             x-transition:leave-start="opacity-100"
                             x-transition:leave-end="opacity-0"
                             x-bind:style="`position:fixed; top:${top}px; left:${left}px;`"
                             class="bg-white dark:bg-gray-900 text-gray-700 dark:text-gray-300 shadow-2xl shadow-black/10 dark:shadow-black/50 rounded-xl w-64 z-[150] ring-1 ring-black/5 dark:ring-white/10 overflow-hidden">
                            {{-- Brand-gradient accent strip, same top-of-card touch used for the
                                 auth cards / announcement bar settings elsewhere in this app. No
                                 "Shop {{ '$navCat->name' }}" label beneath it — the nav link
                                 you're hovering already says which category this is, so a second
                                 copy of the same name right below it was pure redundancy. --}}
                            {{-- contents fetched on the first hover (partials/storefront/nav-panel) — not in the page HTML --}}
                            <div x-html="panel"></div>
                            <div x-show="!panel" class="p-4 space-y-2" aria-hidden="true"><div class="h-9 rounded-lg bg-gray-100 dark:bg-gray-800 animate-pulse"></div><div class="h-9 rounded-lg bg-gray-100 dark:bg-gray-800 animate-pulse"></div></div>
                        </div>
                    </template>
                    @endif
                </div>
            @endforeach
            </div>

            {{-- "More" — only the categories that didn't fit (per cutoffIndex, computed
                 above). Rendered as a second pass over the same $navCategories rather than
                 collecting overflowed items in JS, so this stays plain server-rendered
                 links (real hrefs, no client-side string-building) with x-show just
                 toggling which copy of each one is visible. --}}
            <div class="relative flex-shrink-0" x-show="cutoffIndex < {{ $navCategories->count() }}" x-cloak
                 x-data="{ open: false, seen: false, top: 0, left: 0 }"
                 @mouseenter="seen = true; open = true; const r = $el.getBoundingClientRect(); top = r.bottom; left = Math.max(12, Math.min(r.left, window.innerWidth - 256 - 12));"
                 @mouseleave="open = false">
                <button type="button" class="group relative inline-flex items-center gap-1 text-sm text-white whitespace-nowrap px-3 py-2.5 font-medium active:scale-95 tap-spring">
                    <span class="absolute inset-x-1 inset-y-1 rounded-lg bg-white/15 transition-transform duration-200 ease-out scale-0 group-hover:scale-100"></span>
                    <span class="relative group-hover:-translate-y-0.5 transition-transform duration-200 ease-out">More</span>
                    <svg class="relative w-3 h-3 opacity-75 transition-transform duration-200" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                </button>
                <template x-teleport="body">
                    <div x-show="open" x-cloak
                         @mouseenter="open = true" @mouseleave="open = false"
                         x-transition:enter="transition ease-out duration-150"
                         x-transition:enter-start="opacity-0 -translate-y-1"
                         x-transition:enter-end="opacity-100 translate-y-0"
                         x-transition:leave="transition ease-in duration-100"
                         x-transition:leave-start="opacity-100"
                         x-transition:leave-end="opacity-0"
                         x-bind:style="`position:fixed; top:${top}px; left:${left}px;`"
                         class="bg-white dark:bg-gray-900 text-gray-700 dark:text-gray-300 shadow-2xl shadow-black/10 dark:shadow-black/50 rounded-xl w-64 z-[150] ring-1 ring-black/5 dark:ring-white/10 overflow-hidden">
                        <template x-if="seen"><div>
                        <div class="h-1 bg-gradient-to-r from-orange-500 via-pink-500 to-orange-400"></div>
                        <div class="p-1.5 pt-2 max-h-[70vh] overflow-y-auto">
                            @foreach($navCategories as $navCat)
                            <a href="{{ route('shop.category', $navCat->slug) }}" x-show="{{ $loop->index }} >= cutoffIndex" x-cloak
                               class="group flex items-center gap-3 px-2.5 py-2.5 rounded-lg hover:bg-orange-50 dark:hover:bg-orange-500/10 transition-colors duration-150">
                                <span class="flex-shrink-0 w-9 h-9 rounded-lg bg-gradient-to-br from-orange-100 to-amber-50 dark:from-orange-500/20 dark:to-amber-500/10 flex items-center justify-center overflow-hidden group-hover:scale-105 transition-transform duration-200">
                                    @if($navCat->image)
                                        <img src="{{ image_thumb($navCat->image, 96) }}" alt="" width="96" height="96" loading="lazy" decoding="async" class="w-full h-full object-cover">
                                    @else
                                        <svg class="w-4 h-4 text-orange-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M20.59 13.41l-7.17 7.17a2 2 0 01-2.83 0L2 12V2h10l8.59 8.59a2 2 0 010 2.82z"/><circle cx="7" cy="7" r="1.4" fill="currentColor" stroke="none"/></svg>
                                    @endif
                                </span>
                                <span class="flex-1 min-w-0">
                                    <span class="block text-sm font-medium text-gray-700 dark:text-gray-200 group-hover:text-orange-700 dark:group-hover:text-orange-400 transition-colors truncate">{{ $navCat->name }}</span>
                                </span>
                                <svg class="w-3.5 h-3.5 flex-shrink-0 text-gray-300 dark:text-gray-600 opacity-0 -translate-x-1 group-hover:opacity-100 group-hover:translate-x-0 group-hover:text-orange-500 transition-all duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/></svg>
                            </a>
                            @endforeach
                        </div>
                        </div></template>
                    </div>
                </template>
            </div>

            {{-- A blinking "live" dot (the same ping-ring-over-solid-dot trick used for
                 "recording"/"on air" indicators elsewhere) so this one item visually stands
                 out from the plain category links next to it and actually draws a click,
                 rather than reading as just another menu entry. --}}
            <a href="{{ setting('nav_blog_url') ?: route('blog.index') }}"
               class="group relative inline-flex items-center gap-2 text-sm text-white whitespace-nowrap px-3 py-2.5 font-semibold flex-shrink-0 active:scale-95 tap-spring">
                <span class="absolute inset-x-1 inset-y-1 rounded-lg bg-white/15 scale-0 group-hover:scale-100 transition-transform duration-200 ease-out"></span>
                <span class="relative flex h-2 w-2">
                    <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-red-400 opacity-75"></span>
                    <span class="relative inline-flex rounded-full h-2 w-2 bg-red-500"></span>
                </span>
                <span class="relative group-hover:-translate-y-0.5 transition-transform duration-200 ease-out">{{ t('header.blog', 'Blogs', [], 'header') }}</span>
                <span class="absolute left-1/2 bottom-1 h-0.5 bg-white dark:bg-white rounded-full w-0 -translate-x-1/2 group-hover:w-5 transition-all duration-300 ease-out"></span>
            </a>
            <a href="{{ route('shop.index') }}" class="group relative inline-flex items-center gap-1.5 text-sm text-white whitespace-nowrap px-3 py-2.5 ml-auto font-medium active:scale-95 tap-spring">
                <span class="absolute inset-x-1 inset-y-1 rounded-lg bg-white/15 scale-0 group-hover:scale-100 transition-transform duration-200 ease-out"></span>
                <span class="relative group-hover:-translate-y-0.5 transition-transform duration-200 ease-out">{{ t('header.all_products', 'All Products', [], 'header') }}</span>
                <svg class="relative w-3.5 h-3.5 transition-transform duration-200 group-hover:translate-x-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M17 8l4 4m0 0l-4 4m4-4H3"/></svg>
            </a>
        </div>
    </div>
    @endif

    {{-- Thin branded edge along the header's bottom — desktop only now. Mobile's floating
         capsule (above) carries its own warm shadow/ring, so this full-width line underneath
         a capsule that no longer spans the full width would read as a second, disconnected
         accent rather than reinforcing the first. Still earns its place under the orange
         category bar on desktop. Pure decoration, not a focus target. --}}
    <div class="hidden md:block h-[2px] bg-gradient-to-r from-orange-400 via-red-400 to-orange-400 opacity-70" aria-hidden="true"></div>
    @endif
</header>

@if($headerLayout === 'clean')
    @include('partials.storefront.header-clean-mobile', ['part' => 'rows'])
@endif
@include('partials.storefront.mobile-scroll-search')

{{-- Backdrop — dims and blocks the page behind the drawer; tapping it closes
     the drawer, same as the X button or Escape. --}}
<div x-show="mobileOpen" x-cloak x-transition.opacity class="md:hidden fixed inset-0 bg-slate-950/60 backdrop-blur-[2px] z-[55]" @click="mobileOpen = false" aria-hidden="true"></div>
{{-- while the menu is open the bottom tab bar and floating buttons step aside (they peeked out beside the drawer) --}}
<style>.menu-open [data-bottom-nav], .menu-open [data-fab], .menu-open [data-to-top] { opacity: 0 !important; pointer-events: none !important; transition: opacity .2s; }</style>

{{-- Mobile Menu — a real off-canvas slide-in drawer (fixed over the page, its
     own scroll, a dedicated close button) rather than an in-flow accordion
     that used to just push the page content down. Every link inside closes it
     explicitly so it can never get left stuck open via bfcache back-navigation. --}}
<div x-show="mobileOpen" x-cloak
     x-transition:enter="transition ease-out duration-300" x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0"
     x-transition:leave="transition ease-in duration-200" x-transition:leave-start="translate-x-0" x-transition:leave-end="translate-x-full"
     @keydown.escape.window="mobileOpen = false"
     class="md:hidden fixed inset-y-0 right-0 z-[60] w-[85%] max-w-sm bg-white dark:bg-gray-900 shadow-2xl flex flex-col"
     style="padding-top: env(safe-area-inset-top);">
    <div class="flex items-center justify-between px-4 py-4 border-b border-gray-100 dark:border-gray-700 flex-shrink-0">
        <span class="font-bold text-gray-900 dark:text-gray-100">{{ t('header.menu', 'Menu', [], 'header') }}</span>
        <button @click="mobileOpen = false" aria-label="Close menu" class="w-9 h-9 flex items-center justify-center rounded-full hover:bg-gray-100 dark:hover:bg-gray-800 active:scale-90 tap-spring transition-transform">
            <svg class="w-5 h-5 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
        </button>
    </div>
    <div class="p-4 overflow-y-auto" style="padding-bottom: calc(1rem + env(safe-area-inset-bottom));">
        {{-- Lazy-mounted (x-if, not x-show) — this has its own x-data/fetch/debounce
             wiring, so this way Alpine never sets any of that up on page load for the
             ~most visitors who never open the mobile menu; only when mobileOpen flips
             true does it actually get built. --}}
        <template x-if="mobileOpen">
        <div class="mb-4" data-ss-drawer>
            @include('partials.storefront.smart-search', ['variant' => 'drawer'])
        </div>
        </template>
        @auth
            <div class="flex items-center gap-3 pb-3 border-b border-gray-100 dark:border-gray-700 mb-3">
                <div class="w-10 h-10 bg-gradient-to-br from-orange-400 to-red-500 rounded-full flex items-center justify-center">
                    <span class="text-white font-bold">{{ strtoupper(substr(auth()->user()->name, 0, 1)) }}</span>
                </div>
                <div>
                    <p class="font-bold text-sm text-gray-900 dark:text-gray-100">{{ auth()->user()->name }}</p>
                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ auth()->user()->email }}</p>
                </div>
            </div>
        @endauth
        <nav class="space-y-1">
            <a href="{{ route('home') }}" @click="mobileOpen = false" class="block px-3 py-2.5 text-sm text-gray-700 dark:text-gray-200 hover:bg-orange-50 dark:hover:bg-gray-800 hover:text-orange-600 rounded-lg transition">{{ t('header.home', 'Home', [], 'header') }}</a>
            <a href="{{ route('shop.index') }}" @click="mobileOpen = false" class="block px-3 py-2.5 text-sm text-gray-700 dark:text-gray-200 hover:bg-orange-50 dark:hover:bg-gray-800 hover:text-orange-600 rounded-lg transition">{{ t('header.shop_all', 'Shop All', [], 'header') }}</a>
            <a href="{{ setting('nav_blog_url') ?: route('blog.index') }}" @click="mobileOpen = false"
               class="flex items-center gap-2 px-3 py-2.5 text-sm text-gray-700 dark:text-gray-200 hover:bg-orange-50 dark:hover:bg-gray-800 hover:text-orange-600 rounded-lg transition font-medium">
                <span class="relative flex h-2 w-2">
                    <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-red-400 opacity-75"></span>
                    <span class="relative inline-flex rounded-full h-2 w-2 bg-red-500"></span>
                </span>
                {{ t('header.blog', 'Blogs', [], 'header') }}
            </a>
            @php
                $mobileCategories = $navCategories; // same top-level list as the header nav
            @endphp
            @if($mobileCategories->count() > 0)
                <div x-data="{ showCats: false }">
                    <button @click="showCats = !showCats" class="flex items-center justify-between w-full px-3 py-2.5 text-sm text-gray-700 dark:text-gray-200 hover:bg-orange-50 dark:hover:bg-gray-800 hover:text-orange-600 rounded-lg transition">
                        <span>{{ t('header.categories', 'Categories', [], 'header') }}</span>
                        <svg class="w-4 h-4 transition-transform" :class="showCats ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="showCats" x-cloak class="pl-4 space-y-1 mt-1">
                        @foreach($mobileCategories as $cat)
                            <a href="{{ route('shop.category', $cat->slug) }}" @click="mobileOpen = false" class="block px-3 py-2 text-xs text-gray-600 dark:text-gray-300 hover:bg-orange-50 dark:hover:bg-gray-800 hover:text-orange-600 rounded-lg transition">{{ $cat->name }}</a>
                        @endforeach
                        <a href="{{ route('categories.index') }}" @click="mobileOpen = false" class="block px-3 py-2 text-xs text-orange-700 dark:text-orange-300 font-semibold hover:bg-orange-50 dark:hover:bg-gray-800 rounded-lg transition">{{ t('header.view_all_categories', 'View All Categories', [], 'header') }} →</a>
                    </div>
                </div>
            @endif
            @auth
                <a href="{{ route('orders.index') }}" @click="mobileOpen = false" class="block px-3 py-2.5 text-sm text-gray-700 dark:text-gray-200 hover:bg-orange-50 dark:hover:bg-gray-800 hover:text-orange-600 rounded-lg transition">{{ t('header.my_orders', 'My Orders', [], 'header') }}</a>
                <a href="{{ route('wishlist.index') }}" @click="mobileOpen = false" class="block px-3 py-2.5 text-sm text-gray-700 dark:text-gray-200 hover:bg-orange-50 dark:hover:bg-gray-800 hover:text-orange-600 rounded-lg transition">{{ t('header.wishlist', 'Wishlist', [], 'header') }}</a>
                <a href="{{ route('account.dashboard') }}" @click="mobileOpen = false" class="block px-3 py-2.5 text-sm text-gray-700 dark:text-gray-200 hover:bg-orange-50 dark:hover:bg-gray-800 hover:text-orange-600 rounded-lg transition">{{ t('header.my_account', 'My Account', [], 'header') }}</a>
                <form method="POST" action="{{ route('logout') }}" data-turbo="false">
                    @csrf
                    <button type="submit" class="block w-full text-left px-3 py-2.5 text-sm text-red-500 hover:bg-red-50 dark:hover:bg-gray-800 rounded-lg transition">{{ t('header.logout', 'Logout', [], 'header') }}</button>
                </form>
            @else
                <a href="{{ route('login') }}" @click="mobileOpen = false" class="block px-3 py-2.5 text-sm text-orange-600 dark:text-orange-300 font-semibold hover:bg-orange-50 dark:hover:bg-gray-800 rounded-lg transition">{{ t('header.login', 'Login', [], 'header') }}</a>
                <a href="{{ route('register') }}" @click="mobileOpen = false" class="block px-3 py-2.5 text-sm text-white bg-orange-600 text-center font-semibold rounded-lg hover:bg-orange-700 transition">{{ t('header.signup', 'Sign Up', [], 'header') }}</a>
            @endauth
        </nav>
    </div>
</div>

{{-- Flash Messages --}}
@if(session('success'))
    <div class="fixed top-20 right-4 left-4 md:left-auto md:max-w-sm z-50 bg-green-500 text-white px-5 py-3 rounded-lg shadow-xl flex items-center space-x-3 fade-in" x-data x-init="setTimeout(() => $el.remove(), 4000)">
        <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
        <span class="text-sm font-medium">{{ session('success') }}</span>
    </div>
@endif
@if(session('error'))
    <div class="fixed top-20 right-4 left-4 md:left-auto md:max-w-sm z-50 bg-red-500 text-white px-5 py-3 rounded-lg shadow-xl flex items-center space-x-3 fade-in" x-data x-init="setTimeout(() => $el.remove(), 4000)">
        <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
        <span class="text-sm font-medium">{{ session('error') }}</span>
    </div>
@endif

{{-- JS-driven toasts (showToast() below) — added-to-cart/wishlist confirmations that
     fire from an AJAX response, not a page load, so they can't be server-rendered
     session flashes like the two blocks above. Same fixed position/styling, stacked
     in a column so several in quick succession don't overlap. --}}
<div id="toast-stack" class="fixed top-20 right-4 left-4 md:left-auto md:max-w-sm z-50 flex flex-col gap-2 pointer-events-none"></div>

{{-- ═══════════ FLOATING CONTACT WIDGET (admin: Settings → Social Media) ═══════════
     One button per channel, each shown only when both its link is filled in AND its
     own floating_{channel}_enabled toggle is on — independent per icon, so the admin
     can run any subset of the four rather than all-or-nothing. The pinging ring is
     Tailwind's stock animate-ping (no custom keyframes needed); reduced-motion users
     get it switched off site-wide via the rule in the <style> block above. --}}
@if(setting('floating_widget_enabled', '0') == '1')
    @php
        $floatingContacts = array_filter([
            [
                'url' => setting('whatsapp_link', ''),
                'enabled' => setting('floating_whatsapp_enabled', '1') == '1',
                'label' => 'Chat on WhatsApp',
                'bg' => '#25D366',
                'icon' => '<path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.198-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347z"/><path d="M12.004 2C6.486 2 2.01 6.477 2.01 11.994c0 1.885.522 3.647 1.428 5.153L2 22l4.965-1.404a9.958 9.958 0 004.988 1.334h.004c5.518 0 9.994-4.477 9.994-9.994C21.951 6.477 17.522 2 12.004 2zm0 18.032a8.03 8.03 0 01-4.393-1.315l-.316-.194-3.09.874.85-3.01-.207-.31a8.017 8.017 0 01-1.293-4.383c0-4.43 3.607-8.036 8.045-8.036 2.148 0 4.166.838 5.684 2.359a7.981 7.981 0 012.36 5.677c0 4.43-3.608 8.038-8.04 8.038z"/>',
            ],
            [
                'url' => setting('telegram_link', ''),
                'enabled' => setting('floating_telegram_enabled', '1') == '1',
                'label' => 'Message on Telegram',
                'bg' => '#26A5E4',
                'icon' => '<path d="M21.94 5.36l-3.16 14.9c-.24 1.05-.86 1.31-1.74.82l-4.81-3.55-2.32 2.24c-.26.26-.47.47-.96.47l.34-4.87 8.86-8.01c.39-.34-.08-.53-.6-.19L6.4 12.86l-4.8-1.5c-1.04-.33-1.06-1.04.22-1.53L20.6 4.02c.87-.32 1.63.2 1.34 1.34z"/>',
            ],
            [
                'url' => setting('messenger_link', ''),
                'enabled' => setting('floating_messenger_enabled', '1') == '1',
                'label' => 'Message on Messenger',
                'bg' => '#00B2FF',
                'icon' => '<path d="M12 2C6.477 2 2 6.145 2 11.259c0 2.913 1.454 5.512 3.726 7.21V22l3.405-1.87c.909.251 1.871.387 2.869.387 5.523 0 10-4.145 10-9.258C22 6.145 17.523 2 12 2zm1.008 12.461l-2.548-2.72-4.97 2.72 5.467-5.803 2.61 2.72 4.907-2.72-5.466 5.803z"/>',
            ],
            [
                'url' => setting('linkedin_url', ''),
                'enabled' => setting('floating_linkedin_enabled', '1') == '1',
                'label' => 'Connect on LinkedIn',
                'bg' => '#0A66C2',
                'icon' => '<path d="M6.94 5a2 2 0 11-4-.002 2 2 0 014 .002zM7 8.48H3V21h4V8.48zm6.32 0H9.34V21h3.94v-6.57c0-3.66 4.77-3.96 4.77 0V21H22v-7.93c0-6.17-7.06-5.94-8.68-2.91V8.48z"/>',
            ],
        ], fn ($c) => !empty($c['url']) && $c['enabled']);
    @endphp
    @if(!empty($floatingContacts))
        @php
            $primaryContact = $floatingContacts[array_key_first($floatingContacts)];
            // Main trigger's own text/color (Settings -> Social Media -> Main Trigger Button)
            // — separate from any one channel's brand color since the bubble now represents
            // all of them. Unset color stays null so the button keeps its literal
            // from-red-500 to-rose-600 Tailwind classes below (pixel-identical default)
            // rather than an inline style that merely happens to match them.
            $fabLabel = setting('floating_widget_label', 'Chat with us');
            $fabGreeting = setting('floating_widget_greeting', "👋 Hi there! Need help finding something? We're online — chat with us.");
            $fabColorFrom = setting('floating_widget_color_from', '');
            $fabColorTo = setting('floating_widget_color_to', '');
            $fabGradientStyle = $fabColorFrom && $fabColorTo
                ? "background-image: linear-gradient(to bottom right, {$fabColorFrom}, {$fabColorTo});"
                : null;
        @endphp
        {{-- bottom-20 (not bottom-4) on mobile — partials.storefront.bottom-nav is a fixed
             full-width bar pinned to the very bottom on small screens (md:hidden), so
             anything closer than that overlaps it. Desktop has no such bar.

             Redesigned from "every enabled channel floats on screen at once" to a single
             trigger that expands into a speed-dial menu — with 3-4 channels on, a wall of
             permanently-visible pinging circles reads as cluttered/spammy rather than
             inviting. One bubble, click to reveal the rest, click again (or tap outside,
             or Escape) to collapse. --}}
        <div class="fixed left-3 md:left-4 bottom-20 md:bottom-6 z-40" data-fab
             x-data="{
                open: false,
                showTip: false,
                // at most once a day, and it leaves by itself — it used to sit over the products
                // until closed, on every new visit
                init() {
                    const today = new Date().toDateString();
                    try { if (localStorage.getItem('fabTipDay') === today) return; } catch (e) {}
                    setTimeout(() => {
                        if (this.open) return;
                        this.showTip = true;
                        try { localStorage.setItem('fabTipDay', today); } catch (e) {}
                        setTimeout(() => { this.showTip = false; }, 8000);
                    }, 4000);
                },
                dismiss() {
                    this.showTip = false;
                    try { localStorage.setItem('fabTipDay', new Date().toDateString()); } catch (e) {}
                },
                toggle() {
                    this.open = !this.open;
                    if (this.open) this.dismiss();
                },
             }"
             @keydown.escape.window="open = false">
            {{-- A one-time greeting bubble (like a real chat widget's preview card) instead
                 of a bare icon that just sits there — appears once, a few seconds after
                 load, and remembers being dismissed for the rest of the browser session
                 (sessionStorage) so it never nags on every page. Now invites opening the
                 menu (not a direct link to one channel), since there may be several. --}}
            <div x-show="showTip" x-cloak
                 x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0 translate-y-2 scale-95" x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                 x-transition:leave="transition ease-in duration-150" x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-95"
                 class="absolute bottom-0 left-14 md:left-16 w-52 md:w-64 bg-white dark:bg-gray-800 rounded-2xl shadow-2xl ring-1 ring-black/5 dark:ring-white/10 p-3 md:p-4">
                <button @click="dismiss()" type="button" class="absolute -top-2 -right-2 w-5 h-5 bg-gray-200 dark:bg-gray-600 hover:bg-gray-300 dark:hover:bg-gray-500 rounded-full flex items-center justify-center text-gray-600 dark:text-gray-200 transition" aria-label="Close">
                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
                <div class="flex items-start gap-2.5">
                    <span class="w-9 h-9 rounded-full flex items-center justify-center flex-shrink-0 text-white shadow-sm" style="background-color: {{ $primaryContact['bg'] }}">
                        <svg class="w-[1.125rem] h-[1.125rem]" fill="currentColor" viewBox="0 0 24 24">{!! $primaryContact['icon'] !!}</svg>
                    </span>
                    <div class="min-w-0 pt-0.5">
                        <p class="text-xs font-bold text-gray-900 dark:text-gray-100">{{ setting('site_name', 'ShopVista') }}</p>
                        <p class="text-[11px] text-gray-500 dark:text-gray-400 mt-1 leading-relaxed">{{ $fabGreeting }}</p>
                    </div>
                </div>
                <button type="button" @click="toggle()"
                   class="mt-3 w-full flex items-center justify-center gap-1.5 text-white text-xs font-bold py-2.5 rounded-xl transition hover:opacity-90 shadow-sm"
                   style="background-color: {{ darken_for_white_text($primaryContact['bg']) }}">
                    {{ $fabLabel }}
                </button>
                {{-- Little speech-bubble tail pointing down at the button — a plain
                     rotated square half-hidden behind the card's own bottom edge. --}}
                <div class="absolute -bottom-1.5 left-4 w-3 h-3 bg-white dark:bg-gray-800 rotate-45 -z-10 ring-1 ring-black/5 dark:ring-white/10"></div>
            </div>

            {{-- Backdrop — tap outside the menu (mobile especially) collapses it, same
                 convention as every other overlay in this app. --}}
            <div x-show="open" x-cloak class="fixed inset-0 -z-10" @click="open = false" aria-hidden="true"></div>

            {{-- Channel icons — fan upward from the trigger when open, each with its own
                 brand color and a staggered pop/settle so several appearing at once reads
                 as one deliberate motion rather than everything snapping in together. --}}
            <div class="absolute bottom-full left-0 mb-3 flex flex-col-reverse gap-3">
                @foreach($floatingContacts as $i => $contact)
                    <a x-show="open" x-cloak href="{{ $contact['url'] }}" target="_blank" rel="noopener"
                       aria-label="{{ $contact['label'] }}"
                       x-transition:enter="transition ease-out duration-300"
                       x-transition:enter-start="opacity-0 scale-50 translate-y-3"
                       x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                       x-transition:leave="transition ease-in duration-150"
                       x-transition:leave-start="opacity-100 scale-100"
                       x-transition:leave-end="opacity-0 scale-50 translate-y-3"
                       style="background-color: {{ $contact['bg'] }}; transition-delay: {{ $i * 40 }}ms"
                       class="group relative w-11 h-11 md:w-12 md:h-12 rounded-full text-white shadow-lg flex items-center justify-center hover:scale-110 active:scale-95 tap-spring transition-transform">
                        <svg class="w-5 h-5 md:w-6 md:h-6" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">{!! $contact['icon'] !!}</svg>
                        {{-- Label flyout — desktop (hover) only; mobile has no hover, and the
                             aria-label above already covers screen readers either way. --}}
                        <span class="hidden md:block absolute left-full ml-3 top-1/2 -translate-y-1/2 whitespace-nowrap bg-gray-900 dark:bg-gray-700 text-white text-xs font-semibold px-2.5 py-1.5 rounded-lg opacity-0 group-hover:opacity-100 pointer-events-none transition-opacity duration-150 shadow-lg">
                            {{ $contact['label'] }}
                        </span>
                    </a>
                @endforeach
            </div>

            {{-- Main trigger — a red "live chat" bubble (the universal color for this kind
                 of widget) rather than any one channel's brand color, since it now
                 represents all of them. The icon morphs chat-bubble <-> close, and on
                 desktop hovering while closed grows it into a pill with a "Chat with us"
                 label — a bit of extra presence desktop has the cursor/hover signal to
                 support, which a touch screen doesn't. --}}
            <button type="button" @click="toggle()" aria-label="Contact us" :aria-expanded="open.toString()"
                    @if($fabGradientStyle) style="{{ $fabGradientStyle }}" @endif
                    class="group relative h-12 md:h-14 rounded-full text-white shadow-xl flex items-center justify-center gap-2 {{ $fabGradientStyle ? '' : 'bg-gradient-to-br from-red-500 to-rose-600' }} px-3 md:px-3.5 md:hover:px-5 w-12 md:w-14 md:hover:w-auto hover:shadow-2xl hover:-translate-y-0.5 active:scale-95 tap-spring transition-all duration-300">
                <span x-show="!open" class="absolute inset-0 rounded-full opacity-60 animate-ping {{ $fabColorFrom ? '' : 'bg-red-500' }}" @if($fabColorFrom) style="background-color: {{ $fabColorFrom }};" @endif aria-hidden="true"></span>
                <span class="relative flex-shrink-0">
                    <svg x-show="!open" class="w-5 h-5 md:w-6 md:h-6" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 4h16a2 2 0 012 2v10a2 2 0 01-2 2H8l-4 4V6a2 2 0 012-2z"/></svg>
                    <svg x-show="open" x-cloak class="w-5 h-5 md:w-6 md:h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
                </span>
                <span x-show="!open" class="relative hidden md:max-w-0 md:group-hover:max-w-xs md:group-hover:inline overflow-hidden whitespace-nowrap text-sm font-bold transition-all duration-300">{{ $fabLabel }}</span>
            </button>
        </div>
    @endif
@endif

<main>
    @yield('content')
</main>
{{-- the phone tab bar is position:fixed, so it sits here (before the footer) only to be inside the held first paint --}}
@include('partials.storefront.bottom-nav')
<span id="mv-page-end" hidden></span>{{-- <link rel="expect"> in <head> holds the first paint until here --}}

{{-- Footer --}}
<footer class="cv-auto relative overflow-hidden bg-gradient-to-b from-gray-900 via-gray-900 to-black text-gray-300 mt-0">
    {{-- Ambient corner glows — the same decoration language as the trust-banner card and
         hero section above, so the footer reads as part of the same design system
         instead of plain flat panels stacked at the bottom of the page. --}}
    <div class="pointer-events-none absolute -top-20 -left-20 w-72 h-72 bg-orange-500/10 blur-3xl rounded-full"></div>
    <div class="pointer-events-none absolute top-1/3 -right-20 w-72 h-72 bg-indigo-500/10 blur-3xl rounded-full"></div>
    @php
    $footerLogoPath = setting_file_url('footer_logo') ? setting('footer_logo') : (setting_file_url('site_logo') ? setting('site_logo') : null);
    $footerLogo  = $footerLogoPath ? image_thumb($footerLogoPath, 240) : null; // shown at most 120px wide
    $footerLogoDims = image_dims($footerLogoPath); // width/height so it reserves its space
    $fbUrl       = setting('facebook_url', '');
    $ytUrl       = setting('youtube_url', '');
    $igUrl       = setting('instagram_url', '');
    $twUrl       = setting('twitter_url', '');
    $tkUrl       = setting('tiktok_url', '');
    $liUrl       = setting('linkedin_url', '');
    $ptUrl       = setting('pinterest_url', '');
    $msgUrl      = setting('messenger_link', '');
    $waUrl       = setting('whatsapp_link', '');
    $shopUrl     = setting('nav_shop_url') ?: route('shop.index');
    $blogUrl     = setting('nav_blog_url') ?: route('blog.index');
    $contactUrl  = setting('nav_contact_url') ?: route('contact');
    // one cached lookup instead of three EXISTS queries on every page
    // Footer links go straight to each page's own address (/pages/{slug}, its canonical URL) — not
    // the short /about, /terms, /privacy aliases. One fewer hop for Google, and a short alias that
    // once 301-redirected elsewhere stays cached in visitors' browsers forever; the page URL doesn't.
    // The page is the one assigned in Page Settings, else the usual slug or its short form.
    $footerLinks = \App\Support\StorefrontCache::remember('footer_page_links', function () {
        $find = function (string $key, array $slugs) {
            $id = (int) setting($key, 0);
            $page = ($id ? \App\Models\Page::active()->find($id) : null)
                ?? \App\Models\Page::active()->whereIn('slug', $slugs)->orderByRaw('slug = ? desc', [$slugs[0]])->first();

            return $page ? route('pages.show', $page) : null;
        };

        return [
            'about'   => $find('about_page_id', ['about-us', 'about']),
            'terms'   => $find('terms_page_id', ['terms-conditions', 'terms']),
            'privacy' => $find('privacy_page_id', ['privacy-policy', 'privacy']),
        ];
    });
    $aboutUrl    = setting('nav_about_url') ?: $footerLinks['about'];
    $termsUrl    = $footerLinks['terms'];
    $privacyUrl  = $footerLinks['privacy'];
    $copyright   = setting('copyright_text')
        ? str_replace('{year}', date('Y'), setting('copyright_text'))
        : t('footer.copyright_default', '© :year :site. All rights reserved.', ['year' => date('Y'), 'site' => $siteName], 'footer');
    @endphp

    {{-- Newsletter --}}
    <div class="relative border-b border-white/10">
        <div class="relative max-w-[1200px] mx-auto px-4 py-10">
            <div class="flex flex-col md:flex-row items-center justify-between gap-6">
                <div class="flex items-center gap-4">
                    <div class="hidden sm:flex w-12 h-12 flex-shrink-0 rounded-2xl bg-gradient-to-br from-orange-500 to-red-500 items-center justify-center shadow-lg shadow-orange-900/30">
                        <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                    </div>
                    <div>
                        <h2 class="text-white text-lg font-bold">{{ t('footer.newsletter_title', 'Subscribe to Our Newsletter', [], 'footer') }}</h2>
                        <p class="text-gray-400 text-sm mt-1">{{ t('footer.newsletter_subtitle', 'Get updates on new arrivals, deals, and exclusive offers.', [], 'footer') }}</p>
                    </div>
                </div>
                <div class="w-full md:w-auto" x-data="newsletterForm()">
                    <form action="{{ route('newsletter.subscribe') }}" method="POST" class="flex flex-col gap-2 w-full md:w-auto" @submit.prevent="submit($event)">
                        @csrf
                        @include('partials.honeypot')
                        <div class="relative flex w-full rounded-full bg-white/5 border border-white/15 focus-within:border-orange-500 transition-colors p-1 shadow-inner">
                            <span class="hidden sm:flex items-center pl-3.5 text-gray-500">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                            </span>
                            <input type="email" name="email" value="{{ old('email') }}" placeholder="{{ t('footer.email_placeholder', 'Enter your email', [], 'footer') }}" aria-label="{{ t('footer.email_placeholder', 'Enter your email', [], 'footer') }}" required :disabled="sending" class="flex-1 md:w-72 min-w-0 px-4 sm:px-3 py-2.5 bg-transparent text-white border-0 focus:outline-none focus:ring-0 text-sm placeholder-gray-500 disabled:opacity-60">
                            {{-- Settings → Footer → "Subscribe" Button Color — was a hardcoded
                                 gradient, the one button on the page the brand-color override
                                 system couldn't reach (it only intercepts plain bg-{hue}-{step}
                                 classes, not gradient from-*/to-* stops). --}}
                            <button type="submit" :disabled="sending"
                                style="background-image: linear-gradient(to right, {{ brand_button_color('newsletter_button_color') }}, {{ brand_button_color('newsletter_button_hover_color') }}); color: {{ setting('newsletter_button_text_color', '#ffffff') }};"
                                class="btn-glow flex-shrink-0 bg-[length:200%_auto] hover:bg-right px-6 py-2.5 rounded-full font-semibold text-sm hover:shadow-lg hover:shadow-orange-900/40 hover:-translate-y-0.5 active:translate-y-0 transition-all whitespace-nowrap disabled:opacity-70 disabled:cursor-not-allowed disabled:translate-y-0">
                                <span x-show="!sending">{{ t('footer.subscribe', 'Subscribe', [], 'footer') }}</span>
                                <span x-show="sending" x-cloak>…</span>
                            </button>
                        </div>
                        {{-- A no-op unless an admin enables reCAPTCHA in Settings → Security; v3
                             stays fully invisible here, v2 shows its checkbox widget. ajax=true:
                             if v3 fetches a token, it dispatches 'recaptcha:ready' on the form
                             instead of calling a native form.submit() — newsletterForm() below
                             listens for that and sends it via fetch() itself, so a subscriber
                             with reCAPTCHA on still never triggers a real page navigation. --}}
                        @include('partials.recaptcha', ['ajax' => true])
                    </form>
                    <p x-show="message" x-cloak x-text="message" class="text-xs mt-1.5" :class="error ? 'text-red-400' : 'text-green-400'"></p>
                    @error('email')<p class="text-red-400 text-xs mt-1.5">{{ $message }}</p>@enderror
                    @error('recaptcha')<p class="text-red-400 text-xs mt-1.5">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>
    </div>

    <div class="relative max-w-[1200px] mx-auto px-4 py-12">
        <div class="grid grid-cols-2 md:grid-cols-5 gap-8">
            {{-- Brand --}}
            <div class="col-span-2 md:col-span-1">
                <div class="flex items-center space-x-2 mb-4">
                    @if($footerLogo)
                        <img src="{{ $footerLogo }}" alt="{{ $siteName }}" class="h-8 max-w-[120px] object-contain" style="width:auto"
                             @if($footerLogoDims) width="{{ $footerLogoDims[0] }}" height="{{ $footerLogoDims[1] }}" @endif loading="lazy" decoding="async">
                    @else
                        <div class="w-8 h-8 bg-gradient-to-br from-orange-500 to-red-500 rounded-lg flex items-center justify-center shadow-lg shadow-orange-900/30">
                            <span class="text-white font-bold">{{ strtoupper(substr($siteName,0,1)) }}</span>
                        </div>
                        <span class="text-white text-lg font-bold">{{ $siteName }}</span>
                    @endif
                </div>
                <p class="text-sm text-gray-400 mb-4 leading-relaxed">{{ $siteTagline }}</p>
                {{-- Payment Methods --}}
                <div class="flex items-center gap-2 mb-3">
                    <span class="text-xs text-gray-500 font-semibold uppercase tracking-wide">{{ t('footer.we_accept', 'We accept:', [], 'footer') }}</span>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    @php $hasPaymentIcons = false; @endphp
                    @for($i = 1; $i <= 8; $i++)
                        @if(setting("payment_icon_{$i}"))
                            @php $hasPaymentIcons = true; @endphp
                            @php $payDims = image_dims(setting("payment_icon_{$i}")) ?? [60, 24]; @endphp
                            <img src="{{ image_thumb(setting("payment_icon_{$i}"), 96) }}" alt="Payment method" loading="lazy" decoding="async"
                                 width="{{ $payDims[0] }}" height="{{ $payDims[1] }}" style="width:auto"
                                 class="h-6 max-w-[60px] object-contain rounded-lg bg-white/90 px-1.5 py-1 ring-1 ring-white/10 hover:ring-orange-400/50 hover:-translate-y-0.5 transition-all">
                        @endif
                    @endfor
                    @if(!$hasPaymentIcons)
                        @foreach(['Visa', 'Mastercard', 'bKash', 'Nagad', 'COD'] as $method)
                            <span class="bg-white/5 text-gray-400 text-[10px] px-2.5 py-1.5 rounded-lg font-semibold border border-white/10 hover:border-orange-400/50 hover:text-gray-200 hover:-translate-y-0.5 transition-all">{{ $method }}</span>
                        @endforeach
                    @endif
                </div>
            </div>

            {{-- Quick Links --}}
            <div>
                <h3 class="flex items-center gap-2 text-white font-bold mb-4 text-sm">
                    <span class="w-1 h-4 rounded-full bg-gradient-to-b from-orange-500 to-red-500 flex-shrink-0"></span>
                    {{ setting('footer_col2_title') ?: t('footer.quick_links_default', 'Quick Links', [], 'footer') }}
                </h3>
                <ul class="space-y-2.5 text-sm">
                    <li><a href="{{ route('home') }}" class="inline-block hover:text-orange-400 hover:translate-x-1 transition-all duration-200">{{ t('footer.home', 'Home', [], 'footer') }}</a></li>
                    <li><a href="{{ $shopUrl }}" class="inline-block hover:text-orange-400 hover:translate-x-1 transition-all duration-200">{{ t('footer.shop', 'Shop', [], 'footer') }}</a></li>
                    <li><a href="{{ $blogUrl }}" class="inline-block hover:text-orange-400 hover:translate-x-1 transition-all duration-200">{{ t('footer.blog', 'Blog', [], 'footer') }}</a></li>
                    @if($aboutUrl)<li><a href="{{ $aboutUrl }}" class="inline-block hover:text-orange-400 hover:translate-x-1 transition-all duration-200">{{ t('footer.about_us', 'About Us', [], 'footer') }}</a></li>@endif
                    <li><a href="{{ auth()->check() ? route('vendor.apply') : route('register', ['intent' => 'vendor']) }}" class="inline-block hover:text-orange-400 hover:translate-x-1 transition-all duration-200">{{ t('footer.sell_on', 'Sell on :site', ['site' => $siteName], 'footer') }}</a></li>
                </ul>
            </div>

            {{-- Customer Service --}}
            <div>
                <h3 class="flex items-center gap-2 text-white font-bold mb-4 text-sm">
                    <span class="w-1 h-4 rounded-full bg-gradient-to-b from-orange-500 to-red-500 flex-shrink-0"></span>
                    {{ setting('footer_col3_title') ?: t('footer.customer_service_default', 'Customer Service', [], 'footer') }}
                </h3>
                <ul class="space-y-2.5 text-sm">
                    <li><a href="{{ $contactUrl }}" class="inline-block hover:text-orange-400 hover:translate-x-1 transition-all duration-200">{{ t('footer.contact_us', 'Contact Us', [], 'footer') }}</a></li>
                    <li><a href="{{ route('faq') }}" class="inline-block hover:text-orange-400 hover:translate-x-1 transition-all duration-200">{{ t('footer.faq', 'FAQ', [], 'footer') }}</a></li>
                    <li><a href="{{ route('guest.order.track.form') }}" class="inline-block hover:text-orange-400 hover:translate-x-1 transition-all duration-200">{{ t('footer.track_order', 'Track Order', [], 'footer') }}</a></li>
                    <li><a href="{{ route('pages.show', 'return-policy') }}" class="inline-block hover:text-orange-400 hover:translate-x-1 transition-all duration-200">{{ t('footer.return_policy', 'Return Policy', [], 'footer') }}</a></li>
                    @if($termsUrl)<li><a href="{{ $termsUrl }}" class="inline-block hover:text-orange-400 hover:translate-x-1 transition-all duration-200">{{ t('footer.terms', 'Terms & Conditions', [], 'footer') }}</a></li>@endif
                    @if($privacyUrl)<li><a href="{{ $privacyUrl }}" class="inline-block hover:text-orange-400 hover:translate-x-1 transition-all duration-200">{{ t('footer.privacy', 'Privacy Policy', [], 'footer') }}</a></li>@endif
                </ul>
            </div>

            {{-- Contact --}}
            <div>
                <h3 class="flex items-center gap-2 text-white font-bold mb-4 text-sm">
                    <span class="w-1 h-4 rounded-full bg-gradient-to-b from-orange-500 to-red-500 flex-shrink-0"></span>
                    {{ setting('footer_col4_title') ?: t('footer.contact_default', 'Contact', [], 'footer') }}
                </h3>
                <ul class="space-y-2.5 text-sm text-gray-400">
                    @if(setting('company_address'))
                    <li class="flex items-start gap-2">
                        <svg class="w-4 h-4 mt-0.5 flex-shrink-0 text-orange-400/70" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        {{ setting('company_address') }}
                    </li>
                    @endif
                    @if(setting('company_phone'))
                    <li class="flex items-center gap-2">
                        <svg class="w-4 h-4 flex-shrink-0 text-orange-400/70" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
                        <a href="tel:{{ preg_replace('/[^0-9+]/', '', setting('company_phone')) }}" class="hover:text-orange-400 hover:translate-x-1 transition-all duration-200 inline-block">{{ setting('company_phone') }}</a>
                    </li>
                    @endif
                    @php $contactEmail = setting('support_email') ?: setting('company_email'); @endphp
                    @if($contactEmail)
                    <li class="flex items-center gap-2">
                        <svg class="w-4 h-4 flex-shrink-0 text-orange-400/70" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                        <!--email_off--><a href="mailto:{{ $contactEmail }}" class="hover:text-orange-400 hover:translate-x-1 transition-all duration-200 inline-block">{{ $contactEmail }}</a><!--/email_off-->
                    </li>
                    @endif
                </ul>

                @if($fbUrl || $igUrl || $ytUrl || $twUrl || $waUrl || $msgUrl || $tkUrl || $liUrl || $ptUrl)
                {{-- Circular badges with each platform's own brand color revealed on hover
                     (background stays neutral otherwise) plus a small lift, instead of a
                     flat row of minimal outline icons. --}}
                <div class="flex flex-wrap gap-2.5 mt-5">
                    @if($fbUrl)<a href="{{ $fbUrl }}" target="_blank" rel="noopener" class="w-9 h-9 rounded-full bg-white/5 ring-1 ring-white/10 flex items-center justify-center text-gray-400 hover:bg-[#1877F2] hover:text-white hover:ring-[#1877F2] hover:-translate-y-1 hover:shadow-lg hover:shadow-blue-900/40 transition-all duration-200" title="Facebook" aria-label="Facebook"><svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M22 12c0-5.523-4.477-10-10-10S2 6.477 2 12c0 4.991 3.657 9.128 8.438 9.878v-6.987h-2.54V12h2.54V9.797c0-2.506 1.492-3.89 3.777-3.89 1.094 0 2.238.195 2.238.195v2.46h-1.26c-1.243 0-1.63.771-1.63 1.562V12h2.773l-.443 2.89h-2.33v6.988C18.343 21.128 22 16.991 22 12z"/></svg></a>@endif
                    @if($igUrl)<a href="{{ $igUrl }}" target="_blank" rel="noopener" class="w-9 h-9 rounded-full bg-white/5 ring-1 ring-white/10 flex items-center justify-center text-gray-400 hover:bg-gradient-to-br hover:from-purple-600 hover:via-pink-500 hover:to-orange-400 hover:text-white hover:ring-pink-500 hover:-translate-y-1 hover:shadow-lg hover:shadow-pink-900/40 transition-all duration-200" title="Instagram" aria-label="Instagram"><svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zm0-2.163c-3.259 0-3.667.014-4.947.072-4.358.2-6.78 2.618-6.98 6.98-.059 1.281-.073 1.689-.073 4.948 0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98 1.281.058 1.689.072 4.948.072 3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98-1.281-.059-1.69-.073-4.949-.073zm0 5.838c-3.403 0-6.162 2.759-6.162 6.162s2.759 6.163 6.162 6.163 6.162-2.759 6.162-6.163c0-3.403-2.759-6.162-6.162-6.162zm0 10.162c-2.209 0-4-1.79-4-4 0-2.209 1.791-4 4-4s4 1.791 4 4c0 2.21-1.791 4-4 4zm6.406-11.845c-.796 0-1.441.645-1.441 1.44s.645 1.44 1.441 1.44c.795 0 1.439-.645 1.439-1.44s-.644-1.44-1.439-1.44z"/></svg></a>@endif
                    @if($ytUrl)<a href="{{ $ytUrl }}" target="_blank" rel="noopener" class="w-9 h-9 rounded-full bg-white/5 ring-1 ring-white/10 flex items-center justify-center text-gray-400 hover:bg-[#FF0000] hover:text-white hover:ring-[#FF0000] hover:-translate-y-1 hover:shadow-lg hover:shadow-red-900/40 transition-all duration-200" title="YouTube" aria-label="YouTube"><svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M23.498 6.186a3.016 3.016 0 00-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 00.502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 002.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 002.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z"/></svg></a>@endif
                    @if($twUrl)<a href="{{ $twUrl }}" target="_blank" rel="noopener" class="w-9 h-9 rounded-full bg-white/5 ring-1 ring-white/10 flex items-center justify-center text-gray-400 hover:bg-white hover:text-black hover:ring-white hover:-translate-y-1 hover:shadow-lg hover:shadow-white/20 transition-all duration-200" title="X" aria-label="X (Twitter)"><svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg></a>@endif
                    @if($waUrl)<a href="{{ $waUrl }}" target="_blank" rel="noopener" class="w-9 h-9 rounded-full bg-white/5 ring-1 ring-white/10 flex items-center justify-center text-gray-400 hover:bg-[#25D366] hover:text-white hover:ring-[#25D366] hover:-translate-y-1 hover:shadow-lg hover:shadow-green-900/40 transition-all duration-200" title="WhatsApp" aria-label="WhatsApp"><svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg></a>@endif
                    @if($msgUrl)<a href="{{ $msgUrl }}" target="_blank" rel="noopener" class="w-9 h-9 rounded-full bg-white/5 ring-1 ring-white/10 flex items-center justify-center text-gray-400 hover:bg-[#006AFF] hover:text-white hover:ring-[#006AFF] hover:-translate-y-1 hover:shadow-lg hover:shadow-blue-900/40 transition-all duration-200" title="Messenger" aria-label="Messenger"><svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M12 0C5.373 0 0 4.974 0 11.111c0 3.498 1.744 6.614 4.469 8.652V24l4.088-2.242c1.092.301 2.246.464 3.443.464 6.627 0 12-4.975 12-11.111C24 4.974 18.627 0 12 0zm1.191 14.963l-3.055-3.26-5.963 3.26L10.732 8l3.131 3.259L19.752 8l-6.561 6.963z"/></svg></a>@endif
                    @if($tkUrl)<a href="{{ $tkUrl }}" target="_blank" rel="noopener" class="w-9 h-9 rounded-full bg-white/5 ring-1 ring-white/10 flex items-center justify-center text-gray-400 hover:bg-black hover:text-[#25F4EE] hover:ring-white/30 hover:-translate-y-1 hover:shadow-lg hover:shadow-black/40 transition-all duration-200" title="TikTok" aria-label="TikTok"><svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M12.525.02c1.31-.02 2.61-.01 3.91-.02.08 1.53.63 3.09 1.75 4.17 1.12 1.11 2.7 1.62 4.24 1.79v4.03c-1.44-.05-2.89-.35-4.2-.97-.57-.26-1.1-.59-1.62-.93-.01 2.92.01 5.84-.02 8.75-.08 1.4-.54 2.79-1.35 3.94-1.31 1.92-3.58 3.17-5.91 3.21-1.43.08-2.86-.31-4.08-1.03-2.02-1.19-3.44-3.37-3.65-5.71-.02-.5-.03-1-.01-1.49.18-1.9 1.12-3.72 2.58-4.96 1.66-1.44 3.98-2.13 6.15-1.72.02 1.48-.04 2.96-.04 4.44-.99-.32-2.15-.23-3.02.36-.63.41-1.11 1.04-1.36 1.75-.21.51-.15 1.07-.14 1.61.24 1.64 1.82 3.02 3.5 2.87 1.12-.01 2.19-.66 2.77-1.61.19-.33.4-.67.41-1.06.1-1.79.06-3.57.07-5.36.01-4.03-.01-8.05.02-12.07z"/></svg></a>@endif
                    @if($liUrl)<a href="{{ $liUrl }}" target="_blank" rel="noopener" class="w-9 h-9 rounded-full bg-white/5 ring-1 ring-white/10 flex items-center justify-center text-gray-400 hover:bg-[#0A66C2] hover:text-white hover:ring-[#0A66C2] hover:-translate-y-1 hover:shadow-lg hover:shadow-blue-900/40 transition-all duration-200" title="LinkedIn" aria-label="LinkedIn"><svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M20.447 20.452h-3.554v-5.569c0-1.328-.027-3.037-1.852-3.037-1.853 0-2.136 1.445-2.136 2.939v5.667H9.351V9h3.414v1.561h.046c.477-.9 1.637-1.85 3.37-1.85 3.601 0 4.267 2.37 4.267 5.455v6.286zM5.337 7.433c-1.144 0-2.063-.926-2.063-2.065 0-1.138.92-2.063 2.063-2.063 1.14 0 2.064.925 2.064 2.063 0 1.139-.925 2.065-2.064 2.065zm1.782 13.019H3.555V9h3.564v11.452zM22.225 0H1.771C.792 0 0 .774 0 1.729v20.542C0 23.227.792 24 1.771 24h20.451C23.2 24 24 23.227 24 22.271V1.729C24 .774 23.2 0 22.222 0h.003z"/></svg></a>@endif
                    @if($ptUrl)<a href="{{ $ptUrl }}" target="_blank" rel="noopener" class="w-9 h-9 rounded-full bg-white/5 ring-1 ring-white/10 flex items-center justify-center text-gray-400 hover:bg-[#E60023] hover:text-white hover:ring-[#E60023] hover:-translate-y-1 hover:shadow-lg hover:shadow-red-900/40 transition-all duration-200" title="Pinterest" aria-label="Pinterest"><svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M12.017 0C5.396 0 .029 5.367.029 11.987c0 5.079 3.158 9.417 7.618 11.162-.105-.949-.199-2.403.041-3.439.219-.937 1.406-5.957 1.406-5.957s-.359-.72-.359-1.781c0-1.663.967-2.911 2.171-2.911 1.023 0 1.518.769 1.518 1.688 0 1.029-.653 2.567-.992 3.992-.285 1.193.6 2.165 1.775 2.165 2.128 0 3.768-2.245 3.768-5.487 0-2.861-2.063-4.869-5.008-4.869-3.41 0-5.409 2.562-5.409 5.199 0 1.033.394 2.143.889 2.741.099.12.112.225.085.345-.09.375-.293 1.199-.334 1.363-.053.225-.172.271-.402.165-1.495-.69-2.433-2.878-2.433-4.646 0-3.776 2.748-7.252 7.92-7.252 4.158 0 7.392 2.967 7.392 6.923 0 4.135-2.607 7.462-6.233 7.462-1.214 0-2.357-.629-2.75-1.378l-.748 2.853c-.271 1.043-1.004 2.352-1.494 3.146 1.126.345 2.317.535 3.554.535 6.607 0 11.985-5.365 11.985-11.987C23.97 5.39 18.592.026 11.985.026L12.017 0z"/></svg></a>@endif
                </div>
                @endif
            </div>
        </div>

        {{-- Every category as a plain link on every page. The header's hover menus now build
             their contents only when opened (speed), so this is where Google — and anyone
             scrolling down — still finds a link to every sub-category from every page. --}}
        @if(isset($navCategories) && $navCategories->isNotEmpty())
        <nav aria-label="All categories" class="relative border-t border-white/10 mt-10 pt-6">
            <p class="text-xs font-semibold uppercase tracking-wider text-gray-400 mb-3">Shop by category</p>
            <div class="flex flex-wrap gap-x-4 gap-y-1.5 text-xs leading-relaxed">
                @foreach($navCategories as $fc)
                    <a href="{{ route('shop.category', $fc->slug) }}" class="font-semibold text-gray-300 hover:text-white">{{ $fc->name }}</a>
                    @foreach($fc->children as $fcChild)
                        {{-- "Health: Food Supplements" for screen readers/Google — two categories can share a name under different parents --}}
                        <a href="{{ route('shop.category', $fcChild->slug) }}" class="text-gray-400 hover:text-gray-200" aria-label="{{ $fc->name }}: {{ $fcChild->name }}">{{ $fcChild->name }}</a>
                    @endforeach
                @endforeach
            </div>
        </nav>
        @endif
        <div class="relative border-t border-white/10 mt-6 pt-6 text-center text-xs text-gray-500">
            {!! $copyright !!}
        </div>
    </div>
</footer>

@include('partials.storefront.promo-popup')

{{-- Back to Top — mirrors the "Chat with us" FAB on the opposite corner (both float at
     bottom-20 on mobile, bottom-6 on desktop, same circle size) so the two read as one
     consistent pair of floating buttons instead of two unrelated widgets sitting at
     different heights. Was bottom-24 here vs. bottom-20 on the chat trigger — a 16px
     mismatch nobody had reason to notice until they were compared side by side. --}}
<div x-data="{ show: false }" @scroll.window="show = window.scrollY > 400"
     x-show="show" x-cloak x-transition
     class="fixed bottom-20 right-3 md:right-4 md:bottom-6 z-40" data-to-top>
    <button onclick="window.scrollTo({top:0,behavior:'smooth'})" aria-label="Back to top" class="w-12 h-12 md:w-14 md:h-14 bg-orange-500 text-white rounded-full shadow-xl hover:shadow-2xl hover:-translate-y-0.5 active:scale-95 tap-spring hover:bg-orange-600 transition-all duration-300 flex items-center justify-center">
        <svg class="w-5 h-5 md:w-6 md:h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 15l7-7 7 7"/></svg>
    </button>
</div>

{{-- Shared toast for any AJAX action that needs a visible, hard-to-miss confirmation
     regardless of scroll position (the sticky header's own cart-count badge already
     pulses, but it's a small target and easy to miss on a long page) — used by both
     the wishlist and quick-add-to-cart handlers below. Message is set via textContent,
     never interpolated into innerHTML, so it's safe even for a product name with
     special characters. --}}
<script>
function showToast(message, type = 'success') {
    const stack = document.getElementById('toast-stack');
    if (!stack) return;

    const isError = type === 'error';
    const toast = document.createElement('div');
    toast.className = (isError ? 'bg-red-500' : 'bg-green-500')
        + ' text-white px-5 py-3 rounded-lg shadow-xl flex items-center space-x-3 pointer-events-auto toast-pop';
    toast.innerHTML = isError
        ? '<svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>'
        : '<svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>';

    const span = document.createElement('span');
    span.className = 'text-sm font-medium';
    span.textContent = message;
    toast.appendChild(span);

    stack.appendChild(toast);
    setTimeout(() => {
        toast.classList.add('toast-pop-out');
        toast.addEventListener('animationend', () => toast.remove(), { once: true });
    }, 2500);
}
</script>

@if(setting('image_protection_enabled', '1') == '1')
{{-- Content protection (Admin > Settings > Security) — blocks the one-click ways to save
     an image (right-click > Save Image As, drag-to-desktop). Scoped to <img> only, so
     right-click still works normally on text/links elsewhere on the page. This deters
     casual copying; it can't stop a screenshot, dev tools, or view-source, since the
     browser has to fetch the image to show it regardless. --}}
<script>
if (!window.__mvImgGuard) {
    window.__mvImgGuard = 1;
    document.addEventListener('contextmenu', (e) => {
        if (e.target.tagName === 'IMG') e.preventDefault();
    });
    document.addEventListener('dragstart', (e) => {
        if (e.target.tagName === 'IMG') e.preventDefault();
    });
}
</script>
@endif

{{-- Wishlist AJAX — no login required; guests favorite via the same session_id
     scoping the cart already uses (see WishlistController), only checkout still
     asks for an account. So a failure here is a real error, not "please log
     in" — surfaced as a toast instead of bouncing the visitor off the page. --}}
<script>
async function toggleWishlist(productId, btn) {
    try {
        const res = await fetch('/wishlist/toggle/' + productId, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                'Accept': 'application/json',
                'Content-Type': 'application/json'
            }
        });
        if (!res.ok) {
            throw new Error('Request failed: ' + res.status);
        }
        const data = await res.json();
        if (data.status === 'added') {
            btn.classList.add('text-red-500');
            btn.classList.remove('text-gray-400');
            btn.querySelector('svg').setAttribute('fill', 'currentColor');
            // Restart the pop animation even on rapid re-clicks — removing the
            // class and forcing a reflow before re-adding it is what makes a
            // CSS animation replay instead of being a no-op the second time.
            btn.classList.remove('pop-bounce');
            void btn.offsetWidth;
            btn.classList.add('pop-bounce');
            showToast('Added to wishlist!');
        } else {
            btn.classList.remove('text-red-500');
            btn.classList.add('text-gray-400');
            btn.querySelector('svg').setAttribute('fill', 'none');
            showToast('Removed from wishlist.');
        }
    } catch (e) {
        showToast('Something went wrong — please try again.', 'error');
    }
}
</script>

{{-- Quick Add to Cart AJAX (product card grids). The button's selected/added state reflects
     actual cart membership (data-in-cart), so picking one product doesn't unselect another —
     each button toggles independently and stays selected until explicitly un-selected. --}}
<script>
// Fires AddToCart for both the quick-add button (called directly, right after
// its fetch() succeeds) and the product-page form (a full-page POST + redirect —
// see the session-flash block near the end of this file, which calls this once
// per add, guarded server-side the same way the Purchase event already is).

// Fires AddToCart for both the quick-add button (called directly, right after
// its fetch() succeeds) and the product-page form (a full-page POST + redirect —
// see the session-flash block near the end of this file, which calls this once
// per add, guarded server-side the same way the Purchase event already is).
// item.ga: the full GA4 item (brand, category, list) when the caller has it.
function trackAddToCart(item) {
    var currency = {!! Js::from(setting('currency_code', 'BDT')) !!};
    var qty = item.quantity || 1;
    var value = (item.price || 0) * qty;
    if (typeof fbq === 'function') window.mvAfterPaint(function () {
        // eventID (when present) matches the server-side Conversions API call
        // CartController@add already fired for this same add — lets Meta dedupe the
        // pixel+CAPI pair into one event instead of double-counting.
        fbq('track', 'AddToCart', {
            content_ids: [String(item.id)], content_type: 'product',
            content_name: item.name, value: value, currency: currency,
        }, item.fb_event_id ? { eventID: item.fb_event_id } : undefined);
    });
    if (item.ga && item.ga.item_list_name) window.mvRememberList(String(item.id), item.ga.item_list_name);
    window.mvTrack('add_to_cart', {
        value: value,
        items: [Object.assign({ item_id: String(item.id), item_name: item.name, price: item.price }, item.ga || {}, { quantity: qty })],
    });
}

function setQuickAddButtonState(btn, inCart) {
    btn.dataset.inCart = inCart ? 'true' : 'false';

    const icon = btn.querySelector('.quick-add-icon');
    if (icon) icon.innerHTML = inCart ? btn.dataset.iconAdded : btn.dataset.iconDefault;

    const label = btn.querySelector('.quick-add-label');
    if (label) label.textContent = inCart ? btn.dataset.labelAdded : btn.dataset.labelDefault;

    btn.title = inCart ? 'Remove from Cart' : btn.dataset.labelDefault;

    // Always the same solid orange circle now (the product card's floating corner
    // button) — the icon swap to a checkmark is the "it's in your cart" signal, so
    // there's no white/orange state to toggle here anymore.
    if (inCart) {
        btn.classList.remove('pop-bounce');
        void btn.offsetWidth;
        btn.classList.add('pop-bounce');
    }
}

async function toggleCartItem(productId, btn) {
    if (btn.disabled) return;
    const wasInCart = btn.dataset.inCart === 'true';
    btn.disabled = true;

    try {
        const res = await fetch(wasInCart ? '/cart/product/' + productId : '{{ route('cart.add') }}', {
            method: wasInCart ? 'DELETE' : 'POST',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                'Accept': 'application/json',
                'Content-Type': 'application/json'
            },
            body: wasInCart ? null : JSON.stringify({ product_id: productId, quantity: 1 })
        });
        const data = await res.json();

        if (res.ok && (data.status === 'added' || data.status === 'removed')) {
            setQuickAddButtonState(btn, data.status === 'added');

            if (data.status === 'removed') {
                const it = window.mvCardItem(btn) || { item_id: String(productId), item_name: btn.dataset.productName || '', price: parseFloat(btn.dataset.productPrice || '0') };
                window.mvTrack('remove_from_cart', { value: it.price || 0, items: [Object.assign(it, { quantity: 1 })] });
            }
            if (data.status === 'added') {
                trackAddToCart({
                    id: productId,
                    name: btn.dataset.productName || '',
                    price: parseFloat(btn.dataset.productPrice || '0'),
                    quantity: 1,
                    fb_event_id: data.fb_event_id,
                    ga: window.mvCardItem(btn),
                });
                const name = btn.dataset.productName;
                showToast(name ? `Added "${name}" to cart!` : 'Added to cart!');
                // the product photo flies into the cart, which then updates its own count (cart-fx.js)
                if (window.mvCartFx) { window.mvCartFx.fly(btn, { count: data.cart_count }); return; }
            }

            // Header's badge (desktop only now) and the bottom tab bar's (mobile's only
            // visible cart indicator) both need the same live update — see
            // partials/storefront/header-actions.blade.php and bottom-nav.blade.php.
            ['header-cart-count', 'bottom-nav-cart-count'].forEach((id) => {
                const badge = document.getElementById(id);
                if (!badge) return;
                badge.textContent = data.cart_count > 99 ? '99+' : data.cart_count;
                badge.classList.toggle('hidden', data.cart_count <= 0);
                badge.classList.remove('pulse-badge');
                void badge.offsetWidth; // restart the CSS animation
                badge.classList.add('pulse-badge');
            });
        } else {
            alert(data.message || 'Could not update your cart.');
        }
    } catch (e) {
        alert('Something went wrong. Please try again.');
    } finally {
        btn.disabled = false;
    }
}
</script>

@if(session('tracked_add_to_cart'))
<script>trackAddToCart(@json(session('tracked_add_to_cart')));</script>
@endif

<script>
    // Footer newsletter form — plain fetch() POST (see NewsletterSubscriptionController's
    // expectsJson() branches) instead of a normal form submit, so subscribing never reloads
    // the page or jumps scroll position back to the top. reCAPTCHA is still fully enforced:
    // the server already rejects a missing/invalid token (422), and this adds a client-side
    // check too so a visitor can't even fire the request without completing it first — no
    // silent "subscribed without captcha" path either way.
    function newsletterForm() {
        return {
            sending: false,
            message: null,
            error: false,
            init() {
                // v3 reCAPTCHA (see partials/recaptcha.blade.php, ajax=true): once it fetches
                // a token it dispatches this on the form instead of submitting natively.
                this.$root.querySelector('form')?.addEventListener('recaptcha:ready', (e) => this.doSubmit(e.target));
            },
            submit(event) {
                const form = event.target;
                this.message = null;
                this.error = false;

                const v3Token = form.querySelector('#recaptcha_token');
                if (v3Token && !v3Token.value) {
                    // Token fetch is in flight — init()'s listener above calls doSubmit()
                    // once 'recaptcha:ready' fires. Nothing to send yet.
                    return;
                }

                const v2Response = form.querySelector('[name="g-recaptcha-response"]');
                if (v2Response && !v2Response.value) {
                    this.error = true;
                    this.message = 'Please complete the reCAPTCHA before subscribing.';
                    return;
                }

                this.doSubmit(form);
            },
            doSubmit(form) {
                this.sending = true;
                this.message = null;
                this.error = false;

                fetch(form.action, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json' },
                    body: new FormData(form),
                })
                    .then(async (response) => {
                        const data = await response.json().catch(() => ({}));
                        this.sending = false;
                        this.error = !response.ok;
                        this.message = data.message
                            || (data.errors ? Object.values(data.errors)[0][0] : null)
                            || (response.ok ? 'Subscribed!' : 'Something went wrong.');
                        if (response.ok) {
                            form.reset();
                            if (window.grecaptcha && form.querySelector('.g-recaptcha')) {
                                window.grecaptcha.reset();
                            }
                            if (form.querySelector('#recaptcha_token')) {
                                form.querySelector('#recaptcha_token').value = '';
                            }
                        }
                        setTimeout(() => { this.message = null; }, 6000);
                    })
                    .catch(() => {
                        this.sending = false;
                        this.error = true;
                        this.message = 'Network error — please try again.';
                        setTimeout(() => { this.message = null; }, 6000);
                    });
            },
        };
    }
</script>

@php $customJs = setting('custom_js', ''); @endphp
{{-- Raw, not escaped — same reasoning as Custom CSS above. Virtually all real JS uses
     quotes, and {{ }}'s HTML-entity-escaping would corrupt every one of them into invalid
     syntax the moment this admin pasted anything beyond a quote-free one-liner. --}}
@if($customJs)<script>{!! $customJs !!}</script>@endif
</body>
</html>
