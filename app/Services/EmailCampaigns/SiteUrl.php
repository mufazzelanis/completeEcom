<?php

namespace App\Services\EmailCampaigns;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * The public address of the shop, for everything inside an email (logo, pictures, links,
 * tracking, unsubscribe).
 *
 * Laravel builds file and console URLs from APP_URL, and a live .env often still says
 * http://localhost or http:// — then the logo and pictures in the email (and in the admin
 * preview, whose CSP accepts only https images) break, and links sent by the scheduler point
 * nowhere. The address the admin panel is really opened on is remembered and used instead,
 * always https for a real domain.
 */
class SiteUrl
{
    private const CACHE_KEY = 'email_site_url';

    public static function base(): string
    {
        $request = app()->runningInConsole() ? null : request();
        if ($request && ($host = $request->getHost()) && !self::isLocal($host)) {
            $root = 'https://' . $request->getHttpHost();
            if (Cache::get(self::CACHE_KEY) !== $root) {
                Cache::forever(self::CACHE_KEY, $root);
            }

            return $root;
        }
        if ($request && $request->getHost()) {
            return rtrim($request->getSchemeAndHttpHost(), '/'); // local dev: as it is
        }

        return Cache::get(self::CACHE_KEY) ?: self::normalize((string) config('app.url'));
    }

    /** Replace URLs built on a wrong APP_URL (localhost, http://, other host) with the real address. */
    public static function fix(string $html): string
    {
        $base = self::base();
        $wrong = array_filter(array_unique([
            rtrim((string) config('app.url'), '/'),
            rtrim((string) config('filesystems.disks.public.url'), '/') !== '' ? preg_replace('#/storage$#', '', rtrim((string) config('filesystems.disks.public.url'), '/')) : '',
            preg_replace('#^https://#', 'http://', $base),
        ]), fn ($u) => $u !== '' && $u !== $base && preg_match('#^https?://[^/]+$#', $u));

        foreach ($wrong as $from) {
            // only whole origins: "http://shop.com" must not eat "http://shop.com.bd"
            $html = preg_replace('~' . preg_quote($from, '~') . '(?=[/"\'\s?)#&<]|$)~', $base, $html);
        }

        return $html;
    }

    /**
     * The logo for emails: Email Logo, else the site logo, on the real https address. A WebP logo
     * gets a PNG copy (Outlook and several phone mail apps show no WebP); an SVG, which no
     * major mail app shows, is skipped so the shop name is printed instead of a broken image.
     */
    public static function logo(): ?string
    {
        $disk = Storage::disk('public');
        foreach (['email_logo', 'site_logo'] as $key) {
            $path = (string) setting($key);
            if ($path === '' || !$disk->exists($path)) {
                continue;
            }
            $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            if ($ext === 'svg') {
                continue;
            }
            if ($ext === 'webp') {
                $path = self::pngCopy($path) ?? $path;
            }

            return self::fix($disk->url($path));
        }

        return null;
    }

    private static function pngCopy(string $path): ?string
    {
        $disk = Storage::disk('public');
        $target = 'email-logo/' . md5($path . '|' . $disk->lastModified($path)) . '.png';
        if ($disk->exists($target)) {
            return $target;
        }
        if (!function_exists('imagecreatefromwebp')) {
            return null;
        }
        try {
            $src = @imagecreatefromwebp($disk->path($path));
            if (!$src) {
                return null;
            }
            // 2× the 44px it is shown at, for sharp phones; never bigger than the upload
            [$w, $h] = [imagesx($src), imagesy($src)];
            $nh = min($h, 120);
            $nw = max(1, (int) round($w * $nh / max(1, $h)));
            $dst = imagecreatetruecolor($nw, $nh);
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
            ob_start();
            imagepng($dst, null, 9);
            $disk->put($target, ob_get_clean());

            return $target;
        } catch (\Throwable) {
            return null;
        }
    }

    /** Why APP_URL needs fixing, or null when it is right. */
    public static function appUrlProblem(): ?string
    {
        $appUrl = rtrim((string) config('app.url'), '/');
        $base = self::base();
        $host = parse_url($base, PHP_URL_HOST);
        if (!$host || self::isLocal($host) || $appUrl === $base) {
            return null;
        }

        return 'APP_URL in .env is "' . $appUrl . '" but the shop is at ' . $base . '. Emails fix this by themselves, but set APP_URL=' . $base . ' in .env (then php artisan config:cache) so the rest of the site agrees.';
    }

    private static function normalize(string $url): string
    {
        $url = rtrim($url, '/');
        $host = (string) parse_url($url, PHP_URL_HOST);

        return $host !== '' && !self::isLocal($host) ? preg_replace('#^http://#', 'https://', $url) : $url;
    }

    private static function isLocal(string $host): bool
    {
        return $host === 'localhost' || str_ends_with($host, '.test') || str_ends_with($host, '.local')
            || filter_var($host, FILTER_VALIDATE_IP) !== false;
    }
}
