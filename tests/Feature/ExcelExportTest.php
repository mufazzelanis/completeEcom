<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/** Every Excel download really builds a file (an excel package update once broke six of them). */
class ExcelExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::set('two_factor_enabled', '0');
        $cat = Category::forceCreate(['name' => 'Creams', 'slug' => 'creams', 'is_active' => true]);
        $p = Product::forceCreate(['category_id' => $cat->id, 'name' => 'Night Cream', 'slug' => 'night-cream', 'price' => 500, 'stock' => 50, 'is_active' => true, 'approval_status' => 'approved']);
        $buyer = User::factory()->create(['role' => 'customer', 'name' => 'Rina']);
        $order = Order::forceCreate(['user_id' => $buyer->id, 'order_number' => 'ORD-1', 'status' => 'delivered', 'subtotal' => 1000, 'discount' => 0, 'shipping' => 60, 'tax' => 0, 'total' => 1060,
            'payment_method' => 'cod', 'payment_status' => 'paid', 'shipping_name' => 'Rina', 'shipping_phone' => '01711111111']);
        OrderItem::forceCreate(['order_id' => $order->id, 'product_id' => $p->id, 'product_name' => $p->name, 'price' => 500, 'quantity' => 2, 'subtotal' => 1000]);
    }

    /** @return array<string, array> sheet title => rows */
    private function sheets(string $url): array
    {
        $file = $this->get($url)->assertOk()->baseResponse->getFile()->getPathname();
        $out = [];
        foreach (IOFactory::load($file)->getAllSheets() as $sheet) {
            $out[$sheet->getTitle()] = $sheet->toArray();
        }

        return $out;
    }

    public function test_admin_downloads(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        foreach (['sales' => 'Sales Report', 'revenue' => 'By Category', 'products' => 'Top Products', 'customers' => 'Top Customers', 'inventory' => 'Inventory Report'] as $name => $title) {
            $rows = $this->sheets(route("admin.reports.{$name}.download"))[$title] ?? null;
            $this->assertNotNull($rows, "{$name}: sheet {$title}");
            $this->assertGreaterThan(1, count($rows), "{$name}: has data under the headings");
        }
        $this->assertNotEmpty($this->sheets(route('admin.reports.export', ['sales', 'daily-sales', 'format' => 'xlsx'])));
    }

    public function test_seller_pages_and_download(): void
    {
        $seller = User::factory()->create(['role' => 'vendor']);
        $vendor = \App\Models\Vendor::forceCreate(['user_id' => $seller->id, 'business_name' => 'Shop', 'slug' => 'shop', 'status' => 'approved']);
        $item = OrderItem::first();
        \App\Models\VendorTransaction::forceCreate(['vendor_id' => $vendor->id, 'order_id' => $item->order_id, 'order_item_id' => $item->id, 'sale_amount' => 1000,
            'commission_rate' => 10, 'commission_amount' => 100, 'net_amount' => 900, 'status' => 'available']);
        $sheets = $this->actingAs($seller)->sheets(route('seller.reports.download'));
        foreach (\Illuminate\Support\Facades\Route::getRoutes() as $route) {
            if (in_array('GET', $route->methods()) && str_starts_with($route->uri(), 'seller') && ! $route->parameterNames()) {
                $this->assertLessThan(400, $this->get('/' . $route->uri())->baseResponse->getStatusCode(), $route->uri());
            }
        }
        $this->assertSame('ORD-1', $sheets['Order Lines'][1][0]);
        $this->assertSame(900.0, (float) $sheets['Summary'][2][2]);
    }

    /** Both pages crashed only with the right data or address, so no page check had caught them. */
    public function test_ai_blog_weak_posts_and_blog_analytics_dates(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        \App\Models\BlogPost::forceCreate(['user_id' => User::first()->id, 'title' => 'Old post', 'slug' => 'old-post', 'content' => 'x', 'status' => 'published', 'published_at' => now()->subDays(200)]);
        $row = fn (string $page) => \Illuminate\Support\Facades\DB::table('search_console_rows')->insert(['date' => now()->subDays(3)->toDateString(), 'query' => 'q', 'query_hash' => md5('q'),
            'page' => $page, 'page_hash' => md5($page), 'page_type' => 'blog', 'clicks' => 0, 'impressions' => 77]);
        $row('https://shop.test/blog/old-post?utm=1');
        $this->get(route('admin.ai-blog.weak'))->assertOk()->assertSee('Old post')->assertSee('77');

        $this->get(route('admin.blog.analytics', ['period' => 'custom', 'from' => '2026-12-01', 'to' => 'rubbish']))->assertOk();
    }

    public function test_every_export_class_loads(): void
    {
        foreach (glob(app_path('Exports/*.php')) as $file) {
            $this->assertTrue(class_exists('App\\Exports\\' . basename($file, '.php')), $file);
        }
        $sheets = (new \App\Exports\VendorSalesReportExport(1, now()->subMonth(), now()))->sheets();
        $this->assertCount(0, $sheets[0]->collection());
        $this->assertCount(4, $sheets[1]->collection());
    }
}
