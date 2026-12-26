<?php

namespace App\Reports\Categories;

use App\Reports\ReportContext;
use App\Reports\ReportDefinition as R;
use App\Reports\Support\Q;
use App\Reports\Support\Summary;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Inventory reports: what is in stock and what it is worth, every stock movement
 * (stock_adjustments), damage, expiring batches and warehouse stock.
 * Stock is valued at the product's cost price, else its average received purchase cost.
 * Adjustment quantities are stored signed (outs are negative), so movements use ABS().
 */
class InventoryReports
{
    /** Unit cost of a product: cost price → average purchase cost. Use with withUnitCost(). */
    public const UNIT_COST = 'COALESCE(pcost.cost_price, pc.avg_cost)';

    public const IN_TYPES = ['purchase_in' => 'Purchase received', 'manual_in' => 'Manual stock in', 'return_in' => 'Customer return'];

    public const ADJ_TYPES = ['manual_in' => 'Manual stock in', 'manual_out' => 'Manual stock out', 'damage_out' => 'Damaged'];

    public static function reports(): array
    {
        return [
            self::currentStock(),
            self::stockIn(),
            self::stockOut(),
            self::adjustments(),
            self::damaged(),
            self::expired(),
            self::warehouseStock(),
        ];
    }

    public static function filters(): array
    {
        return [
            'in_type' => ['label' => 'Stock-in type', 'type' => 'select', 'options' => self::IN_TYPES],
        ];
    }

    // ── shared pieces ──────────────────────────────────────────────────

    /** Join the product cost sources onto a query that has products AS $p. */
    public static function withUnitCost(Builder $q, string $p = 'p'): Builder
    {
        return $q->leftJoin('product_costs as pcost', 'pcost.product_id', '=', "{$p}.id")
            ->leftJoinSub(Q::purchaseCostSub(), 'pc', 'pc.product_id', '=', "{$p}.id");
    }

    private static function typeLabel(array $types, string $col = 'sa.type'): string
    {
        $sql = 'CASE';
        foreach ($types as $k => $label) {
            $sql .= " WHEN {$col} = '{$k}' THEN '{$label}'";
        }

        return $sql . " ELSE {$col} END";
    }

    /** stock_adjustments AS sa in the period, of the given types, with product (p) / reason filters. */
    private static function movements(ReportContext $ctx, array $types): Builder
    {
        $q = DB::table('stock_adjustments as sa')->whereIn('sa.type', $types)
            ->leftJoin('products as p', 'p.id', '=', 'sa.product_id');
        if ($ctx->def->dated) {
            $q->whereBetween('sa.created_at', $ctx->range());
        }
        if ($v = $ctx->f('reason_id')) {
            $q->where('sa.reason_id', $v);
        }

        return Q::productFilters($q, $ctx);
    }

