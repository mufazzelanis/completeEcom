<?php

use App\Models\Language;
use App\Models\Setting;
use App\Models\Translation;
use Illuminate\Support\Facades\Storage;

if (!function_exists('setting')) {
    function setting(string $key, mixed $default = null): mixed
    {
        return Setting::get($key, $default);
    }
}

if (!function_exists('t')) {
    /**
     * Admin-editable UI string, keyed and grouped like setting()/Setting — falls back
     * to $default (and auto-saves it as the English row) the first time a key is used,
     * so wiring a new string into a view is enough to make it show up for translation
     * in the admin Translations screen without a manual seed step.
     */
    function t(string $key, string $default = '', array $replace = [], ?string $group = null): string
    {
        $locale = app()->getLocale();
        $value = Translation::get($key, $locale, null);

        if ($value === null) {
            if ($locale !== 'en' && ($enValue = Translation::get($key, 'en', null)) !== null) {
                $value = $enValue;
            } else {
                $value = $default;
                if ($default !== '') {
                    Translation::set($key, 'en', $default, $group ?? 'common');
                }
            }
        }

        foreach ($replace as $search => $val) {
            $value = str_replace(':' . $search, $val, $value);
        }

        return $value;
    }
}

if (!function_exists('active_languages')) {
    function active_languages(): \Illuminate\Support\Collection
    {
        return Language::active();
    }
}

if (!function_exists('current_language')) {
    function current_language(): ?Language
    {
        return Language::active()->firstWhere('code', app()->getLocale()) ?? Language::default();
    }
}

if (!function_exists('setting_file_url')) {
    function setting_file_url(string $key, ?string $default = null): ?string
    {
        return Setting::fileUrl($key, $default);
    }
}

if (!function_exists('visitor_product_ids')) {
    /**
     * Product IDs in the current visitor's wishlist or cart ($type = 'wishlist' | 'cart'), as
     * an id => true map, fetched once per request. Every product card needs "is this one
     * wishlisted / in the cart?" — asked per card, that was 2 queries × every card on the
     * page (84 on the homepage alone).
     */
    function visitor_product_ids(string $type): array
    {
        static $memo = [];
        $owner = auth()->check() ? ['user_id', auth()->id()] : ['session_id', session()->getId()];
        $key = $type . ':' . implode(':', $owner);

        return $memo[$key] ??= ($type === 'cart' ? \App\Models\Cart::query() : \App\Models\Wishlist::query())
            ->where($owner[0], $owner[1])
            ->pluck('product_id')
            ->flip()
            ->map(fn () => true)
            ->all();
    }
}

if (!function_exists('image_thumb')) {
    /**
     * URL of a resized WebP copy of a public-disk image, at least $width px wide (rounded up
     * to one of ImageThumbController::WIDTHS). Generated on first request, then served as
     * a static file — see ImageThumbController. SVG and external URLs pass through as-is.
     * A GIF becomes a still WebP of its first frame: hundreds of imported product photos are
     * single-frame GIFs that otherwise went out at full size (800 px, ~85 KB) in 200 px cards.
     */
    function image_thumb(?string $path, int $width): ?string
    {
        if (!$path) {
            return null;
        }
        if (str_starts_with($path, 'http') || !preg_match('/\.(jpe?g|png|webp|gif)$/i', $path)) {
            return str_starts_with($path, 'http') ? $path : \Illuminate\Support\Facades\Storage::url($path);
        }

        $widths = \App\Http\Controllers\ImageThumbController::WIDTHS;
        $size = collect($widths)->first(fn ($w) => $w >= $width) ?? end($widths);

        if (\App\Support\Watermark::applies($path, $size)) {
            return \App\Support\Watermark::url($path, $size);
        }

        return \Illuminate\Support\Facades\Storage::disk('public')->url("thumbs/{$size}/{$path}.webp");
    }
}

if (!function_exists('normalize_digits')) {
    /**
     * Convert Bangla numerals (০-৯) to English digits (0-9), so a customer typing
     * a phone number in Bangla script still resolves to a usable phone value.
     */
    function normalize_digits(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        return strtr($value, [
            '০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4',
            '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9',
        ]);
    }
}

