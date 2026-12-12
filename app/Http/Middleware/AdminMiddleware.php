<?php

namespace App\Http\Middleware;

use App\Support\IpMatcher;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!auth()->check()) {
            return redirect()->route('login')->with('error', 'Please log in to access the admin panel.');
        }

        // switched off in Admin → Users while still signed in
        if (! (auth()->user()->is_active ?? true)) {
            \Illuminate\Support\Facades\Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('error', 'This account has been disabled.');
        }

        if (!auth()->user()->canAccessAdmin()) {
            abort(403, 'You do not have permission to access the admin panel.');
        }

        if (setting('ip_restriction_enabled', '0') === '1' && !$this->ipAllowed($request->ip())) {
            abort(403, 'Access to the admin panel is not allowed from your current IP address.');
        }

        // On by default (secure-by-default), but toggleable off from Settings →
        // Security for local testing/convenience. An unconfigured account is simply
        // routed to setup, never hard-locked out.
        // A 2FA account signed in any other way than the password + code step (social login, an old
        // session) has not proved the code in this session — sign out and go through it again.
        if (setting('two_factor_enabled', '1') === '1' && auth()->user()->hasTwoFactorEnabled()
            && (int) $request->session()->get('2fa_passed') !== (int) auth()->id()) {
            \Illuminate\Support\Facades\Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('error', 'Please sign in again with your password and the verification code to open the admin panel.');
        }

        if (setting('two_factor_enabled', '1') === '1' && !auth()->user()->hasTwoFactorEnabled() && !$request->routeIs('admin.two-factor.*')) {
            return redirect()->route('admin.two-factor.show')
                ->with('warning', 'Two-factor authentication is required for admin accounts. Please set it up to continue.');
        }

        $response = $next($request);

        if ($response instanceof \Symfony\Component\HttpFoundation\Response) {
            $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
            $response->headers->set('Pragma', 'no-cache');
            $response->headers->set('Expires', '0');
        }

        return $response;
    }

    /**
     * An empty list almost always means "not configured yet" rather than "block
     * everyone" — enforcing it anyway would let a single misconfigured toggle
     * lock every admin out with no way back in through the UI.
     */
    private function ipAllowed(?string $ip): bool
    {
        $list = (string) setting('allowed_ips', '');

        return trim($list) === '' || IpMatcher::matchesAny($ip, $list);
    }
}
