<?php

namespace App\Reports\Categories;

use App\Models\OrderFulfillment;
use App\Reports\ReportContext;
use App\Reports\ReportDefinition as R;
use App\Reports\Support\Q;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Payment & Finance reports: online payments, COD collection, unpaid orders, refunds,
 * delivery income vs courier cost, expenses and money owed to suppliers.
 */
class FinanceReports
{
    public static function reports(): array
    {
        return [
            self::onlinePayment(),
            self::codCollection(),
            self::pendingPayment(),
            self::refunds(),
            self::deliveryCharge(),
            self::expenses(),
            self::supplierDue(),
        ];
    }

    public static function filters(): array
    {
        $opt = fn (string $k, \Closure $c) => Cache::remember("report-filter:{$k}", 300, $c);

        return [
            'pay_method' => ['label' => 'Payment method', 'type' => 'select', 'options' => $opt('pay-method', fn () => DB::table('payments')
                ->whereNotNull('payment_method_slug')->where('payment_method_slug', '!=', '')
                ->selectRaw('payment_method_slug AS v, MAX(payment_method_name) AS n')->groupBy('payment_method_slug')->orderBy('v')->limit(100)
                ->get()->mapWithKeys(fn ($r) => [$r->v => $r->n ?: $r->v])->all())],
            'expense_category_id' => ['label' => 'Expense category', 'type' => 'select',
                'options' => $opt('exp-cat', fn () => DB::table('expense_categories')->orderBy('sort_order')->orderBy('name')->pluck('name', 'id')->all())],
            'ship_courier' => ['label' => 'Courier', 'type' => 'select', 'options' => array_combine(OrderFulfillment::COURIERS, OrderFulfillment::COURIERS)],
        ];
    }

    private const COURIER = "IF(COALESCE(f.courier, '') = '', 'Not set', f.courier)";

    private static function courierFilter($q, ReportContext $ctx)
    {
        if ($v = $ctx->f('ship_courier')) {
            $q->where('f.courier', $v);
        }

        return $q;
    }

    // ── Online payments ─────────────────────────────────────────────────

    private static function payments(ReportContext $ctx)
    {
        $q = DB::table('payments as py')->whereBetween('py.created_at', $ctx->range())
            ->where(fn ($w) => $w->where('py.payment_method_slug', '!=', 'cod')->orWhereNull('py.payment_method_slug'));
        if ($v = $ctx->f('pay_method')) {
            $q->where('py.payment_method_slug', $v);
        }

        return $q;
    }

    private const PAY_AGG = "COUNT(*) AS transactions,
        COALESCE(SUM(CASE WHEN py.status = 'completed' THEN py.amount ELSE 0 END), 0) AS paid,
        COALESCE(SUM(CASE WHEN py.status IN ('pending', 'pending_verification') THEN py.amount ELSE 0 END), 0) AS pending,
        COALESCE(SUM(CASE WHEN py.status = 'failed' THEN py.amount ELSE 0 END), 0) AS failed,
        COALESCE(SUM(CASE WHEN py.status = 'refunded' THEN py.amount ELSE 0 END), 0) AS refunded,
        COALESCE(SUM(CASE WHEN py.status = 'completed' THEN py.charge ELSE 0 END), 0) AS charges,
        SUM(CASE WHEN py.status = 'completed' THEN 1 ELSE 0 END) AS paid_count";

