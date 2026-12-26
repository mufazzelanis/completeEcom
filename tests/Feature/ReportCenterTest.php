<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductCost;
use App\Models\Setting;
use App\Models\User;
use App\Reports\Categories\SalesReports;
use App\Reports\ReportContext;
use App\Reports\ReportRegistry;
use App\Reports\Support\Summary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Report Center: the daily summary follows order changes, the P&L adds up, and the new admin inputs save. */
class ReportCenterTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::set('two_factor_enabled', '0');
        Setting::set('timezone', 'Asia/Dhaka');
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->travelTo(Carbon::parse('2026-12-12 10:00:00', 'UTC')); // 16:00 in Dhaka
    }

    private function product(?float $cost = null): Product
    {
        $cat = Category::forceCreate(['name' => 'Creams', 'slug' => 'creams-' . uniqid(), 'is_active' => true]);
        $p = Product::forceCreate(['category_id' => $cat->id, 'name' => 'Night Cream', 'slug' => 'night-cream-' . uniqid(),
            'price' => 500, 'stock' => 50, 'is_active' => true, 'approval_status' => 'approved']);
        if ($cost !== null) {
            ProductCost::create(['product_id' => $p->id, 'cost_price' => $cost]);
        }

        return $p;
    }

    private function order(Product $p, int $qty = 2, float $shipping = 60): Order
    {
        $sub = 500 * $qty;
        $order = Order::forceCreate(['order_number' => 'ORD-' . uniqid(), 'status' => 'pending', 'subtotal' => $sub, 'discount' => 0,
            'shipping' => $shipping, 'tax' => 0, 'total' => $sub + $shipping, 'payment_method' => 'cod', 'payment_status' => 'pending',
            'shipping_name' => 'Rina', 'shipping_phone' => '01711111111', 'shipping_state' => 'Dhaka']);
        OrderItem::forceCreate(['order_id' => $order->id, 'product_id' => $p->id, 'product_name' => $p->name,
            'price' => 500, 'quantity' => $qty, 'subtotal' => $sub]);

        return $order;
    }

    private function day(): object
    {
        Summary::flush();

        return DB::table('report_sales_daily')->where('date', '2026-12-12')
            ->selectRaw('COALESCE(SUM(orders),0) orders, COALESCE(SUM(net),0) net, COALESCE(SUM(items),0) items, COALESCE(SUM(cogs),0) cogs')->first();
    }

    public function test_the_daily_summary_follows_new_and_cancelled_orders(): void
    {
        $p = $this->product(300);
        $a = $this->order($p, 2);
        $this->order($p, 1);

        $d = $this->day();
        $this->assertEquals(2, $d->orders);
        $this->assertEquals(1060 + 560, $d->net);
        $this->assertEquals(3, $d->items);
        $this->assertEquals(900, $d->cogs); // cost price is frozen on the item at sale time
        $this->assertEquals(300, $a->items()->first()->cost->unit_cost);

        // A later cost change does not rewrite past profit.
        ProductCost::where('product_id', $p->id)->update(['cost_price' => 999]);
        $a->update(['status' => 'cancelled']);
        $d = $this->day();
        $this->assertEquals(1, $d->orders);
        $this->assertEquals(560, $d->net);
        $this->assertEquals(300, $d->cogs);
        $this->assertEquals(1, DB::table('report_product_sales_daily')->where('date', '2026-12-12')->sum('quantity'));
    }

    public function test_profit_and_loss_adds_up(): void
    {
        $p = $this->product(300);
        $order = $this->order($p, 2, 60); // revenue 1000, cost 600, delivery income 60
        $failed = $this->order($p, 1, 60);
        $this->actingAs($this->admin)->patch(route('admin.orders.status', $order), ['status' => 'shipped', 'courier' => 'Pathao', 'courier_charge' => 70])
            ->assertSessionHasNoErrors();
        // A parcel that came back still costs the courier charge.
        $this->patch(route('admin.orders.status', $failed), ['status' => 'cancelled', 'cancel_reason' => 'Customer did not receive'])
            ->assertSessionHasNoErrors();
        $failed->fulfillment()->update(['courier_charge' => 50]);
        $cat = ExpenseCategory::where('name', 'Rent')->firstOrFail();
        Expense::create(['expense_category_id' => $cat->id, 'title' => 'Office rent', 'amount' => 200, 'expense_date' => '2026-12-12']);
        Summary::flush();

        $def = ReportRegistry::find('sales', 'profit-loss');
        $pl = SalesReports::pl(new ReportContext(Request::create('/', 'GET', ['range' => 'this_month']), $def));
        $this->assertEquals(1000, $pl['revenue']);
        $this->assertEquals(400, $pl['grossProfit']);
        $this->assertEquals(120, $pl['courier']);
        $this->assertEquals(200, $pl['expenses']);
        $this->assertEquals(400 + 60 - 120 - 200, $pl['net']);
    }

    public function test_status_changes_save_courier_cancel_reason_and_history(): void
    {
        $p = $this->product();
        $order = $this->order($p);
        $this->actingAs($this->admin)->patch(route('admin.orders.status', $order), ['status' => 'shipped', 'courier' => 'Steadfast',
            'tracking_number' => 'SF123', 'courier_charge' => 80])->assertSessionHasNoErrors();

        $f = $order->fresh()->fulfillment;
        $this->assertSame('Steadfast', $f->courier);
        $this->assertSame('SF123', $f->tracking_number);
        $this->assertEquals(80, $f->courier_charge);
        $this->assertNotNull($f->shipped_at);
        $this->assertNotNull($f->confirmed_at);
        $this->assertSame(['pending', 'shipped'], $order->statusHistories()->orderBy('id')->pluck('to_status')->all());
        $this->assertSame($this->admin->id, $order->statusHistories()->get()->last()->user_id);

        $this->patch(route('admin.orders.status', $order), ['status' => 'shipped', 'courier' => 'Fake Courier'])->assertSessionHasErrors('courier');

        $this->get(route('admin.reports.show', ['delivery', 'courier-performance']))->assertOk()->assertSee('Steadfast');
        $this->get(route('admin.reports.show', ['orders', 'shipped-orders', 'courier' => 'Steadfast']))->assertOk()->assertSee($order->order_number);
    }

    public function test_expenses_need_the_permission_and_save(): void
    {
        // Staff have no expenses.manage; managers get it from the migration.
        $staff = User::factory()->create(['role' => 'staff']);
        $this->actingAs($staff)->get(route('admin.expenses.index'))->assertForbidden();
        $this->post(route('admin.expenses.store'), ['title' => 'x'])->assertForbidden();
        $this->assertSame(0, Expense::count());

        $manager = User::factory()->create(['role' => 'manager']);
        $this->actingAs($manager)->get(route('admin.expenses.index'))->assertOk();
    }

    public function test_admin_can_add_an_expense_and_csv_export_works(): void
    {
        $cat = ExpenseCategory::where('name', 'Rent')->firstOrFail();
        $this->actingAs($this->admin)->post(route('admin.expenses.store'), ['expense_category_id' => $cat->id, 'title' => 'Shop rent',
            'amount' => 15000, 'expense_date' => '2026-12-10'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($this->admin->id, Expense::first()->created_by);
        $this->post(route('admin.expenses.store'), ['expense_category_id' => $cat->id, 'title' => 'Bad', 'amount' => -5, 'expense_date' => '2026-12-10'])
            ->assertSessionHasErrors('amount');
        // A type in use cannot be deleted.
        $this->delete(route('admin.expense-categories.destroy', $cat));
        $this->assertNotNull($cat->fresh());

        $this->get(route('admin.expenses.index'))->assertOk()->assertSee('Shop rent');
        $res = $this->get(route('admin.reports.export', ['finance', 'expense-report', 'format' => 'csv']))->assertOk();
        $this->assertStringContainsString('Shop rent', $res->streamedContent());
    }
}