if (!function_exists('pixel_advanced_matching_data')) {
    /**
     * Builds the em/ph/fn/ln(/ct/st/zp/country) payload for Meta's
     * fbq('init', id, ...) Advanced Matching, and the matching email/phone_number/
     * address shape for Google's gtag('set', 'user_data', ...) Enhanced Conversions —
     * from whatever subset of name/email/phone/address is known. Used both for a
     * logged-in customer's profile (site-wide default, see layouts/app.blade.php)
     * and an order's shipping details at checkout (richer, and the only source for
     * guest checkouts — see checkout/success.blade.php). Both platforms hash this
     * client-side before it's ever sent, so plain values go in here, not hashes.
     */
    function pixel_advanced_matching_data(
        ?string $name = null, ?string $email = null, ?string $phone = null,
        ?string $city = null, ?string $state = null, ?string $zip = null, ?string $country = null
    ): array {
        $fb = [];
        $google = ['address' => []];

        if ($email) {
            $email = strtolower(trim($email));
            $fb['em'] = $email;
            $google['email'] = $email;
        }
        if ($phone) {
            $digits = preg_replace('/[^0-9]/', '', normalize_digits($phone) ?? '');
            // Bangladesh-focused store (see normalize_digits above) — local numbers
            // are typically submitted without a country code; add 880 so both
            // platforms receive a code-qualified number rather than a bare local one.
            if ($digits !== '' && !str_starts_with($digits, '880') && strlen($digits) <= 11) {
                $digits = '880' . ltrim($digits, '0');
            }
            if ($digits !== '') {
                $fb['ph'] = $digits;
                $google['phone_number'] = '+' . $digits;
            }
        }
        if ($name) {
            $parts = preg_split('/\s+/', trim($name), 2);
            $fb['fn'] = strtolower($parts[0]);
            $google['address']['first_name'] = strtolower($parts[0]);
            if (!empty($parts[1])) {
                $fb['ln'] = strtolower($parts[1]);
                $google['address']['last_name'] = strtolower($parts[1]);
            }
        }
        if ($city)    { $fb['ct'] = strtolower($city); $google['address']['city'] = strtolower($city); }
        if ($state)   { $fb['st'] = strtolower($state); $google['address']['region'] = strtolower($state); }
        if ($zip)     { $fb['zp'] = strtolower($zip); $google['address']['postal_code'] = $zip; }
        if ($country) { $fb['country'] = strtolower($country); $google['address']['country'] = strtolower($country); }

        if (empty($google['address'])) {
            unset($google['address']);
        }

        return ['fb' => $fb, 'google' => $google];
    }
}

if (!function_exists('bold_markup')) {
    /**
     * Lightweight **bold** markdown for plain <input type="text"> fields that need just one
     * bit of emphasis (e.g. landing page "Who Is This For" rows) without pulling in a full
     * rich-text editor. Escapes the whole string FIRST, then turns escaped **pairs** into
     * <strong> — so the only HTML that can ever come out of admin-entered text is <strong>,
     * never arbitrary markup (a stray "<script>" typed into the field stays inert text).
     * Render with {!! bold_markup($text) !!}, never plain {{ $text }}.
     */
    function bold_markup(?string $text): string
    {
        if ($text === null || $text === '') {
            return '';
        }
        return preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', e($text));
    }
}

if (!function_exists('format_currency')) {
    function format_currency(float|int $amount): string
    {
        $symbol    = html_entity_decode(setting('currency_symbol', '৳'));
        $position  = setting('currency_position', 'left');
        $decimals  = (int) setting('decimal_places', 0);
        $thousands = setting('thousand_separator', ',');
        $decimal   = setting('decimal_separator', '.');
        $formatted = number_format((float) $amount, $decimals, $decimal, $thousands);
        return $position === 'right' ? $formatted . $symbol : $symbol . $formatted;
    }
}

if (!function_exists('amount_in_words')) {
    /**
     * Spells out a Taka amount using the lakh/crore grouping Bangladeshi invoices
     * conventionally use ("Twelve Lakh Thirty Four Thousand"), not the international
     * thousand/million grouping — used on the customer-facing PDF invoice.
     */
    function amount_in_words(float $amount): string
    {
        $whole = (int) floor($amount);
        $paisa = (int) round(($amount - $whole) * 100);

        $words = $whole === 0 ? 'Zero' : trim(preg_replace('/\s+/', ' ', _aiw_grouped($whole)));
        $result = $words;
        if ($paisa > 0) {
            $result .= ' and ' . trim(_aiw_below_thousand($paisa)) . ' Poisha';
        }

        return $result;
    }
}

if (!function_exists('_aiw_below_thousand')) {
    /** Internal to amount_in_words() — spells out any value from 0-999. */
    function _aiw_below_thousand(int $n): string
    {
        $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten',
            'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
        $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

        if ($n < 20) {
            return $ones[$n];
        }
        if ($n < 100) {
            return trim($tens[intdiv($n, 10)] . ' ' . $ones[$n % 10]);
        }

        return trim($ones[intdiv($n, 100)] . ' Hundred ' . ($n % 100 ? _aiw_below_thousand($n % 100) : ''));
    }
}

