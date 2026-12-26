<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\DashboardData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The dashboard's period filter and its figures, worked out by hand and against the Report Center. */
class DashboardPeriodTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Product $serum;
    private Product $cream;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::set('two_factor_enabled', '0');
        Setting::set('timezone', 'Asia/Dhaka');
        $this->admin = User::factory()->create(['role' => 'admin', 'created_at' => '2020-01-01']);
        // 16:00 in Dhaka on Saturday 12 December
        $this->travelTo(Carbon::parse('2026-12-12 10:00:00', 'UTC'));
        $cat = Category::forceCreate(['name' => 'Care', 'slug' => 'care', 'is_active' => true]);
        [$this->serum, $this->cream] = array_map(fn ($n) => Product::forceCreate(['category_id' => $cat->id, 'name' => $n, 'slug' => strtolower($n),
            'price' => 100, 'stock' => 500, 'is_active' => true, 'approval_status' => 'approved']), ['Serum', 'Cream']);
    }

    /** An order placed at a Dhaka time: items at 100 each, 10 off, 60 delivery, 5 tax. */
    private function order(string $dhaka, int $serum, int $cream = 0, array $attrs = []): Order
    {
        $items = ($serum + $cream) * 100;
        $o = Order::forceCreate($attrs + ['order_number' => 'ORD-' . uniqid(), 'status' => 'pending', 'subtotal' => $items, 'discount' => 10, 'shipping' => 60,
            'tax' => 5, 'total' => $items + 55, 'payment_method' => 'cod', 'payment_status' => 'pending', 'shipping_name' => 'Rina', 'shipping_phone' => '01711111111',
            'created_at' => Carbon::parse($dhaka, 'Asia/Dhaka')->utc()]);
        foreach ([[$this->serum, $serum], [$this->cream, $cream]] as [$p, $qty]) {
            if ($qty) {
                OrderItem::forceCreate(['order_id' => $o->id, 'product_id' => $p->id, 'product_name' => $p->name, 'price' => 100, 'quantity' => $qty, 'subtotal' => 100 * $qty]);
            }
        }

        return $o;
    }

    private function seedOrders(): void
    {
        $this->order('2026-12-12 00:00:00', 2, 1);                                  // first second of today
        $this->order('2026-12-12 15:00:00', 1, 0, ['payment_status' => 'paid']);
        $this->order('2026-12-12 15:30:00', 9, 0, ['status' => 'cancelled']);       // never a sale
        $this->order('2026-12-11 23:59:59', 0, 5);                                  // last second of yesterday, after 16:00
        $this->order('2026-12-11 10:00:00', 1);
        $this->order('2026-12-01 00:00:00', 4);                                     // first second of the month
        $this->order('2026-11-30 23:59:59', 7);                                     // last second of last month
        $this->order('2026-11-05 12:00:00', 3, 0, ['payment_status' => 'refunded']); // money given back: not a sale
        $this->order('2026-11-05 12:00:00', 2, 2, ['status' => 'delivered', 'payment_status' => 'paid']);
        $this->order('2026-10-31 20:00:00', 6);                                     // 31 October: a day November does not have
        // visits: 3 today (one ordered, one is the team's), 1 last month
        foreach ([['2026-12-12 00:00:00', 1, 0], ['2026-12-12 09:00:00', 0, 0], ['2026-12-12 09:00:00', 1, 1], ['2026-11-30 23:59:59', 0, 0]] as $i => [$at, $ordered, $team]) {
            \App\Models\VisitorSession::create(['visitor_key' => "visitor-$i", 'is_team' => $team, 'source' => $i ? 'Google' : 'Facebook', 'pages' => 1, 'reached_product' => 1,
                'reached_cart' => $ordered, 'reached_checkout' => $ordered, 'ordered' => $ordered, 'started_at' => Carbon::parse($at, 'Asia/Dhaka')->utc(), 'last_seen_at' => now()]);
        }
        $this->artisan('reports:rebuild', ['--all' => true])->assertSuccessful();
    }

    public function test_today_counts_the_shop_day_and_compares_up_to_the_same_time(): void
    {
        $this->seedOrders();
        $d = new DashboardData('today');
        $k = $d->kpis();
        $this->assertSame(2, $k['orders']['value']);
        $this->assertSame(4, $k['units']['value']);
        $this->assertEquals(355 + 155, $k['sales']['value']);
        $this->assertEquals(290 + 90, $k['revenue']['value']);
        $this->assertEquals(255, $k['aov']['value']);
        // yesterday until 16:00 has only the 10:00 order
        $this->assertSame(1, $k['orders']['before']);
        $this->assertEquals(155, $k['sales']['before']);
        $s = $d->series();
        $this->assertCount(24, $s['labels']);
        $this->assertEquals(355, $s['sales'][0]);
        $this->assertEquals(155, $s['sales'][15]);
        $this->assertEquals(0, $s['sales'][16]);
        $this->assertNull($s['sales'][17]);
        $this->assertNull($s['sales_before'][17]); // the comparison stops at the same hour
        $this->assertEquals(['amount' => 155, 'orders' => 1], $d->money()['received']);
        $this->assertEquals(['amount' => 355, 'orders' => 1], $d->money()['to_collect']);
        $this->assertEquals(['amount' => 955, 'orders' => 1], $d->money()['lost']);
    }

    public function test_months_are_calendar_months_compared_with_the_month_before(): void
    {
        $this->seedOrders();
        $this_ = new DashboardData('this_month');
        $this->assertSame(['from' => '2026-12-01', 'to' => '2026-12-12'], $this_->dates());
        $this->assertSame('2026-11-01', $this_->prevFrom->toDateString());
        $this->assertSame('2026-11-12 16:00:00', $this_->prevTo->format('Y-m-d H:i:s'));
        $this->assertSame(5, $this_->kpis()['orders']['value']);
        $this->assertSame(1, $this_->kpis()['orders']['before']);

        $last = new DashboardData('last_month');
        $this->assertSame(['from' => '2026-11-01', 'to' => '2026-11-30'], $last->dates());
        $this->assertSame(['2026-10-01', '2026-10-31 23:59:59'], [$last->prevFrom->toDateString(), $last->prevTo->format('Y-m-d H:i:s')]);
        $k = $last->kpis();
        $this->assertSame([2, 1], [$k['orders']['value'], $k['orders']['before']]);
        $this->assertSame(11, $k['units']['value']);
        // the 31st of October is still in the picture
        $s = $last->series();
        $this->assertSame('31 Oct', end($s['labels']));
        $this->assertNull(end($s['sales']));
        $this->assertEquals(655, end($s['sales_before']));
    }

    public function test_visits_categories_and_the_shop_figures(): void
    {
        $this->seedOrders();
        $t = (new DashboardData('today'))->traffic();
        $this->assertSame(['visits' => 2, 'product' => 2, 'cart' => 1, 'checkout' => 1, 'ordered' => 1], $t['funnel']);
        $this->assertEquals(50, $t['conversion']['value']);
        $this->assertSame(1, (new DashboardData('last_month'))->traffic()['visits']['value']);

        $cat = (new DashboardData('this_month'))->categories();
        $this->assertSame(['Care'], $cat->pluck('name')->all());
        $this->assertEquals([14, 1400, 100], [$cat[0]->units, $cat[0]->revenue, $cat[0]->share]);

        $this->serum->forceFill(['stock' => 0])->saveQuietly();
        Product::forceCreate(['category_id' => $this->serum->category_id, 'name' => 'Draft', 'slug' => 'draft', 'price' => 100, 'sale_price' => 80, 'stock' => 3, 'is_active' => false, 'approval_status' => 'pending']);
        $s = (new DashboardData('this_month'))->store();
        $this->assertEquals([3, 2, 1, 1, 0, 2], [$s['total'], $s['live'], $s['pending'], $s['out'], $s['low'], $s['sold']]);
        $this->assertEquals([503, 500 * 100 + 3 * 80], [$s['units'], $s['value']]);
    }

    public function test_top_products_count_units_and_orders(): void
    {
        $this->seedOrders();
        $d = new DashboardData('this_month');
        $rows = $d->topProducts('units');
        $this->assertSame(['Serum', 'Cream'], $rows->pluck('name')->all());
        $this->assertEquals([8, 6], $rows->pluck('units')->all());
        $this->assertEquals([4, 2], $rows->pluck('orders')->all());
        $this->assertEquals([800, 600], $rows->pluck('revenue')->all());
    }

    public static function periods(): array
    {
        return [['today'], ['7d'], ['30d'], ['90d'], ['this_month'], ['last_month'], ['custom', '2026-11-05', '2026-12-11'], ['custom', '2025-11-20', '2026-12-12']];
    }

    #[DataProvider('periods')]
    public function test_every_part_agrees_with_every_other_and_with_the_reports(string $range, ?string $from = null, ?string $to = null): void
    {
        $this->seedOrders();
        $res = $this->actingAs($this->admin)->get(route('admin.dashboard', array_filter(compact('range', 'from', 'to'))))->assertOk();
        $d = $res->viewData('data');
        $k = $res->viewData('kpis');
        $s = $res->viewData('series');
        foreach (['sales', 'revenue', 'orders', 'units'] as $m) {
            $this->assertEquals($k[$m]['value'], array_sum($s[$m]), "$range $m chart");
            $this->assertEquals($k[$m]['before'], array_sum($s[$m . '_before']), "$range $m chart before");
            $this->assertCount(count($s['labels']), $s[$m]);
            $this->assertCount(count($s['labels']), $s[$m . '_before']);
        }
        $p = $res->viewData('period');
        $this->assertEquals($k['sales']['value'], $p['received']['amount'] + $p['to_collect']['amount']);
        $this->assertSame(array_sum($res->viewData('pipeline')), $k['orders']['value'] + $p['lost']['orders']);
        $this->assertEquals($k['units']['value'], $res->viewData('top')['units']->sum('units'));

        $daily = $this->get(route('admin.reports.show', ['sales', 'daily-sales'] + $d->dates()))->assertOk()->viewData('kpis');
        $this->assertEquals($daily['net']['value'], $k['sales']['value']);
        $this->assertEquals($daily['orders']['value'], $k['orders']['value']);
        $this->assertEquals($daily['items']['value'], $k['units']['value']);
        $traffic = $res->viewData('traffic');
        $this->assertEquals($traffic['visits']['value'], array_sum($s['visits']));
        $this->assertEquals($traffic['visits']['before'], array_sum($s['visits_before']));
        $conv = $this->get(route('admin.reports.show', ['website', 'conversion-rate'] + $d->dates()))->assertOk()->viewData('kpis');
        $this->assertEquals([$conv['sessions']['value'], $conv['conv_rate']['value']], [$traffic['visits']['value'], $traffic['conversion']['value']]);
        $cats = $this->get(route('admin.reports.show', ['sales', 'sales-by-category'] + $d->dates()))->assertOk()->viewData('kpis');
        $this->assertEquals($cats['revenue']['value'], $res->viewData('categories')->sum('revenue'));
        $stock = $this->get(route('admin.reports.show', ['inventory', 'current-stock']))->assertOk()->viewData('kpis');
        $this->assertEquals($stock['units']['value'], $res->viewData('store')['units']);
        $pl = $this->get(route('admin.reports.show', ['sales', 'profit-loss'] + $d->dates()))->assertOk()->viewData('kpis');
        $this->assertEquals($pl['revenue']['value'], $k['revenue']['value']);
        $best = $this->get(route('admin.reports.show', ['products', 'best-selling'] + $d->dates()))->assertOk()->viewData('kpis');
        $this->assertEquals($best['qty']['value'], $k['units']['value']);
    }

    public function test_recent_orders_follow_the_period_and_bad_dates_are_harmless(): void
    {
        $this->seedOrders();
        $this->actingAs($this->admin);
        $this->assertCount(3, $this->getJson(route('admin.dashboard.orders', ['range' => 'last_month']))->assertOk()->json('ids'));
        $this->getJson(route('admin.dashboard.orders', ['range' => 'today']))->assertOk()->assertJsonPath('counts.pending', 2);

        foreach ([['range' => 'nonsense'], ['range' => ['x']], ['range' => 'custom'], ['range' => 'custom', 'from' => '2026-02-31'], ['range' => 'custom', 'from' => ['a'], 'to' => 'b'], ['days' => 'x']] as $q) {
            $this->assertSame('30d', $this->get(route('admin.dashboard', $q))->assertOk()->viewData('data')->range);
        }
        // reversed dates are swapped, the future is cut off
        $d = new DashboardData('custom', '2027-03-01', '2026-12-10');
        $this->assertSame(['from' => '2026-12-10', 'to' => '2026-12-12'], $d->dates());
        $this->assertSame('2026-12-12', (new DashboardData('custom', '2027-01-01', '2027-02-01'))->dates()['from']);
    }

    public function test_empty_shop_shows_zeros(): void
    {
        foreach (array_keys(DashboardData::RANGES) as $r) {
            $this->actingAs($this->admin)->get(route('admin.dashboard', ['range' => $r, 'from' => '2026-01-01', 'to' => '2026-12-01']))->assertOk()->assertSee('Nothing sold in this period.');
        }
    }
}
