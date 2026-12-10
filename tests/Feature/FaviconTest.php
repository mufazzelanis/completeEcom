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
        $this->assertFileDoesNotExist(public_path('favicon.ico')); // an empty file there would shadow the route
        \Illuminate\Support\Facades\Storage::fake('public')->put('settings/icon.png', 'png');
        Setting::set('favicon', 'settings/icon.png');
        $this->get('/favicon.ico')->assertStatus(301)->assertRedirectContains('settings/icon.png');
    }
}
