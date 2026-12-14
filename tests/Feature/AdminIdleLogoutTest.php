<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Admin panel auto-logout after N hours (default 24) without using the panel. */
class AdminIdleLogoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // the admin middleware sends staff without 2FA set up to /admin/two-factor first
        Setting::set('two_factor_enabled', '0', 'security');
        Setting::bust();
    }

    private function admin(array $attrs = []): User
    {
        return User::factory()->create(['role' => 'admin'] + $attrs);
    }

    public function test_admin_used_within_the_window_stays_signed_in_and_the_timer_moves(): void
    {
        $admin = $this->admin(['admin_last_active_at' => now()->subHours(23)]);

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();

        $this->assertAuthenticatedAs($admin);
        $this->assertTrue($admin->fresh()->admin_last_active_at->gt(now()->subMinute()));
    }

    public function test_admin_idle_for_more_than_24_hours_is_signed_out(): void
    {
        $admin = $this->admin(['admin_last_active_at' => now()->subHours(25), 'remember_token' => 'old-token']);

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('status');

        $this->assertGuest();
        // the remember cookie is dead too
        $this->assertNotSame('old-token', $admin->fresh()->remember_token);
    }

    public function test_remember_cookie_sign_in_after_an_idle_gap_does_not_reset_the_timer(): void
    {
        $admin = $this->admin(['admin_last_active_at' => now()->subHours(30), 'remember_token' => 'tok123']);

        // session gone, only the remember-me cookie left â€” exactly the situation after a long gap
        $this->withCookie(Auth::guard('web')->getRecallerName(), "{$admin->id}|tok123|{$admin->getAuthPassword()}")
            ->get(route('admin.dashboard'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_a_fresh_password_sign_in_starts_a_new_window_and_is_remembered(): void
    {
        $admin = $this->admin(['admin_last_active_at' => now()->subDays(10)]);
        Setting::set('two_factor_enabled', '0', 'security');
        Setting::bust();

        $this->post('/login', ['email' => $admin->email, 'password' => 'password']);

        $this->assertAuthenticatedAs($admin);
        $this->assertTrue($admin->fresh()->admin_last_active_at->gt(now()->subMinute()));
        $this->assertNotNull($admin->fresh()->remember_token, 'staff logins are remembered so the panel survives SESSION_LIFETIME');
        $this->get(route('admin.dashboard'))->assertOk();
    }

    public function test_the_setting_changes_the_window_and_zero_turns_it_off(): void
    {
        Setting::set('admin_idle_logout_hours', '2', 'security');
        Setting::bust();
        $admin = $this->admin(['admin_last_active_at' => now()->subHours(3)]);
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertRedirect(route('login'));

        Setting::set('admin_idle_logout_hours', '0', 'security');
        Setting::bust();
        $other = $this->admin(['admin_last_active_at' => now()->subDays(60)]);
        $this->actingAs($other)->get(route('admin.dashboard'))->assertOk();
    }

    public function test_customers_are_never_affected(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        DB::table('users')->where('id', $customer->id)->update(['admin_last_active_at' => now()->subDays(5)]);

        $this->actingAs($customer)->get(route('account.dashboard'))->assertOk();

        $this->assertAuthenticatedAs($customer);
    }
}

