<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Coupon;
use App\Models\FlashSale;
use App\Models\FlashSaleProduct;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Cancel / refund / un-cancel give back and take again exactly what the order held. */
class OrderLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::set('two_factor_enabled', '0');
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    private function product(int $stock = 10): Product
    {
        $cat = Category::forceCreate(['name' => 'Care', 'slug' => 'care-' . uniqid(), 'is_active' => true]);

        return Product::forceCreate(['category_id' => $cat->id, 'name' => 'Serum', 'slug' => 'serum-' . uniqid(),
            'price' => 300, 'stock' => $stock, 'is_active' => true, 'approval_status' => 'approved']);
    }

    private function order(Product $p, int $qty, array $attrs = []): Order
    {
        $p->decrement('stock', $qty); // what checkout took
        $order = Order::forceCreate($attrs + ['order_number' => 'ORD-' . uniqid(), 'status' => 'pending', 'subtotal' => 300 * $qty,
            'discount' => 0, 'shipping' => 0, 'tax' => 0, 'total' => 300 * $qty, 'payment_method' => 'cod', 'payment_status' => 'pending',
            'shipping_name' => 'Rina', 'shipping_phone' => '01711111111']);
        OrderItem::forceCreate(['order_id' => $order->id, 'product_id' => $p->id, 'product_name' => $p->name,
            'price' => 300, 'quantity' => $qty, 'subtotal' => 300 * $qty]);

        return $order;
    }

    private function setStatus(Order $order, string $status): void
    {
        $this->actingAs($this->admin)->patch(route('admin.orders.status', $order), ['status' => $status])->assertSessionHasNoErrors();
    }

    public function test_cancel_then_reopen_then_cancel_keeps_stock_exact(): void
    {
        $p = $this->product(10);
        $order = $this->order($p, 3);
        $this->assertSame(7, $p->fresh()->stock);

        $this->setStatus($order, 'cancelled');
        $this->assertSame(10, $p->fresh()->stock);

        $this->setStatus($order, 'processing');   // admin re-opens it
        $this->assertSame(7, $p->fresh()->stock);
        $this->assertNull($order->fresh()->inventory_released_at);

        $this->setStatus($order, 'cancelled');
        $this->setStatus($order, 'refunded');      // cancelled → refunded gives nothing twice
        $this->assertSame(10, $p->fresh()->stock);
    }

    public function test_cancel_returns_points_coupon_and_flash_units(): void
    {
        $customer = User::factory()->create(['points_balance' => 0]);
        $p = $this->product(10);
        $coupon = Coupon::forceCreate(['code' => 'EID10', 'type' => 'fixed', 'value' => 10, 'used_count' => 1, 'is_active' => true]);
        $sale = FlashSale::forceCreate(['name' => 'Flash', 'slug' => 'flash-' . uniqid(), 'starts_at' => now()->subDay(), 'ends_at' => now()->addDay(), 'is_active' => true]);
        $fsp = FlashSaleProduct::forceCreate(['flash_sale_id' => $sale->id, 'product_id' => $p->id, 'discount_type' => 'percentage',
            'discount_value' => 10, 'stock_limit' => 20, 'sold_count' => 2]);

        $order = $this->order($p, 2, ['user_id' => $customer->id, 'coupon_code' => 'EID10', 'points_redeemed' => 50, 'points_discount_value' => 50]);
        $order->items()->update(['flash_sale_product_id' => $fsp->id, 'flash_units' => 2]);

        $this->setStatus($order, 'cancelled');

        $this->assertSame(50, $customer->fresh()->points_balance);
        $this->assertSame(0, $coupon->fresh()->used_count);
        $this->assertSame(0, $fsp->fresh()->sold_count);

        // re-opening spends the points and the coupon use again
        $this->setStatus($order, 'pending');
        $this->assertSame(0, $customer->fresh()->points_balance);
        $this->assertSame(1, $coupon->fresh()->used_count);
    }

    public function test_points_earned_for_a_paid_order_are_taken_back_on_refund(): void
    {
        Setting::set('purchase.reward_points', 5);
        $customer = User::factory()->create(['points_balance' => 0]);
        $order = $this->order($this->product(), 1, ['user_id' => $customer->id]);
        $order->update(['payment_status' => 'paid']);
        $this->assertSame(5, $customer->fresh()->points_balance);

        $this->setStatus($order, 'refunded');
        $this->assertSame(0, $customer->fresh()->points_balance);
        $this->assertNull($order->fresh()->points_awarded_at);
    }

    public function test_an_approved_return_is_not_restocked_twice_on_refund(): void
    {
        $p = $this->product(10);
        $order = $this->order($p, 3);
        $order->update(['status' => 'delivered']);
        $return = \App\Models\ProductReturn::forceCreate(['order_id' => $order->id, 'user_id' => User::factory()->create()->id, 'return_number' => 'RET-1', 'status' => 'approved', 'reason' => 'x']);
        \App\Models\ReturnItem::forceCreate(['return_id' => $return->id, 'product_id' => $p->id, 'order_item_id' => $order->items()->value('id'),
            'product_name' => $p->name, 'quantity_requested' => 1, 'quantity_approved' => 1]);
        $p->increment('stock', 1); // what the return approval put back

        $this->setStatus($order, 'refunded');
        $this->assertSame(10, $p->fresh()->stock);
    }

    public function test_a_phone_order_entered_as_cancelled_takes_no_stock(): void
    {
        $p = $this->product(5);
        $this->actingAs($this->admin)->post(route('admin.orders.store'), [
            'shipping_name' => 'Rina', 'shipping_phone' => '01711111111', 'product_id' => [$p->id], 'quantity' => [2], 'price' => [300],
            'payment_method' => 'cod', 'payment_status' => 'pending', 'status' => 'cancelled',
        ])->assertSessionHasNoErrors();
        $this->assertSame(5, $p->fresh()->stock);

        $order = Order::latest('id')->first();
        $this->setStatus($order, 'pending');
        $this->assertSame(3, $p->fresh()->stock);
    }

    public function test_a_phone_order_checks_the_same_product_on_two_lines_together(): void
    {
        $p = $this->product(3);
        $this->actingAs($this->admin)->post(route('admin.orders.store'), [
            'shipping_name' => 'Rina', 'shipping_phone' => '01711111111', 'product_id' => [$p->id, $p->id], 'quantity' => [2, 2], 'price' => [300, 300],
            'payment_method' => 'cod', 'payment_status' => 'pending', 'status' => 'pending',
        ])->assertSessionHasErrors();
        $this->assertSame(3, $p->fresh()->stock);
    }
}
