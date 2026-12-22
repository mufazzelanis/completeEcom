<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Bugs from the Dec 2026 full-site audit that only showed with real data or odd input. */
class AuditBugFixesTest extends TestCase
{
    use RefreshDatabase;

    private function product(array $attrs = []): Product
    {
        $cat = Category::forceCreate(['name' => 'Creams', 'slug' => 'creams-' . uniqid(), 'is_active' => true]);

        return Product::forceCreate($attrs + ['category_id' => $cat->id, 'name' => 'Night Cream', 'slug' => 'night-cream-' . uniqid(),
            'price' => 500, 'stock' => 50, 'is_active' => true, 'approval_status' => 'approved']);
    }

    public function test_best_match_sort_without_a_search_opens(): void
    {
        $p = $this->product();
        $this->get('/shop?sort=relevance')->assertOk()->assertSee('Night Cream');
        $this->get(route('shop.category', $p->category) . '?sort=relevance')->assertOk();
    }

    public function test_list_values_in_the_address_are_turned_away_not_crashing(): void
    {
        foreach (['/shop?search[]=a', '/shop?category[]=a', '/shop?brand[]=a', '/shop?min_price[]=1', '/blog?search[]=x'] as $url) {
            $this->get($url)->assertStatus(400);
        }
        $this->get('/shop?search=cream')->assertOk();
    }

    public function test_a_zero_sale_price_means_no_sale(): void
    {
        $p = $this->product(['sale_price' => 0]);
        $this->assertNull($p->fresh()->sale_price);
        $this->assertEquals(500, $p->fresh()->final_price);
    }

    public function test_campaign_rows_can_be_claimed_for_sending(): void
    {
        $user = \App\Models\User::factory()->create();
        $campaign = \App\Models\EmailCampaign::forceCreate(['name' => 'Eid', 'subject' => 'Eid offer', 'content' => 'Hi', 'recipient_type' => 'all', 'status' => 'draft']);
        $id = DB::table('email_campaign_logs')->insertGetId(['campaign_id' => $campaign->id, 'user_id' => $user->id, 'email' => $user->email, 'status' => 'pending']);

        DB::table('email_campaign_logs')->where('id', $id)->update(['status' => 'sending']);
        $this->assertSame('sending', DB::table('email_campaign_logs')->where('id', $id)->value('status'));

        $user->forceFill(['email' => null])->save();
        $this->assertFalse($campaign->resolveRecipients()->contains('user_id', $user->id));
    }

    public function test_buy_now_keeps_the_flash_deal_per_order_limit(): void
    {
        Setting::set('two_factor_enabled', '0');
        PaymentMethod::where('slug', 'cod')->update(['is_active' => true]);
        $p = $this->product();
        $sale = \App\Models\FlashSale::forceCreate(['name' => 'Deal', 'slug' => 'deal', 'starts_at' => now()->subDay(), 'ends_at' => now()->addDay(), 'is_active' => true]);
        \App\Models\FlashSaleProduct::forceCreate(['flash_sale_id' => $sale->id, 'product_id' => $p->id, 'discount_type' => 'fixed', 'discount_value' => 100, 'stock_limit' => 0, 'per_order_limit' => 2]);

        $this->post(route('checkout.buy-now'), ['product_id' => $p->id, 'quantity' => 5])->assertSessionHas('error');
        $this->assertNull(session('buy_now'));

        $this->post(route('checkout.buy-now'), ['product_id' => $p->id, 'quantity' => 2])->assertRedirect(route('checkout.index'));
    }
}
