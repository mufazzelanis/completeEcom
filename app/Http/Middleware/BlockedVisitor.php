<?php

namespace App\Http\Middleware;

use App\Services\AccessGuard;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Visitors the admin blocked from the whole site (Admin → Block Center) get a plain "not available" page. */
class BlockedVisitor
{
    public function handle(Request $request, Closure $next): Response
    {
        // the admin panel and signing in always stay open, so nobody can lock themselves out
        if ($request->is('admin', 'admin/*') || $request->routeIs(['login', 'logout', 'password.*', 'two-factor.*'])) {
            return $next($request);
        }
        if (! $block = AccessGuard::siteBlock($request)) {
            return $next($request);
        }
        AccessGuard::record($block, $request, 'site');

        $headers = ['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex'];

        return $request->expectsJson()
            ? response()->json(['message' => 'Not available.'], 403, $headers)
            : response()->view('blocked', [], 403, $headers);
    }
}