if (!function_exists('_aiw_grouped')) {
    /** Internal to amount_in_words() — crore / lakh / thousand / remainder grouping. */
    function _aiw_grouped(int $n): string
    {
        $parts = [];
        $crore = intdiv($n, 10000000);
        $n %= 10000000;
        $lakh = intdiv($n, 100000);
        $n %= 100000;
        $thousand = intdiv($n, 1000);
        $n %= 1000;

        if ($crore) {
            $parts[] = _aiw_below_thousand($crore) . ' Crore';
        }
        if ($lakh) {
            $parts[] = _aiw_below_thousand($lakh) . ' Lakh';
        }
        if ($thousand) {
            $parts[] = _aiw_below_thousand($thousand) . ' Thousand';
        }
        if ($n) {
            $parts[] = _aiw_below_thousand($n);
        }

        return implode(' ', $parts);
    }
}

if (!function_exists('hex_shade')) {
    /**
     * Lighten (positive $percent) or darken (negative) a #rrggbb color — used to build a
     * two-tone gradient out of a single admin-picked brand color (landing pages, buttons)
     * instead of a flat fill, without asking the admin to pick a second color.
     */
    function hex_shade(string $hex, float $percent): string
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        if (! preg_match('/^[0-9a-fA-F]{6}$/', $hex)) {
            return '#' . str_pad('', 6, '0');
        }
        [$r, $g, $b] = [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
        $blend = fn ($c) => (int) round($percent >= 0 ? $c + (255 - $c) * $percent : $c * (1 + $percent));
        return sprintf('#%02x%02x%02x', max(0, min(255, $blend($r))), max(0, min(255, $blend($g))), max(0, min(255, $blend($b))));
    }
}

if (!function_exists('embed_video_url')) {
    /**
     * Landing pages let the admin paste any video link (YouTube share/watch/shorts URL,
     * Facebook video URL, or a direct .mp4) into a plain text field — this normalizes
     * whatever they pasted into something actually embeddable in an <iframe>/<video>.
     * Returns null (caller falls back to a plain "watch" link) for anything unrecognized.
     */
    function embed_video_url(?string $url): ?array
    {
        if (blank($url)) {
            return null;
        }

        if (preg_match('/youtu\.be\/([a-zA-Z0-9_-]+)/', $url, $m) || preg_match('/[?&]v=([a-zA-Z0-9_-]+)/', $url, $m) || preg_match('/youtube\.com\/embed\/([a-zA-Z0-9_-]+)/', $url, $m) || preg_match('/youtube\.com\/shorts\/([a-zA-Z0-9_-]+)/', $url, $m)) {
            return ['type' => 'iframe', 'src' => 'https://www.youtube.com/embed/' . $m[1]];
        }

        if (preg_match('/facebook\.com|fb\.watch/', $url)) {
            return ['type' => 'iframe', 'src' => 'https://www.facebook.com/plugins/video.php?href=' . urlencode($url) . '&show_text=0'];
        }

        if (preg_match('/\.(mp4|webm|ogg)(\?.*)?$/i', $url)) {
            return ['type' => 'video', 'src' => $url];
        }

        return null;
    }
}

if (!function_exists('hex_to_hsl')) {
    function hex_to_hsl(string $hex): array
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }
        if (!preg_match('/^[0-9a-fA-F]{6}$/', $hex)) {
            $hex = 'ea580c';
        }

        $r = hexdec(substr($hex, 0, 2)) / 255;
        $g = hexdec(substr($hex, 2, 2)) / 255;
        $b = hexdec(substr($hex, 4, 2)) / 255;

        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $l = ($max + $min) / 2;

        if ($max === $min) {
            $h = $s = 0.0;
        } else {
            $d = $max - $min;
            $s = $l > 0.5 ? $d / (2 - $max - $min) : $d / ($max + $min);
            $h = match ($max) {
                $r => ($g - $b) / $d + ($g < $b ? 6 : 0),
                $g => ($b - $r) / $d + 2,
                $b => ($r - $g) / $d + 4,
                default => 0,
            };
            $h /= 6;
        }

        return [$h * 360, $s * 100, $l * 100];
    }
}

