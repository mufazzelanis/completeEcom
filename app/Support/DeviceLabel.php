<?php

namespace App\Support;

use App\Models\ActivityLog;

/** "CPH2687 · Android 16 · Facebook app" from a User-Agent — how an admin recognises a phone. */
class DeviceLabel
{
    public static function from(?string $ua): ?string
    {
        $ua = trim((string) $ua);
        if ($ua === '') {
            return null;
        }
        [, $browser, $platform] = ActivityLog::parseUserAgent($ua);

        $app = match (true) {
            (bool) preg_match('/FB_IAB\/MESSENGER|Messenger|FBAN\/Orca/i', $ua) => 'Messenger app',
            str_contains($ua, 'Instagram') => 'Instagram app',
            (bool) preg_match('/FBAN|FBAV|FB_IAB/', $ua) => 'Facebook app',
            (bool) preg_match('/TikTok|musical_ly|BytedanceWebview/i', $ua) => 'TikTok app',
            default => $browser,
        };

        $model = null;
        if (preg_match('/Android (\d+)[^;)]*(?:;\s*([^;)]+))?/i', $ua, $m)) {
            $model = trim(preg_replace('/\s*Build\/.*$/i', '', $m[2] ?? ''));
            // Chrome hides the phone: it always says "Android 10; K"
            $hidden = in_array(strtolower($model), ['', 'k', 'wv', 'mobile'], true);
            $os = $hidden && strtolower($model) === 'k' ? 'Android' : 'Android ' . $m[1];
            $model = $hidden ? null : $model;
        } elseif (preg_match('/(iPhone|iPad).*? OS (\d+(?:_\d+)?)/', $ua, $m)) {
            $model = $m[1];
            $os = 'iOS ' . str_replace('_', '.', $m[2]);
        } else {
            $os = $platform;
        }

        return mb_substr(collect([$model, $os, $app])->filter(fn ($v) => $v && $v !== 'Unknown')->implode(' · '), 0, 120) ?: null;
    }
}