    /** Movement rows (list reports): product, type, qty, reason, reference, by whom. */
    private static function movementRows(Builder $q, array $types, bool $signed = false): Builder
    {
        $qty = $signed ? "CASE WHEN sa.type IN ('manual_out', 'damage_out', 'order_out') THEN -ABS(sa.quantity) ELSE ABS(sa.quantity) END" : 'ABS(sa.quantity)';

        return self::withUnitCost($q->leftJoin('stock_reasons as r', 'r.id', '=', 'sa.reason_id')->leftJoin('users as u', 'u.id', '=', 'sa.adjusted_by'))
            ->selectRaw("sa.id AS id, sa.created_at AS date, sa.product_id AS product_id, COALESCE(p.name, sa.product_name, CONCAT('#', sa.product_id)) AS name,
                " . self::typeLabel($types) . " AS type_label, {$qty} AS qty, sa.stock_before AS stock_before, sa.stock_after AS stock_after,
                ABS(sa.quantity) * COALESCE(" . self::UNIT_COST . ", 0) AS value,
                COALESCE(sa.reference, '') AS ref, COALESCE(r.label, sa.reason, '') AS reason_text, COALESCE(u.name, '—') AS by_name");
    }

    // ── reports ────────────────────────────────────────────────────────

    private static function currentStock(): R
    {
        $q = function (ReportContext $ctx) {
            $q = DB::table('products as p')->leftJoin('categories as c', 'c.id', '=', 'p.category_id');
            $stock = 'p.stock';
            if ($wh = $ctx->f('warehouse_id')) {
                $q->join('warehouse_stock as ws', fn ($j) => $j->on('ws.product_id', '=', 'p.id')->where('ws.warehouse_id', '=', (int) $wh));
                $stock = 'ws.stock';
            }
            ProductReports::physical($q);
            self::withUnitCost($q);
            $cost = self::UNIT_COST;
            $price = ProductReports::PRICE;

            return Q::productFilters($q, $ctx)->selectRaw("p.id AS product_id, p.name AS name, p.sku AS sku, COALESCE(c.name, '—') AS category,
                {$stock} AS stock, {$cost} AS unit_cost, GREATEST({$stock}, 0) * COALESCE({$cost}, 0) AS cost_value,
                {$price} AS price, GREATEST({$stock}, 0) * {$price} AS retail_value,
                CASE WHEN {$stock} <= 0 OR p.marked_out_of_stock = 1 THEN 'Out of stock'
                     WHEN {$stock} <= COALESCE(NULLIF(p.low_stock_threshold, 0), 5) THEN 'Low' ELSE 'In stock' END AS stock_status");
        };

        return R::make('current-stock', 'Current Stock Report')->purpose('What is in stock and what it is worth')->frequency('Weekly')->undated()
            ->filters(['category_id', 'brand_id', 'warehouse_id'])
            ->note('Stock value at cost uses the product cost price, else the average received purchase cost; products with neither count as ৳0. Pick a warehouse to see its own stock.')
            ->kpis(function ($ctx) use ($q) {
                $t = DB::query()->fromSub($q($ctx), 't')->selectRaw("COUNT(*) n, COALESCE(SUM(GREATEST(stock, 0)),0) units, COALESCE(SUM(cost_value),0) cost,
                    COALESCE(SUM(retail_value),0) retail, COALESCE(SUM(stock_status = 'Out of stock'),0) oos,
                    COALESCE(SUM(unit_cost IS NULL AND stock > 0),0) nocost")->first();

                return [
                    'units' => R::kpi('Units in stock', (int) $t->units, 'int', 'up', (int) $t->n . ' products'),
                    'cost' => R::kpi('Stock value (cost)', (float) $t->cost, 'money'),
                    'retail' => R::kpi('Stock value (selling price)', (float) $t->retail, 'money', 'up', 'Potential margin ' . Q::pct($t->retail - $t->cost, $t->retail) . '%'),
                    'oos' => R::kpi('Out-of-stock SKUs', (int) $t->oos, 'int', 'down'),
                    'nocost' => R::kpi('In stock without cost', (int) $t->nocost, 'int', 'down', 'Add cost prices for an exact value'),
                ];
            })
            ->chart(function ($ctx) use ($q) {
                $r = DB::query()->fromSub($q($ctx), 't')->selectRaw('category, SUM(cost_value) v')->groupBy('category')->orderByDesc('v')->limit(10)->get();

                return $r->isEmpty() ? null : ['type' => 'doughnut', 'labels' => $r->pluck('category')->all(), 'format' => 'money',
                    'datasets' => [['label' => 'Stock value at cost', 'data' => $r->pluck('v')->map(fn ($v) => round((float) $v, 2))->all()]]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'name' => R::col('Product', 'product'), 'sku' => R::col('SKU'), 'category' => R::col('Category'),
                    'stock' => R::col('Stock', 'int', true), 'unit_cost' => R::col('Unit cost', 'money'),
                    'cost_value' => R::col('Value at cost', 'money', true), 'price' => R::col('Selling price', 'money'),
                    'retail_value' => R::col('Value at selling price', 'money', true), 'stock_status' => R::col('Status'),
                ],
                'rows' => $q($ctx), 'sort' => ['cost_value', 'desc'],
            ]);
    }

    private static function stockIn(): R
    {
        $base = function (ReportContext $ctx) {
            $types = array_keys(self::IN_TYPES);
            if (($t = $ctx->f('in_type')) && isset(self::IN_TYPES[$t])) {
                $types = [$t];
            }
            $q = self::movements($ctx, $types);
            if ($v = $ctx->f('supplier_id')) {
                // purchases write their reference_no into stock_adjustments.reference
                $q->where('sa.type', 'purchase_in')->whereExists(fn ($e) => $e->from('purchases as pu')
                    ->whereColumn('pu.reference_no', 'sa.reference')->where('pu.supplier_id', $v));
            }

            return $q;
        };

        return R::make('stock-in', 'Stock In Report')->purpose('Everything that came into stock')->frequency('Weekly')->range('30d')->grouped()
            ->filters(['in_type', 'supplier_id', 'reason_id', 'category_id', 'product_id'])
            ->note('Purchases received, manual stock-ins and customer returns put back into stock. Supplier filter = purchase receipts of that supplier. Value = units × current unit cost.')
            ->kpis(function ($ctx) use ($base) {
                $t = $base($ctx)->selectRaw("COUNT(*) n, COALESCE(SUM(ABS(sa.quantity)),0) units,
                    COALESCE(SUM(CASE WHEN sa.type = 'purchase_in' THEN ABS(sa.quantity) END),0) purchase,
                    COALESCE(SUM(CASE WHEN sa.type = 'manual_in' THEN ABS(sa.quantity) END),0) manual,
                    COALESCE(SUM(CASE WHEN sa.type = 'return_in' THEN ABS(sa.quantity) END),0) ret")->first();

                return [
                    'units' => R::kpi('Units in', (int) $t->units, 'int', 'up', (int) $t->n . ' entries'),
                    'purchase' => R::kpi('Purchase received', (int) $t->purchase),
                    'manual' => R::kpi('Manual stock in', (int) $t->manual),
                    'ret' => R::kpi('Customer returns', (int) $t->ret, 'int', 'down'),
                ];
            })
            ->chart(function ($ctx) use ($base) {
                $s = Q::series($ctx, $base($ctx), 'sa.created_at', [
                    'purchase' => "SUM(CASE WHEN sa.type = 'purchase_in' THEN ABS(sa.quantity) ELSE 0 END)",
                    'manual' => "SUM(CASE WHEN sa.type = 'manual_in' THEN ABS(sa.quantity) ELSE 0 END)",
                    'ret' => "SUM(CASE WHEN sa.type = 'return_in' THEN ABS(sa.quantity) ELSE 0 END)",
                ]);

                return ['type' => 'bar', 'labels' => $s->pluck('label')->values()->all(), 'format' => 'int', 'datasets' => [
                    ['label' => 'Purchase received', 'data' => $s->pluck('purchase')->values()->all()],
                    ['label' => 'Manual stock in', 'data' => $s->pluck('manual')->values()->all()],
                    ['label' => 'Customer returns', 'data' => $s->pluck('ret')->values()->all()],
                ]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'date' => R::col('Date', 'datetime'), 'name' => R::col('Product', 'product'), 'type_label' => R::col('Type'),
                    'qty' => R::col('Units', 'int', true), 'value' => R::col('Value at cost', 'money', true),
                    'stock_after' => R::col('Stock after', 'int'), 'ref' => R::col('Reference'), 'reason_text' => R::col('Reason'),
                    'by_name' => R::col('By'),
                ],
                'rows' => self::movementRows($base($ctx), self::IN_TYPES), 'sort' => ['date', 'desc'],
            ]);
    }

    private static function stockOut(): R
    {
        $q = function (ReportContext $ctx) {
            $sold = Summary::products($ctx)->groupBy('ps.product_id')->selectRaw('ps.product_id, SUM(ps.quantity) AS qty');
            $adj = DB::table('stock_adjustments as sa')->whereBetween('sa.created_at', $ctx->range())->whereIn('sa.type', ['damage_out', 'manual_out'])
                ->groupBy('sa.product_id')->selectRaw("sa.product_id, SUM(CASE WHEN sa.type = 'damage_out' THEN ABS(sa.quantity) ELSE 0 END) AS damaged,
                    SUM(CASE WHEN sa.type = 'manual_out' THEN ABS(sa.quantity) ELSE 0 END) AS manual");
            $cost = self::UNIT_COST;
            $q = DB::table('products as p')->leftJoinSub($sold, 's', 's.product_id', '=', 'p.id')
                ->leftJoinSub($adj, 'a', 'a.product_id', '=', 'p.id')
                ->where(fn ($w) => $w->whereNotNull('s.product_id')->orWhereNotNull('a.product_id'))
                ->leftJoin('categories as c', 'c.id', '=', 'p.category_id');
            self::withUnitCost($q);

            return Q::productFilters($q, $ctx)->selectRaw("p.id AS product_id, p.name AS name, p.sku AS sku, COALESCE(c.name, '—') AS category,
                COALESCE(s.qty, 0) AS sold, COALESCE(a.damaged, 0) AS damaged, COALESCE(a.manual, 0) AS manual_out,
                COALESCE(s.qty, 0) + COALESCE(a.damaged, 0) + COALESCE(a.manual, 0) AS total_out,
                (COALESCE(s.qty, 0) + COALESCE(a.damaged, 0) + COALESCE(a.manual, 0)) * COALESCE({$cost}, 0) AS value, p.stock AS stock");
        };

        return R::make('stock-out', 'Stock Out Report')->purpose('Everything that left stock')->frequency('Weekly')->range('30d')
            ->filters(['category_id', 'brand_id'])
            ->note('Sold = units in sales orders placed in the period (not cancelled/refunded). Removed = damage and manual stock-out adjustments. Value = units × current unit cost.')
            ->kpis(function ($ctx) use ($q) {
                $t = DB::query()->fromSub($q($ctx), 't')->selectRaw('COUNT(*) n, COALESCE(SUM(sold),0) sold, COALESCE(SUM(damaged),0) damaged,
                    COALESCE(SUM(manual_out),0) manual, COALESCE(SUM(total_out),0) total, COALESCE(SUM(value),0) value')->first();

                return [
                    'total' => R::kpi('Total units out', (int) $t->total, 'int', 'up', (int) $t->n . ' products'),
                    'sold' => R::kpi('Sold', (int) $t->sold),
                    'damaged' => R::kpi('Damaged', (int) $t->damaged, 'int', 'down'),
                    'manual' => R::kpi('Manual stock out', (int) $t->manual, 'int', 'down'),
                    'value' => R::kpi('Value out (cost)', (float) $t->value, 'money'),
                ];
            })
            ->chart(function ($ctx) use ($q) {
                $t = DB::query()->fromSub($q($ctx), 't')->selectRaw('COALESCE(SUM(sold),0) sold, COALESCE(SUM(damaged),0) damaged, COALESCE(SUM(manual_out),0) manual')->first();

                return ['type' => 'doughnut', 'labels' => ['Sold', 'Damaged', 'Manual stock out'], 'format' => 'int',
                    'datasets' => [['label' => 'Units out', 'data' => [(int) $t->sold, (int) $t->damaged, (int) $t->manual]]]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'name' => R::col('Product', 'product'), 'sku' => R::col('SKU'), 'category' => R::col('Category'),
                    'sold' => R::col('Sold', 'int', true), 'damaged' => R::col('Damaged', 'int', true), 'manual_out' => R::col('Manual out', 'int', true),
                    'total_out' => R::col('Total out', 'int', true), 'value' => R::col('Value at cost', 'money', true), 'stock' => R::col('Stock now', 'int'),
                ],
                'rows' => $q($ctx), 'sort' => ['total_out', 'desc'],
            ]);
    }

    private static function adjustments(): R
    {
        $base = function (ReportContext $ctx) {
            $types = array_keys(self::ADJ_TYPES);
            $dir = $ctx->f('adj_type');
            if ($dir === 'in') {
                $types = ['manual_in'];
            } elseif ($dir === 'out') {
                $types = ['manual_out', 'damage_out'];
            }

            return self::movements($ctx, $types);
        };
        $in = "SUM(CASE WHEN sa.type = 'manual_in' THEN ABS(sa.quantity) ELSE 0 END)";
        $out = "SUM(CASE WHEN sa.type IN ('manual_out', 'damage_out') THEN ABS(sa.quantity) ELSE 0 END)";

        return R::make('stock-adjustment', 'Stock Adjustment Report')->purpose('Manual and damage stock corrections')->frequency('Weekly')->range('30d')
            ->filters(['adj_type', 'reason_id', 'category_id', 'product_id'])
            ->note('Stock changed by hand (Admin › Stock adjustments): manual in/out and damage. Units are signed: + added, − removed.')
            ->kpis(function ($ctx) use ($base, $in, $out) {
                $t = $base($ctx)->selectRaw("COUNT(*) n, COALESCE({$in},0) added, COALESCE({$out},0) removed, COUNT(DISTINCT sa.product_id) products")->first();

                return [
                    'n' => R::kpi('Adjustments', (int) $t->n, 'int', 'down', (int) $t->products . ' products'),
                    'added' => R::kpi('Units added', (int) $t->added),
                    'removed' => R::kpi('Units removed', (int) $t->removed, 'int', 'down'),
                    'net' => R::kpi('Net change', (int) $t->added - (int) $t->removed),
                ];
            })
            ->chart(function ($ctx) use ($base, $in, $out) {
                $label = "COALESCE(r.label, 'No reason given')";
                $r = $base($ctx)->leftJoin('stock_reasons as r', 'r.id', '=', 'sa.reason_id')
                    ->selectRaw("{$label} AS k, {$in} AS added, {$out} AS removed")->groupByRaw($label)
                    ->orderByRaw("{$in} + {$out} DESC")->limit(10)->get();

                return $r->isEmpty() ? null : ['type' => 'bar', 'indexAxis' => 'y', 'labels' => $r->pluck('k')->all(), 'format' => 'int', 'datasets' => [
                    ['label' => 'Added', 'data' => $r->pluck('added')->map(fn ($v) => (int) $v)->all()],
                    ['label' => 'Removed', 'data' => $r->pluck('removed')->map(fn ($v) => (int) $v)->all()],
                ]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'date' => R::col('Date', 'datetime'), 'name' => R::col('Product', 'product'), 'type_label' => R::col('Type'),
                    'qty' => R::col('Units', 'int', true), 'stock_before' => R::col('Before', 'int'), 'stock_after' => R::col('After', 'int'),
                    'value' => R::col('Value at cost', 'money', true), 'reason_text' => R::col('Reason'), 'ref' => R::col('Reference'),
                    'by_name' => R::col('By'),
                ],
                'rows' => self::movementRows($base($ctx), self::ADJ_TYPES, true), 'sort' => ['date', 'desc'],
            ]);
    }

    private static function damaged(): R
    {
        $q = function (ReportContext $ctx) {
            $cost = self::UNIT_COST;

            return self::withUnitCost(self::movements($ctx, ['damage_out'])->leftJoin('categories as c', 'c.id', '=', 'p.category_id'))
                ->selectRaw("sa.product_id AS product_id, COALESCE(MAX(p.name), MAX(sa.product_name), CONCAT('#', sa.product_id)) AS name,
                    MAX(p.sku) AS sku, COALESCE(MAX(c.name), '—') AS category, COUNT(*) AS entries, SUM(ABS(sa.quantity)) AS qty,
                    MAX({$cost}) AS unit_cost, SUM(ABS(sa.quantity)) * COALESCE(MAX({$cost}), 0) AS loss, MAX(sa.created_at) AS last_damaged")
                ->groupBy('sa.product_id');
        };

        return R::make('damaged-products', 'Damaged Products Report')->purpose('What was damaged and what it cost')->frequency('Monthly')->range('30d')
            ->filters(['category_id', 'brand_id', 'reason_id'])
            ->note('Damage stock-outs in the period. Loss = units × current unit cost (cost price, else average purchase cost). Damage rate = damaged ÷ (sold + damaged).')
            ->kpis(function ($ctx) use ($q) {
                $t = DB::query()->fromSub($q($ctx), 't')->selectRaw('COUNT(*) n, COALESCE(SUM(qty),0) qty, COALESCE(SUM(loss),0) loss, COALESCE(SUM(entries),0) entries')->first();
                $sold = (int) Summary::products($ctx)->sum('quantity');

                return [
                    'qty' => R::kpi('Units damaged', (int) $t->qty, 'int', 'down', (int) $t->entries . ' entries'),
                    'loss' => R::kpi('Loss at cost', (float) $t->loss, 'money', 'down'),
                    'products' => R::kpi('Products affected', (int) $t->n, 'int', 'down'),
                    'rate' => R::kpi('Damage rate', Q::pct($t->qty, $sold + (int) $t->qty), 'pct', 'down', 'Of units sold + damaged'),
                ];
            })
            ->chart(function ($ctx) use ($q) {
                $r = $q($ctx)->orderByDesc('loss')->limit(10)->get();

                return $r->isEmpty() ? null : ['type' => 'bar', 'indexAxis' => 'y', 'labels' => $r->pluck('name')->map(fn ($n) => mb_strimwidth((string) $n, 0, 32, '…'))->all(),
                    'format' => 'money', 'datasets' => [['label' => 'Loss at cost', 'data' => $r->pluck('loss')->map(fn ($v) => round((float) $v, 2))->all()]]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'name' => R::col('Product', 'product'), 'sku' => R::col('SKU'), 'category' => R::col('Category'),
                    'entries' => R::col('Entries', 'int', true), 'qty' => R::col('Units damaged', 'int', true),
                    'unit_cost' => R::col('Unit cost', 'money'), 'loss' => R::col('Loss', 'money', true), 'last_damaged' => R::col('Last damaged', 'datetime'),
                ],
                'rows' => $q($ctx), 'sort' => ['loss', 'desc'],
            ]);
    }

    private static function expired(): R
    {
        $days = fn (ReportContext $ctx) => max(0, min(3650, (int) $ctx->f('expiry_days', 30)));
        $q = function (ReportContext $ctx) use ($days) {
            $today = site_now()->toDateString();
            $limit = site_now()->addDays($days($ctx))->toDateString();
            $q = DB::table('batches as b')->where('b.quantity', '>', 0)->where('b.is_active', 1)
                ->whereNotNull('b.expiry_date')->where('b.expiry_date', '<=', $limit)
                ->leftJoin('products as p', 'p.id', '=', 'b.product_id')
                ->leftJoin('warehouses as w', 'w.id', '=', 'b.warehouse_id')
                ->leftJoin('categories as c', 'c.id', '=', 'p.category_id');
            if ($v = $ctx->f('warehouse_id')) {
                $q->where('b.warehouse_id', $v);
            }
            self::withUnitCost($q);

            return Q::productFilters($q, $ctx)->selectRaw("b.id AS id, b.product_id AS product_id, COALESCE(p.name, CONCAT('#', b.product_id)) AS name,
                p.sku AS sku, COALESCE(c.name, '—') AS category, COALESCE(b.lot_number, '') AS lot, COALESCE(w.name, '—') AS warehouse,
                b.quantity AS qty, b.expiry_date AS expiry, DATEDIFF(b.expiry_date, ?) AS days_left,
                CASE WHEN b.expiry_date < ? THEN 'Expired' ELSE 'Expiring soon' END AS state,
                b.quantity * COALESCE(" . self::UNIT_COST . ', 0) AS value', [$today, $today]);
        };

        return R::make('expired-products', 'Expired Products Report')->purpose('Batches expired or about to expire')->frequency('Weekly')->undated()
            ->filters(['expiry_days', 'warehouse_id', 'category_id'])
            ->note('Active batches with stock left whose expiry date has passed or falls within the next N days (30 by default). Days left below zero = already expired.')
            ->kpis(function ($ctx) use ($q) {
                $t = DB::query()->fromSub($q($ctx), 't')->selectRaw('COALESCE(SUM(days_left < 0),0) expired, COALESCE(SUM(days_left >= 0),0) soon,
                    COALESCE(SUM(qty),0) units, COALESCE(SUM(value),0) value, COALESCE(SUM(CASE WHEN days_left < 0 THEN value END),0) lost')->first();

                return [
                    'expired' => R::kpi('Expired lots', (int) $t->expired, 'int', 'down'),
                    'soon' => R::kpi('Expiring soon', (int) $t->soon, 'int', 'down'),
                    'units' => R::kpi('Units at risk', (int) $t->units, 'int', 'down'),
                    'value' => R::kpi('Value at risk (cost)', (float) $t->value, 'money', 'down', 'Already expired: ' . \App\Reports\Support\Fmt::money($t->lost)),
                ];
            })
            ->chart(function ($ctx) use ($q) {
                $b = "CASE WHEN days_left < 0 THEN '1 Expired' WHEN days_left <= 7 THEN '2 Within 7 days' WHEN days_left <= 30 THEN '3 8–30 days' ELSE '4 30+ days' END";
                $r = DB::query()->fromSub($q($ctx), 't')->selectRaw("{$b} AS k, SUM(qty) units")->groupByRaw($b)->orderByRaw($b)->get();

                return $r->isEmpty() ? null : ['type' => 'doughnut', 'labels' => $r->pluck('k')->map(fn ($l) => mb_substr($l, 2))->all(), 'format' => 'int',
                    'datasets' => [['label' => 'Units', 'data' => $r->pluck('units')->map(fn ($v) => (int) $v)->all()]]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'name' => R::col('Product', 'product'), 'sku' => R::col('SKU'), 'lot' => R::col('Lot / batch'),
                    'warehouse' => R::col('Warehouse'), 'qty' => R::col('Units', 'int', true), 'expiry' => R::col('Expiry', 'date'),
                    'days_left' => R::col('Days left', 'days'), 'state' => R::col('Status', 'status'), 'value' => R::col('Value at cost', 'money', true),
                ],
                'rows' => $q($ctx), 'sort' => ['days_left', 'asc'],
            ]);
    }

    private static function warehouseStock(): R
    {
        $q = function (ReportContext $ctx) {
            $q = DB::table('warehouse_stock as ws')->join('warehouses as w', 'w.id', '=', 'ws.warehouse_id')
                ->join('products as p', 'p.id', '=', 'ws.product_id')
                ->leftJoin('categories as c', 'c.id', '=', 'p.category_id');
            if ($v = $ctx->f('warehouse_id')) {
                $q->where('ws.warehouse_id', $v);
            }
            self::withUnitCost($q);
            $cost = self::UNIT_COST;
            $price = ProductReports::PRICE;

            return Q::productFilters($q, $ctx)->selectRaw("ws.id AS id, ws.warehouse_id AS warehouse_id, w.name AS warehouse, ws.product_id AS product_id,
                p.name AS name, p.sku AS sku, COALESCE(c.name, '—') AS category, ws.stock AS stock, {$cost} AS unit_cost,
                GREATEST(ws.stock, 0) * COALESCE({$cost}, 0) AS value, GREATEST(ws.stock, 0) * {$price} AS retail_value");
        };
        $byWh = fn (ReportContext $ctx) => DB::query()->fromSub($q($ctx), 't')
            ->selectRaw('warehouse_id, MAX(warehouse) AS warehouse, COALESCE(SUM(GREATEST(stock, 0)),0) units, COALESCE(SUM(value),0) value, COUNT(*) products')
            ->groupBy('warehouse_id')->orderByDesc('value')->get();

        return R::make('warehouse-stock', 'Warehouse Stock Report')->purpose('Stock held in each warehouse')->frequency('Weekly')->undated()
            ->filters(['warehouse_id', 'category_id', 'brand_id'])
            ->note('Per-warehouse stock (Admin › Warehouses). Value at cost uses the product cost price, else the average purchase cost.')
            ->kpis(function ($ctx) use ($byWh) {
                $w = $byWh($ctx);
                $k = [
                    'units' => R::kpi('Units in warehouses', (int) $w->sum('units')),
                    'value' => R::kpi('Stock value (cost)', (float) $w->sum('value'), 'money'),
                    'warehouses' => R::kpi('Warehouses with stock', $w->count()),
                ];
                foreach ($w->take(3) as $r) {
                    $k['wh_' . $r->warehouse_id] = R::kpi((string) $r->warehouse, (float) $r->value, 'money', 'up', (int) $r->units . ' units · ' . (int) $r->products . ' products');
                }

                return $k;
            })
            ->chart(function ($ctx) use ($byWh) {
                $w = $byWh($ctx)->take(12);

                return $w->isEmpty() ? null : ['type' => 'bar', 'labels' => $w->pluck('warehouse')->all(), 'format' => 'money', 'datasets' => [
                    ['label' => 'Stock value (cost)', 'data' => $w->pluck('value')->map(fn ($v) => round((float) $v, 2))->all()],
                ]];
            })
            ->table(fn ($ctx) => [
                'columns' => [
                    'warehouse' => R::col('Warehouse'), 'name' => R::col('Product', 'product'), 'sku' => R::col('SKU'), 'category' => R::col('Category'),
                    'stock' => R::col('Stock', 'int', true), 'unit_cost' => R::col('Unit cost', 'money'),
                    'value' => R::col('Value at cost', 'money', true), 'retail_value' => R::col('Value at selling price', 'money', true),
                ],
                'rows' => $q($ctx), 'sort' => ['value', 'desc'],
            ]);
    }
}
