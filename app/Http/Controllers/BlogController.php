<?php

namespace App\Http\Controllers;

use App\Models\BlogCategory;
use App\Models\BlogPost;
use Illuminate\Http\Request;

class BlogController extends Controller
{
    public function index(Request $request)
    {
        $query = BlogPost::with(['category', 'author'])->published();

        if ($request->filled('search')) {
            // Escaped the same way Product::searchWordSql() already does — unescaped, a
            // literal % or _ in the typed search term is treated as a SQL wildcard instead
            // of a literal character, silently matching far more (or differently) than
            // what was actually typed.
            $s = addcslashes($request->search, '%_\\');
            $query->where(fn($q) => $q->where('title', 'like', "%$s%")->orWhere('excerpt', 'like', "%$s%"));
        }
        if ($request->filled('tag')) {
            $query->whereHas('tags', fn($q) => $q->where('slug', $request->tag));
        }

        $posts      = $query->orderByDesc('published_at')->paginate(9)->withQueryString();
        abort_past_last_page($posts);
        $categories = BlogCategory::where('is_active', true)
            ->withCount(['posts' => fn($q) => $q->published()])
            ->orderBy('name')->get();
        $featured   = BlogPost::with('category')->published()->featured()->latest('published_at')->take(3)->get();

        return view('blog.index', compact('posts', 'categories', 'featured'));
    }

    public function show(BlogPost $blogPost, ?string $lang = null)
    {
        $live = $blogPost->status === 'published' && !$blogPost->published_at?->isFuture();
        // admins can open a draft (AI Blog review) — never indexed, never counted
        $preview = !$live && (bool) auth()->user()?->canAccessAdmin();
        abort_if(!$live && !$preview, 404);

        // /blog/{slug}/{lang} exists only for the post's second language; the main one is the plain URL
        if ($lang !== null && $lang !== $blogPost->altLang()) {
            return redirect()->route('blog.show', $blogPost, 301);
        }
        $view = $blogPost->inLang($lang);

        $pageViewToken = $preview ? null : \App\Support\PageView::record('blog', $blogPost->id); // not on a hover-prefetch
        $blogPost->load(['category', 'author', 'tags']);

        $related = BlogPost::with('category')
            ->published()
            ->where('id', '!=', $blogPost->id)
            ->where('blog_category_id', $blogPost->blog_category_id)
            ->latest('published_at')
            ->take(3)
            ->get();

        // products the author picked (attached list + in-article blocks); a post without any still
        // ends with a shelf matched from its links / title, as before
        $shop = \App\Support\BlogShop::forPost($blogPost, $view['content']);
        $shopProducts = $shop['manual'] ? $shop['shelf']->take(8) : $this->productsFor($blogPost);
        $body = \App\Support\BlogShop::render(demote_h1($view['content']), $shop['byId']);
        $primaryProduct = $shop['primary'];
        // every view is recorded here — bots too, by name — and the page's tracker continues it
        $readKey = $preview ? null : \App\Models\BlogRead::begin($blogPost, request());

        return view('blog.show', compact('blogPost', 'related', 'shopProducts', 'pageViewToken', 'body', 'primaryProduct', 'readKey', 'view', 'preview'));
    }

    /**
     * "Shop the products in this article": products the post links to (in its own order), then
     * products whose names share the title's words — every article ends with links into the
     * catalogue, which passes ranking from the post to those products and turns readers into buyers.
     */
    private function productsFor(BlogPost $post, int $max = 4)
    {
        preg_match_all('#/products/([a-z0-9][a-z0-9-]*)#i', (string) $post->content, $m);
        $slugs = array_values(array_unique(array_map('strtolower', $m[1])));
        $linked = $slugs
            ? \App\Support\BlogShop::query()->whereIn('slug', $slugs)->get()->sortBy(fn ($p) => array_search($p->slug, $slugs))->values()
            : collect();
        if ($linked->count() >= $max) {
            return $linked->take($max);
        }

        // title words worth matching on (no filler words, no short ones)
        $stop = ['best', 'guide', 'how', 'what', 'why', 'which', 'with', 'your', 'for', 'and', 'the', 'price', 'bangladesh', 'top', 'review', 'reviews', 'tips', 'benefits', 'use', 'uses', 'buy', 'online', 'original', 'from', 'that', 'this', 'into', 'about'];
        $words = collect(preg_split('/[^\p{L}\p{M}\p{N}]+/u', mb_strtolower($post->title)))
            ->filter(fn ($w) => mb_strlen($w) >= 4 && !in_array($w, $stop, true))->unique()->take(6)->values();
        if ($words->isEmpty()) {
            return $linked;
        }

        $matched = \App\Support\BlogShop::query()
            ->whereNotIn('id', $linked->pluck('id'))
            ->where(fn ($q) => $words->each(fn ($w) => $q->orWhere('name', 'like', "%{$w}%")))
            ->where('stock', '>', 0)
            ->limit(40)->get()
            // most title words in the name first, then best sellers' order (views as a tiebreak)
            ->sortByDesc(fn ($p) => $words->filter(fn ($w) => str_contains(mb_strtolower($p->name), $w))->count() * 100000 + (int) $p->views)
            ->values();

        return $linked->concat($matched)->take($max);
    }

    public function category(BlogCategory $blogCategory)
    {
        abort_if(!$blogCategory->is_active, 404);

        $posts = BlogPost::with(['category', 'author'])
            ->published()
            ->where('blog_category_id', $blogCategory->id)
            ->orderByDesc('published_at')
            ->paginate(9)
            ->withQueryString();
        abort_past_last_page($posts);

        $categories = BlogCategory::where('is_active', true)
            ->withCount(['posts' => fn($q) => $q->published()])
            ->orderBy('name')->get();

        return view('blog.category', compact('posts', 'blogCategory', 'categories'));
    }
}