if (!function_exists('hsl_to_hex')) {
    function hsl_to_hex(float $h, float $s, float $l): string
    {
        $h = fmod($h, 360) / 360;
        $s = max(0, min(100, $s)) / 100;
        $l = max(0, min(100, $l)) / 100;

        if ($s === 0.0) {
            $r = $g = $b = $l;
        } else {
            $q = $l < 0.5 ? $l * (1 + $s) : $l + $s - $l * $s;
            $p = 2 * $l - $q;
            $hue2rgb = function ($p, $q, $t) {
                if ($t < 0) $t += 1;
                if ($t > 1) $t -= 1;
                if ($t < 1 / 6) return $p + ($q - $p) * 6 * $t;
                if ($t < 1 / 2) return $q;
                if ($t < 2 / 3) return $p + ($q - $p) * (2 / 3 - $t) * 6;
                return $p;
            };
            $r = $hue2rgb($p, $q, $h + 1 / 3);
            $g = $hue2rgb($p, $q, $h);
            $b = $hue2rgb($p, $q, $h - 1 / 3);
        }

        $toHex = fn ($c) => str_pad(dechex((int) round($c * 255)), 2, '0', STR_PAD_LEFT);
        return '#' . $toHex($r) . $toHex($g) . $toHex($b);
    }
}

if (!function_exists('wrap_branded_email')) {
    /**
     * Wrap a raw notification/campaign email body with the admin-configured Email Logo
     * (falling back to the Main Logo, then the site name as text) plus a simple footer,
     * so outgoing emails aren't just an unbranded snippet of HTML.
     */
    function wrap_branded_email(string $bodyHtml, ?string $footerExtra = null, ?string $preheader = null): string
    {
        return view('emails.layouts.branded', [
            'body' => $bodyHtml,
            'footerExtra' => $footerExtra,
            'preheader' => $preheader,
        ])->render();
    }
}

if (!function_exists('image_dims')) {
    /**
     * [width, height] of a file on the public disk, read once and cached (keyed by path, so a
     * new upload gets a new entry). For width/height attributes on images whose size isn't
     * fixed — logos — so the browser reserves their space before they arrive.
     */
    function image_dims(?string $path): ?array
    {
        if (!$path) {
            return null;
        }

        return \Illuminate\Support\Facades\Cache::rememberForever('image_dims:' . md5($path), function () use ($path) {
            $full = \Illuminate\Support\Facades\Storage::disk('public')->path($path);
            $size = is_file($full) ? @getimagesize($full) : false;

            return $size ? [(int) $size[0], (int) $size[1]] : null;
        });
    }
}

if (!function_exists('whatsapp_chat_url')) {
    /**
     * Link that opens a WhatsApp chat with the shop, with $text already typed — built from
     * Settings → Social → WhatsApp (Chat Link), else the company phone. Null when neither is
     * set. Lets the storefront offer "order on WhatsApp" without printing the number on the page.
     */
    function whatsapp_chat_url(?string $text = null): ?string
    {
        $digits = null;
        $link = trim((string) setting('whatsapp_link', ''));
        if ($link !== '') {
            if (preg_match('~wa\.me/\+?(\d{8,15})~', $link, $m) || preg_match('~[?&]phone=\+?(\d{8,15})~', $link, $m)) {
                $digits = $m[1];
            } elseif (filter_var($link, FILTER_VALIDATE_URL)) {
                return $link; // some other chat link (e.g. a wa.me/message/… short link) — use as is
            }
        }
        if (!$digits && ($phone = preg_replace('/\D/', '', (string) setting('company_phone')))) {
            $digits = str_starts_with($phone, '01') ? '88' . $phone : $phone;
        }
        if (!$digits) {
            return null;
        }

        return 'https://wa.me/' . $digits . ($text ? '?text=' . rawurlencode($text) : '');
    }
}

if (!function_exists('email_accent_color')) {
    /** Brand colour for emails: Settings → email accent, else the site's primary colour. */
    function email_accent_color(): string
    {
        foreach ([setting('email_accent_color'), setting('primary_color')] as $hex) {
            if ($hex && preg_match('/^#[0-9a-fA-F]{6}$/', $hex)) {
                return $hex;
            }
        }

        return '#4f46e5';
    }
}

