<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin panel idle auto-logout. Every admin request counts as activity and pushes the deadline
 * forward; a staff account that hasn't used the panel for `admin_idle_logout_hours` (Settings →
 * Security, default 24, 0 = off) is signed out on its next admin request.
 *
 * Kept on the user row (users.admin_last_active_at), not in the session: the session itself
 * only lives SESSION_LIFETIME minutes, after which the "remember me" cookie silently signs the
 * account back in with a brand-new session — so a session-based timer would restart from zero
 * every time and never fire. Staff logins are always "remembered" (LoginRequest) so that the
 * panel stays open for the whole idle window even though SESSION_LIFETIME is shorter.
 */
class AdminIdleLogout
{
    /** Don't write the timestamp on every request; once a minute is precise enough for hours. */
    private const WRITE_EVERY_SECONDS = 60;

    public static function hours(): int
    {
        return max(0, min(720, (int) setting('admin_idle_logout_hours', 24)));
    }

    /** Called on a fresh sign-in (not a remember-cookie one) so an old timestamp can't log a new login out. */
    public static function touch(int $userId): void
    {
        DB::table('users')->where('id', $userId)->update(['admin_last_active_at' => now()]);
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $hours = self::hours();
        if (!$user || $hours === 0 || !$user->canAccessAdmin()) {
            return $next($request);
        }

        $last = $user->admin_last_active_at;
        if ($last && $last->lt(now()->subHours($hours))) {
            // logout() also rotates remember_token, so the remember cookie stops working too
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            $message = "You were signed out after {$hours} hours without using the admin panel. Please sign in again.";
            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 401);
            }

            return redirect()->guest(route('login'))->with('status', $message);
        }

        if (!$last || $last->lt(now()->subSeconds(self::WRITE_EVERY_SECONDS))) {
            // query builder: no updated_at bump, no model events / audit-log noise
            self::touch($user->id);
            $user->admin_last_active_at = now();
        }

        return $next($request);
    }
}
