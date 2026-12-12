<?php

namespace App\Services;

use App\Http\Middleware\VisitorId;
use App\Models\AccessBlock;
use App\Models\AccessBlockHit;
use App\Support\IpMatcher;
use App\Support\PhoneValidator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Enforces Admin → Block Center. Nothing is ever blocked automatically — only what an admin added.
 *
 * How a visitor is recognised:
 *  - device: the browser's own random ids — cookie mv_vid, or mv_vk kept in localStorage (so
 *    clearing only the cookies doesn't help). Exact, so it can refuse orders or the whole site.
 *  - fingerprint: screen, graphics chip, memory… the same in every browser on that phone, but also
 *    the same on another phone of that model. So it only ever refuses ORDERS, and only from the
 *    network the blocked device was last seen on (unless the admin chose "strict").
 *  - ip / range: exact address or CIDR. Shared by many people on mobile data.
 *  - phone: the number typed in the order form — orders only.
 *
 * Signed-in staff are never refused, and neither is a verified search engine crawler.
 */
class AccessGuard
{
    /** Set by partials/tracking/device-id: "<fingerprint>.<localStorage id>", not encrypted. */
    public const COOKIE = 'mv_fp';

    private const CACHE = 'access_blocks:rules';
    private const READY = 'access_blocks:ready';

    /** @return array{ip:?string, visitor_id:?string, device_key:?string, device_fp:?string} */
    public static function identify(Request $request): array
    {
        $raw = $request->cookie(self::COOKIE);
        $ok = is_string($raw) && preg_match('/^([a-z0-9]{8,32})(?:\.([A-Za-z0-9-]{16,40}))?$/', $raw, $m);
        $visitor = VisitorId::of($request);

        return [
            'ip' => $request->ip(),
            'visitor_id' => $visitor && preg_match('/^[a-z0-9]{20,40}$/', $visitor) ? $visitor : null,
            'device_key' => $ok ? ($m[2] ?? null) : null,
            'device_fp' => $ok ? $m[1] : null,
        ];
    }

    /** The block that stops this request from opening the site at all, or null. */
    public static function siteBlock(Request $request): ?array
    {
        $rules = array_filter(self::rules(), fn ($r) => $r['scope'] === 'site');
        if (! $rules) {
            return null;
        }
        $hit = self::match($rules, self::identify($request), null, exactOnly: true);

        return $hit && ! self::exempt($request, $hit) ? $hit : null;
    }

    /** The block that stops this order, or null. Records the attempt. */
    public static function refuseOrder(Request $request, ?string $phone): ?array
    {
        $hit = self::match(self::rules(), self::identify($request), $phone);
        if (! $hit || self::exempt($request, $hit)) {
            return null;
        }
        self::record($hit, $request, 'order', $phone);

        return $hit;
    }

    /** Would an order from here be refused? (no record — for quietly skipping checkout leads) */
    public static function wouldRefuse(Request $request, ?string $phone): bool
    {
        $hit = self::match(self::rules(), self::identify($request), $phone);

        return $hit && ! self::exempt($request, $hit);
    }

    /** Does this stored order / visitor look like someone on the list? Fingerprint-only counts too. */
    public static function resembles(array $who, ?string $phone): ?array
    {
        return self::match(self::rules(), $who, $phone, looseFingerprint: true);
    }

    private static function match(array $rules, array $who, ?string $phone, bool $exactOnly = false, bool $looseFingerprint = false): ?array
    {
        $phone = $phone ? PhoneValidator::normalize($phone) : null;
        $browser = array_filter([$who['visitor_id'] ?? null, $who['device_key'] ?? null]);
        $similar = null;

        foreach ($rules as $r) {
            if ($r['expires'] && $r['expires'] <= time()) {
                continue; // ran out since the list was cached
            }
            if ($r['type'] === 'ip' && IpMatcher::matchesAny($who['ip'] ?? null, $r['value'])) {
                return $r + ['how' => 'ip'];
            }
            if ($r['type'] === 'phone' && ! $exactOnly && $phone && $phone === $r['value']) {
                return $r + ['how' => 'phone'];
            }
            if ($r['type'] !== 'device') {
                continue;
            }
            if (array_intersect($browser, array_filter([$r['value'], $r['device_key']]))) {
                return $r + ['how' => 'device'];
            }
            if (! $exactOnly && $r['device_fp'] && $r['device_fp'] === ($who['device_fp'] ?? null)
                && ($looseFingerprint || $r['strict'] || self::sameNetwork($who['ip'] ?? null, $r['seen_ip']))) {
                $similar ??= $r + ['how' => 'fingerprint']; // an exact match further down wins
            }
        }

        return $similar;
    }

