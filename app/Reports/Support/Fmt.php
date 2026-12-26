<?php

namespace App\Reports\Support;

use Carbon\Carbon;

/** How report values are shown (cells, KPI cards, exports). */
class Fmt
{
    public static function money(float|int|string|null $v): string
    {
        $v = (float) $v;
        $dec = abs($v - round($v)) >= 0.005 ? 2 : 0;

        return ($v < 0 ? '−' : '') . '৳' . number_format(abs($v), $dec);
    }

    /** Display text for one value (HTML-safe: callers escape it). */
    public static function value(mixed $v, string $format): string
    {
        if ($v === null || $v === '') {
            return in_array($format, ['money', 'int', 'num', 'pct'], true) ? self::value(0, $format) : '—';
        }

        return match ($format) {
            'money' => self::money($v),
            'int' => number_format((float) $v),
            'num' => number_format((float) $v, 1),
            'pct' => number_format((float) $v, 1) . '%',
            'days' => number_format((float) $v, 1) . ' d',
            'stars' => number_format((float) $v, 1) . ' ★',
            'date' => self::date($v, 'd M Y'),
            'datetime' => self::date($v, 'd M Y, h:i A'),
            'status' => ucwords(str_replace(['_', '-'], ' ', (string) $v)),
            default => (string) $v,
        };
    }

    /** Raw value for CSV/Excel (numbers stay numbers, dates in shop time). */
    public static function raw(mixed $v, string $format): mixed
    {
        if ($v === null) {
            return '';
        }

        return match ($format) {
            'money', 'num', 'pct', 'days', 'stars' => round((float) $v, 2),
            'int' => (int) $v,
            'date' => self::date($v, 'Y-m-d'),
            'datetime' => self::date($v, 'Y-m-d H:i'),
            default => (string) $v,
        };
    }

    private static function date(mixed $v, string $fmt): string
    {
        try {
            // DB timestamps are UTC; bare dates (Y-m-d) are already shop days
            if (is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
                return Carbon::parse($v)->format($fmt);
            }

            return site_time($v instanceof \DateTimeInterface ? Carbon::instance($v) : Carbon::parse($v, 'UTC'))->format($fmt);
        } catch (\Throwable) {
            return (string) $v;
        }
    }

    public static function statusColor(string $v): string
    {
        return match (strtolower($v)) {
            'delivered', 'paid', 'completed', 'received', 'approved', 'active', 'success', 'recovered' => 'green',
            'pending', 'unpaid', 'draft', 'hold', 'partial', 'ordered' => 'amber',
            'processing', 'confirmed', 'in_progress', 'available' => 'blue',
            'shipped', 'in transit' => 'indigo',
            'cancelled', 'failed', 'rejected', 'refunded', 'expired' => 'red',
            default => 'gray',
        };
    }
}
