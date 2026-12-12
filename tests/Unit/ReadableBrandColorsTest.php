<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class ReadableBrandColorsTest extends TestCase
{
    /** Whatever brand color the admin picks, shop text and buttons stay readable (WCAG AA, 4.5:1). */
    public function test_any_brand_color_gives_readable_text_and_buttons(): void
    {
        foreach (['#0392e2', '#0f766e', '#facc15', '#ea580c', '#06d1df', '#cb1a41', '#ffffff', '#000000', '#22c55e'] as $hex) {
            $tints = brand_color_shades($hex);
            $c = brand_readable_shades($hex);
            foreach (['#ffffff', '#f3f4f6', $tints['50'], $tints['100']] as $bg) {
                $this->assertGreaterThanOrEqual(4.5, color_contrast($c['ink'], $bg), "$hex ink on $bg");
                $this->assertGreaterThanOrEqual(4.5, color_contrast($c['ink-2'], $bg), "$hex ink-2 on $bg");
            }
            foreach (['btn', 'btn-2', 'btn-3'] as $k) {
                $this->assertGreaterThanOrEqual(4.5, color_contrast($c[$k], '#ffffff'), "$hex $k");
            }
        }
    }

    public function test_category_tile_counts_are_readable_for_every_tile_color(): void
    {
        $colors = (new \ReflectionClass(\App\Support\CategoryShowcase::class))->getConstant('COLORS');
        foreach ($colors as $hex) {
            // same mix as .hk-meta: 55% color, 45% #0f172a
            $mix = '#' . implode('', array_map(
                fn ($a, $b) => sprintf('%02x', (int) round(hexdec($a) * .55 + hexdec($b) * .45)),
                str_split(ltrim($hex, '#'), 2), str_split('0f172a', 2),
            ));
            $this->assertGreaterThanOrEqual(4.5, color_contrast($mix, '#ffffff'), $hex);
        }
    }
}