    private static function onlinePayment(): R
    {
        $method = "IF(COALESCE(py.payment_method_name, '') = '', IF(COALESCE(py.payment_method_slug, '') = '', 'Unknown', py.payment_method_slug), py.payment_method_name)";
        $rows = fn (ReportContext $ctx) => self::payments($ctx)->selectRaw("{$method} AS method, " . self::PAY_AGG . ',
            COALESCE(SUM(CASE WHEN py.status = \'completed\' THEN py.amount - COALESCE(py.charge, 0) ELSE 0 END), 0) AS net,
            SUM(CASE WHEN py.status = \'completed\' THEN 1 ELSE 0 END) / NULLIF(COUNT(*), 0) * 100 AS success')
            ->groupByRaw($method);

        return R::make('online-payment', 'Online Payment Report')->purpose('bKash / Nagad / card payments by method and status')->frequency('Daily')->range('30d')
            ->filters(['pay_method'])
            ->note('Payment records created in the period, cash on delivery excluded. Paid = completed; pending includes payments awaiting manual verification.')
            ->kpis(function ($ctx) {
                $t = self::payments($ctx)->selectRaw(self::PAY_AGG)->first();

                return [
                    'paid' => R::kpi('Paid online', (float) $t->paid, 'money', 'up', (int) $t->paid_count . ' payments'),
                    'pending' => R::kpi('Pending', (float) $t->pending, 'money', 'down'),
                    'failed' => R::kpi('Failed', (float) $t->failed, 'money', 'down'),
                    'refunded' => R::kpi('Refunded', (float) $t->refunded, 'money', 'down'),
                    'charges' => R::kpi('Gateway charges', (float) $t->charges, 'money', 'down', Q::pct($t->charges, $t->paid) . '% of paid'),
                    'success' => R::kpi('Success rate', Q::pct($t->paid_count, $t->transactions), 'pct', 'up', (int) $t->transactions . ' transactions'),
                ];
            })
            ->chart(function ($ctx) use ($rows) {
                $r = $rows($ctx)->orderByDesc('paid')->limit(12)->get();

                return ['type' => 'doughnut', 'labels' => $r->pluck('method')->all(), 'format' => 'money',
                    'datasets' => [['label' => 'Paid', 'data' => $r->pluck('paid')->map(fn ($v) => (float) $v)->all()]]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'method' => R::col('Method'), 'transactions' => R::col('Transactions', 'int', true), 'paid' => R::col('Paid', 'money', true),
                    'pending' => R::col('Pending', 'money', true), 'failed' => R::col('Failed', 'money', true),
                    'refunded' => R::col('Refunded', 'money', true), 'charges' => R::col('Gateway charges', 'money', true),
                    'net' => R::col('Net received', 'money', true), 'success' => R::col('Success rate', 'pct'),
                ],
                'rows' => $rows($ctx), 'sort' => ['paid', 'desc'],
            ]);
    }

    // ── COD collection ──────────────────────────────────────────────────

    private const COLLECTED = 'o.total - COALESCE(o.advance_amount, 0)';

    private static function codDelivered(ReportContext $ctx)
    {
        $q = Q::withFulfillment(Q::orders($ctx, true, 'o.delivered_at'))->where('o.payment_method', 'cod')->where('o.status', 'delivered');

        return self::courierFilter($q, $ctx);
    }

    private static function codCollection(): R
    {
        $c = self::COURIER;
        $col = self::COLLECTED;
        $days = 'TIMESTAMPDIFF(HOUR, COALESCE(f.shipped_at, o.created_at), o.delivered_at) / 24';
        $rows = fn (ReportContext $ctx) => self::codDelivered($ctx)->selectRaw("{$c} AS courier, COUNT(*) orders, SUM(o.total) total,
                SUM(COALESCE(o.advance_amount, 0)) advance, SUM({$col}) collected, SUM({$col}) / NULLIF(COUNT(*), 0) AS avg_collected,
                AVG({$days}) AS days")
            ->groupByRaw($c);

        return R::make('cod-collection', 'COD Collection Report')->purpose('Cash collected on delivery, per courier')->frequency('Daily')->range('30d')
            ->filters(['ship_courier', 'zone', 'district'])
            ->note('Cash-on-delivery orders delivered in the period (by delivery date). Collected = order total − advance paid. "Still with courier" is the current amount on shipped, not yet delivered COD orders.')
            ->kpis(function ($ctx) use ($days) {
                $col = self::COLLECTED;
                $t = self::codDelivered($ctx)->selectRaw("COUNT(*) n, COALESCE(SUM({$col}),0) collected, COALESCE(SUM(o.advance_amount),0) advance, AVG({$days}) days")->first();
                $out = self::courierFilter(Q::withFulfillment(Q::orderFilters(DB::table('orders as o'), $ctx)), $ctx)
                    ->where('o.payment_method', 'cod')->where('o.status', 'shipped')
                    ->selectRaw("COUNT(*) n, COALESCE(SUM({$col}),0) amt")->first();

                return [
                    'collected' => R::kpi('COD collected', (float) $t->collected, 'money', 'up', (int) $t->n . ' delivered orders'),
                    'with_courier' => R::kpi('Still with courier', (float) $out->amt, 'money', 'down', (int) $out->n . ' shipped orders right now'),
                    'avg' => R::kpi('Avg. collection', $t->n ? $t->collected / $t->n : 0, 'money'),
                    'days' => R::kpi('Avg. days to collect', round((float) $t->days, 1), 'days', 'down', 'Shipped → delivered'),
                    'advance' => R::kpi('Advance taken', (float) $t->advance, 'money'),
                ];
            })
            ->chart(function ($ctx) use ($rows) {
                $r = $rows($ctx)->orderByDesc('collected')->limit(12)->get();

                return ['type' => 'doughnut', 'labels' => $r->pluck('courier')->all(), 'format' => 'money',
                    'datasets' => [['label' => 'COD collected', 'data' => $r->pluck('collected')->map(fn ($v) => (float) $v)->all()]]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'courier' => R::col('Courier'), 'orders' => R::col('Delivered orders', 'int', true), 'total' => R::col('Order total', 'money', true),
                    'advance' => R::col('Advance', 'money', true), 'collected' => R::col('Collected', 'money', true),
                    'avg_collected' => R::col('Avg. per order', 'money'), 'days' => R::col('Avg. days', 'days'),
                ],
                'rows' => $rows($ctx), 'sort' => ['collected', 'desc'],
            ]);
    }

    // ── Pending payments ────────────────────────────────────────────────

    private static function pending(ReportContext $ctx)
    {
        return Q::orders($ctx, false)->whereNotIn('o.status', Q::NOT_SALE)
            ->where(fn ($w) => $w
                ->where(fn ($a) => $a->whereRaw("COALESCE(o.payment_method, '') != 'cod'")->whereIn('o.payment_status', ['pending', 'failed']))
                ->orWhere(fn ($b) => $b->where('o.payment_method', 'cod')->where('o.status', 'delivered')
                    ->where(fn ($p) => $p->where('o.payment_status', '!=', 'paid')->orWhereNull('o.payment_status'))));
    }

    private static function pendingPayment(): R
    {
        $due = self::COLLECTED;
        $kind = "CASE WHEN o.payment_method = 'cod' THEN 'COD not marked paid' WHEN o.payment_status = 'failed' THEN 'Online failed' ELSE 'Online pending' END";

        return R::make('pending-payment', 'Pending Payment Report')->purpose('Orders whose money has not come in yet')->frequency('Daily')->range('90d')
            ->filters(['payment_method', 'payment_status', 'channel'])
            ->note('Open orders paid online with payment pending/failed, plus delivered COD orders not yet marked paid. Due = total − advance.')
            ->kpis(function ($ctx) use ($due) {
                $t = self::pending($ctx)->selectRaw("COUNT(*) n, COALESCE(SUM({$due}),0) due,
                    SUM(CASE WHEN o.payment_status = 'failed' THEN 1 ELSE 0 END) failed,
                    COALESCE(SUM(CASE WHEN o.payment_method = 'cod' THEN {$due} ELSE 0 END),0) cod,
                    AVG(DATEDIFF(NOW(), o.created_at)) age")->first();

                return [
                    'orders' => R::kpi('Unpaid orders', (int) $t->n, 'int', 'down'),
                    'due' => R::kpi('Amount due', (float) $t->due, 'money', 'down'),
                    'failed' => R::kpi('Failed payments', (int) $t->failed, 'int', 'down'),
                    'cod' => R::kpi('Delivered COD unpaid', (float) $t->cod, 'money', 'down', 'Collect from courier'),
                    'age' => R::kpi('Avg. age', round((float) $t->age, 1), 'days', 'down'),
                ];
            })
            ->chart(function ($ctx) use ($due) {
                $m = "IF(COALESCE(o.payment_method, '') = '', 'Unknown', o.payment_method)";
                $r = self::pending($ctx)->selectRaw("{$m} AS m, SUM({$due}) amt")->groupByRaw($m)->orderByDesc('amt')->limit(12)->get();

                return ['type' => 'doughnut', 'labels' => $r->pluck('m')->map(fn ($v) => ucwords(str_replace(['_', '-'], ' ', $v)))->all(), 'format' => 'money',
                    'datasets' => [['label' => 'Amount due', 'data' => $r->pluck('amt')->map(fn ($v) => (float) $v)->all()]]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'order_number' => R::col('Order', 'order'), 'created_at' => R::col('Placed', 'datetime'), 'phone' => R::col('Customer', 'customer'),
                    'name' => R::col('Name'), 'kind' => R::col('Type'), 'payment_method' => R::col('Method'),
                    'payment_status' => R::col('Payment', 'status'), 'status' => R::col('Order status', 'status'),
                    'total' => R::col('Total', 'money', true), 'due' => R::col('Due', 'money', true), 'age' => R::col('Age', 'days'),
                ],
                'rows' => self::pending($ctx)->selectRaw("o.id AS order_id, o.order_number, o.created_at, o.shipping_phone AS phone, o.shipping_name AS name,
                    {$kind} AS kind, o.payment_method, o.payment_status, o.status, o.total, {$due} AS due, DATEDIFF(NOW(), o.created_at) AS age"),
                'sort' => ['age', 'desc'],
            ]);
    }

    // ── Refunds ─────────────────────────────────────────────────────────

    private const REFUND_DATE = 'COALESCE(pay.refunded_at, f.cancelled_at, o.updated_at)';

    private static function refunded(ReportContext $ctx)
    {
        $pay = DB::table('payments')->selectRaw('order_id, MAX(refunded_at) refunded_at, MAX(payment_method_name) method')->groupBy('order_id');
        $ret = DB::table('returns')->whereNotNull('order_id')->selectRaw("order_id, MAX(NULLIF(reason, '')) reason")->groupBy('order_id');
        $q = Q::withFulfillment(Q::orderFilters(DB::table('orders as o'), $ctx))
            ->leftJoinSub($pay, 'pay', 'pay.order_id', '=', 'o.id')
            ->leftJoinSub($ret, 'ret', 'ret.order_id', '=', 'o.id')
            ->where(fn ($w) => $w->where('o.status', 'refunded')->orWhere('o.payment_status', 'refunded'));

        return $q->whereRaw(self::REFUND_DATE . ' BETWEEN ? AND ?', $ctx->range());
    }

    private static function refunds(): R
    {
        $date = self::REFUND_DATE;
        $reason = "COALESCE(ret.reason, NULLIF(f.cancel_reason, ''), 'Not recorded')";

        return R::make('refund-report', 'Refund Report')->purpose('Money given back, and why')->frequency('Weekly')->range('30d')->grouped()
            ->filters(['payment_method', 'channel', 'district'])
            ->note('Orders refunded (order or payment status). Date = payment refund time, else cancellation time, else last update. Reason from the return request, else the cancel reason.')
            ->kpis(function ($ctx) {
                $t = self::refunded($ctx)->selectRaw('COUNT(*) n, COALESCE(SUM(o.total),0) amt')->first();
                $placed = Q::orders($ctx, false)->count();

                return [
                    'amount' => R::kpi('Refunded amount', (float) $t->amt, 'money', 'down'),
                    'count' => R::kpi('Refunded orders', (int) $t->n, 'int', 'down'),
                    'rate' => R::kpi('Refund rate', Q::pct($t->n, $placed), 'pct', 'down', 'Refunds ÷ orders placed in the period'),
                    'avg' => R::kpi('Avg. refund', $t->n ? $t->amt / $t->n : 0, 'money', 'down'),
                ];
            })
            ->chart(function ($ctx) use ($date) {
                $s = Q::series($ctx, self::refunded($ctx), $date, ['amt' => 'SUM(o.total)', 'n' => 'COUNT(*)']);

                return ['type' => 'bar', 'labels' => $s->pluck('label')->values()->all(), 'format' => 'money', 'datasets' => [
                    ['label' => 'Refunded', 'data' => $s->pluck('amt')->values()->all()],
                    ['label' => 'Orders', 'data' => $s->pluck('n')->values()->all(), 'type' => 'line', 'yAxisID' => 'y1'],
                ]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'order_number' => R::col('Order', 'order'), 'refunded_at' => R::col('Refunded', 'datetime'), 'phone' => R::col('Customer', 'customer'),
                    'method' => R::col('Paid by'), 'total' => R::col('Amount', 'money', true), 'reason' => R::col('Reason'),
                    'status' => R::col('Order status', 'status'), 'payment_status' => R::col('Payment', 'status'),
                ],
                'rows' => self::refunded($ctx)->selectRaw("o.id AS order_id, o.order_number, {$date} AS refunded_at, o.shipping_phone AS phone,
                    COALESCE(pay.method, o.payment_method) AS method, o.total, {$reason} AS reason, o.status, o.payment_status"),
                'sort' => ['refunded_at', 'desc'],
            ]);
    }

    // ── Delivery charge vs courier cost ─────────────────────────────────

    private static function shipped(ReportContext $ctx)
    {
        return self::courierFilter(Q::withFulfillment(Q::orders($ctx, false, 'f.shipped_at')), $ctx);
    }

    private const DELIVERY_AGG = 'COUNT(*) AS orders, COALESCE(SUM(o.shipping), 0) AS income, COALESCE(SUM(f.courier_charge), 0) AS cost,
        COALESCE(SUM(o.shipping), 0) - COALESCE(SUM(f.courier_charge), 0) AS net,
        SUM(CASE WHEN COALESCE(o.shipping, 0) = 0 THEN 1 ELSE 0 END) AS free';

    private static function deliveryCharge(): R
    {
        $c = self::COURIER;
        $rows = fn (ReportContext $ctx) => self::shipped($ctx)->selectRaw("{$c} AS courier, " . self::DELIVERY_AGG . ',
                SUM(o.shipping) / NULLIF(COUNT(*), 0) AS avg_income, SUM(f.courier_charge) / NULLIF(COUNT(*), 0) AS avg_cost')
            ->groupByRaw($c);

        return R::make('delivery-charge', 'Delivery Charge Report')->purpose('Delivery charge collected vs courier cost')->frequency('Monthly')->range('30d')
            ->filters(['ship_courier', 'zone', 'district'])
            ->note('Orders handed to a courier in the period (by ship date), including ones later returned. Income = delivery charge on the order; cost = courier charge entered on the fulfilment.')
            ->kpis(function ($ctx) {
                $t = self::shipped($ctx)->selectRaw(self::DELIVERY_AGG)->first();

                return [
                    'income' => R::kpi('Delivery income', (float) $t->income, 'money'),
                    'cost' => R::kpi('Courier cost', (float) $t->cost, 'money', 'down'),
                    'net' => R::kpi('Net delivery', (float) $t->net, 'money', 'up', 'Income − courier cost'),
                    'avg' => R::kpi('Avg. net per order', $t->orders ? $t->net / $t->orders : 0, 'money', 'up', (int) $t->orders . ' shipped orders'),
                    'free' => R::kpi('Free-delivery orders', (int) $t->free, 'int', 'down'),
                ];
            })
            ->chart(function ($ctx) use ($rows) {
                $r = $rows($ctx)->orderByDesc('orders')->limit(12)->get();

                return ['type' => 'bar', 'labels' => $r->pluck('courier')->all(), 'format' => 'money', 'datasets' => [
                    ['label' => 'Delivery income', 'data' => $r->pluck('income')->map(fn ($v) => (float) $v)->all()],
                    ['label' => 'Courier cost', 'data' => $r->pluck('cost')->map(fn ($v) => (float) $v)->all()],
                ]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'courier' => R::col('Courier'), 'orders' => R::col('Shipped orders', 'int', true), 'income' => R::col('Delivery income', 'money', true),
                    'cost' => R::col('Courier cost', 'money', true), 'net' => R::col('Net', 'money', true),
                    'avg_income' => R::col('Avg. income', 'money'), 'avg_cost' => R::col('Avg. cost', 'money'), 'free' => R::col('Free delivery', 'int', true),
                ],
                'rows' => $rows($ctx), 'sort' => ['orders', 'desc'],
            ]);
    }

    // ── Expenses ────────────────────────────────────────────────────────

    private static function expenseQuery(ReportContext $ctx)
    {
        $q = DB::table('expenses as e')->leftJoin('expense_categories as c', 'c.id', '=', 'e.expense_category_id')
            ->whereBetween('e.expense_date', [site_time($ctx->from)->toDateString(), site_time($ctx->to)->toDateString()]);
        if ($v = $ctx->f('expense_category_id')) {
            $q->where('e.expense_category_id', $v);
        }

        return $q;
    }

    private const EXP_CAT = "COALESCE(c.name, 'Uncategorised')";

    private static function expenses(): R
    {
        $cat = self::EXP_CAT;

        return R::make('expense-report', 'Expense Report')->purpose('Where the money went')->frequency('Monthly')->range('this_month')
            ->filters(['expense_category_id'])
            ->note('Expenses entered in Admin › Expenses, by expense date.')
            ->kpis(function ($ctx) use ($cat) {
                $t = self::expenseQuery($ctx)->selectRaw('COUNT(*) n, COALESCE(SUM(e.amount),0) amt, MIN(e.expense_date) first')->first();
                $from = $ctx->preset === 'all' && $t->first ? \Carbon\Carbon::parse($t->first) : site_time($ctx->from)->startOfDay();
                $days = max(1, (int) $from->copy()->startOfDay()->diffInDays(site_time($ctx->to)->startOfDay()) + 1);
                $top = self::expenseQuery($ctx)->selectRaw("{$cat} AS name, SUM(e.amount) amt")->groupByRaw($cat)->orderByDesc('amt')->first();

                return [
                    'total' => R::kpi('Total expenses', (float) $t->amt, 'money', 'down', (int) $t->n . ' entries'),
                    'per_day' => R::kpi('Per day (avg.)', $t->amt / $days, 'money', 'down', "Over {$days} days"),
                    'top' => R::kpi('Biggest category', $top->name ?? '—', 'text'),
                    'top_amt' => R::kpi('Biggest category amount', (float) ($top->amt ?? 0), 'money', 'down', Q::pct($top->amt ?? 0, $t->amt) . '% of all'),
                ];
            })
            ->chart(function ($ctx) use ($cat) {
                $r = self::expenseQuery($ctx)->selectRaw("{$cat} AS name, SUM(e.amount) amt")->groupByRaw($cat)->orderByDesc('amt')->limit(12)->get();

                return ['type' => 'doughnut', 'labels' => $r->pluck('name')->all(), 'format' => 'money',
                    'datasets' => [['label' => 'Expenses', 'data' => $r->pluck('amt')->map(fn ($v) => (float) $v)->all()]]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'expense_date' => R::col('Date', 'date'), 'title' => R::col('Expense'), 'category' => R::col('Category'),
                    'amount' => R::col('Amount', 'money', true), 'payment_method' => R::col('Paid by'),
                    'reference' => R::col('Reference'), 'entered_by' => R::col('Entered by'),
                ],
                'rows' => self::expenseQuery($ctx)->leftJoin('users as u', 'u.id', '=', 'e.created_by')
                    ->selectRaw("e.id, e.expense_date, e.title, {$cat} AS category, e.amount, COALESCE(e.payment_method, '—') AS payment_method,
                        COALESCE(e.reference, '—') AS reference, COALESCE(u.name, '—') AS entered_by"),
                'sort' => ['expense_date', 'desc'],
            ]);
    }

    // ── Supplier payment due ────────────────────────────────────────────

    private static function supplierDueQuery(ReportContext $ctx)
    {
        $q = DB::table('purchases as pu')->join('suppliers as s', 's.id', '=', 'pu.supplier_id')
            ->whereNotIn('pu.status', ['cancelled', 'draft'])
            ->whereRaw('COALESCE(pu.total_amount, 0) - COALESCE(pu.paid_amount, 0) > 0');
        if ($v = $ctx->f('supplier_id')) {
            $q->where('pu.supplier_id', $v);
        }

        return $q;
    }

    private static function supplierDue(): R
    {
        return R::make('supplier-payment-due', 'Supplier Payment Due')->purpose('How much is owed to each supplier')->frequency('Weekly')->undated()
            ->filters(['supplier_id'])
            ->note('Current state: purchases (not draft or cancelled) with an unpaid balance.')
            ->kpis(function ($ctx) {
                $t = self::supplierDueQuery($ctx)->selectRaw('COUNT(*) n, COUNT(DISTINCT pu.supplier_id) sup,
                    COALESCE(SUM(pu.total_amount - COALESCE(pu.paid_amount, 0)),0) due, MIN(COALESCE(pu.purchased_at, pu.created_at)) oldest')->first();

                return [
                    'due' => R::kpi('Total due', (float) $t->due, 'money', 'down'),
                    'suppliers' => R::kpi('Suppliers owed', (int) $t->sup, 'int', 'down'),
                    'purchases' => R::kpi('Unpaid purchases', (int) $t->n, 'int', 'down'),
                    'oldest' => R::kpi('Oldest unpaid', $t->oldest ? (int) \Carbon\Carbon::parse($t->oldest)->diffInDays(now()) : 0, 'days', 'down', 'Days since purchase'),
                ];
            })
            ->chart(function ($ctx) {
                $r = self::supplierDueQuery($ctx)->selectRaw('pu.supplier_id, MAX(s.name) name, SUM(pu.total_amount - COALESCE(pu.paid_amount, 0)) due')
                    ->groupBy('pu.supplier_id')->orderByDesc('due')->limit(10)->get();

                return ['type' => 'bar', 'indexAxis' => 'y', 'labels' => $r->pluck('name')->map(fn ($n) => mb_strimwidth((string) $n, 0, 32, '…'))->all(),
                    'format' => 'money', 'datasets' => [['label' => 'Due', 'data' => $r->pluck('due')->map(fn ($v) => (float) $v)->all()]]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'name' => R::col('Supplier'), 'company' => R::col('Company'), 'phone' => R::col('Phone'),
                    'purchases' => R::col('Unpaid purchases', 'int', true), 'total' => R::col('Purchase total', 'money', true),
                    'paid' => R::col('Paid', 'money', true), 'due' => R::col('Due', 'money', true),
                    'oldest' => R::col('Oldest unpaid', 'date'), 'age' => R::col('Age', 'days'),
                ],
                'rows' => self::supplierDueQuery($ctx)->selectRaw("pu.supplier_id, MAX(s.name) AS name, COALESCE(MAX(s.company), '—') AS company,
                    COALESCE(MAX(s.phone), '—') AS phone, COUNT(*) AS purchases, SUM(pu.total_amount) AS total, SUM(COALESCE(pu.paid_amount, 0)) AS paid,
                    SUM(pu.total_amount - COALESCE(pu.paid_amount, 0)) AS due, MIN(COALESCE(pu.purchased_at, pu.created_at)) AS oldest,
                    DATEDIFF(NOW(), MIN(COALESCE(pu.purchased_at, pu.created_at))) AS age")
                    ->groupBy('pu.supplier_id'),
                'sort' => ['due', 'desc'],
            ]);
    }
}