if (!function_exists('brand_color_shades')) {
    /**
     * Generate a Tailwind-style 50–900 shade ramp from a single brand color,
     * so one admin-picked hex can re-theme every "orange-500", "orange-600", etc.
     * utility class already hardcoded throughout the storefront.
     */
    function brand_color_shades(string $hex): array
    {
        [$h, $s, $l] = hex_to_hsl($hex);

        $lightnessCurve = [
            '50' => 97, '100' => 93, '200' => 85, '300' => 74,
            '400' => 62, '500' => 53, '600' => 45, '700' => 38,
            '800' => 31, '900' => 24,
        ];

        // A deep brand colour (e.g. teal #0f766e, lightness 26%) must stay deep: buttons use 600,
        // and the fixed curve would turn it into a light neon shade with unreadable white text.
        // So a colour darker than the curve's 600 becomes 600 itself, with darker steps below
        // it and 500 halfway back to 400.
        if ($l < $lightnessCurve['600']) {
            $shift = $lightnessCurve['600'] - $l;
            foreach (['600', '700', '800', '900'] as $step) {
                $lightnessCurve[$step] = max(8, $lightnessCurve[$step] - $shift);
            }
            $lightnessCurve['500'] = (int) round(($lightnessCurve['400'] + $lightnessCurve['600']) / 2);
        }

        $shades = [];
        foreach ($lightnessCurve as $step => $lightness) {
            $stepSaturation = $lightness > 90 ? max($s * 0.7, 20) : $s;
            $shades[$step] = hsl_to_hex($h, $stepSaturation, $lightness);
        }

        return $shades;
    }
}

if (!function_exists('color_contrast')) {
    /** WCAG contrast ratio between two hex colors (4.5 = readable normal-size text). */
    function color_contrast(string $a, string $b): float
    {
        $lum = function (string $hex): float {
            [$r, $g, $bl] = array_map(function ($v) {
                $v = hexdec($v) / 255;

                return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
            }, str_split(ltrim($hex, '#'), 2));

            return 0.2126 * $r + 0.7152 * $g + 0.0722 * $bl;
        };
        [$hi, $lo] = [max($lum($a), $lum($b)), min($lum($a), $lum($b))];

        return ($hi + 0.05) / ($lo + 0.05);
    }
}

if (!function_exists('brand_readable_shades')) {
    /**
     * The same color, only as dark as reading needs: `ink` for text on white / gray-100 / the
     * brand's own light tints, `btn` for a fill under white text — each with darker steps for
     * hover. The storefront's text-orange-* and bg-orange-* classes use these (end of app.css),
     * so a light brand color (e.g. #0392e2, 3.4:1 on white) still passes 4.5:1 everywhere.
     */
    function brand_readable_shades(string $hex): array
    {
        [$h, $s] = hex_to_hsl($hex);
        $shades = brand_color_shades($hex);
        $darkest = function (array $against) use ($h, $s) {
            for ($l = 45; $l > 10; $l--) {
                $c = hsl_to_hex($h, $s, $l);
                if (min(array_map(fn ($bg) => color_contrast($c, $bg), $against)) >= 4.6) {
                    break;
                }
            }

            return $l;
        };
        [, , $own] = hex_to_hsl($shades['600']);
        $ink = min($own, $darkest(['#f3f4f6', $shades['50'], $shades['100']]));
        $btn = min($own, $darkest(['#ffffff']));

        return [
            'ink' => hsl_to_hex($h, $s, $ink), 'ink-2' => hsl_to_hex($h, $s, max(6, $ink - 6)),
            'btn' => hsl_to_hex($h, $s, $btn), 'btn-2' => hsl_to_hex($h, $s, max(6, $btn - 4)), 'btn-3' => hsl_to_hex($h, $s, max(6, $btn - 8)),
        ];
    }
}

if (!function_exists('brand_palette_css')) {
    /**
     * The `:root { --brand-500: r g b; … }` block that re-themes the whole UI from the admin's
     * colors. tailwind.config.js defines the orange / pink / red palettes as these variables
     * (Primary → orange, Secondary → pink, Accent → red), so EVERY utility built from them
     * follows the brand — bg/text/border/ring but also gradients (from-/via-/to-), shadows,
     * opacity variants (bg-orange-500/10), hover/focus/group states and dark mode — with no
     * per-class overrides to keep in sync. app.css holds Tailwind's own values as defaults, so
     * a color left at its default (or null) simply isn't emitted.
     */
    function brand_palette_css(?string $primary, ?string $secondary = null, ?string $accent = null): string
    {
        $vars = '';
        foreach (['brand' => [$primary, '#ea580c'], 'secondary' => [$secondary, '#ec4899'], 'accent' => [$accent, '#dc2626']] as $name => [$hex, $default]) {
            if (!$hex || !preg_match('/^#[0-9a-fA-F]{6}$/', $hex) || strcasecmp($hex, $default) === 0) {
                continue;
            }
            $shades = brand_color_shades($hex);
            [$h, $s] = hex_to_hsl($hex);
            $shades['950'] = hsl_to_hex($h, $s, 15);
            $shades += brand_readable_shades($hex);
            foreach ($shades as $step => $shadeHex) {
                $vars .= "--{$name}-{$step}:" . implode(' ', array_map('hexdec', str_split(ltrim($shadeHex, '#'), 2))) . ';';
            }
        }

        return $vars === '' ? '' : ":root{{$vars}}";
    }
}

