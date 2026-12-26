<?php

namespace App\Reports\Categories;

use App\Reports\ReportContext;
use App\Reports\ReportDefinition as R;
use App\Reports\Support\Q;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Supplier reports: purchases, money owed to suppliers and how well each supplier delivers.
 * purchases.purchased_at / received_at are DATE columns (shop days), so they are compared
 * with the context's shop dates, not the UTC bounds.
 */
class SupplierReports
{
    /** A purchase's date: purchased_at, falling back to the day it was recorded. */
    private const PDATE = 'COALESCE(pu.purchased_at, DATE(pu.created_at))';

    /** What is still owed on a purchase (never negative, nothing on a cancelled one). */
    private const DUE = "CASE WHEN pu.status = 'cancelled' THEN 0 ELSE GREATEST(pu.total_amount - COALESCE(pu.paid_amount, 0), 0) END";

    public static function reports(): array
    {
        return [
            self::purchaseReport(),
            self::supplierDue(),
            self::performance(),
        ];
    }

    /** @return array{0: string, 1: string} shop-day bounds */
    private static function days(ReportContext $ctx): array
    {
        return [site_time($ctx->from)->toDateString(), site_time($ctx->to)->toDateString()];
    }

    /** Per purchase: item lines, units ordered and received. */
    private static function itemsAgg(): Builder
    {
        return DB::table('purchase_items')->groupBy('purchase_id')
            ->selectRaw('purchase_id, COUNT(*) AS n_lines, COALESCE(SUM(quantity_ordered),0) AS qty_ordered, COALESCE(SUM(quantity_received),0) AS qty_received');
    }

    /** purchases AS pu ⟕ suppliers AS s, in the context's dates (when dated) and supplier filter. */
    private static function purchases(ReportContext $ctx): Builder
    {
        $q = DB::table('purchases as pu')->leftJoin('suppliers as s', 's.id', '=', 'pu.supplier_id');
        if ($ctx->def->dated) {
            $q->whereRaw(self::PDATE . ' BETWEEN ? AND ?', self::days($ctx));
        }
        if ($v = $ctx->f('supplier_id')) {
            $q->where('pu.supplier_id', $v);
        }

        return $q;
    }

