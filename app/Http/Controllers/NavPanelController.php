<?php

namespace App\Http\Controllers;

use App\Models\Category;

/**
 * GET /nav/panel/{slug} — one desktop header dropdown (a category's whole sub-tree, any
 * depth), loaded the first time someone hovers that category. These dropdowns used to be in
 * every page's HTML (~130 KB on the homepage), which phones — where they never show —
 * downloaded before the hero banner could start. Every sub-category also stays linked from
 * the footer. One hover still costs exactly one request regardless of how deep the category
 * goes: the whole sub-tree comes back in this single response (Category::activeTree() is one
 * query for the whole — tiny — active category table), and deeper levels render as CSS-hover
 * flyouts client-side rather than each firing their own fetch.
 */
class NavPanelController extends Controller
{
    public function show(string $slug)
    {
        $navCat = Category::activeTree()->firstWhere('slug', $slug);
        abort_if(!$navCat, 404);

        return response()
            ->view('partials.storefront.nav-panel', compact('navCat'))
            ->header('Cache-Control', 'public, max-age=600')
            ->header('X-Robots-Tag', 'noindex');
    }
}
