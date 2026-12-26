<?php

namespace App\Reports\Categories;

use App\Reports\ReportContext;
use App\Reports\ReportDefinition as R;
use App\Reports\Support\Q;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Return reports, from `returns` (r) and `return_items`. Values are estimates: returned
 * quantity × the price the item was sold at (order_items.price).
 */
class ReturnReports
{
    public static function reports(): array
    {
        return [
            self::byReason(),
            self::exchanges(),
            self::refundStatus(),
        ];
    }

    /** The reason as a short grouping key (it is free text). */
    public const REASON = "CASE WHEN TRIM(r.reason) <> '' THEN LEFT(TRIM(r.reason), 120) ELSE 'Not given' END";

    /** Per-return item totals (alias ri): qty_req, qty_appr, value_appr, value_est. */
    public static function itemTotals(): Builder
    {
        return DB::table('return_items as i')->leftJoin('order_items as oi', 'oi.id', '=', 'i.order_item_id')
            ->groupBy('i.return_id')
            ->selectRaw('i.return_id, SUM(i.quantity_requested) AS qty_req, SUM(COALESCE(i.quantity_approved, 0)) AS qty_appr,
                SUM(COALESCE(i.quantity_approved, 0) * COALESCE(oi.price, 0)) AS value_appr,
                SUM(CASE WHEN i.quantity_approved > 0 THEN i.quantity_approved ELSE i.quantity_requested END * COALESCE(oi.price, 0)) AS value_est');
    }

    /**
     * returns AS r ⋈ orders AS o ⟕ order_fulfillments AS f ⟕ item totals AS ri, dated on
     * r.created_at, with the order filters plus refund_type / return_status.
     */
    public static function base(ReportContext $ctx, bool $withItems = true): Builder
    {
        $q = OrderReports::base($ctx, false, null)->join('returns as r', 'r.order_id', '=', 'o.id');
        if ($withItems) {
            $q->leftJoinSub(self::itemTotals(), 'ri', 'ri.return_id', '=', 'r.id');
        }
        if ($ctx->def->dated) {
            $q->whereBetween('r.created_at', $ctx->range());
        }
        if ($v = $ctx->f('refund_type')) {
            $q->where('r.refund_type', $v);
        }
        if ($v = $ctx->f('return_status')) {
            $q->where('r.status', $v);
        }

        return $q;
    }

    private static function byReason(): R
    {
        $reason = self::REASON;
        $rows = fn (ReportContext $ctx) => self::base($ctx)
            ->selectRaw("{$reason} AS reason, COUNT(*) AS returns, COALESCE(SUM(ri.qty_req),0) AS items,
                COALESCE(SUM(r.status IN ('approved','completed')),0) AS approved, COALESCE(SUM(r.status = 'rejected'),0) AS rejected,
                COALESCE(SUM(r.status = 'pending'),0) AS pending,
                COALESCE(SUM(CASE WHEN r.status IN ('approved','completed') THEN ri.value_appr ELSE 0 END),0) AS value")
            ->groupByRaw($reason);

        return R::make('return-reason', 'Return Reason Report')->purpose('Why customers return')->frequency('Monthly')->range('90d')
            ->filters(['refund_type', 'return_status', 'division', 'district'])
            ->note('Refund value (est.) = approved quantity × the price it was sold at, for approved / completed returns.')
            ->kpis(function ($ctx) use ($rows) {
                $r = $rows($ctx)->get();
                $top = $r->sortByDesc('returns')->first();
                $decided = $r->sum('approved') + $r->sum('rejected');

                return [
                    'returns' => R::kpi('Returns', (int) $r->sum('returns'), 'int', 'down'),
                    'items' => R::kpi('Items returned', (int) $r->sum('items'), 'int', 'down'),
                    'top' => R::kpi('Top reason', $top ? mb_strimwidth($top->reason, 0, 40, '…') : '—', 'text'),
                    'approval' => R::kpi('Approval rate', Q::pct($r->sum('approved'), $decided), 'pct', 'down', 'Approved ÷ decided'),
                    'value' => R::kpi('Refund value (est.)', (float) $r->sum('value'), 'money', 'down'),
                ];
            })
            ->chart(function ($ctx) use ($rows) {
                $r = $rows($ctx)->orderByDesc('returns')->limit(10)->get();

                return ['type' => 'doughnut', 'labels' => $r->pluck('reason')->map(fn ($n) => mb_strimwidth($n, 0, 40, '…'))->all(), 'format' => 'int',
                    'datasets' => [['label' => 'Returns', 'data' => $r->pluck('returns')->map(fn ($v) => (int) $v)->all()]]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'reason' => R::col('Reason'), 'returns' => R::col('Returns', 'int', true), 'items' => R::col('Items', 'int', true),
                    'pending' => R::col('Pending', 'int', true), 'approved' => R::col('Approved / completed', 'int', true),
                    'rejected' => R::col('Rejected', 'int', true), 'value' => R::col('Refund value (est.)', 'money', true),
                ],
                'rows' => $rows($ctx), 'sort' => ['returns', 'desc'],
            ]);
    }

    private static function exchanges(): R
    {
        $base = fn (ReportContext $ctx) => self::base($ctx, false)->where('r.refund_type', 'exchange')
            ->join('return_items as i', 'i.return_id', '=', 'r.id');
        $rows = function (ReportContext $ctx) use ($base) {
            $pid = 'COALESCE(i.product_id, 0)';
            $data = $base($ctx)->selectRaw("{$pid} AS pid, MAX(i.product_name) AS name, COUNT(DISTINCT r.id) AS exchanges,
                    SUM(CASE WHEN i.quantity_approved > 0 THEN i.quantity_approved ELSE i.quantity_requested END) AS qty, COUNT(DISTINCT CASE WHEN r.status = 'pending' THEN r.id END) AS pending,
                    MAX(r.created_at) AS last_at")
                ->groupByRaw($pid)->get();
            $reason = self::REASON;
            $reasons = $base($ctx)->selectRaw("{$pid} AS pid, {$reason} AS reason, COUNT(DISTINCT r.id) AS n")
                ->groupByRaw("{$pid}, {$reason}")->get()->groupBy('pid')
                ->map(fn ($g) => $g->sortByDesc('n')->first()->reason);

            return $data->map(fn ($r) => (object) [
                'product_id' => $r->pid ?: null, 'name' => $r->name ?: 'Unknown product', 'exchanges' => (int) $r->exchanges,
                'qty' => (int) $r->qty, 'pending' => (int) $r->pending, 'top_reason' => $reasons[$r->pid] ?? '—', 'last_at' => $r->last_at,
            ]);
        };

        return R::make('exchange-report', 'Exchange Report')->purpose('Products customers exchange')->frequency('Weekly')->range('90d')->grouped('week')
            ->filters(['return_status', 'division', 'district'])
            ->kpis(function ($ctx) use ($rows) {
                $r = $rows($ctx);
                $n = self::base($ctx, false)->where('r.refund_type', 'exchange')->selectRaw("COUNT(*) n, COALESCE(SUM(r.status = 'pending'),0) pending")->first();
                $top = $r->sortByDesc('qty')->first();

                return [
                    'exchanges' => R::kpi('Exchanges', (int) $n->n, 'int', 'down'),
                    'qty' => R::kpi('Units exchanged', (int) $r->sum('qty'), 'int', 'down'),
                    'products' => R::kpi('Products', $r->count(), 'int', 'down'),
                    'pending' => R::kpi('Waiting for review', (int) $n->pending, 'int', 'down'),
                    'top' => R::kpi('Most exchanged', $top ? mb_strimwidth($top->name, 0, 40, '…') : '—', 'text'),
                ];
            })
            ->chart(function ($ctx) {
                $s = Q::series($ctx, self::base($ctx, false)->where('r.refund_type', 'exchange'), 'r.created_at', ['n' => 'COUNT(*)']);

                return ['type' => 'bar', 'labels' => $s->pluck('label')->values()->all(), 'format' => 'int',
                    'datasets' => [['label' => 'Exchanges', 'data' => $s->pluck('n')->values()->all()]]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'name' => R::col('Product', 'product'), 'exchanges' => R::col('Exchanges', 'int', true), 'qty' => R::col('Units', 'int', true),
                    'pending' => R::col('Pending', 'int', true), 'top_reason' => R::col('Top reason'), 'last_at' => R::col('Last exchange', 'datetime'),
                ],
                'rows' => $rows($ctx), 'sort' => ['exchanges', 'desc'],
            ]);
    }

    private static function refundStatus(): R
    {
        $age = OrderReports::days('r.created_at', 'COALESCE(r.processed_at, UTC_TIMESTAMP())');
        $base = fn (ReportContext $ctx) => OrderReports::search(self::base($ctx)->whereIn('r.refund_type', ['refund', 'store_credit']), $ctx);

        return R::make('refund-status', 'Refund Status Report')->purpose('Where each refund stands')->frequency('Daily')->range('90d')
            ->filters(['return_status', 'refund_type', 'payment_method', 'q'])
            ->note('Refunds and store credit (exchanges are in the Exchange report). Amount (est.) = approved quantity — or requested, until reviewed — × the price sold at. Age = requested → processed (or now).')
            ->kpis(function ($ctx) use ($base) {
                $t = $base($ctx)->selectRaw("COALESCE(SUM(r.status = 'pending'),0) pending, COALESCE(SUM(r.status = 'approved'),0) approved,
                    COALESCE(SUM(r.status = 'completed'),0) completed, COALESCE(SUM(r.status = 'rejected'),0) rejected,
                    COALESCE(SUM(CASE WHEN r.status IN ('pending','approved') THEN ri.value_est ELSE 0 END),0) open_value")->first();

                return [
                    'pending' => R::kpi('Pending', (int) $t->pending, 'int', 'down'),
                    'approved' => R::kpi('Approved (to pay)', (int) $t->approved, 'int', 'down'),
                    'completed' => R::kpi('Completed', (int) $t->completed),
                    'rejected' => R::kpi('Rejected', (int) $t->rejected, 'int', 'down'),
                    'open' => R::kpi('Open amount (est.)', (float) $t->open_value, 'money', 'down', 'Pending + approved'),
                ];
            })
            ->chart(function ($ctx) use ($base) {
                $r = $base($ctx)->selectRaw('r.status, COUNT(*) n')->groupBy('r.status')->orderByDesc('n')->get();

                return ['type' => 'doughnut', 'labels' => $r->pluck('status')->map(fn ($s) => ucfirst($s))->all(), 'format' => 'int',
                    'datasets' => [['label' => 'Refunds', 'data' => $r->pluck('n')->map(fn ($v) => (int) $v)->all()]]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'return_number' => R::col('Return no.'), 'order_number' => R::col('Order', 'order'), 'phone' => R::col('Customer', 'customer'),
                    'type' => R::col('Type', 'status'), 'status' => R::col('Status', 'status'), 'amount' => R::col('Amount (est.)', 'money', true),
                    'created_at' => R::col('Requested', 'datetime'), 'processed_at' => R::col('Processed', 'datetime'), 'age' => R::col('Age', 'days'),
                ],
                'rows' => $base($ctx)->selectRaw("r.id, r.return_number, o.id AS order_id, o.order_number, o.shipping_phone AS phone, r.refund_type AS type,
                    r.status, COALESCE(ri.value_est, 0) AS amount, r.created_at, r.processed_at, {$age} AS age"),
                'sort' => ['created_at', 'desc'],
            ]);
    }
}
