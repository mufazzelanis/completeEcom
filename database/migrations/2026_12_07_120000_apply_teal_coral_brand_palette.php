<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The shop's own brand colours (owner's choice, from the Website Fix Checklist): deep teal for
 * buttons / links, coral for offers / badges — instead of the generic blue #3087ed. Every
 * storefront colour derives from these settings (brand_css_vars()), so changing three values
 * re-themes the whole site; Admin → Settings → Theme can change them back at any time, and the
 * previous values are kept in "brand_palette_backup".
 *
 * Button colours an admin set separately in the old blue are cleared, so they follow the new
 * brand colour; any other custom button colour is left as it is.
 */
return new class extends Migration
{
    private const PALETTE = [
        'primary_color' => '#0f766e',   // deep teal
        'secondary_color' => '#fb7185', // coral
        'accent_color' => '#e11d48',    // sale / discount red, a coral-leaning rose
    ];

    private const BUTTON_KEYS = [
        'add_to_cart_button_color', 'add_to_cart_button_hover_color',
        'order_button_color_from', 'order_button_color_via', 'order_button_color_to',
        'newsletter_button_color', 'newsletter_button_hover_color',
    ];

    public function up(): void
    {
        $current = DB::table('settings')->whereIn('key', array_merge(array_keys(self::PALETTE), self::BUTTON_KEYS))->pluck('value', 'key')->all();
        if (($current['primary_color'] ?? null) === self::PALETTE['primary_color']) {
            return; // already applied
        }

        $this->put('brand_palette_backup', json_encode($current));

        foreach (self::PALETTE as $key => $value) {
            $this->put($key, $value);
        }
        foreach (self::BUTTON_KEYS as $key) {
            if (isset($current[$key]) && self::isBlue((string) $current[$key])) {
                DB::table('settings')->where('key', $key)->delete();
            }
        }

        \App\Models\Setting::bust();
        \App\Support\StorefrontCache::bump();
    }

    private function put(string $key, string $value): void
    {
        DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'group' => 'theme', 'updated_at' => now(), 'created_at' => now()]);
    }

    /** a blue / sky / indigo hex (hue 190–250°) — the old palette */
    private static function isBlue(string $hex): bool
    {
        if (!preg_match('/^#?([0-9a-f]{6})$/i', trim($hex), $m)) {
            return false;
        }
        [$r, $g, $b] = array_map(fn ($c) => hexdec($c) / 255, str_split($m[1], 2));
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        if ($max - $min < 0.1) {
            return false; // grey
        }
        $d = $max - $min;
        $h = match ($max) {
            $r => 60 * fmod(($g - $b) / $d, 6),
            $g => 60 * (($b - $r) / $d + 2),
            default => 60 * (($r - $g) / $d + 4),
        };
        $h = $h < 0 ? $h + 360 : $h;

        return $h >= 190 && $h <= 250;
    }

    public function down(): void
    {
        $backup = json_decode((string) DB::table('settings')->where('key', 'brand_palette_backup')->value('value'), true);
        if (!is_array($backup)) {
            return;
        }
        foreach (array_merge(array_keys(self::PALETTE), self::BUTTON_KEYS) as $key) {
            isset($backup[$key])
                ? DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $backup[$key], 'updated_at' => now()])
                : DB::table('settings')->where('key', $key)->delete();
        }
        \App\Models\Setting::bust();
        \App\Support\StorefrontCache::bump();
    }
};
