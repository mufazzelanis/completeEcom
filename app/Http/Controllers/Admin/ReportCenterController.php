<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Reports\ReportContext;
use App\Reports\ReportDefinition;
use App\Reports\ReportRegistry;
use App\Reports\Support\Fmt;
use App\Reports\Support\Summary;
use App\Support\Access\Access;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Report Center: one engine for every report in app/Reports (see ReportRegistry). A report
 * only describes its KPIs, chart and table; paging, sorting, totals, period comparison and
 * CSV / Excel / print export all happen here, the same way for every report.
 */
class ReportCenterController extends Controller
{
    private const PER_PAGE = [25, 50, 100, 250];
    private const EXPORT_LIMIT = 100000;

    public function index()
    {
        Summary::flush();
        $categories = Access::reports(auth()->user());
        $tz = site_now();
        $day = fn ($d) => $d->toDateString();
        $sum = fn (string $from, string $to) => DB::table('report_sales_daily')->whereBetween('date', [$from, $to])
            ->selectRaw('COALESCE(SUM(net),0) net, COALESCE(SUM(orders),0) orders, COALESCE(SUM(items),0) items, COALESCE(SUM(gross-discount-cogs),0) profit')->first();

        $today = $sum($day($tz), $day($tz));
        $yesterday = $sum($day($tz->copy()->subDay()), $day($tz->copy()->subDay()));
        $month = $sum($day($tz->copy()->startOfMonth()), $day($tz));
        $lastMonth = $sum($day($tz->copy()->subMonthNoOverflow()->startOfMonth()), $day($tz->copy()->subMonthNoOverflow()->startOfMonth()->addDays($tz->day - 1)));

        $trend = DB::table('report_sales_daily')->whereBetween('date', [$day($tz->copy()->subDays(29)), $day($tz)])
            ->selectRaw("DATE_FORMAT(date, '%Y-%m-%d') d, SUM(net) net, SUM(orders) orders")->groupBy('date')->pluck('net', 'd');
        $labels = $values = [];
        for ($i = 29; $i >= 0; $i--) {
            $d = $tz->copy()->subDays($i);
            $labels[] = $d->format('d M');
            $values[] = (float) ($trend[$d->toDateString()] ?? 0);
        }

        $pending = DB::table('orders')->where('status', 'pending')->count();
        $toShip = DB::table('orders')->where('status', 'processing')->count();
        $lowStock = DB::table('products')->where('is_active', true)->where('stock', '>', 0)->whereColumn('stock', '<=', DB::raw('COALESCE(low_stock_threshold, 5)'))->count();
        $outStock = DB::table('products')->where('is_active', true)->where('stock', '<=', 0)->count();

        return view('admin.reports.center.index', compact('categories', 'today', 'yesterday', 'month', 'lastMonth', 'labels', 'values', 'pending', 'toShip', 'lowStock', 'outStock'));
    }

    public function category(string $category)
    {
        isset(ReportRegistry::all()[$category]) || abort(404);
        $first = array_key_first(Access::reports(auth()->user())[$category]['reports'] ?? []) ?? abort(403);

        return redirect()->route('admin.reports.show', [$category, $first]);
    }

    public function show(Request $request, string $category, string $report)
    {
        $def = ReportRegistry::find($category, $report) ?? abort(404);
        $ctx = new ReportContext($request, $def);
        $data = $this->run($def, $ctx, true);

        return view('admin.reports.center.show', [
            'def' => $def, 'ctx' => $ctx, 'cat' => Access::reports(auth()->user())[$category],
        ] + $data);
    }

