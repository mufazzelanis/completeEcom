<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Support\CategoryShowcase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Home "Shop by Category" designs, the All Categories page, and Settings → Category Display. */
class CategoryDisplayTest extends TestCase
{
    use RefreshDatabase;

    private function cat(string $name, ?int $parent = null, int $sort = 0): Category
    {
        return Category::forceCreate(['name' => $name, 'slug' => \Str::slug($name), 'parent_id' => $parent, 'is_active' => true, 'sort_order' => $sort]);
    }

    private function product(string $slug, int $cat, ?int $sub = null, bool $active = true): Product
    {
        return Product::forceCreate(['name' => $slug, 'slug' => $slug, 'category_id' => $cat, 'subcategory_id' => $sub, 'price' => 100, 'stock' => 5, 'is_active' => $active, 'approval_status' => 'approved']);
    }

    private function seedTree(): array
    {
        $food = $this->cat('Food Supplements', null, 1);
        $caps = $this->cat('Capsules', $food->id, 1);
        $skin = $this->cat('Skin care', null, 2);
        $this->cat('Demo', null, 3); // no products
        $this->product('vit-c', $food->id, $caps->id);
        $this->product('omega', $food->id);
        $this->product('hidden', $food->id, null, false); // not for sale — not counted
        $this->product('cream', $skin->id);

        return [$food, $caps, $skin];
    }

    public function test_counts_include_sub_category_products_and_only_visible_ones(): void
    {
        [$food, $caps] = $this->seedTree();
        $tree = CategoryShowcase::tree();

        $f = $tree->firstWhere('id', $food->id);
        $this->assertSame(2, $f['total']);
        $this->assertSame(1, $f['kids'][0]['total']); // was "(0)" — products reach sub-categories via subcategory_id
        $this->assertSame('💊', $f['icon']);
    }

    public function test_empty_categories_are_hidden_and_manual_pick_keeps_its_order(): void
    {
        [$food, , $skin] = $this->seedTree();

        $this->assertSame(['Food Supplements', 'Skin care'], CategoryShowcase::forHome()->pluck('name')->all());

        Setting::set('home_categories_hide_empty', '0');
        $this->assertContains('Demo', CategoryShowcase::forHome()->pluck('name')->all());

        Setting::set('home_categories_source', 'manual');
        Setting::set('home_categories_ids', "{$skin->id},{$food->id}");
        $this->assertSame(['Skin care', 'Food Supplements'], CategoryShowcase::forHome()->pluck('name')->all());
    }

    public function test_every_home_design_renders(): void
    {
        $this->seedTree();
        $marks = ['cards' => 'hk-grid', 'bento' => 'hb-grid', 'circles' => 'hr-rail', 'chips' => 'hp-wrap'];
        foreach ($marks as $style => $mark) {
            Setting::set('home_categories_style', $style);
            $this->get('/')->assertOk()->assertSee($mark, false)->assertSee('Food Supplements')->assertSee('hk--' . $style, false);
        }

        Setting::set('home_categories_enabled', '0');
        $this->get('/')->assertOk()->assertDontSee('id="hk-title"', false);
    }

    public function test_all_categories_page_designs(): void
    {
        $this->seedTree();

        $this->get('/categories')->assertOk()->assertSee('cp-hero', false)->assertSee('Capsules')->assertSee('Find a category', false);

        Setting::set('categories_page_style', 'classic');
        $this->get('/categories')->assertOk()->assertDontSee('cp-hero', false)->assertSee('Capsules')->assertSee('(1)');
    }

    public function test_admin_can_choose_the_design(): void
    {
        $this->seedTree();
        Setting::set('two_factor_enabled', '0');
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->get(route('admin.settings.show', 'categories_display'))->assertOk()->assertSee('Magazine (bento)');

        $this->patch(route('admin.settings.update', 'categories_display'), [
            'home_categories_style' => 'bento', 'home_categories_limit' => 8, 'categories_page_style' => 'classic',
        ])->assertRedirect();

        $this->assertSame('bento', CategoryShowcase::homeStyle());
        $this->assertSame('classic', CategoryShowcase::pageStyle());
    }
}