    private static function purchaseReport(): R
    {
        return R::make('purchase-report', 'Purchase Report')->purpose('What was bought, from whom, and what is still unpaid')->frequency('Weekly')->range('30d')
            ->filters(['supplier_id'])
            ->note('Totals in the cards leave out cancelled purchases. Due = total − paid (zero on cancelled purchases).')
            ->kpis(function ($ctx) {
                $t = self::purchases($ctx)->where('pu.status', '!=', 'cancelled')->leftJoinSub(self::itemsAgg(), 'pit', 'pit.purchase_id', '=', 'pu.id')
                    ->selectRaw('COUNT(*) n, COALESCE(SUM(pu.total_amount),0) total, COALESCE(SUM(pu.paid_amount),0) paid, COALESCE(SUM(' . self::DUE . '),0) due,
                        COALESCE(SUM(pit.qty_received),0) received, COUNT(DISTINCT pu.supplier_id) suppliers')->first();

                return [
                    'purchases' => R::kpi('Purchases', (int) $t->n),
                    'total' => R::kpi('Total purchased', (float) $t->total, 'money', 'down'),
                    'paid' => R::kpi('Paid', (float) $t->paid, 'money'),
                    'due' => R::kpi('Still due', (float) $t->due, 'money', 'down'),
                    'received' => R::kpi('Units received', (int) $t->received),
                    'suppliers' => R::kpi('Suppliers used', (int) $t->suppliers),
                ];
            })
            ->chart(function ($ctx) {
                $r = self::purchases($ctx)->where('pu.status', '!=', 'cancelled')
                    ->selectRaw("COALESCE(MAX(s.name), 'No supplier') AS name, SUM(pu.total_amount) total, SUM(" . self::DUE . ') due')
                    ->groupBy('pu.supplier_id')->orderByDesc('total')->limit(10)->get();
                if ($r->isEmpty()) {
                    return null;
                }

                return ['type' => 'bar', 'indexAxis' => 'y', 'format' => 'money', 'labels' => $r->pluck('name')->map(fn ($n) => mb_strimwidth($n, 0, 32, '…'))->all(),
                    'datasets' => [
                        ['label' => 'Purchased', 'data' => $r->pluck('total')->map(fn ($v) => (float) $v)->all()],
                        ['label' => 'Due', 'data' => $r->pluck('due')->map(fn ($v) => (float) $v)->all()],
                    ]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'reference' => R::col('Reference'), 'supplier' => R::col('Supplier'), 'status' => R::col('Status', 'status'),
                    'purchased_at' => R::col('Date', 'date'), 'items' => R::col('Items', 'int', true),
                    'qty_ordered' => R::col('Qty ordered', 'int', true), 'qty_received' => R::col('Qty received', 'int', true),
                    'total' => R::col('Total', 'money', true), 'paid' => R::col('Paid', 'money', true), 'due' => R::col('Due', 'money', true),
                ],
                'rows' => self::purchases($ctx)->leftJoinSub(self::itemsAgg(), 'pit', 'pit.purchase_id', '=', 'pu.id')
                    ->selectRaw("COALESCE(NULLIF(pu.reference_no, ''), CONCAT('#', pu.id)) AS reference, COALESCE(s.name, 'No supplier') AS supplier,
                        pu.status, " . self::PDATE . ' AS purchased_at, COALESCE(pit.n_lines,0) AS items, COALESCE(pit.qty_ordered,0) AS qty_ordered,
                        COALESCE(pit.qty_received,0) AS qty_received, pu.total_amount AS total, COALESCE(pu.paid_amount,0) AS paid, ' . self::DUE . ' AS due'),
                'sort' => ['purchased_at', 'desc'],
            ]);
    }

    private static function supplierDue(): R
    {
        $today = site_now()->toDateString();
        $age = "DATEDIFF('{$today}', " . self::PDATE . ')';
        $base = fn (ReportContext $ctx) => self::purchases($ctx)->whereNotIn('pu.status', ['cancelled', 'draft'])
            ->whereRaw('pu.total_amount - COALESCE(pu.paid_amount, 0) > 0');

        return R::make('supplier-due', 'Supplier Due Report')->purpose('Money still owed to suppliers, oldest first')->frequency('Weekly')->undated()
            ->filters(['supplier_id'])
            ->note('Every ordered / partly or fully received purchase that is not fully paid. Drafts and cancelled purchases are left out.')
            ->kpis(function ($ctx) use ($base, $age) {
                $t = $base($ctx)->selectRaw('COUNT(*) n, COALESCE(SUM(' . self::DUE . '),0) due, COUNT(DISTINCT pu.supplier_id) suppliers,
                    COALESCE(SUM(CASE WHEN ' . $age . ' > 30 THEN ' . self::DUE . ' ELSE 0 END),0) overdue,
                    COALESCE(SUM(CASE WHEN ' . $age . ' > 30 THEN 1 ELSE 0 END),0) overdue_n')->first();

                return [
                    'due' => R::kpi('Total due', (float) $t->due, 'money', 'down'),
                    'suppliers' => R::kpi('Suppliers owed', (int) $t->suppliers, 'int', 'down'),
                    'bills' => R::kpi('Unpaid purchases', (int) $t->n, 'int', 'down'),
                    'overdue' => R::kpi('Overdue > 30 days', (float) $t->overdue, 'money', 'down', (int) $t->overdue_n . ' purchases'),
                ];
            })
            ->chart(function ($ctx) use ($base) {
                $r = $base($ctx)->selectRaw("COALESCE(MAX(s.name), 'No supplier') AS name, SUM(" . self::DUE . ') due')
                    ->groupBy('pu.supplier_id')->orderByDesc('due')->limit(10)->get();
                if ($r->isEmpty()) {
                    return null;
                }

                return ['type' => 'doughnut', 'format' => 'money', 'labels' => $r->pluck('name')->all(),
                    'datasets' => [['label' => 'Due', 'data' => $r->pluck('due')->map(fn ($v) => (float) $v)->all()]]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'reference' => R::col('Reference'), 'supplier' => R::col('Supplier'), 'phone' => R::col('Phone'), 'status' => R::col('Status', 'status'),
                    'purchased_at' => R::col('Purchased', 'date'), 'age' => R::col('Age', 'days'),
                    'total' => R::col('Total', 'money', true), 'paid' => R::col('Paid', 'money', true), 'due' => R::col('Due', 'money', true),
                ],
                'rows' => $base($ctx)->selectRaw("COALESCE(NULLIF(pu.reference_no, ''), CONCAT('#', pu.id)) AS reference, COALESCE(s.name, 'No supplier') AS supplier,
                    COALESCE(s.phone, '') AS phone, pu.status, " . self::PDATE . " AS purchased_at, {$age} AS age, pu.total_amount AS total,
                    COALESCE(pu.paid_amount,0) AS paid, " . self::DUE . ' AS due'),
                'sort' => ['age', 'desc'],
            ]);
    }

    private static function performance(): R
    {
        $rows = function (ReportContext $ctx): Builder {
            [$from, $to] = self::days($ctx);
            $purch = self::purchases($ctx)->where('pu.status', '!=', 'cancelled')->whereNotNull('pu.supplier_id')
                ->leftJoinSub(self::itemsAgg(), 'pit', 'pit.purchase_id', '=', 'pu.id')
                ->selectRaw('pu.supplier_id, COUNT(*) AS purchases, COALESCE(SUM(pit.qty_ordered),0) AS qty_ordered, COALESCE(SUM(pit.qty_received),0) AS qty_received,
                    COALESCE(SUM(pu.total_amount),0) AS spend,
                    AVG(CASE WHEN pu.received_at IS NOT NULL AND pu.purchased_at IS NOT NULL THEN DATEDIFF(pu.received_at, pu.purchased_at) END) AS lead_days')
                ->groupBy('pu.supplier_id');
            // damaged units (damage_out) of the products a supplier has supplied, in the same dates
            $supplied = DB::table('purchase_items as i')->join('purchases as p2', 'p2.id', '=', 'i.purchase_id')
                ->whereNotNull('p2.supplier_id')->whereNotNull('i.product_id')
                ->select('p2.supplier_id', 'i.product_id')->distinct();
            $damage = DB::table('stock_adjustments as sa')->joinSub($supplied, 'sp', 'sp.product_id', '=', 'sa.product_id')
                ->where('sa.type', 'damage_out')->whereBetween('sa.created_at', $ctx->range())
                ->selectRaw('sp.supplier_id, SUM(ABS(sa.quantity)) AS damaged')->groupBy('sp.supplier_id');

            return DB::table('suppliers as s')->joinSub($purch, 'pa', 'pa.supplier_id', '=', 's.id')
                ->leftJoinSub($damage, 'dm', 'dm.supplier_id', '=', 's.id')
                ->selectRaw('s.id AS supplier_id, s.name AS supplier, pa.purchases, pa.qty_ordered, pa.qty_received,
                    pa.qty_received / NULLIF(pa.qty_ordered, 0) * 100 AS fill_rate, pa.lead_days, pa.spend, COALESCE(dm.damaged, 0) AS damaged');
        };

        return R::make('supplier-performance', 'Supplier Performance')->purpose('Fill rate, lead time and spend per supplier')->frequency('Monthly')->range('90d')
            ->filters(['supplier_id'])
            ->note('Fill rate = units received ÷ units ordered. Lead time = received date − purchase date. Damaged = damage write-offs (in these dates) of products the supplier has supplied.')
            ->kpis(function ($ctx) use ($rows) {
                $t = DB::query()->fromSub($rows($ctx), 't')->selectRaw('COUNT(*) n, COALESCE(SUM(spend),0) spend, COALESCE(SUM(qty_ordered),0) ordered,
                    COALESCE(SUM(qty_received),0) received, AVG(lead_days) lead, COALESCE(SUM(damaged),0) damaged')->first();

                return [
                    'suppliers' => R::kpi('Suppliers', (int) $t->n),
                    'spend' => R::kpi('Total spend', (float) $t->spend, 'money', 'down'),
                    'fill' => R::kpi('Fill rate', Q::pct($t->received, $t->ordered), 'pct', 'up', 'Units received ÷ ordered'),
                    'lead' => R::kpi('Avg. lead time', round((float) $t->lead, 1), 'days', 'down'),
                    'damaged' => R::kpi('Damaged units', (int) $t->damaged, 'int', 'down'),
                ];
            })
            ->chart(function ($ctx) use ($rows) {
                $r = $rows($ctx)->orderByDesc('pa.spend')->limit(10)->get();
                if ($r->isEmpty()) {
                    return null;
                }

                return ['type' => 'bar', 'format' => 'money', 'labels' => $r->pluck('supplier')->map(fn ($n) => mb_strimwidth((string) $n, 0, 28, '…'))->all(),
                    'datasets' => [
                        ['label' => 'Spend', 'data' => $r->pluck('spend')->map(fn ($v) => (float) $v)->all()],
                        ['label' => 'Fill rate %', 'type' => 'line', 'yAxisID' => 'y1', 'data' => $r->pluck('fill_rate')->map(fn ($v) => round((float) $v, 1))->all()],
                    ]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'supplier' => R::col('Supplier'), 'purchases' => R::col('Purchases', 'int', true),
                    'qty_ordered' => R::col('Qty ordered', 'int', true), 'qty_received' => R::col('Qty received', 'int', true),
                    'fill_rate' => R::col('Fill rate', 'pct'), 'lead_days' => R::col('Avg. lead time', 'days'),
                    'spend' => R::col('Total spend', 'money', true), 'damaged' => R::col('Damaged units', 'int', true),
                ],
                'rows' => $rows($ctx), 'sort' => ['spend', 'desc'],
            ]);
    }
}
