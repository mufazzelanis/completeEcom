<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\DeletedOrder;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\OrderTrash;
use App\Support\Access\Access;
use App\Support\Access\PermissionSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Cancelled order ⇒ failed payment; deleting orders to the trash and back. */
class OrderCancelAndTrashTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::set('two_factor_enabled', '0');
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    private function order(array $attrs = [], ?string $paymentStatus = 'pending_verification', int $stock = 10, int $qty = 2): Order
    {
        $cat = Category::forceCreate(['name' => 'Care', 'slug' => 'care-' . uniqid(), 'is_active' => true]);
        $p = Product::forceCreate(['category_id' => $cat->id, 'name' => 'Serum', 'slug' => 'serum-' . uniqid(),
            'price' => 300, 'stock' => $stock - $qty, 'is_active' => true, 'approval_status' => 'approved']);
        $order = Order::forceCreate($attrs + ['order_number' => 'ORD-' . strtoupper(uniqid()), 'status' => 'pending', 'subtotal' => 300 * $qty,
            'discount' => 0, 'shipping' => 0, 'tax' => 0, 'total' => 300 * $qty, 'payment_method' => 'bkash', 'payment_status' => 'pending',
            'shipping_name' => 'রিনা', 'shipping_phone' => '01711111111']);
        OrderItem::forceCreate(['order_id' => $order->id, 'product_id' => $p->id, 'product_name' => $p->name,
            'price' => 300, 'quantity' => $qty, 'subtotal' => 300 * $qty]);
        if ($paymentStatus) {
            $pay = Payment::create(['order_id' => $order->id, 'payment_method_slug' => 'bkash', 'payment_method_name' => 'bKash',
                'amount' => 600, 'status' => $paymentStatus, 'transaction_id' => 'TRX' . uniqid()]);
            $order->forceFill(['payment_id' => $pay->id])->saveQuietly();
        }

        return $order->fresh();
    }

    private function stock(Order|int $order): int
    {
        $id = $order instanceof Order ? $order->id : $order;

        return (int) Product::find(OrderItem::where('order_id', $id)->value('product_id'))->stock;
    }

    private function setStatus(Order $order, string $status)
    {
        return $this->actingAs($this->admin)->patchJson(route('admin.orders.status', $order), ['status' => $status])->assertOk();
    }

    public function test_cancel_fails_the_payment_and_reopening_restores_it(): void
    {
        $order = $this->order();
        $this->setStatus($order, 'cancelled')->assertJson(['payment_status' => 'failed']);
        $this->assertSame('failed', $order->fresh()->payment_status);
        $this->assertSame('failed', $order->fresh()->payment->status);

        $this->setStatus($order, 'processing')->assertJson(['payment_status' => 'pending']);
        $order->refresh();
        $this->assertSame('pending', $order->payment_status);
        $this->assertNull($order->payment_before_cancel);
        $this->assertSame('pending_verification', $order->payment->fresh()->status);
    }

    public function test_paid_order_keeps_its_payment_and_is_listed_as_refund_due(): void
    {
        $paid = $this->order(['payment_status' => 'paid'], 'completed');
        $other = $this->order();
        $this->setStatus($paid, 'cancelled')->assertJson(['payment_status' => 'paid']);
        $this->setStatus($other, 'cancelled');
        $this->assertSame('completed', $paid->fresh()->payment->status);

        $this->actingAs($this->admin)->get(route('admin.orders.index', ['refund' => 'due']))->assertOk()
            ->assertSee($paid->order_number)->assertDontSee($other->order_number);
    }

    public function test_every_way_of_cancelling_fails_the_payment(): void
    {
        $customer = User::factory()->create();
        $own = $this->order(['user_id' => $customer->id]);
        $this->actingAs($customer)->post(route('orders.cancel', $own));
        $this->assertSame(['cancelled', 'failed'], [$own->fresh()->status, $own->fresh()->payment_status]);

        $a = $this->order();
        $b = $this->order(['payment_status' => 'paid'], 'completed');
        $this->actingAs($this->admin)->postJson(route('admin.orders.bulk-status'), ['ids' => [$a->id, $b->id], 'status' => 'cancelled'])
            ->assertOk()->assertJson(['payments' => [$a->id => 'failed', $b->id => 'paid']]);

        $this->assertSame('failed', $this->order(['status' => 'cancelled'], null)->payment_status); // created cancelled
    }

    public function test_payment_verified_in_another_tab_is_not_overwritten(): void
    {
        $order = $this->order();           // this copy still says "pending"
        Order::whereKey($order->id)->update(['payment_status' => 'paid']);
        Payment::where('order_id', $order->id)->update(['status' => 'completed']);
        $order->update(['status' => 'cancelled']);
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame('completed', $order->fresh()->payment->status);
    }

    public function test_a_payment_status_set_by_hand_survives_reopening_and_the_setting_turns_it_off(): void
    {
        $order = $this->order();
        $this->setStatus($order, 'cancelled');
        $this->actingAs($this->admin)->putJson(route('admin.orders.update', $order), ['payment_status' => 'paid'])->assertOk();
        $this->setStatus($order, 'processing');
        $this->assertSame('paid', $order->fresh()->payment_status);

        Setting::set('cancel_fails_payment', '0');
        $off = $this->order();
        $this->setStatus($off, 'cancelled');
        $this->assertSame('pending', $off->fresh()->payment_status);
    }

    public function test_command_fixes_old_cancelled_orders_only_with_apply(): void
    {
        $order = $this->order();
        Order::whereKey($order->id)->update(['status' => 'cancelled']); // the old behaviour
        $this->artisan('orders:fail-cancelled-payments')->assertSuccessful();
        $this->assertSame('pending', $order->fresh()->payment_status);
        $this->artisan('orders:fail-cancelled-payments --apply')->assertSuccessful();
        $this->assertSame('failed', $order->fresh()->payment_status);
    }

    public function test_delete_and_restore_bring_back_every_row(): void
    {
        $order = $this->order(['user_id' => User::factory()->create()->id]);
        $item = $order->items()->first();
        DB::table('order_remarks')->insert(['order_id' => $order->id, 'user_id' => $this->admin->id, 'body' => 'কল করা হয়েছে', 'created_at' => now(), 'updated_at' => now()]);
        $ticket = DB::table('support_tickets')->insertGetId($this->ticket($order));

        $rows = fn () => collect(OrderTrash::CHILDREN)->map(fn ($c, $t) => $c[1] === 'orders' ? DB::table($t)->where('order_id', $order->id)->orderBy('id')->get()->all() : [])->all();
        $before = $rows();
        $row = (array) DB::table('orders')->find($order->id);

        $this->actingAs($this->admin)->deleteJson(route('admin.orders.destroy', $order), ['reason' => 'Test order'])->assertOk();
        $this->assertNull(Order::find($order->id));
        $this->assertSame(0, OrderItem::where('order_id', $order->id)->count());
        $this->assertSame(10, (int) Product::find($item->product_id)->stock);           // given back
        $this->assertNull(DB::table('support_tickets')->where('id', $ticket)->value('order_id')); // used to be a 500
        $entry = DeletedOrder::sole();
        $this->assertSame(['Test order', true, $this->admin->id], [$entry->reason, $entry->stock_returned, $entry->deleted_by]);
        $this->actingAs($this->admin)->get(route('admin.orders.trash'))->assertOk()->assertSee($order->order_number)->assertSee('রিনা');

        $this->actingAs($this->admin)->post(route('admin.orders.trash.restore'), ['ids' => [$entry->id]])->assertSessionHas('success');
        $this->assertEquals($before, $rows());
        $after = (array) DB::table('orders')->find($order->id);
        unset($row['updated_at'], $after['updated_at']);
        $this->assertEquals($row, $after);
        $this->assertSame(8, $this->stock($order));                                      // taken again
        $this->assertSame($order->id, (int) DB::table('support_tickets')->where('id', $ticket)->value('order_id'));
        $this->assertSame(0, DeletedOrder::count());
    }

    private function ticket(Order $order): array
    {
        $row = ['order_id' => $order->id];
        foreach (Schema::getColumns('support_tickets') as $c) {
            if (! $c['nullable'] && $c['default'] === null && ! $c['auto_increment'] && ! isset($row[$c['name']])) {
                $row[$c['name']] = match (true) {
                    str_ends_with($c['name'], 'user_id') => $order->user_id,
                    str_contains($c['type'], 'int') => 1,
                    str_contains($c['type'], 'enum') => explode("'", $c['type'])[1],
                    default => 'x' . uniqid(),
                };
            }
        }

        return $row;
    }

    public function test_stock_rules_per_status(): void
    {
        foreach ([['shipped', false, 8], ['delivered', true, 10], ['cancelled', true, 8]] as [$status, $ask, $expected]) {
            $order = $this->order(['status' => $status]);
            $pid = $order->items()->value('product_id');
            $this->actingAs($this->admin)->deleteJson(route('admin.orders.destroy', $order), ['return_stock' => $ask])->assertOk();
            $this->assertSame($expected, (int) Product::find($pid)->stock, $status);
        }
    }

    public function test_restore_works_after_the_customer_and_product_are_gone(): void
    {
        $customer = User::factory()->create();
        $order = $this->order(['user_id' => $customer->id], null);
        $this->actingAs($this->admin);
        $entry = OrderTrash::delete($order);
        DB::table('users')->where('id', $customer->id)->delete();
        $restored = OrderTrash::restore($entry);
        $this->assertNull($restored->user_id);
        $this->assertSame(1, $restored->items()->count());
    }

    public function test_bulk_delete_reports_what_it_kept_and_purge_needs_the_word(): void
    {
        $a = $this->order();
        $b = $this->order();
        $user = User::factory()->create();
        DB::table('returns')->insert(array_intersect_key(['order_id' => $b->id, 'user_id' => $user->id, 'return_number' => 'R1', 'reason' => 'other', 'type' => 'refund',
            'status' => 'approved', 'created_at' => now(), 'updated_at' => now()], array_flip(Schema::getColumnListing('returns'))));

        $this->actingAs($this->admin)->postJson(route('admin.orders.bulk-delete'), ['ids' => [$a->id, $b->id]])
            ->assertOk()->assertJson(['deleted' => [$a->id]])->assertJsonCount(1, 'skipped');
        $this->assertNotNull(Order::find($b->id));

        $id = DeletedOrder::sole()->id;
        $this->actingAs($this->admin)->delete(route('admin.orders.trash.purge'), ['ids' => [$id]])->assertSessionHasErrors('confirm');
        $this->assertSame(1, DeletedOrder::count());
        $this->actingAs($this->admin)->delete(route('admin.orders.trash.purge'), ['ids' => [$id], 'confirm' => 'DELETE'])->assertSessionHasNoErrors();
        $this->assertSame(0, DeletedOrder::count());
    }

    public function test_only_people_with_the_permission_can_delete_restore_or_purge(): void
    {
        PermissionSync::run();
        PermissionSync::defaults();
        Access::flush();
        $manager = User::factory()->create(['role' => 'manager']);
        $order = $this->order();

        $this->actingAs($manager)->deleteJson(route('admin.orders.destroy', $order))->assertForbidden();
        $this->actingAs($manager)->get(route('admin.orders.trash'))->assertForbidden();
        $this->actingAs($manager)->get(route('admin.orders.show', $order))->assertOk()->assertDontSee('orderDelete(', false);
        $this->actingAs($this->admin)->get(route('admin.orders.show', $order))->assertOk()->assertSee('orderDelete(', false);

        $entry = OrderTrash::delete($order);
        $this->actingAs($manager)->postJson(route('admin.orders.trash.restore'), ['ids' => [$entry->id]])->assertForbidden();
        $this->actingAs($manager)->deleteJson(route('admin.orders.trash.purge'), ['ids' => [$entry->id], 'confirm' => 'DELETE'])->assertForbidden();
        $this->assertSame(1, DeletedOrder::count());
    }

    /** A new table that references orders must be added to OrderTrash, or its rows would be lost. */
    public function test_every_table_that_references_an_order_is_handled(): void
    {
        $owned = array_merge(['orders'], array_keys(OrderTrash::CHILDREN));
        foreach (Schema::getTables() as $t) {
            if ($t['schema'] !== DB::getDatabaseName()) {
                continue;
            }
            foreach (Schema::getForeignKeys($t['name']) as $fk) {
                if ($fk['foreign_table'] === 'orders') {
                    $this->assertTrue(in_array($t['name'], OrderTrash::LINKS, true) || isset(OrderTrash::CHILDREN[$t['name']]), "{$t['name']} → orders");
                } elseif (in_array($fk['foreign_table'], $owned, true)) {
                    $this->assertContains($t['name'], $owned, "{$t['name']} → {$fk['foreign_table']}");
                }
            }
        }
    }
}
