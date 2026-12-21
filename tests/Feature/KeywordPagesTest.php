<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\SeoCollection;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Admin → Keyword Pages and the public /collections/{slug} pages. */
class KeywordPagesTest extends TestCase
{
    use RefreshDatabase;

    private function product(string $name, ?int $cat = null, array $extra = []): Product
    {
        $cat ??= (Category::first() ?? Category::forceCreate(['name' => 'Skin care', 'slug' => 'skin-care', 'is_active' => true]))->id;

        return Product::forceCreate(array_merge(['name' => $name, 'slug' => Str::slug($name), 'price' => 500, 'stock' => 5,
            'category_id' => $cat, 'is_active' => true, 'approval_status' => 'approved'], $extra));
    }

    private function admin(): User
    {
        Setting::set('two_factor_enabled', '0');

        return User::factory()->create(['role' => 'admin']);
    }

    public function test_admin_creates_a_page_and_it_ranks_ready(): void
    {
        $this->product('Neutrogena Sunscreen SPF 50');
        $this->product('La Roche Sunscreen Gel');
        $this->product('Vitamin C Serum');

        $this->actingAs($this->admin())->post(route('admin.seo-collections.store'), [
            'title' => 'Best Sunscreen for Oily Skin in Bangladesh',
            'focus_keyword' => 'best sunscreen for oily skin',
            'intro' => '<p>Looking for the best sunscreen for oily skin? <script>alert(1)</script></p>',
            'rule_search' => 'sunscreen',
            'faqs' => [['q' => 'Which sunscreen is best for oily skin?', 'a' => 'A gel, oil-free SPF 50.'], ['q' => '', 'a' => '']],
            'is_active' => '1',
        ])->assertRedirect();

        $c = SeoCollection::where('slug', 'best-sunscreen-for-oily-skin')->firstOrFail();
        $this->assertSame('best-sunscreen-for-oily-skin', $c->slug);
        $this->assertCount(1, $c->faqs);
        $this->assertStringNotContainsString('<script', $c->intro); // sanitized on write

        $this->get('/collections/best-sunscreen-for-oily-skin')->assertOk()
            ->assertSee('<h1 class="sc-h1">Best Sunscreen for Oily Skin in Bangladesh</h1>', false)
            ->assertSee('Neutrogena Sunscreen SPF 50')->assertSee('La Roche Sunscreen Gel')
            ->assertDontSee('Vitamin C Serum')
            ->assertSee('"@type":"FAQPage"', false)
            ->assertSee('"@type":"ItemList"', false)
            ->assertDontSee('noindex', false);

        $this->get('/sitemap.xml')->assertOk()->assertSee(route('collections.show', $c->slug), false);
        $this->get('/collections')->assertOk()->assertSee('Best Sunscreen for Oily Skin in Bangladesh');
    }

    public function test_rules_pins_and_filters(): void
    {
        $skin = Category::forceCreate(['name' => 'Skin care', 'slug' => 'skin-care', 'is_active' => true]);
        $face = Category::forceCreate(['name' => 'Face', 'slug' => 'face', 'parent_id' => $skin->id, 'is_active' => true]);
        $hair = Category::forceCreate(['name' => 'Hair', 'slug' => 'hair', 'is_active' => true]);
        $a = $this->product('Face Wash', $face->id);
        $b = $this->product('Toner', $skin->id, ['price' => 2000]);
        $pin = $this->product('Hair Oil', $hair->id);
        $this->product('Shampoo', $hair->id);

        $c = SeoCollection::create(['title' => 'Skin', 'slug' => 'skin', 'rule_category_ids' => [$skin->id], 'pinned_product_ids' => [$pin->id], 'max_price' => 1000, 'is_active' => true]);
        $names = $c->products([])->pluck('name')->all();

        $this->assertSame('Hair Oil', $names[0]);          // pinned first
        $this->assertContains('Face Wash', $names);         // sub-category included
        $this->assertNotContains('Toner', $names);          // over max price
        $this->assertNotContains('Shampoo', $names);

        // the category page links to it
        $this->get(route('shop.category', 'face'))->assertOk()->assertSee('Popular searches')->assertSee(route('collections.show', 'skin'), false);
    }

    public function test_empty_or_draft_pages_are_kept_out_of_google(): void
    {
        SeoCollection::create(['title' => 'Nothing yet', 'slug' => 'nothing-yet', 'rule_search' => 'zzzz', 'is_active' => true]);
        $this->get('/collections/nothing-yet')->assertOk()->assertSee('noindex', false);

        SeoCollection::create(['title' => 'Draft', 'slug' => 'draft', 'rule_search' => 'x', 'is_active' => false]);
        $this->get('/collections/draft')->assertNotFound();
        $this->get('/sitemap.xml')->assertDontSee('/collections/draft', false)
            ->assertDontSee('/collections/nothing-yet', false); // noindex pages stay out of the sitemap
    }

    public function test_admin_sees_keyword_ideas_and_live_preview(): void
    {
        $this->product('Biotin Hair Vitamin');
        foreach (range(1, 4) as $i) {
            DB::table('search_queries')->insert(['session_id' => "s{$i}", 'query' => 'biotin', 'searched_at' => now()]);
        }
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.seo-collections.index'))->assertOk()
            ->assertSee('Searched on your site')->assertSee('biotin')
            ->assertSee(route('admin.seo-collections.create', ['keyword' => 'biotin']), false);

        $this->actingAs($admin)->get(route('admin.seo-collections.create', ['keyword' => 'biotin']))->assertOk()->assertSee('SEO score');

        $this->actingAs($admin)->postJson(route('admin.seo-collections.preview'), ['rule_search' => 'biotin'])
            ->assertOk()->assertJsonPath('count', 1)->assertJsonPath('items.0.name', 'Biotin Hair Vitamin');
        $this->actingAs($admin)->postJson(route('admin.seo-collections.preview'), ['find' => 'biotin'])
            ->assertOk()->assertJsonPath('found.0.name', 'Biotin Hair Vitamin');
    }
}