if (!function_exists('meaningful_seo')) {
    /**
     * An admin-entered meta title/description, or null when it carries no real information —
     * blank, just the page's own name (or a shortened piece of it: a product renamed to
     * "…POWDER-598g" whose old meta title still reads "…POWDER"), or, with $minLength, too
     * short to work as a search snippet. Live data had plenty of these (category description
     * "Baby Store", page description "Privacy Policy"), all of which made worse SEO text than
     * the automatic formulas the callers fall back to.
     */
    function meaningful_seo(?string $value, array $ownNames, int $minLength = 0): ?string
    {
        $value = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $value)));
        $norm = fn ($s) => preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower((string) $s));
        $key = $norm($value);
        if ($key === '' || mb_strlen($value) < $minLength) {
            return null;
        }
        foreach ($ownNames as $name) {
            if ($name && str_contains($norm($name), $key)) {
                return null;
            }
        }

        return $value;
    }
}

if (!function_exists('demote_h1')) {
    /**
     * Turns <h1> inside admin-written rich text (blog posts, pages, product descriptions,
     * landing content) into <h2>. Each page already has its own single H1 (the post/product
     * title); writers using "Heading 1" for every section left blog posts with 44–82 H1s,
     * which muddles what the page is about for search engines.
     */
    function demote_h1(?string $html): string
    {
        return preg_replace('/<(\/?)h1(?=[\s>])/i', '<$1h2', (string) $html);
    }
}

if (!function_exists('rebase_headings')) {
    /**
     * Renumbers the headings in rich text into a gap-free outline starting at <h{$top}>: the
     * levels actually used, in order, become top, top+1, … — e.g. an imported description
     * using h3/h5/h6 becomes h2/h3/h4 under the product's <h1>. Skipped levels (h1 → h3,
     * h3 → h5) are an accessibility failure ("heading order") and blur the page outline for
     * search engines; the headings' relative ranking is kept.
     */
    function rebase_headings(?string $html, int $top = 2): string
    {
        $html = (string) $html;
        if (!preg_match_all('/<h([1-6])(?=[\s>])/i', $html, $m)) {
            return $html;
        }
        $levels = array_values(array_unique(array_map('intval', $m[1])));
        sort($levels);
        $map = [];
        foreach ($levels as $i => $level) {
            $map[$level] = min(6, $top + $i);
        }

        return preg_replace_callback('/<(\/?)h([1-6])(?=[\s>])/i', fn ($h) => '<' . $h[1] . 'h' . $map[(int) $h[2]], $html);
    }
}

if (!function_exists('custom_text_color')) {
    /**
     * Settings → Branding → Text Color, or null when it's the default or unreadable. It lands
     * on white cards, so a pale pick (e.g. #f3f4e6) would make every heading/body line invisible
     * — only honored when it keeps WCAG AA contrast (4.5:1) on white. Applied in light mode only.
     */
    function custom_text_color(): ?string
    {
        $hex = setting('text_color', '#1f2937');
        if (!preg_match('/^#?([0-9a-f]{6})$/i', (string) $hex, $m) || strcasecmp($hex, '#1f2937') === 0) {
            return null;
        }
        $lum = 0;
        foreach ([0.2126, 0.7152, 0.0722] as $i => $w) {
            $c = hexdec(substr($m[1], $i * 2, 2)) / 255;
            $lum += $w * ($c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4);
        }

        return 1.05 / ($lum + 0.05) >= 4.5 ? $hex : null;
    }
}

if (!function_exists('after_response')) {
    /**
     * Runs $fn after the response has been sent to the browser — for slow outside calls a page
     * shouldn't wait on (Telegram, SMTP email, SMS/WhatsApp, web push). On LiteSpeed/PHP-FPM
     * the connection is closed first (Symfony's Response::send calls litespeed_finish_request /
     * fastcgi_finish_request), so saving an order no longer waits seconds for the mail server.
     * From artisan commands there's no response to wait for, so it simply runs right away.
     * A failure is logged, never shown to the visitor.
     */
    function after_response(callable $fn): void
    {
        $run = function () use ($fn) {
            try {
                $fn();
            } catch (\Throwable $e) {
                report($e);
            }
        };

        app()->runningInConsole() ? $run() : app()->terminating($run);
    }
}