    public function export(Request $request, string $category, string $report)
    {
        $def = ReportRegistry::find($category, $report) ?? abort(404);
        $ctx = new ReportContext($request, $def);
        $format = $request->input('format', 'csv');
        $data = $this->run($def, $ctx, false);
        $name = $def->slug . '-' . site_time($ctx->from)->toDateString() . '-to-' . site_time($ctx->to)->toDateString();

        if ($format === 'print') {
            $data['rows'] = collect($data['rows'])->take(5000);

            return view('admin.reports.center.print', ['def' => $def, 'ctx' => $ctx, 'cat' => ReportRegistry::all()[$category]] + $data);
        }

        $columns = $data['columns'];
        $head = array_map(fn ($c) => $c['label'], $columns);
        $line = fn ($row) => array_map(function ($k) use ($row, $columns) {
            $v = Fmt::raw(data_get($row, $k), $columns[$k]['format']);

            return is_string($v) ? \App\Support\ExcelSafe::cell($v) : $v;
        }, array_keys($columns));

        if ($format === 'xlsx') {
            $rows = [$head];
            foreach ($data['rows'] as $row) {
                $rows[] = $line($row);
            }

            return Excel::download(new \App\Exports\ArrayExport($rows), $name . '.xlsx');
        }

        return response()->streamDownload(function () use ($data, $head, $line) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM, so Excel shows Bangla and ৳ correctly
            fputcsv($out, $head);
            foreach ($data['rows'] as $row) {
                fputcsv($out, $line($row));
            }
            fclose($out);
        }, $name . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Runs a report. $paged = page view (paginated rows + chart + comparison);
     * otherwise every row (up to EXPORT_LIMIT) for export.
     */
    private function run(ReportDefinition $def, ReportContext $ctx, bool $paged): array
    {
        Summary::flush();

        $kpis = $def->kpis ? ($def->kpis)($ctx) : [];
        if ($paged && $ctx->compare && $def->dated && $kpis) {
            $prev = ($def->kpis)($ctx->previous());
            foreach ($kpis as $k => &$kpi) {
                $p = $prev[$k]['value'] ?? null;
                if (is_numeric($kpi['value']) && is_numeric($p)) {
                    $kpi['prev'] = (float) $p;
                    $kpi['delta'] = (float) $p != 0.0 ? round(((float) $kpi['value'] - (float) $p) / abs((float) $p) * 100, 1) : null;
                }
            }
            unset($kpi);
        }

        $chart = $paged && $def->chart ? ($def->chart)($ctx) : null;
        $table = $def->table ? ($def->table)($ctx) : ['columns' => [], 'rows' => collect()];
        $columns = $table['columns'];
        $rows = $table['rows'];

        // sorting: a column key, or the report's default
        [$sortKey, $sortDir] = $table['sort'] ?? [null, 'desc'];
        $reqSort = $ctx->request->input('sort');
        if ($reqSort && isset($columns[$reqSort]) && empty($table['nosort'])) {
            $sortKey = $reqSort;
            $sortDir = $ctx->request->input('dir') === 'asc' ? 'asc' : 'desc';
        }

        // totals (sum columns), over all matching rows — not just this page
        $totals = [];
        $sumKeys = array_keys(array_filter($columns, fn ($c) => ! empty($c['sum'])));
        if ($sumKeys) {
            if ($rows instanceof QueryBuilder) {
                $sel = implode(', ', array_map(fn ($k) => "COALESCE(SUM(t.`{$k}`), 0) AS `{$k}`", $sumKeys));
                $totals = (array) DB::query()->fromSub((clone $rows)->reorder(), 't')->selectRaw($sel)->first();
            } else {
                foreach ($sumKeys as $k) {
                    $totals[$k] = collect($rows)->sum(fn ($r) => (float) data_get($r, $k));
                }
            }
            $totals = array_merge($totals, $table['totals'] ?? []);
        }

        if ($rows instanceof QueryBuilder) {
            if ($sortKey) {
                $rows->reorder()->orderBy($sortKey, $sortDir);
            }
            if ($paged) {
                $per = in_array((int) $ctx->request->input('per_page'), self::PER_PAGE, true) ? (int) $ctx->request->input('per_page') : 25;
                $rows = $rows->paginate($per)->withQueryString();
            } else {
                $rows = $rows->limit(self::EXPORT_LIMIT)->get();
            }
        } else {
            $rows = collect($rows)->map(fn ($r) => is_array($r) ? (object) $r : $r);
            if ($sortKey) {
                $rows = $rows->sortBy(fn ($r) => data_get($r, $sortKey), SORT_REGULAR, $sortDir === 'desc')->values();
            }
            if ($paged) {
                $rows = $this->paginateCollection($rows, $ctx->request);
            }
        }

        return [
            'kpis' => $kpis, 'chart' => $chart, 'columns' => $columns, 'rows' => $rows, 'totals' => $totals,
            'sortKey' => $sortKey, 'sortDir' => $sortDir, 'tableNote' => $table['note'] ?? null, 'nosort' => ! empty($table['nosort']),
        ];
    }

    private function paginateCollection(Collection $rows, Request $request): LengthAwarePaginator
    {
        $per = in_array((int) $request->input('per_page'), self::PER_PAGE, true) ? (int) $request->input('per_page') : 25;
        $page = max(1, (int) $request->input('page', 1));

        return (new LengthAwarePaginator($rows->forPage($page, $per)->values(), $rows->count(), $per, $page, [
            'path' => $request->url(), 'query' => $request->query(),
        ]));
    }

    /** Rebuild the summary tables (button on the overview; also `php artisan reports:rebuild`). */
    public function rebuild(Request $request)
    {
        $span = Summary::orderSpan();
        $days = 0;
        if ($span) {
            $from = $request->boolean('all') ? $span[0] : max($span[0], site_now()->subDays(60)->toDateString());
            $days = Summary::rebuildRange($from, site_now()->toDateString());
        }

        return back()->with('success', "Report data refreshed ({$days} days rebuilt).");
    }
}
