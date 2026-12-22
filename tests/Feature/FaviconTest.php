<?php

namespace Tests\Feature;

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FaviconTest extends TestCase
{
    use RefreshDatabase;

    public function test_favicon_ico_points_at_the_configured_icon(): void
    {
        // The live host (LiteSpeed) answers /favicon.ico with its own 404 before Laravel runs, so a
        // real icon ships in public/. It must never be empty again (that gave everyone a blank icon).
        $ico = public_path('favicon.ico');
        if (is_file($ico)) {
            $this->assertGreaterThan(100, filesize($ico));
            $this->assertSame("\x00\x00\x01\x00", substr(file_get_contents($ico), 0, 4), 'public/favicon.ico must be a real ICO file');
        }

        // Where the web server does pass it through, the route sends it to the icon set in Settings.
        \Illuminate\Support\Facades\Storage::fake('public')->put('settings/icon.png', 'png');
        Setting::set('favicon', 'settings/icon.png');
        $this->get('/favicon.ico')->assertStatus(301)->assertRedirectContains('settings/icon.png');
    }
}
