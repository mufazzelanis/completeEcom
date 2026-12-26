<?php

namespace App\Http\Middleware;

use App\Support\PageCache;
use App\Support\PageView;
use App\Support\StorefrontCache;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers the busiest storefront pages from App\Support\PageCache. The last web middleware on purpose:
 * session, blocks, language, maintenance and headers have all done their work by now, only the
 * controller and the template are skipped. Any trouble here means the normal page, never an error.
 */
class ServeCachedPage
{
    public function handle(Request $request, Closure $next): Response
    {
        // whatever was saved in the admin or seller panel shows in the shop on the next page view,
        // bulk updates that announce no model event included
        if (! $request->isMethodSafe() && $request->is('admin/*', 'seller/*')) {
            $response = $next($request);
            rescue(fn () => StorefrontCache::bump());

            return $response;
        }

        $key = rescue(fn () => PageCache::enabled() && ($k = PageCache::key($request)) && PageCache::sharedView($request) ? $k : null);
        if (! $key) {
            return $next($request);
        }

        $stamp = rescue(fn () => PageCache::stamp());
        $entry = $stamp ? rescue(fn () => PageCache::find($key)) : null;
        $lock = null;
        if ($entry) {
            if (PageCache::isFresh($entry, $stamp)) {
                if ($response = rescue(fn () => PageCache::respond($entry, $request))) {
                    return $this->mark($response, 'HIT');
                }
            } else {
                // outdated: one request makes the new page, the others get the previous one meanwhile
                // instead of all making it at the same moment
                $lock = rescue(fn () => PageCache::store()->lock('renew:' . $key, 10));
                if ($lock && ! rescue(fn () => $lock->get(), true)) {
                    $lock = null;
                    if ($response = rescue(fn () => PageCache::respond($entry, $request))) {
                        return $this->mark($response, 'STALE');
                    }
                }
            }
        }

        try {
            // links on the page are built from the query: without the ad marks of this one visitor
            $query = $request->query->all();
            $request->query->replace(PageCache::ownQuery($request));
            try {
                $response = $next($request);
            } finally {
                $request->query->replace($query);
            }
            // a hover-prefetch carries its own one-time token
            if ($stamp && ! PageView::isPrefetch($request)) {
                rescue(fn () => PageCache::keep($key, $stamp, $request, $response));
            }

            return $this->mark($response, 'MISS');
        } finally {
            if ($lock) {
                rescue(fn () => $lock->release());
            }
        }
    }

    private function mark(Response $response, string $how): Response
    {
        $response->headers->set('X-Page-Cache', $how);

        return $response;
    }
}
