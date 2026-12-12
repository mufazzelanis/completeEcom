<?php

namespace App\Services;

use App\Models\AccessBlock;
use App\Models\AccessBlockHit;
use App\Models\LiveVisitor;
use App\Models\Order;
use App\Support\DeviceLabel;
use App\Support\PhoneValidator;
use Illuminate\Support\Collection;

/**
 * What can be blocked about one order, live visitor or refused attempt — its device, phone number
 * and IP — with what blocking each would affect, and the other orders tied to it.
 */
class BlockTargets
{
    private const IMPACT_DAYS = 90;

    /** Who placed/visited, from any of the three sources, in one shape. */
    public static function who(Order|LiveVisitor|AccessBlockHit $s): array
    {
        $live = $s instanceof LiveVisitor;
        $phone = match (true) {
            $s instanceof Order => $s->shipping_phone,
            $live => $s->user?->phone,
            default => $s->phone,
        };

        return [
            'ip' => $s->ip_address,
            'visitor_id' => $s->visitor_id,
            'device_key' => $live ? (str_starts_with((string) $s->visitor_key, 'nostore-') ? null : $s->visitor_key) : $s->device_key,
            'device_fp' => $s->device_fp,
            'phone' => PhoneValidator::normalize($phone),
            'label' => $live
                ? (collect([$s->platform, $s->browser])->filter(fn ($v) => $v && $v !== 'Unknown')->implode(' · ') ?: $s->device)
                : DeviceLabel::from($s->user_agent),
            'order_id' => $s instanceof Order ? $s->id : null,
        ];
    }

    /**
     * The choices for the block form: type => [value, label, hint, note, blocked].
     * `note` says what else it would touch, so a shared IP isn't blocked by accident.
     */
    public static function options(array $who): array
    {
        $out = [];
        $browser = array_values(array_filter([$who['visitor_id'], $who['device_key']]));

        if ($browser) {
            $out['device'] = self::option('device', $browser[0], $who['label'] ?: 'This device', 'Works even if they change IP or phone number',
                self::stats(fn ($q) => self::whereBrowser($q, $who)));
        }
        if ($who['phone']) {
            $out['phone'] = self::option('phone', $who['phone'], $who['phone'], 'This number can\'t order, from any device',
                self::stats(fn ($q) => $q->whereIn('shipping_phone', self::phoneForms($who['phone']))));
        }
        if ($who['ip']) {
            $value = self::normalizeIp($who['ip']) ?? $who['ip'];
            $stats = self::stats(fn ($q) => $q->where('ip_address', $who['ip']));
            $out['ip'] = self::option('ip', $value, $value, 'Mobile data IPs are shared and change often — keep it short', $stats);
            $out['ip']['shared'] = $stats['phones'] > 1 && $stats['delivered'] > 0;
        }

        return $out;
    }

    private static function option(string $type, string $value, string $label, string $hint, array $stats): array
    {
        return compact('type', 'value', 'label', 'hint', 'stats') + [
            'shared' => false,
            'blocked' => AccessBlock::active()->where('type', $type)->where('value', $value)->first(),
        ];
    }

    /** @return array{orders:int, phones:int, delivered:int} over the last 90 days */
    private static function stats(\Closure $where): array
    {
        $r = Order::query()->where('created_at', '>=', now()->subDays(self::IMPACT_DAYS))->where($where)
            ->selectRaw("COUNT(*) AS orders, COUNT(DISTINCT shipping_phone) AS phones, SUM(status = 'delivered') AS delivered")->toBase()->first();

        return ['orders' => (int) $r->orders, 'phones' => (int) $r->phones, 'delivered' => (int) $r->delivered];
    }

    /** Other orders from the same person, as far as can be told — each with why it's listed. */
    public static function related(Order $order, int $limit = 12): Collection
    {
        $who = self::who($order);
        $forms = $who['phone'] ? self::phoneForms($who['phone']) : [];
        $at = $order->created_at ?? now();
        $columns = ['id', 'order_number', 'shipping_name', 'shipping_phone', 'status', 'total', 'created_at', 'ip_address', 'visitor_id', 'device_key', 'device_fp'];

        $found = Order::where('id', '!=', $order->id)->where(function ($q) use ($who, $forms, $at) {
            $q->whereRaw('1 = 0');
            if ($who['visitor_id'] || $who['device_key']) {
                $q->orWhere(fn ($b) => self::whereBrowser($b, $who));
            }
            if ($forms) {
                $q->orWhereIn('shipping_phone', $forms);
            }
            if ($who['ip']) { // an address means something only around the same days
                $q->orWhere(fn ($i) => $i->where('ip_address', $who['ip'])->whereBetween('created_at', [$at->copy()->subDays(7), $at->copy()->addDays(7)]));
            }
        })->latest()->limit($limit)->get($columns);

        if ($who['device_fp']) {
            $similar = Order::where('device_fp', $who['device_fp'])->whereNotIn('id', $found->pluck('id')->push($order->id))
                ->latest()->limit(50)->get($columns)
                ->filter(fn ($o) => AccessGuard::sameNetwork($o->ip_address, $who['ip']));
            $found = $found->concat($similar);
        }

        return $found->sortByDesc('created_at')->take($limit)->values()->each(function ($o) use ($who, $forms) {
            $o->setAttribute('link_reasons', array_keys(array_filter([
                'Same device' => ($who['visitor_id'] && $o->visitor_id === $who['visitor_id']) || ($who['device_key'] && $o->device_key === $who['device_key']),
                'Same phone no.' => in_array($o->shipping_phone, $forms, true),
                'Same IP' => $who['ip'] && $o->ip_address === $who['ip'],
                'Similar device' => $who['device_fp'] && $o->device_fp === $who['device_fp'] && $o->visitor_id !== $who['visitor_id'] && AccessGuard::sameNetwork($o->ip_address, $who['ip']),
            ])));
        });
    }

    private static function whereBrowser($q, array $who): void
    {
        $q->where(function ($w) use ($who) {
            if ($who['visitor_id']) {
                $w->orWhere('visitor_id', $who['visitor_id']);
            }
            if ($who['device_key']) {
                $w->orWhere('device_key', $who['device_key']);
            }
        });
    }

    private static function phoneForms(string $local): array
    {
        return [$local, '88' . $local, '+88' . $local];
    }

    /**
     * An IP or range in one canonical form, or null when it isn't one (or is far too wide).
     * A single IPv6 becomes its /64: a phone or router changes the second half all the time.
     */
    public static function normalizeIp(?string $raw): ?string
    {
        $raw = trim((string) $raw);
        [$ip, $bits] = array_pad(explode('/', $raw, 2), 2, null);
        $bin = filter_var($ip, FILTER_VALIDATE_IP) ? inet_pton($ip) : false;
        if ($bin === false || ($bits !== null && ! ctype_digit($bits))) {
            return null;
        }
        $v6 = strlen($bin) === 16;
        $max = $v6 ? 128 : 32;
        $bits = $bits === null ? ($v6 ? 64 : 32) : (int) $bits;
        if ($bits > $max || $bits < ($v6 ? 48 : 20)) {
            return null; // wider than 4,096 addresses would take out whole neighbourhoods
        }
        for ($i = 0; $i < strlen($bin); $i++) {
            $keep = max(0, min(8, $bits - $i * 8));
            $bin[$i] = chr(ord($bin[$i]) & (0xFF << (8 - $keep) & 0xFF));
        }

        return inet_ntop($bin) . ($bits === $max ? '' : "/{$bits}");
    }
}
