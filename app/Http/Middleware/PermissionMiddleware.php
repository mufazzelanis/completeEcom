<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `permission:name` on a route. Admin routes are already checked, more finely, by AdminAccess
 * (one permission per action, report and settings page), so there this only steps aside;
 * on any other route it checks the named permission.
 */
class PermissionMiddleware
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        if (! auth()->check()) {
            abort(403, 'You do not have permission to perform this action.');
        }
        if (! $request->attributes->get('access.checked') && ! auth()->user()->hasPermission($permission)) {
            abort(403, 'You do not have permission to perform this action.');
        }

        return $next($request);
    }
}
