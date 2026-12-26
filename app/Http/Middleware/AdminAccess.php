<?php

namespace App\Http\Middleware;

use App\Support\Access\Access;
use App\Support\Access\HideForbidden;
use App\Support\Access\PermissionCatalog;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The one permission check for every admin route: the route's permission comes from
 * PermissionCatalog (one per module action, per report, per settings page). A route the
 * catalog does not know is admin-only, so nothing new is ever open by accident.
 */
class AdminAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && ! Access::isSuperAdmin($user)) {
            $needed = PermissionCatalog::forRoute($request->route());
            if ($needed === null || ! Access::can($user, $needed)) {
                // login always lands on the dashboard: send users without it to their first page
                if ($request->route()?->getName() === 'admin.dashboard' && ! $request->expectsJson()) {
                    return redirect()->to(Access::home($user));
                }
                if ($request->expectsJson()) {
                    abort(403, 'You do not have permission to do this.');
                }
                abort(403, $needed === null ? 'Only an administrator can open this page.' : 'You do not have permission to do this. Ask an administrator for "' . self::label($needed) . '".');
            }
        }
        $request->attributes->set('access.checked', true);

        $response = $next($request);
        if ($user && ! Access::isSuperAdmin($user) && $response instanceof \Illuminate\Http\Response
            && str_contains((string) $response->headers->get('Content-Type', 'text/html'), 'text/html')) {
            $original = $response->original;
            $response->setContent(HideForbidden::apply((string) $response->getContent(), $user));
            $response->original = $original; // the view, which tests and later middleware read
        }

        return $response;
    }

    private static function label(string $expr): string
    {
        $all = PermissionCatalog::all();
        $parts = [];
        foreach (explode('&', $expr) as $p) {
            $parts[] = isset($all[$p]) ? $all[$p]['module_label'] . ' › ' . $all[$p]['label'] : (str_ends_with($p, '.*') ? 'a report in this group' : $p);
        }

        return implode(' + ', $parts);
    }
}
