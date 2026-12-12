<?php

namespace Tests\Feature;

use App\Models\Banner;
use App\Models\Coupon;
use App\Models\Crm\CrmContact;
use App\Models\Crm\CrmLead;
use App\Models\Crm\CrmTask;
use App\Models\EmailCampaign;
use App\Models\Order;
use App\Models\PromoCodeBatch;
use App\Models\SalesReport;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Admin-typed times and "today" windows follow the shop clock (Asia/Dhaka, UTC+6); storage stays UTC. */
class SiteTimezoneTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::set('two_factor_enabled', '0');
        Setting::set('timezone', 'Asia/Dhaka');
        $this->admin = User::factory()->create(['role' => 'admin']);
        // 2026-12-12 10:00 UTC = 16:00 in Dhaka.
        $this->travelTo(Carbon::parse('2026-12-12 10:00:00', 'UTC'));
    }

    private function utc($value): string
    {
        return Carbon::parse($value)->utc()->format('Y-m-d H:i:s');
    }

    public function test_banner_schedule_is_read_as_dhaka_time_and_shown_back_the_same(): void
    {
        $this->actingAs($this->admin)->post(route('admin.banners.store'), [
            'title' => 'Winter', 'position' => 'hero', 'is_active' => 1,
            'starts_at' => '2026-12-20T14:00', 'ends_at' => '2026-12-21T09:30',
        ])->assertSessionHasNoErrors();

        $banner = Banner::latest('id')->first();
        $this->assertSame('2026-12-20 08:00:00', $this->utc($banner->starts_at));
        $this->assertSame('2026-12-21 03:30:00', $this->utc($banner->ends_at));

        $this->get(route('admin.banners.edit', $banner))->assertOk()
            ->assertSee('value="2026-12-20T14:00"', false)->assertSee('value="2026-12-21T09:30"', false);
        $this->get(route('admin.banners.index'))->assertOk();
    }

    public function test_email_campaign_schedule_is_dhaka_time_and_must_be_in_the_future(): void
    {
        $payload = ['name' => 'Eid', 'subject' => 'Eid offer', 'content' => 'Hi', 'recipient_type' => 'all'];

        // 15:00 Dhaka is 09:00 UTC — an hour ago. The old after:now check read "15:00" as UTC and let it through.
        $this->actingAs($this->admin)->post(route('admin.email-campaigns.store'), $payload + ['scheduled_at' => '2026-12-12T15:00'])
            ->assertSessionHasErrors('scheduled_at');
        $this->assertSame(0, EmailCampaign::count());

        $this->post(route('admin.email-campaigns.store'), $payload + ['scheduled_at' => '2026-12-12T18:30'])->assertSessionHasNoErrors();
        $campaign = EmailCampaign::first();
        $this->assertSame('scheduled', $campaign->status);
        $this->assertSame('2026-12-12 12:30:00', $this->utc($campaign->scheduled_at));

        $this->get(route('admin.email-campaigns.edit', $campaign))->assertOk()->assertSee('value="2026-12-12T18:30"', false);
        $this->get(route('admin.email-campaigns.show', $campaign))->assertOk()->assertSee('Dec 12, 2026 18:30');
        $this->get(route('admin.email-campaigns.index'))->assertOk()->assertSee('Dec 12, 2026 18:30');

        // Saved without a time → draft.
        $this->put(route('admin.email-campaigns.update', $campaign), $payload + ['scheduled_at' => ''])->assertSessionHasNoErrors();
        $this->assertSame('draft', $campaign->fresh()->status);
        $this->assertNull($campaign->fresh()->scheduled_at);
    }

    public function test_coupon_and_promo_expiry_is_the_end_of_the_dhaka_day(): void
    {
        $this->actingAs($this->admin)->post(route('admin.coupons.store'), [
            'code' => 'WINTER', 'type' => 'fixed', 'value' => 50, 'expires_at' => '2026-12-20', 'is_active' => 1,
        ])->assertSessionHasNoErrors();

        $coupon = Coupon::where('code', 'WINTER')->first();
        $this->assertSame('2026-12-20 17:59:59', $this->utc($coupon->expires_at));
        $this->get(route('admin.coupons.edit', $coupon))->assertOk()->assertSee('value="2026-12-20"', false);
        $this->get(route('admin.coupons.index'))->assertOk()->assertSee('Dec 20, 2026');

        // Still valid at 23:00 Dhaka on the 20th, expired at 00:00:30 on the 21st.
        $this->travelTo(Carbon::parse('2026-12-20 23:00', 'Asia/Dhaka'));
        $this->assertTrue($coupon->fresh()->isValid());
        $this->travelTo(Carbon::parse('2026-12-21 00:00:30', 'Asia/Dhaka'));
        $this->assertFalse($coupon->fresh()->isValid());

        // "after:today" uses Dhaka's date: at 02:00 Dhaka on the 13th (20:00 UTC on the 12th) the 13th is today, so it's refused.
        $this->travelTo(Carbon::parse('2026-12-13 02:00', 'Asia/Dhaka'));
        $this->post(route('admin.coupons.store'), ['code' => 'LATE', 'type' => 'fixed', 'value' => 5, 'expires_at' => '2026-12-13'])
            ->assertSessionHasErrors('expires_at');

        $this->post(route('admin.promo-codes.store'), [
            'name' => 'Batch', 'discount_type' => 'fixed', 'discount_value' => 20, 'expires_at' => '2026-12-25', 'generate_count' => 2,
        ])->assertSessionHasNoErrors();
        $batch = PromoCodeBatch::first();
        $this->assertSame('2026-12-25 17:59:59', $this->utc($batch->expires_at));
        $this->get(route('admin.promo-codes.index'))->assertOk()->assertSee('Dec 25, 2026');
        $this->get(route('admin.promo-codes.show', $batch))->assertOk()->assertSee('Dec 25, 2026');
    }

    public function test_crm_task_due_time_is_dhaka_time_and_today_covers_the_dhaka_day(): void
    {
        $contact = CrmContact::forceCreate(['name' => 'Rina', 'phone' => '01711111111']);

        $this->actingAs($this->admin)->post(route('admin.crm.tasks.store'), [
            'title' => 'Call Rina', 'type' => 'call', 'priority' => 'normal', 'due_at' => '2026-12-12T23:00', 'contact_id' => $contact->id,
        ])->assertSessionHasNoErrors();

        $task = CrmTask::first();
        $this->assertSame('2026-12-12 17:00:00', $this->utc($task->due_at)); // 23:00 Dhaka — still "today" on the shop clock
        // A task at 01:00 Dhaka tomorrow is 19:00 UTC today — UTC would wrongly call it "today".
        CrmTask::forceCreate(['title' => 'Tomorrow', 'type' => 'call', 'priority' => 'normal', 'status' => 'open',
            'due_at' => Carbon::parse('2026-12-13 01:00', 'Asia/Dhaka')->utc()]);

        $res = $this->get(route('admin.crm.tasks.index', ['view' => 'today']))->assertOk()->assertSee('12 Dec, 11:00 PM');
        $this->assertSame(1, $res->viewData('counts')['today']);
        $this->assertSame(1, $res->viewData('tasks')->total());
        $this->assertSame(1, $this->get(route('admin.crm.dashboard'))->assertOk()->viewData('kpis')['tasks_today']);

        // The follow-up on a logged call: Dhaka time, and it must be in the future on the Dhaka clock.
        $this->post(route('admin.crm.contacts.activities.store', $contact), ['type' => 'call', 'body' => 'Spoke', 'follow_up_at' => '2026-12-12T15:30'])
            ->assertSessionHasErrors('follow_up_at');
        $this->post(route('admin.crm.contacts.activities.store', $contact), ['type' => 'call', 'body' => 'Spoke', 'follow_up_at' => '2026-12-14T10:00'])
            ->assertSessionHasNoErrors();
        $this->assertSame('2026-12-14 04:00:00', $this->utc(CrmTask::where('title', 'like', 'Follow up%')->first()->due_at));

        $this->get(route('admin.crm.contacts.show', $contact))->assertOk()->assertSee('min="2026-12-12T16:00"', false);
        $lead = CrmLead::forceCreate(['name' => 'Lead', 'stage' => 'new', 'source' => 'manual', 'value' => 0]);
        CrmTask::forceCreate(['title' => 'Lead task', 'type' => 'call', 'priority' => 'normal', 'status' => 'open', 'lead_id' => $lead->id,
            'due_at' => Carbon::parse('2026-12-12 20:00', 'UTC')]);
        $this->get(route('admin.crm.leads.show', $lead))->assertOk()->assertSee('13 Dec');
        $this->get(route('admin.crm.analytics'))->assertOk();
    }

    private function order(string $utcCreatedAt, float $total = 500): Order
    {
        $order = Order::forceCreate(['order_number' => 'ORD-' . uniqid(), 'status' => 'pending', 'subtotal' => $total,
            'discount' => 0, 'shipping' => 0, 'tax' => 0, 'total' => $total, 'payment_method' => 'cod', 'payment_status' => 'pending',
            'shipping_name' => 'Rina', 'shipping_phone' => '01711111111']);
        $order->forceFill(['created_at' => Carbon::parse($utcCreatedAt, 'UTC')])->saveQuietly();

        return $order;
    }

    public function test_report_today_and_day_buckets_follow_the_dhaka_day(): void
    {
        // Now is 2026-12-12 10:00 UTC. 20:00 UTC on the 11th = 02:00 Dhaka on the 12th → today.
        $this->order('2026-12-11 20:00:00', 500);
        // 17:00 UTC on the 11th = 23:00 Dhaka on the 11th → yesterday.
        $this->order('2026-12-11 17:00:00', 300);

        $res = $this->actingAs($this->admin)->get(route('admin.reports.index'))->assertOk();
        $this->assertEquals(500, $res->viewData('todayRevenue'));
        $days = $res->viewData('last30')->pluck('revenue', 'date')->map(fn ($v) => (float) $v)->all();
        $this->assertSame(['2026-12-11' => 300.0, '2026-12-12' => 500.0], $days);

        // A date-range filter for the 12th (Dhaka) only picks the 02:00 order.
        $sales = $this->get(route('admin.reports.sales', ['from' => '2026-12-12', 'to' => '2026-12-12']))->assertOk()
            ->assertSee('value="2026-12-12"', false);
        $this->assertEquals(500, $sales->viewData('summary')->total_revenue);
        $this->assertSame(['2026-12-12'], $sales->viewData('salesTrend')->pluck('period')->all());

        // The persisted daily snapshot buckets by the Dhaka date too.
        SalesReport::query()->delete();
        $this->artisan('sales-report:rebuild', ['--from' => '2026-12-11', '--to' => '2026-12-12'])->assertSuccessful();
        $this->assertEquals(500, SalesReport::whereDate('report_date', '2026-12-12')->value('total_revenue'));
        $this->assertEquals(300, SalesReport::whereDate('report_date', '2026-12-11')->value('total_revenue'));

        // Admin dashboard "today" card agrees.
        $this->assertSame(1, $this->get(route('admin.dashboard'))->assertOk()->viewData('stats')['today_orders']);
    }

    public function test_date_filtered_admin_and_seller_pages_render(): void
    {
        $range = ['from' => '2026-12-01', 'to' => '2026-12-12'];
        $this->order('2026-12-11 20:00:00');
        $this->actingAs($this->admin);
        foreach (['sales', 'revenue', 'products', 'customers', 'orders', 'payments', 'marketing', 'shipping', 'returns'] as $r) {
            $this->get(route("admin.reports.$r", $range))->assertOk()->assertSee('value="2026-12-01"', false);
        }
        $this->get(route('admin.payments.index', ['date_from' => '2026-12-01', 'date_to' => '2026-12-12']))->assertOk();
        $this->get(route('admin.stock-adjustments.index', ['date_from' => '2026-12-01', 'date_to' => '2026-12-12']))->assertOk();
        $this->get(route('admin.audit-logs.index', $range))->assertOk();
        $this->get(route('admin.batches.index', ['status' => 'expiring']))->assertOk();

        $seller = User::factory()->create(['role' => 'vendor']);
        \App\Models\Vendor::forceCreate(['user_id' => $seller->id, 'business_name' => 'Shop', 'slug' => 'shop-' . uniqid(), 'status' => 'approved']);
        $this->actingAs($seller)->get(route('seller.reports.index', $range))->assertOk()
            ->assertSee('value="2026-12-01"', false)->assertSee('value="2026-12-12"', false);
    }
}