    /** Same home/office network: IPv4 /24, IPv6 /48. */
    public static function sameNetwork(?string $a, ?string $b): bool
    {
        return $a && $b && IpMatcher::matchesAny($a, $b . (str_contains($b, ':') ? '/48' : '/24'));
    }

    private static function exempt(Request $request, array $hit): bool
    {
        if ($request->user()?->canAccessAdmin()) {
            return true;
        }

        return $hit['how'] === 'ip' && self::isSearchEngine($request);
    }

    /** A real Google/Bing/Yandex crawler — by reverse DNS, because anyone can fake the User-Agent. */
    private static function isSearchEngine(Request $request): bool
    {
        if (! preg_match('/Googlebot|Google-InspectionTool|AdsBot-Google|Storebot-Google|bingbot|YandexBot|Applebot/i', (string) $request->userAgent())) {
            return false;
        }
        $ip = (string) $request->ip();

        return (bool) Cache::remember('crawler_ip:' . $ip, 86400, function () use ($ip) {
            $host = (string) @gethostbyaddr($ip);
            if (! preg_match('/\.(googlebot\.com|google\.com|search\.msn\.com|yandex\.(?:com|net|ru)|applebot\.apple\.com)$/i', $host)) {
                return 0;
            }
            $back = array_merge(array_column(@dns_get_record($host, DNS_A) ?: [], 'ip'), array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6'));

            return collect($back)->contains(fn ($b) => @inet_pton($b) === @inet_pton($ip)) ? 1 : 0;
        });
    }

    public static function record(array $rule, Request $request, string $kind, ?string $phone = null): void
    {
        $who = self::identify($request);
        // someone reloading a refused page: one line a minute is enough (orders are always kept)
        if ($kind === 'site' && ! Cache::add("access_hit:{$rule['id']}:" . sha1((string) $who['ip']), 1, 60)) {
            return;
        }
        $row = [
            'access_block_id' => $rule['id'],
            'kind' => $kind,
            'matched_by' => $rule['how'],
            'ip_address' => $who['ip'],
            'visitor_id' => $who['visitor_id'],
            'device_key' => $who['device_key'],
            'device_fp' => $who['device_fp'],
            'phone' => $phone ? mb_substr($phone, 0, 20) : null,
            'user_agent' => mb_scrub(mb_substr((string) $request->userAgent(), 0, 255)),
            'path' => mb_substr('/' . ltrim($request->path(), '/'), 0, 255),
        ];
        after_response(function () use ($rule, $row) {
            // query builder: a hit must not clear the cached rules the way a save() does
            AccessBlock::whereKey($rule['id'])->toBase()->update(['hits' => \DB::raw('hits + 1'), 'last_hit_at' => now()]);
            AccessBlockHit::create($row);
        });
    }

    /** The neutral message a refused customer sees — it never says "blocked". */
    public static function message(bool $bangla = false): string
    {
        if ($custom = trim((string) setting('block_order_message', ''))) {
            return $custom;
        }
        $phone = trim((string) setting('company_phone', ''));

        return $bangla
            ? 'দুঃখিত, এই মুহূর্তে অনলাইনে অর্ডারটি নেওয়া যাচ্ছে না।' . ($phone ? " অর্ডার করতে কল করুন: {$phone}" : '')
            : "Sorry, we can't take this order online right now." . ($phone ? " Please call us to order: {$phone}" : '');
    }

    /** Every active block, cached — read on each storefront request. */
    private static function rules(): array
    {
        if (! self::ready()) {
            return [];
        }

        return Cache::remember(self::CACHE, 600, fn () => AccessBlock::active()->get()->map(fn ($b) => [
            'id' => $b->id, 'type' => $b->type, 'value' => $b->value, 'device_key' => $b->device_key,
            'device_fp' => $b->device_fp, 'strict' => $b->strict, 'seen_ip' => $b->seen_ip,
            'scope' => $b->scope, 'expires' => $b->expires_at?->getTimestamp(),
        ])->all());
    }

    /** False between a deploy's "git pull" and its "migrate", so the shop keeps taking orders. */
    public static function ready(): bool
    {
        if (Cache::get(self::READY)) {
            return true;
        }
        $ok = Schema::hasTable('access_block_hits') && Schema::hasColumn('live_visitors', 'device_fp');
        if ($ok) {
            Cache::forever(self::READY, 1);
        }

        return $ok;
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE);
    }
}
