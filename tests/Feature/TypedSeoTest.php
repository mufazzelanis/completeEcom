<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A Meta Title / Meta Description typed in the admin goes out exactly as typed — nothing added, nothing swapped. */
class TypedSeoTest extends TestCase
{
    use RefreshDatabase;

    private function meta(string $url): array
    {
        $html = $this->get($url)->assertOk()->getContent();
        preg_match('~<title>([^<]*)</title>~', $html, $t);
        preg_match('~<meta name="description" content="([^"]*)"~', $html, $d);

        return [html_entity_decode($t[1] ?? ''), html_entity_decode($d[1] ?? '')];
    }

    public function test_typed_seo_is_used_as_typed_everywhere(): void
    {
        Setting::set('site_name', 'Mitavin');
        $cat = Category::forceCreate(['name' => 'Diapers', 'slug' => 'diapers-x', 'is_active' => true,
            'meta_title' => 'Adult & Baby Diapers | Mitavin', 'meta_description' => 'Adult and baby diapers from trusted brands, delivered fast.']);
        $p = Product::forceCreate(['name' => 'Giggles Adult Diapers XL', 'slug' => 'giggles-xl', 'price' => 1450, 'stock' => 5,
            'category_id' => $cat->id, 'is_active' => true, 'approval_status' => 'approved',
            'meta_title' => 'Giggles XL Adult Diapers | Mitavin', 'meta_description' => 'Giggles XL adult diapers with 12-hour leak protection.']);
        Page::forceCreate(['title' => 'Terms', 'slug' => 'terms-x', 'content' => '<p>x</p>', 'is_active' => true,
            'meta_title' => 'Terms & Conditions | Mitavin', 'meta_description' => 'The terms for ordering, delivery, returns and payment at Mitavin.']);

        $this->assertSame(['Giggles XL Adult Diapers | Mitavin', 'Giggles XL adult diapers with 12-hour leak protection.'], $this->meta(route('products.show', $p)));
        $this->assertSame(['Adult & Baby Diapers | Mitavin', 'Adult and baby diapers from trusted brands, delivered fast.'], $this->meta(route('shop.category', $cat)));
        $this->assertSame(['Terms & Conditions | Mitavin', 'The terms for ordering, delivery, returns and payment at Mitavin.'], $this->meta('/pages/terms-x'));
    }
}
