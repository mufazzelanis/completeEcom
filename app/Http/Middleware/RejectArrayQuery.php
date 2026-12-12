<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * No storefront link or form sends a list in the address (?search[]=…), but scanners do — and the
 * pages that read search/category/brand/price as text crashed on it with a 500. Turned away here
 * with a 400 instead, once for every public page. The admin panel is left alone.
 */
class RejectArrayQuery
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe() && ! $request->is('admin', 'admin/*')) {
            foreach ($request->query() as $value) {
                if (is_array($value)) {
                    abort(400);
                }
            }
        }

        return $next($request);
    }
}
