<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Merchant Center gets readable plain text, not run-together words and "&amp;nbsp;". */
class GoogleFeedDescriptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_description_is_clean_plain_text(): void
    {
        $category = Category::forceCreate(['name' => 'Baby', 'slug' => 'baby']);
        Product::forceCreate([
            'category_id' => $category->id, 'name' => 'Baby Lotion', 'slug' => 'baby-lotion', 'price' => 100, 'stock' => 5,
            'is_active' => true, 'approval_status' => 'approved', 'image' => 'products/x.jpg',
            'description' => '<p>AVEENO®&nbsp;Baby lotion &amp; oat. 400&amp;nbsp;ML</p><ul><li>With calming scents</li><li>With oatmeal</li></ul>Safe<br>Gentle',
        ]);

        $xml = $this->get('/google-feed.xml')->assertOk()->getContent();
        preg_match('#<g:description>(.*?)</g:description>#s', $xml, $m);

        $this->assertSame('AVEENO® Baby lotion &amp; oat. 400 ML With calming scents With oatmeal Safe Gentle', $m[1]);
        $this->assertStringNotContainsString('nbsp', $xml);
    }
}
