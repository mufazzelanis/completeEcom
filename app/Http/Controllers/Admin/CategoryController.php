<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Support\ImageOptimizer;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CategoryController extends Controller
{
    public function index()
    {
        // One query for the whole tree (a few dozen rows in practice — a catalog's
        // category list, not its products) rather than a fixed number of eager-loaded
        // `with('children')` levels, which could only ever show as many levels deep as
        // someone remembered to chain — unlimited nesting needs a walk, not a fixed shape.
        $all = Category::withCount('products')->with('vendor:id,business_name')
            ->orderBy('sort_order')->orderBy('name')->get();

        // Paginated by TOP-LEVEL category (not raw row count) so a parent and its whole
        // subtree always land on the same page together, and top-level ordering genuinely
        // respects sort_order — the previous COALESCE(parent_id, id) grouping ordered
        // top-level rows by their own id underneath the hood (always unique, so
        // sort_order never got a chance to reorder them), which is why move up/down
        // visibly did nothing for any category that had subcategories.
        $topLevel = $all->where('parent_id', null)->values();
        $page = (int) request()->integer('page', 1);
        $perPage = 50;

        $categories = $this->flattenTree($all, $topLevel->forPage($page, $perPage)->all());

        return view('admin.categories.index', [
            'categories' => new \Illuminate\Pagination\LengthAwarePaginator(
                $categories, $topLevel->count(), $perPage, $page,
                ['path' => request()->url(), 'query' => request()->query()]
            ),
        ]);
    }

    /**
     * Depth-first flatten of $roots and all their descendants (any depth), each annotated
     * with ->depth (for indentation) and a real ->children_count — vs. the old fixed
     * 2-level version, which simply hardcoded every child's children_count to 0 since a
     * subcategory could never itself have children back when nesting stopped at one level.
     */
    private function flattenTree(\Illuminate\Support\Collection $all, array $roots, int $depth = 0): \Illuminate\Support\Collection
    {
        $byParent = $all->groupBy('parent_id');
        $rows = collect();
        $walk = function ($nodes, $depth, $parent) use (&$walk, $byParent, &$rows) {
            foreach ($nodes as $node) {
                $node->depth = $depth;
                $node->children_count = ($byParent->get($node->id) ?? collect())->count();
                if ($parent) {
                    $node->setRelation('parent', $parent);
                }
                $rows->push($node);
                $walk(($byParent->get($node->id) ?? collect())->sortBy([['sort_order', 'asc'], ['name', 'asc']]), $depth + 1, $node);
            }
        };
        $walk(collect($roots), $depth, null);

        return $rows;
    }

    /**
     * Indented, depth-ordered option list for a "choose a parent" <select> — every category
     * in the tree (inactive ones too — an admin building out structure ahead of launch can
     * still file things under a category it hasn't flipped on yet), each prefixed to show
     * how deep it already sits. $exclude (when editing) drops that category and all of its
     * own descendants: picking one of those as the new parent would wire the tree into a loop.
     */
    private function parentOptions(?Category $exclude = null): \Illuminate\Support\Collection
    {
        $all = Category::orderBy('sort_order')->orderBy('name')->get();
        if ($exclude) {
            $excludeIds = $exclude->allDescendantIds();
            $all = $all->reject(fn ($c) => in_array($c->id, $excludeIds, true))->values();
        }

        return $this->flattenTree($all, $all->where('parent_id', null)->values()->all());
    }

    public function create(Request $request)
    {
        $parents = $this->parentOptions();
        $selectedParentId = $request->integer('parent_id') ?: null;
        return view('admin.categories.create', compact('parents', 'selectedParentId'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'name'      => 'required|string|max:255|unique:categories',
            'slug'      => 'nullable|string|unique:categories',
            'image'     => 'nullable|image|max:2048',
            'og_image'  => 'nullable|image|max:2048',
            'parent_id' => 'nullable|exists:categories,id',
            'sort_order' => 'nullable|integer|min:0',
        ]);

        $data = $request->only([
            'name', 'slug', 'description', 'parent_id', 'sort_order', 'is_active',
            'meta_title', 'meta_description', 'meta_keywords', 'canonical_url',
            'robots_meta', 'redirect_url',
        ]);
        $data['slug'] = $data['slug'] ?? Str::slug($data['name']);
        $data['is_active'] = $request->boolean('is_active', true);
        $data['sort_order'] = (int) $request->input('sort_order', 0);
        $data['noindex'] = $request->boolean('noindex');
        $data['nofollow'] = $request->boolean('nofollow');
        $data['nosnippet'] = $request->boolean('nosnippet');
        $data['noimageindex'] = $request->boolean('noimageindex');

        if ($request->hasFile('image')) {
            $data['image'] = ImageOptimizer::store($request->file('image'), 'categories', 'public', 800);
        }
        if ($request->hasFile('og_image')) {
            $data['og_image'] = ImageOptimizer::store($request->file('og_image'), 'categories', 'public', 1200);
        }

        Category::create($data);
        return redirect()->route('admin.categories.index')->with('success', 'Category created successfully.');
    }

    public function edit(Category $category)
    {
        $parents = $this->parentOptions($category);
        return view('admin.categories.edit', compact('category', 'parents'));
    }

    public function update(Request $request, Category $category)
    {
        // Picking the category itself or any of its own descendants as its new parent
        // would wire the tree into a loop — unlimited depth means that's no longer only
        // "itself" to rule out, but the whole branch underneath it too.
        $request->validate([
            'name'  => 'required|string|max:255|unique:categories,name,' . $category->id,
            'slug'  => 'nullable|string|unique:categories,slug,' . $category->id,
            'image' => 'nullable|image|max:2048',
            'og_image' => 'nullable|image|max:2048',
            'parent_id' => ['nullable', 'exists:categories,id', Rule::notIn($category->allDescendantIds())],
            'sort_order' => 'nullable|integer|min:0',
        ]);

        $data = $request->only([
            'name', 'slug', 'description', 'parent_id', 'sort_order',
            'meta_title', 'meta_description', 'meta_keywords', 'canonical_url',
            'robots_meta', 'redirect_url',
        ]);
        $data['slug'] = $data['slug'] ?? Str::slug($data['name']);
        $data['is_active'] = $request->boolean('is_active');
        $data['sort_order'] = (int) $request->input('sort_order', $category->sort_order);
        $data['noindex'] = $request->boolean('noindex');
        $data['nofollow'] = $request->boolean('nofollow');
        $data['nosnippet'] = $request->boolean('nosnippet');
        $data['noimageindex'] = $request->boolean('noimageindex');

        if ($request->hasFile('image')) {
            $data['image'] = ImageOptimizer::store($request->file('image'), 'categories', 'public', 800);
        }
        if ($request->hasFile('og_image')) {
            $data['og_image'] = ImageOptimizer::store($request->file('og_image'), 'categories', 'public', 1200);
        }

        $category->update($data);
        return redirect()->route('admin.categories.index')->with('success', 'Category updated successfully.');
    }

    public function destroy(Category $category)
    {
        if ($category->products()->exists()) {
            return back()->with('error', 'Cannot delete category with existing products. Reassign or remove them first.');
        }
        if ($category->children()->exists()) {
            return back()->with('error', 'Cannot delete category with subcategories. Remove or reassign them first.');
        }

        $category->delete();
        return redirect()->route('admin.categories.index')->with('success', 'Category deleted.');
    }

    public function show(Category $category)
    {
        return redirect()->route('admin.categories.edit', $category);
    }

    public function approve(Category $category)
    {
        $category->update(['approval_status' => 'approved', 'is_active' => true, 'rejection_reason' => null]);

        return back()->with('success', 'Category approved and is now available.');
    }

    public function reject(Request $request, Category $category)
    {
        $request->validate(['rejection_reason' => 'required|string|max:255']);

        $category->update([
            'approval_status' => 'rejected',
            'is_active' => false,
            'rejection_reason' => $request->rejection_reason,
        ]);

        return back()->with('success', 'Category rejected.');
    }

    public function moveUp(Category $category)
    {
        $this->swapWithNeighbor($category, 'up');
        return back();
    }

    public function moveDown(Category $category)
    {
        $this->swapWithNeighbor($category, 'down');
        return back();
    }

    /**
     * Scoped by parent_id — top-level categories (the horizontal nav bar) and each
     * parent's own subcategories reorder independently of one another, since they
     * render as separate lists on the frontend, not one combined sequence.
     */
    private function swapWithNeighbor(Category $category, string $direction): void
    {
        $siblings = Category::where('parent_id', $category->parent_id)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $index = $siblings->search(fn ($s) => $s->id === $category->id);

        if ($index === false) {
            return;
        }

        $swapIndex = $direction === 'up' ? $index - 1 : $index + 1;

        if ($swapIndex < 0 || $swapIndex >= $siblings->count()) {
            return;
        }

        $neighbor = $siblings[$swapIndex];

        $category->update(['sort_order' => $swapIndex]);
        $neighbor->update(['sort_order' => $index]);
    }
}
