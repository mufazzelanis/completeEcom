<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Support\BanglaSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Shoppers who type in Bangla find the same products as in English. */
class BanglaSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_bangla_words_stay_whole_and_map_to_english(): void
    {
        $this->assertSame(['সানস্ক্রিন', 'বেবি', 'লোশন'], Product::searchWords('সানস্ক্রিন বেবি লোশন'));
        $this->assertSame(BanglaSearch::english('সানস্ক্রিন'), BanglaSearch::english('সানস্ক্রীন')); // ী / ি
        $this->assertContains('cream', BanglaSearch::english('ক্রিমের'));                           // case ending
        $this->assertSame([], BanglaSearch::english('cerave'));
    }

    public function test_shop_and_suggest_find_products_by_bangla_search(): void
    {
        $cat = Category::forceCreate(['name' => 'Skin care', 'slug' => 'skin-care', 'is_active' => true]);
        $make = fn ($name) => Product::forceCreate(['name' => $name, 'slug' => \Str::slug($name), 'price' => 900, 'stock' => 5,
            'category_id' => $cat->id, 'is_active' => true, 'approval_status' => 'approved']);
        $make('CeraVe Hydrating Mineral Sunscreen SPF 50');
        $make('Johnson Baby Lotion 200ml');
        $make('Aveeno Daily Moisturising Lotion');

        $this->get('/shop?search=' . urlencode('সানস্ক্রিন'))->assertOk()
            ->assertSee('CeraVe Hydrating Mineral Sunscreen SPF 50')->assertDontSee('Johnson Baby Lotion 200ml');
        $this->get('/shop?search=' . urlencode('বেবি লোশন'))->assertOk()
            ->assertSee('Johnson Baby Lotion 200ml')->assertDontSee('Aveeno Daily Moisturising Lotion');
        $this->get('/shop?search=' . urlencode('সেরাভি'))->assertOk()->assertSee('CeraVe Hydrating Mineral Sunscreen SPF 50');

        $this->getJson('/search/suggest?q=' . urlencode('অ্যাভিনো'))->assertOk()->assertSee('Aveeno Daily Moisturising Lotion');
    }
    /** A search of only symbols / one-letter words used to build "ORDER BY 0" and crash the suggest box. */
    public function test_symbol_only_searches_do_not_error(): void
    {
        foreach (['??????????', 'a?b', '!!', '%%'] as $q) {
            $this->getJson('/search/suggest?q=' . rawurlencode($q))->assertOk();
            $this->get('/shop?search=' . rawurlencode($q) . '&sort=relevance')->assertOk();
        }
    }
}
