<?php

namespace Tests\Unit;

use App\Models\FlashSale;
use Tests\TestCase;

/** Small flash-sale text on a dark-mode card (#111827) must pass 4.5:1 for every theme. */
class FlashSaleDarkAccentTest extends TestCase
{
    public function test_every_theme_glow_reads_on_the_dark_card(): void
    {
        $themes = array_keys(FlashSale::THEMES);
        $this->assertNotEmpty($themes);

        foreach ([...$themes, 'custom'] as $theme) {
            $sale = new FlashSale(['theme' => $theme, 'banner_color' => '#1d4ed8']);
            $p = $sale->palette;
            $this->assertGreaterThanOrEqual(4.5, color_contrast($p['glow'], '#111827'), "$theme glow {$p['glow']}");
            $this->assertStringContainsString('--fs-glow:' . $p['glow'], $sale->style_vars);
        }
    }
}