if (!function_exists('tracking_item')) {
    /**
     * One product as a GA4 ecommerce item — the single source for every analytics event
     * (view_item, list impressions, add_to_cart, checkout, purchase), so the same product is
     * always the same item in reports. item_id is the product ID, matching the Google
     * Merchant feed's g:id and the Meta pixel's content_ids — using the SKU in some events
     * and the ID in others split one product into two in GA4 and broke catalog matching.
     * Brand/category are read only when already loaded, so a product grid never pays an
     * extra query per card for them.
     */
    function tracking_item(?\App\Models\Product $product, array $extra = []): array
    {
        if (!$product) {
            return $extra;
        }
        $item = [
            'item_id'   => (string) $product->id,
            'item_name' => $product->name,
            'price'     => round((float) $product->final_price, 2),
        ];
        if ($product->relationLoaded('brand') && $product->brand) {
            $item['item_brand'] = $product->brand->name;
        }
        if ($product->relationLoaded('category') && $product->category) {
            $item['item_category'] = $product->category->name;
        }

        return array_merge($item, array_filter($extra, fn ($v) => $v !== null && $v !== ''));
    }
}

if (!function_exists('contrast_ratio')) {
    /** WCAG contrast ratio (1–21) between two #rrggbb colors, or null if either isn't one. */
    function contrast_ratio(?string $a, ?string $b): ?float
    {
        $lum = function (?string $hex): ?float {
            if (!preg_match('/^#?([0-9a-f]{6})$/i', trim((string) $hex), $m)) {
                return null;
            }
            $l = 0;
            foreach ([0.2126, 0.7152, 0.0722] as $i => $w) {
                $c = hexdec(substr($m[1], $i * 2, 2)) / 255;
                $l += $w * ($c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4);
            }

            return $l;
        };
        [$x, $y] = [$lum($a), $lum($b)];

        return $x === null || $y === null ? null : (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }
}

if (!function_exists('readable_text_color')) {
    /**
     * $preferred text color on $bg when it's readable (WCAG AA 4.5:1), otherwise whichever of
     * white / near-black reads better — so an admin color pair like white on a light orange
     * banner button still shows legible text instead of failing silently.
     */
    function readable_text_color(?string $bg, ?string $preferred = null): string
    {
        $ratio = contrast_ratio($bg, $preferred);
        if ($preferred && ($ratio === null || $ratio >= 4.5)) {
            return $preferred;
        }

        return (contrast_ratio($bg, '#ffffff') ?? 21) >= (contrast_ratio($bg, '#1f2937') ?? 0) ? '#ffffff' : '#1f2937';
    }
}

if (!function_exists('darken_for_white_text')) {
    /**
     * $bg darkened just enough for white text on it to reach WCAG AA (4.5:1) — e.g. WhatsApp's
     * #25D366 (1.98:1 with white) becomes a deeper green of the same hue. Unchanged if it
     * already passes or isn't a #rrggbb color.
     */
    function darken_for_white_text(string $bg): string
    {
        if (!preg_match('/^#?([0-9a-f]{6})$/i', $bg, $m)) {
            return $bg;
        }
        $rgb = array_map(fn ($i) => hexdec(substr($m[1], $i, 2)), [0, 2, 4]);
        for ($step = 0; $step < 40 && (contrast_ratio(vsprintf('#%02x%02x%02x', $rgb), '#ffffff') ?? 21) < 4.5; $step++) {
            $rgb = array_map(fn ($c) => (int) floor($c * 0.95), $rgb);
        }

        return vsprintf('#%02x%02x%02x', $rgb);
    }
}

if (!function_exists('brand_button_defaults')) {
    /**
     * Admin-customizable storefront button colors: key => [old hardcoded default, value
     * derived from the brand]. See brand_button_color().
     */
    function brand_button_defaults(): array
    {
        $primary = setting('primary_color', '#ea580c') ?: '#ea580c';
        $secondary = setting('secondary_color', '#ec4899') ?: '#ec4899';

        return [
            'add_to_cart_button_color'       => ['#f97316', $primary],
            'add_to_cart_button_hover_color' => ['#ea580c', hex_shade($primary, -0.15)],
            'order_button_color_from'        => ['#ec4899', $primary],
            'order_button_color_via'         => ['#d946ef', $secondary],
            'order_button_color_to'          => ['#fb923c', hex_shade($primary, 0.3)],
            'newsletter_button_color'        => ['#f97316', $primary],
            'newsletter_button_hover_color'  => ['#ef4444', hex_shade($primary, -0.15)],
        ];
    }
}

if (!function_exists('brand_button_is_custom')) {
    /** Whether the admin actually picked their own color for $key (vs. unset / old default). */
    function brand_button_is_custom(string $key): bool
    {
        $value = setting($key);
        $legacy = brand_button_defaults()[$key][0];

        return (bool) $value && strcasecmp($value, $legacy) !== 0;
    }
}

if (!function_exists('brand_button_color')) {
    /**
     * Effective color of an admin-customizable storefront button setting. Unset, or still at
     * its old hardcoded orange/pink/red default (saved untouched with the rest of a settings
     * form), means "follow the brand" — so changing Settings → Branding re-colors these
     * buttons too, while a color the admin actually picked is kept as-is.
     */
    function brand_button_color(string $key): string
    {
        return brand_button_is_custom($key) ? setting($key) : brand_button_defaults()[$key][1];
    }
}

if (!function_exists('abort_past_last_page')) {
    /**
     * Public listings: "?page=N" beyond the last page is a 404, not an empty 200 page — Google
     * reports those empty pages (e.g. /shop?page=9999, /blog?page=2 with one page of posts) as
     * soft 404s and wastes crawl budget on them.
     */
    function abort_past_last_page(\Illuminate\Contracts\Pagination\LengthAwarePaginator $paginator): void
    {
        if ($paginator->currentPage() > 1 && $paginator->currentPage() > $paginator->lastPage()) {
            abort(404);
        }
    }
}

if (!function_exists('store_facts')) {
    /**
     * {delivery_days} / {return_days} in an info page or FAQ answer → the numbers from Settings
     * (Shipping → Delivery days, Orders → Return days), so a policy changed once is right on every
     * page — the live Return Policy said 7 days while product pages said 10, and the FAQ's
     * delivery time disagreed with the product pages'.
     */
    function store_facts(?string $text): string
    {
        $days = (int) setting('return_days', '7');

        return strtr((string) $text, [
            '{delivery_days}' => trim((string) setting('delivery_days', '3-7')),
            '{delivery_dhaka}' => trim((string) setting('delivery_days_dhaka', '')) ?: trim((string) setting('delivery_days', '3-7')),
            '{delivery_outside}' => trim((string) setting('delivery_days_outside', '')) ?: trim((string) setting('delivery_days', '3-7')),
            '{return_days}' => (string) ($days > 0 ? $days : 7),
        ]);
    }
}

/*
 * Site-time helpers. The app (and every timestamp in the database) runs on UTC, but the shop
 * and its admins live on the site timezone (Settings → timezone, default Asia/Dhaka, UTC+6).
 * Anything an admin types (a datetime-local / date input), any "today / this month" window,
 * and any time shown back to an admin goes through these so it means Dhaka time, not UTC.
 */
if (!function_exists('site_tz')) {
    function site_tz(): string
    {
        $tz = (string) setting('timezone', 'Asia/Dhaka');

        return in_array($tz, \DateTimeZone::listIdentifiers(), true) ? $tz : 'Asia/Dhaka';
    }
}

if (!function_exists('site_now')) {
    /** "Now" on the shop's wall clock — use ->startOfDay()->utc() etc. for a UTC query bound. */
    function site_now(): \Illuminate\Support\Carbon
    {
        return now(site_tz());
    }
}

if (!function_exists('from_site_time')) {
    /**
     * An admin-typed wall-clock time (e.g. "2026-12-20T14:00" from a datetime-local input, or
     * "2026-12-20" from a date input) read as site time and returned in UTC for saving.
     * $endOfDay turns a bare date into the last second of that day (expiry dates).
     */
    function from_site_time($raw, bool $endOfDay = false): ?\Illuminate\Support\Carbon
    {
        if ($raw === null || $raw === '' || !is_string($raw)) {
            return null;
        }
        try {
            $t = \Illuminate\Support\Carbon::parse($raw, site_tz());
        } catch (\Throwable) {
            return null; // a hand-edited ?from=abc in an admin filter is ignored, not a 500
        }
        if ($endOfDay && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($raw))) {
            $t = $t->endOfDay();
        }

        return $t->utc();
    }
}

if (!function_exists('site_time')) {
    /** A stored (UTC) time shown on the site clock: site_time($x)?->format('d M, h:i A'). */
    function site_time($value): ?\Illuminate\Support\Carbon
    {
        if (!$value) {
            return null;
        }

        return \Illuminate\Support\Carbon::parse($value)->setTimezone(site_tz());
    }
}
