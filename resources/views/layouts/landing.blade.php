@php
    // Deliberately NOT extending layouts.app — a landing page is a focused, single-product
    // funnel (usually landed on from an ad click) and should have none of the storefront's
    // distractions: no nav menu, no cart, no "browse other products" links pulling the
    // visitor away before they order. Just logo, the page itself, and an order button.
    // Admin live preview (Admin\LandingPageController::preview) renders this same layout
    // from unsaved form data — no tracking, no real order submission, no navigating away.
    $isPreview = $isPreview ?? false;
    $siteName = setting('site_name', 'ShopVista');
    $logoUrl  =$landingPage->header_logo ? \Illuminate\Support\Facades\Storage::url($landingPage->header_logo) : setting_file_url('site_logo');
    $faviconUrl = $landingPage->favicon ? \Illuminate\Support\Facades\Storage::url($landingPage->favicon) : setting_file_url('favicon');
    $primaryColor = \App\Support\LandingThemes::primary($landingPage);
    $primaryColorDark = hex_shade($primaryColor, -0.22);

    // Settings → Theme & Design — same site-wide font as the main storefront (see
    // layouts/app.blade.php for why English + Bengali are chained into one stack rather
    // than switched per-locale: a landing page's headline/copy often mixes both scripts in
    // the same sentence, and font-family fallback happens per-glyph, not per-element).
    $fontFamily       = setting('font_family', 'Inter, sans-serif');
    $isSystemFont     = str_contains($fontFamily, 'system-ui');
    $googleFontName   = trim(explode(',', $fontFamily)[0]);
    $fontFamilyBn     = setting('font_family_bn', 'Hind Siliguri, sans-serif');
    $isSystemFontBn   = str_contains($fontFamilyBn, 'system-ui');
    $googleFontNameBn = trim(explode(',', $fontFamilyBn)[0]);
    $fontStack = collect([
        $isSystemFont ? null : "'{$googleFontName}'",
        $isSystemFontBn ? null : "'{$googleFontNameBn}'",
    ])->filter()->push('sans-serif')->implode(', ');

    // Pixel tracking — this page's own Facebook/Google IDs (Admin → Landing Pages → edit →
    // Pixel Tracking) override the site-wide Settings → Facebook Pixel / Google Analytics &
    // Ads ones, same override-or-inherit pattern as brand_color above. A page-level pixel ID
    // is always considered "on" (the admin explicitly set it for this campaign); the
    // site-wide "Enable Pixel tracking" toggle only gates the inherited default.
    $fbPixelId = $landingPage->fb_pixel_id ?: setting('facebook_pixel_id', '');
    $fbPixelOn = $fbPixelId && ($landingPage->fb_pixel_id || setting('facebook_pixel_enabled', $fbPixelId ? '1' : '0') == '1');
    $fbAdvancedMatchingOn = setting('facebook_advanced_matching_enabled', '0') == '1';

    $gaId = $landingPage->ga_measurement_id ?: setting('google_analytics_id', '');
    $adsConversionId = $landingPage->google_ads_conversion_id ?: setting('google_ads_conversion_id', '');
    $adsPurchaseLabel = $landingPage->google_ads_conversion_label ?: setting('google_ads_purchase_label', '');
    $googleEnhancedOn = setting('google_enhanced_conversions_enabled', '0') == '1';

    // Design theme (App\Support\LandingThemes). The thank-you screen keeps the classic frame.
    $lpTheme = \App\Support\LandingThemes::of($landingPage);
    $lpThemed = $lpTheme !== 'classic' && !session('order_success');
    $lpTokens = $lpThemed ? \App\Support\LandingThemes::tokens($lpTheme, $landingPage->brand_color) : [];
    $lpUrgent = $landingPage->urgency_bar_enabled && $landingPage->urgency_bar_text && !session('order_success');
    $lpPhone = $lpThemed ? \App\Support\BusinessProfile::current()['phone'] : null;

    $socials = [
        'facebook_url'  => ['label' => 'Facebook',  'icon' => 'M22 12c0-5.523-4.477-10-10-10S2 6.477 2 12c0 4.991 3.657 9.128 8.438 9.878v-6.987h-2.54V12h2.54V9.797c0-2.506 1.492-3.89 3.777-3.89 1.094 0 2.238.195 2.238.195v2.46h-1.26c-1.243 0-1.63.771-1.63 1.562V12h2.773l-.443 2.89h-2.33v6.988C18.343 21.128 22 16.991 22 12z'],
        'instagram_url' => ['label' => 'Instagram', 'icon' => 'M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zm0-2.163c-3.259 0-3.667.014-4.947.072-4.358.2-6.78 2.618-6.98 6.98-.059 1.281-.073 1.689-.073 4.948 0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98 1.281.058 1.689.072 4.948.072 3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98-1.281-.059-1.69-.073-4.949-.073zm0 5.838c-3.403 0-6.162 2.759-6.162 6.162s2.759 6.163 6.162 6.163 6.162-2.759 6.162-6.163c0-3.403-2.759-6.162-6.162-6.162zm0 10.162c-2.209 0-4-1.79-4-4 0-2.209 1.791-4 4-4s4 1.791 4 4c0 2.21-1.791 4-4 4zm6.406-11.845c-.796 0-1.441.645-1.441 1.44s.645 1.44 1.441 1.44c.795 0 1.439-.645 1.439-1.44s-.644-1.44-1.439-1.44z'],
        'youtube_url'   => ['label' => 'YouTube',   'icon' => 'M23.498 6.186a3.016 3.016 0 00-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 00.502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 002.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 002.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z'],
        'whatsapp_link' => ['label' => 'WhatsApp',   'icon' => 'M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z'],
    ];

    $trackCurrency = setting('currency_code', 'BDT');
    $trackProduct = [
        // product ID (not SKU) — the same ID as the storefront's events, Merchant feed and Meta catalog
        'id'    => $landingPage->product_id ? (string) $landingPage->product_id : $landingPage->slug,
        'name'  => $landingPage->product?->name ?: $landingPage->title,
        'value' => (float) ($landingPage->effective_price ?? 0),
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    @include('partials.after-paint')
    @include('partials.tracking.vitals')
    <title>{{ $landingPage->meta_title ?: $landingPage->title }}</title>
    {{-- Admin's meta description when it's a real sentence, else the hero subheading or the
         page's own copy — ad landing pages were going out with no description at all. --}}
    @php
        $lpDescription = meaningful_seo($landingPage->meta_description, [$landingPage->title], 50)
            ?? meaningful_seo($landingPage->hero_subheading, [$landingPage->title], 50)
            ?? (meaningful_seo($landingPage->content, [$landingPage->title], 50) ? Str::limit(meaningful_seo($landingPage->content, []), 155, '…') : null)
            ?? "Order {$landingPage->title} from {$siteName} — cash on delivery and fast delivery across Bangladesh.";
    @endphp
    <meta name="description" content="{{ $lpDescription }}">
    @if($faviconUrl)<link rel="icon" href="{{ $faviconUrl }}">@endif

    {{-- Open Graph — landing pages are built to be shared/clicked from ads, so these matter --}}
    <meta property="og:title" content="{{ $landingPage->meta_title ?: $landingPage->title }}">
    <meta property="og:description" content="{{ $lpDescription }}">
    @php $ogImg = $landingPage->og_image ?? $landingPage->hero_image; @endphp
    @if($ogImg)<meta property="og:image" content="{{ \App\Support\Watermark::publicUrl($ogImg) }}">@endif
    <meta property="og:type" content="website">
    {{-- Canonical = the bare page URL. Ad traffic lands with ?fbclid=… / ?utm_… on every
         visit — without this each variant counted as its own page (Search Console:
         "Duplicate without user-selected canonical"). --}}
    <link rel="canonical" href="{{ url($landingPage->slug) }}">
    <meta property="og:url" content="{{ url($landingPage->slug) }}">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {{-- Brand palette (orange/pink/red Tailwind colors = CSS variables): this page's own brand
         color when set, else the site's — so ring/border/text-orange-* etc. match the page. --}}
    <style>{!! brand_palette_css($primaryColor, setting('secondary_color'), setting('accent_color')) !!}</style>
    @if(!$isSystemFont || !$isSystemFontBn)
    @php
        $fontFamilies = collect([
            $isSystemFont ? null : 'family=' . str_replace(' ', '+', $googleFontName) . ':wght@400;500;600;700;800',
            $isSystemFontBn ? null : 'family=' . str_replace(' ', '+', $googleFontNameBn) . ':wght@400;500;600;700',
        ])->filter()->implode('&');
    @endphp
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?{{ $fontFamilies }}&display=swap" rel="stylesheet">
    <style>body, .font-sans { font-family: {{ $fontStack }} !important; }</style>
    @endif
    @if($lpThemed)
    <meta name="theme-color" content="{{ in_array($lpTheme, ['offer', 'premium'], true) ? $lpTokens['hero'] : $lpTokens['surface'] }}">
    @include('landing.themes._styles')
    @endif

    {{-- Pixel Tracking — base install + PageView/ViewContent, mirroring layouts/app.blade.php's
         site-wide setup. InitiateCheckout fires on order-form submit and Purchase on the
         thank-you state — see show.blade.php. --}}
    @if(!$isPreview && ($gaId || $adsConversionId))
    {{-- gtag.js after the page has loaded (or first touch/scroll) — same reason as layouts/app:
         it was competing with the page's first image. gtag() below just queues until then. --}}
    <script>
    (function (w, d) {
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
        @if($gaId)gtag('config','{{ $gaId }}');@endif
        @if($adsConversionId)gtag('config','{{ $adsConversionId }}');@endif
    </script>
    @endif
    @if(!$isPreview && $fbPixelOn)
    <script>
        !function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');
        fbq('set', 'autoConfig', false, {!! Js::from($fbPixelId) !!});
        fbq('init', {!! Js::from($fbPixelId) !!});
        fbq('track', 'PageView');
    </script>
    <noscript><img height="1" width="1" style="display:none" src="https://www.facebook.com/tr?id={{ $fbPixelId }}&ev=PageView&noscript=1" alt=""></noscript>
    @endif
    @if(!$isPreview && !session('order_success'))
    <script>
    (function () {
        var product = @json($trackProduct);
        var currency = @json($trackCurrency);
        if (typeof fbq === 'function') {
            fbq('track', 'ViewContent', {
                content_ids: [product.id], content_type: 'product',
                content_name: product.name, value: product.value, currency: currency,
            }, { eventID: @js($fbViewContentEventId ?? null) });
        }
        if (typeof gtag === 'function') {
            gtag('event', 'view_item', {
                currency: currency, value: product.value,
                items: [{ item_id: product.id, item_name: product.name, price: product.value }],
            });
        }
    })();
    </script>
    @endif
    @if($isPreview)
    {{-- The preview re-renders on every edit: one-shot entrance/scroll-reveal animations
         would replay each time and make the page flicker while typing, so they start in
         their final state here. Looping effects (glow, float, pulse) keep running. --}}
    <style>
        .reveal, .reveal-group > *, .lp-fade-up { opacity: 1 !important; transform: none !important; transition: none !important; animation: none !important; }
    </style>
    <script>
    // Inside the admin's preview iframe: in-page anchors (#order-form) still scroll, but
    // forms never submit and links never navigate the frame away from the preview.
    document.addEventListener('submit', function (e) {
        e.preventDefault(); e.stopImmediatePropagation();
        window.parent.postMessage({ type: 'lp-preview-notice', text: 'Preview — orders are not submitted.' }, '*'); // harmless notice text only
    }, true);
    document.addEventListener('click', function (e) {
        var a = e.target.closest('a[href]');
        if (!a) return;
        var href = a.getAttribute('href') || '';
        e.preventDefault(); e.stopImmediatePropagation();
        var hash = href.indexOf('#') !== -1 ? href.slice(href.indexOf('#')) : '';
        var el = hash.length > 1 && document.querySelector(hash);
        if (el) el.scrollIntoView({ behavior: 'smooth' });
    }, true);
    </script>
    @endif
    {{-- GTM + Clarity, same as the storefront — not in the admin's preview, so previews aren't recorded as visits --}}
    @unless($isPreview)
    @include('partials.tracking.tag-manager-clarity')
    @include('partials.tracking.live-heartbeat')
    @include('partials.tracking.device-id')
    @if(!session('order_success'))
    @include('landing.partials.tracker')
    @endif
    @endunless
</head>
@if($lpThemed)
{{-- Themed page: full width, a desktop layout of its own, and its palette as CSS variables. --}}
<body data-theme-lock="light" class="lt lt--{{ $lpTheme }}" style="@foreach($lpTokens as $k => $v)--{{ $k }}:{{ $v }};@endforeach">
    @if($lpUrgent)
    <div class="lt-urgent" x-data="{
            left: {{ max(1, (int) $landingPage->urgency_bar_minutes * 60 + (int) $landingPage->urgency_bar_seconds) }},
            get mm() { return String(Math.floor(this.left / 60)).padStart(2, '0'); },
            get ss() { return String(this.left % 60).padStart(2, '0'); },
            _t: null,
            destroy() { clearInterval(this._t); },
        }" x-init="_t = setInterval(() => { if (left > 0) left--; }, 1000)">
        <span>{{ $landingPage->urgency_bar_text }}</span>
        <b x-text="mm + ':' + ss">{{ str_pad((string) (int) $landingPage->urgency_bar_minutes, 2, '0', STR_PAD_LEFT) }}:{{ str_pad((string) (int) $landingPage->urgency_bar_seconds, 2, '0', STR_PAD_LEFT) }}</b>
    </div>
    @endif

    <header class="lt-head">
        <div class="lt-wrap">
            <a href="{{ url($landingPage->slug) }}" class="lt-logo" aria-label="{{ $siteName }}">
                @if($logoUrl)
                    <img src="{{ $logoUrl }}" alt="{{ $siteName }}" height="42">
                @else
                    <span>{{ $siteName }}</span>
                @endif
            </a>
            <div class="lt-head-actions">
                @if($lpPhone)
                <a href="tel:{{ preg_replace('/[^0-9+]/', '', $lpPhone) }}" class="lt-call" aria-label="কল করুন {{ $lpPhone }}">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
                    <span class="lt-call-no">{{ $lpPhone }}</span>
                </a>
                @endif
                <a href="#order-form" class="lt-btn lt-btn--sm">{{ $landingPage->order_button_text }}</a>
            </div>
        </div>
    </header>

    <main>
        @yield('content')
    </main>

    <footer class="lt-foot">
        <div class="lt-wrap">
            <div class="lt-social">
                @foreach($socials as $key => $s)
                    @if(setting($key))
                    <a href="{{ setting($key) }}" target="_blank" rel="noopener" aria-label="{{ $s['label'] }}">
                        <svg fill="currentColor" viewBox="0 0 24 24"><path d="{{ $s['icon'] }}"/></svg>
                    </a>
                    @endif
                @endforeach
            </div>
            <p>💵 ক্যাশ অন ডেলিভারি · সারা বাংলাদেশে হোম ডেলিভারি</p>
            <p style="margin-top:6px">&copy; {{ date('Y') }} {{ $siteName }}. All rights reserved.</p>
        </div>
    </footer>
</body>
@else
<body data-theme-lock="light" class="bg-gray-100 text-gray-900 antialiased overflow-x-hidden">
{{-- Single narrow column at every viewport width — deliberately not a responsive
     multi-column desktop layout. These funnels are built once for mobile ad traffic
     (the overwhelming majority of clicks) and look identical, centered, on desktop
     rather than stretching into a different design nobody designed for.

     break-words (overflow-wrap: break-word) cascades to every descendant by
     inheritance — a single long unbroken run of characters in any admin-entered field
     (a badge label, a FAQ answer, anything) wraps inside its own container instead of
     forcing the whole fixed-width column wider than the viewport. overflow-x-hidden on
     body above is the hard backstop in case anything still manages to overflow anyway. --}}
<div class="max-w-md mx-auto bg-white min-h-screen shadow-xl break-words">

    {{-- Hidden on the thank-you state — the order's already placed, there's nothing left to
         rush the visitor into, and a live countdown there just reads as broken/confusing. --}}
    @if($landingPage->urgency_bar_enabled && $landingPage->urgency_bar_text && !session('order_success'))
    <div x-data="{
            left: {{ max(1, (int) $landingPage->urgency_bar_minutes * 60 + (int) $landingPage->urgency_bar_seconds) }},
            get mm() { return String(Math.floor(this.left / 60)).padStart(2, '0'); },
            get ss() { return String(this.left % 60).padStart(2, '0'); },
            _t: null,
            _ro: null,
            init() {
                this._t = setInterval(() => { if (this.left > 0) this.left--; }, 1000);
                {{-- The sticky header sits right under this bar; when the text wraps to two
                     lines on a phone the bar grows, so feed its real height to the header. --}}
                const sync = () => document.documentElement.style.setProperty('--lp-bar-h', this.$el.offsetHeight + 'px');
                sync();
                if (window.ResizeObserver) { this._ro = new ResizeObserver(sync); this._ro.observe(this.$el); }
            },
            destroy() { clearInterval(this._t); this._ro && this._ro.disconnect(); document.documentElement.style.removeProperty('--lp-bar-h'); },
        }"
        class="bg-green-50 border-b border-green-100 text-green-800 text-xs sm:text-sm font-medium px-3 py-2 flex items-center justify-center gap-2 text-center sticky top-0 z-50">
        <span class="min-w-0">{{ $landingPage->urgency_bar_text }}</span>
        <span class="font-mono font-bold bg-white border border-green-200 rounded px-1.5 py-0.5 shrink-0" x-text="mm + ':' + ss"></span>
    </div>
    @endif

    <header class="border-b border-gray-100 sticky z-40 bg-white/95 backdrop-blur" style="top: {{ $landingPage->urgency_bar_enabled && $landingPage->urgency_bar_text && !session('order_success') ? 'var(--lp-bar-h, 2.25rem)' : '0' }};">
        <div class="px-4 h-[4.5rem] flex items-center justify-between gap-3">
            <a href="{{ url($landingPage->slug) }}" class="flex items-center gap-2 min-w-0">
                @if($logoUrl)
                    <img src="{{ $logoUrl }}" alt="{{ $siteName }}" class="h-12 max-w-[190px] object-contain" style="max-width:min(190px,100%)">
                @else
                    <span class="font-extrabold text-lg text-gray-800">{{ $siteName }}</span>
                @endif
            </a>
            @unless(session('order_success'))
            <a href="#order-form" class="shrink-0 whitespace-nowrap text-sm font-bold text-white px-4 py-2 rounded-full shadow-md transition-transform hover:scale-105 active:scale-95"
               style="background: linear-gradient(135deg, {{ $primaryColor }}, {{ $primaryColorDark }});">
                {{ $landingPage->order_button_text }}
            </a>
            @endunless
        </div>
    </header>

    <main>
        @yield('content')
    </main>

    <footer class="border-t border-gray-100 bg-gray-50">
        <div class="px-4 py-8 text-center">
        <div class="flex items-center justify-center gap-3 mb-3">
            @foreach($socials as $key => $s)
                @if(setting($key))
                <a href="{{ setting($key) }}" target="_blank" rel="noopener" aria-label="{{ $s['label'] }}" class="text-gray-400 hover:text-gray-600 transition">
                    <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="{{ $s['icon'] }}"/></svg>
                </a>
                @endif
            @endforeach
        </div>
        <p class="text-xs text-gray-400">&copy; {{ date('Y') }} {{ $siteName }}. All rights reserved.</p>
        </div>
    </footer>

</div>
</body>
@endif
</html>
