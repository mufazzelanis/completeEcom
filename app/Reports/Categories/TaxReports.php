<?php

namespace App\Reports\Categories;

use App\Reports\ReportContext;
use App\Reports\ReportDefinition as R;
use App\Reports\Support\Q;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Tax & accounting: tax collected, invoices, and the money the shop is still to receive
 * (receivable) or still has to pay (payable).
 * Orders are invoices of sales (see Q::sale); custom invoices come from Admin › Invoices.
 */
class TaxReports
{
    /** Custom invoices that count (not drafts / cancelled). */
    private const INVOICE_LIVE = ['unpaid', 'partial', 'paid'];

    public static function reports(): array
    {
        return [
            self::vat(),
            self::invoices(),
            self::receivable(),
            self::payable(),
        ];
    }

    /** custom_invoices AS ci issued in the context's (shop) dates. */
    private static function customInvoices(ReportContext $ctx): \Illuminate\Database\Query\Builder
    {
        return DB::table('custom_invoices as ci')->whereIn('ci.status', self::INVOICE_LIVE)
            ->whereRaw('COALESCE(ci.issue_date, DATE(ci.created_at)) BETWEEN ? AND ?', [site_time($ctx->from)->toDateString(), site_time($ctx->to)->toDateString()]);
    }

    private static function vat(): R
    {
        $series = fn (ReportContext $ctx) => Q::series($ctx, Q::orders($ctx), 'o.created_at', [
            'orders' => 'COUNT(*)', 'taxable' => 'SUM(o.subtotal - o.discount)', 'tax' => 'SUM(o.tax)', 'total' => 'SUM(o.total)',
        ])->map(function ($r) {
            $r->period = $r->label;
            $r->rate = Q::pct($r->tax, $r->taxable);

            return $r;
        });

        return R::make('vat-tax', 'VAT / Tax Report')->purpose('Tax collected on sales, per period')->frequency('Monthly')->range('12m')->grouped('month')
            ->filters(['channel', 'payment_method'])
            ->note('Taxable sales = item sales − discounts. Tax collected is owed to the government, not income. Custom invoices are shown separately in the cards.')
            ->kpis(function ($ctx) {
                $o = Q::orders($ctx)->selectRaw('COALESCE(SUM(o.subtotal - o.discount),0) taxable, COALESCE(SUM(o.tax),0) tax,
                    COALESCE(SUM(CASE WHEN o.tax > 0 THEN 1 ELSE 0 END),0) taxed')->first();
                $ci = self::customInvoices($ctx)->selectRaw('COUNT(*) n, COALESCE(SUM(ci.tax),0) tax')->first();

                return [
                    'taxable' => R::kpi('Taxable sales', (float) $o->taxable, 'money'),
                    'tax' => R::kpi('Tax on orders', (float) $o->tax, 'money'),
                    'rate' => R::kpi('Effective rate', Q::pct($o->tax, $o->taxable), 'pct', 'up', 'Tax ÷ taxable sales'),
                    'invoice_tax' => R::kpi('Tax on custom invoices', (float) $ci->tax, 'money', 'up', (int) $ci->n . ' invoices'),
                    'total_tax' => R::kpi('Total tax collected', (float) $o->tax + (float) $ci->tax, 'money'),
                    'taxed' => R::kpi('Orders with tax', (int) $o->taxed),
                ];
            })
            ->chart(function ($ctx) use ($series) {
                $s = $series($ctx);

                return ['type' => 'bar', 'format' => 'money', 'labels' => $s->pluck('period')->values()->all(), 'datasets' => [
                    ['label' => 'Taxable sales', 'data' => $s->pluck('taxable')->values()->all()],
                    ['label' => 'Tax collected', 'data' => $s->pluck('tax')->values()->all(), 'type' => 'line', 'yAxisID' => 'y1'],
                ]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'period' => R::col('Period'), 'orders' => R::col('Orders', 'int', true), 'taxable' => R::col('Taxable sales', 'money', true),
                    'tax' => R::col('Tax collected', 'money', true), 'rate' => R::col('Effective rate', 'pct'), 'total' => R::col('Order total', 'money', true),
                ],
                'rows' => $series($ctx)->reverse()->values(),
                'sort' => ['k', 'desc'],
            ]);
    }

    private static function invoices(): R
    {
        $base = function (ReportContext $ctx) {
            $q = Q::orders($ctx);
            if ($v = $ctx->f('q')) {
                $like = '%' . addcslashes((string) $v, '%_\\') . '%';
                $q->where(fn ($w) => $w->where('o.order_number', 'like', $like)->orWhere('o.shipping_phone', 'like', $like)->orWhere('o.shipping_name', 'like', $like));
            }

            return $q;
        };

        return R::make('invoice-report', 'Invoice Report')->purpose('Every sale as an invoice, with its tax and payment status')->frequency('Monthly')->range('30d')
            ->filters(['q', 'payment_status', 'payment_method', 'channel'])
            ->note('Orders that count as sales (cancelled / refunded orders are not invoices). Custom invoices from Admin › Invoices are counted in the last cards.')
            ->kpis(function ($ctx) use ($base) {
                $t = $base($ctx)->selectRaw("COUNT(*) n, COALESCE(SUM(o.total),0) total, COALESCE(SUM(o.tax),0) tax,
                    COALESCE(SUM(CASE WHEN o.payment_status = 'paid' THEN o.total ELSE 0 END),0) paid")->first();
                $ci = self::customInvoices($ctx)->selectRaw('COUNT(*) n, COALESCE(SUM(ci.total),0) total')->first();

                return [
                    'invoices' => R::kpi('Order invoices', (int) $t->n),
                    'total' => R::kpi('Invoiced', (float) $t->total, 'money'),
                    'paid' => R::kpi('Paid', (float) $t->paid, 'money', 'up', Q::pct($t->paid, $t->total) . '% of invoiced'),
                    'tax' => R::kpi('Tax', (float) $t->tax, 'money'),
                    'ci_n' => R::kpi('Custom invoices', (int) $ci->n),
                    'ci_total' => R::kpi('Custom invoice total', (float) $ci->total, 'money'),
                ];
            })
            ->chart(function ($ctx) use ($base) {
                $r = $base($ctx)->selectRaw("COALESCE(o.payment_status, 'pending') AS ps, SUM(o.total) total")->groupByRaw("COALESCE(o.payment_status, 'pending')")->get();
                if ($r->isEmpty()) {
                    return null;
                }

                return ['type' => 'doughnut', 'format' => 'money', 'labels' => $r->pluck('ps')->map(fn ($s) => ucfirst((string) $s))->all(),
                    'datasets' => [['label' => 'Invoiced', 'data' => $r->pluck('total')->map(fn ($v) => (float) $v)->all()]]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'order_number' => R::col('Invoice / order', 'order'), 'created_at' => R::col('Date', 'date'), 'customer' => R::col('Customer'),
                    'phone' => R::col('Phone', 'customer'), 'subtotal' => R::col('Subtotal', 'money', true), 'discount' => R::col('Discount', 'money', true),
                    'shipping' => R::col('Delivery', 'money', true), 'tax' => R::col('Tax', 'money', true), 'total' => R::col('Total', 'money', true),
                    'payment_status' => R::col('Payment', 'status'),
                ],
                'rows' => $base($ctx)->selectRaw("o.id AS order_id, o.order_number, o.created_at, o.shipping_name AS customer, o.shipping_phone AS phone,
                    o.subtotal, o.discount, o.shipping, o.tax, o.total, COALESCE(o.payment_status, 'pending') AS payment_status"),
                'sort' => ['created_at', 'desc'],
            ]);
    }

    /** A UTC timestamp or a bare date → shop day (Y-m-d). */
    private static function day(?string $v): ?string
    {
        if (! $v) {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            return $v;
        }

        return site_time(Carbon::parse($v, 'UTC'))->toDateString();
    }

    private static function partyRow(string $party, string $type, int $docs, float $amount, ?string $oldest): object
    {
        $oldest = self::day($oldest);

        return (object) [
            'party' => $party, 'type' => $type, 'documents' => $docs, 'amount' => round($amount, 2), 'oldest' => $oldest,
            'age' => $oldest ? max(0, (int) Carbon::parse($oldest)->diffInDays(Carbon::parse(site_now()->toDateString()))) : 0,
        ];
    }

    /** Money to receive: COD with couriers, delivered COD not settled, unpaid custom invoices. */
    public static function receivableRows(ReportContext $ctx): Collection
    {
        $courier = "COALESCE(NULLIF(f.courier, ''), 'No courier')";
        $withCourier = Q::withFulfillment(Q::orders($ctx, false))->where('o.payment_method', 'cod')->where('o.status', 'shipped')
            ->selectRaw("{$courier} AS party, COUNT(*) n, SUM(o.total) amt, MIN(COALESCE(f.shipped_at, o.created_at)) oldest")->groupBy('party')->get()
            ->map(fn ($r) => self::partyRow($r->party, 'COD with courier', (int) $r->n, (float) $r->amt, $r->oldest));
        $unsettled = Q::withFulfillment(Q::orders($ctx, false))->where('o.payment_method', 'cod')->where('o.status', 'delivered')
            ->where(fn ($w) => $w->where('o.payment_status', 'pending')->orWhereNull('o.payment_status'))
            ->selectRaw("{$courier} AS party, COUNT(*) n, SUM(o.total) amt, MIN(COALESCE(o.delivered_at, o.created_at)) oldest")->groupBy('party')->get()
            ->map(fn ($r) => self::partyRow($r->party, 'Delivered COD not settled', (int) $r->n, (float) $r->amt, $r->oldest));
        $cust = "COALESCE(NULLIF(TRIM(ci.customer_name), ''), NULLIF(ci.customer_phone, ''), 'Unknown customer')";
        $invoices = DB::table('custom_invoices as ci')->whereIn('ci.status', ['unpaid', 'partial'])
            ->whereRaw('ci.total - COALESCE(ci.paid_amount, 0) > 0')
            ->selectRaw("{$cust} AS party, COUNT(*) n, SUM(ci.total - COALESCE(ci.paid_amount, 0)) amt, MIN(COALESCE(ci.issue_date, DATE(ci.created_at))) oldest")
            ->groupBy('party')->get()
            ->map(fn ($r) => self::partyRow($r->party, 'Custom invoice', (int) $r->n, (float) $r->amt, $r->oldest));

        return $withCourier->concat($unsettled)->concat($invoices)->values();
    }

    /** Money to pay: supplier purchases not fully paid, vendor earnings not paid out. */
    public static function payableRows(): Collection
    {
        $suppliers = DB::table('purchases as pu')->leftJoin('suppliers as s', 's.id', '=', 'pu.supplier_id')
            ->whereNotIn('pu.status', ['cancelled', 'draft'])->whereRaw('pu.total_amount - COALESCE(pu.paid_amount, 0) > 0')
            ->selectRaw("pu.supplier_id, COALESCE(MAX(s.name), 'No supplier') AS party, COUNT(*) n, SUM(pu.total_amount - COALESCE(pu.paid_amount, 0)) amt,
                MIN(COALESCE(pu.purchased_at, DATE(pu.created_at))) oldest")
            ->groupBy('pu.supplier_id')->get()
            ->map(fn ($r) => self::partyRow($r->party, 'Supplier', (int) $r->n, (float) $r->amt, $r->oldest));
        $vendors = DB::table('vendor_transactions as vt')->leftJoin('vendors as v', 'v.id', '=', 'vt.vendor_id')
            ->whereIn('vt.status', ['hold', 'available'])
            ->selectRaw("vt.vendor_id, vt.status, COALESCE(MAX(v.business_name), CONCAT('Vendor #', vt.vendor_id)) AS party, COUNT(*) n,
                SUM(vt.net_amount) amt, MIN(vt.created_at) oldest")
            ->groupBy('vt.vendor_id', 'vt.status')->get()
            ->map(fn ($r) => self::partyRow($r->party, $r->status === 'available' ? 'Vendor (ready to pay)' : 'Vendor (on hold)', (int) $r->n, (float) $r->amt, $r->oldest));

        return $suppliers->concat($vendors)->values();
    }

    private static function partyTable(Collection $rows, string $note): array
    {
        return [
            'columns' => [
                'party' => R::col('Party'), 'type' => R::col('Type'), 'documents' => R::col('Documents', 'int', true),
                'amount' => R::col('Amount', 'money', true), 'oldest' => R::col('Oldest', 'date'), 'age' => R::col('Oldest age', 'days'),
            ],
            'rows' => $rows, 'sort' => ['amount', 'desc'], 'note' => $note,
        ];
    }

    private static function partyChart(Collection $rows): ?array
    {
        $t = $rows->groupBy('type')->map(fn ($g) => round($g->sum('amount'), 2))->sortDesc();
        if ($t->isEmpty()) {
            return null;
        }

        return ['type' => 'doughnut', 'format' => 'money', 'labels' => $t->keys()->all(), 'datasets' => [['label' => 'Amount', 'data' => $t->values()->all()]]];
    }

    private static function receivable(): R
    {
        return R::make('accounts-receivable', 'Accounts Receivable')->purpose('Money the shop is still to receive, by party')->frequency('Weekly')->undated()
            ->note('COD with courier = cash-on-delivery orders shipped but not delivered yet. Delivered COD not settled = delivered COD orders whose payment is still pending. Custom invoices = unpaid / partly paid balance.')
            ->kpis(function ($ctx) {
                $r = self::receivableRows($ctx);
                $by = fn ($type) => (float) $r->where('type', $type)->sum('amount');

                return [
                    'total' => R::kpi('Total receivable', round($r->sum('amount'), 2), 'money'),
                    'courier' => R::kpi('COD with couriers', $by('COD with courier'), 'money'),
                    'unsettled' => R::kpi('Delivered, not settled', $by('Delivered COD not settled'), 'money', 'down'),
                    'invoices' => R::kpi('Custom invoices due', $by('Custom invoice'), 'money', 'down'),
                    'over30' => R::kpi('Older than 30 days', round($r->where('age', '>', 30)->sum('amount'), 2), 'money', 'down', 'By oldest document per party'),
                ];
            })
            ->chart(fn ($ctx) => self::partyChart(self::receivableRows($ctx)))
            ->table(fn ($ctx) => self::partyTable(self::receivableRows($ctx), 'One row per courier (COD) or customer (custom invoices).'));
    }

    private static function payable(): R
    {
        return R::make('accounts-payable', 'Accounts Payable')->purpose('Money the shop still has to pay, by party')->frequency('Weekly')->undated()
            ->note('Supplier = purchases (not draft / cancelled) not fully paid. Vendor = marketplace earnings not paid out yet (on hold or ready to pay).')
            ->kpis(function ($ctx) {
                $r = self::payableRows();
                $by = fn ($type) => (float) $r->where('type', $type)->sum('amount');

                return [
                    'total' => R::kpi('Total payable', round($r->sum('amount'), 2), 'money', 'down'),
                    'suppliers' => R::kpi('To suppliers', $by('Supplier'), 'money', 'down', $r->where('type', 'Supplier')->count() . ' suppliers'),
                    'vendors_ready' => R::kpi('Vendors ready to pay', $by('Vendor (ready to pay)'), 'money', 'down'),
                    'vendors_hold' => R::kpi('Vendors on hold', $by('Vendor (on hold)'), 'money', 'down'),
                ];
            })
            ->chart(fn ($ctx) => self::partyChart(self::payableRows()))
            ->table(fn ($ctx) => self::partyTable(self::payableRows(), 'One row per supplier, and per vendor and payout status.'));
    }
}
