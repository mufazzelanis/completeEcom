<?php

namespace App\Http\Controllers;

use App\Models\WebVital;
use Illuminate\Http\Request;

/** Receives the browser's INP report (partials/tracking/vitals) — sendBeacon, so no CSRF header. */
class WebVitalsController extends Controller
{
    public function __invoke(Request $request)
    {
        $d = json_decode((string) $request->getContent(), true);
        $inp = (int) ($d['inp'] ?? 0);
        if (! is_array($d) || $inp < 1 || $inp > 60000) {
            return response()->noContent();
        }
        $path = '/' . ltrim((string) parse_url((string) ($d['path'] ?? '/'), PHP_URL_PATH), '/');
        $ms = fn ($k) => isset($d[$k]) && is_numeric($d[$k]) ? max(0, min(60000, (int) $d[$k])) : null;
        $str = fn ($k, $len) => isset($d[$k]) && is_string($d[$k]) && $d[$k] !== '' ? mb_substr(strip_tags($d[$k]), 0, $len) : null;

        WebVital::create([
            'path' => mb_substr($path, 0, 191),
            'page_type' => WebVital::pageType($path),
            'inp' => $inp,
            'event' => $str('event', 20),
            'target' => $str('target', 191),
            'input_delay' => $ms('inputDelay'),
            'processing' => $ms('processing'),
            'presentation' => $ms('presentation'),
            'script' => $str('script', 255),
            'mobile' => (bool) ($d['mobile'] ?? true),
        ]);

        return response()->noContent();
    }
}
