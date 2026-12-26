<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\SalesReport;
use App\Models\User;
use App\Models\Category;
use App\Exports\SalesReportExport;
use App\Exports\RevenueReportExport;
use App\Exports\ProductsReportExport;
use App\Exports\CustomersReportExport;
use App\Exports\InventoryReportExport;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class ReportController extends Controller
{
    // ── helpers ──────────────────────────────────────────────────────────
    private function dateRange(Request $request): array
    {
        // The date inputs are shop calendar days; return them as UTC bounds for querying
        // (views show them back with site_time()).
        $from = from_site_time($request->input('from')) ?? site_now()->subDays(29)->startOfDay()->utc();
        $to   = from_site_time($request->input('to'), true) ?? site_now()->endOfDay()->utc();
        return [$from, $to];
    }

    /** SQL for a UTC column read on the shop's clock, for DATE()/DATE_FORMAT() bucketing. */
    private function localCol(string $col = 'created_at'): string
    {
        return "CONVERT_TZ({$col}, '+00:00', '" . site_now()->format('P') . "')";
    }

    private function fileRange(Carbon $from, Carbon $to): string
    {
        return site_time($from)->toDateString() . '-to-' . site_time($to)->toDateString();
    }

    // The report pages moved to the Report Center (ReportCenterController, app/Reports).
    // Only the legacy multi-sheet Excel downloads remain here.

    public function downloadSales(Request $request)
    {
        [$from, $to] = $this->dateRange($request);
        $group = $request->get('group_by', 'day');
        $filename = "sales-report-{$this->fileRange($from, $to)}.xlsx";
        return Excel::download(new SalesReportExport($from, $to, $group), $filename);
    }

    public function downloadRevenue(Request $request)
    {
        [$from, $to] = $this->dateRange($request);
        $filename = "revenue-report-{$this->fileRange($from, $to)}.xlsx";
        return Excel::download(new RevenueReportExport($from, $to), $filename);
    }

    public function downloadProducts(Request $request)
    {
        [$from, $to] = $this->dateRange($request);
        $filename = "products-report-{$this->fileRange($from, $to)}.xlsx";
        return Excel::download(new ProductsReportExport($from, $to), $filename);
    }

    public function downloadCustomers(Request $request)
    {
        [$from, $to] = $this->dateRange($request);
        $filename = "customers-report-{$this->fileRange($from, $to)}.xlsx";
        return Excel::download(new CustomersReportExport($from, $to), $filename);
    }

    public function downloadInventory()
    {
        $filename = "inventory-report-" . site_now()->toDateString() . ".xlsx";
        return Excel::download(new InventoryReportExport(), $filename);
    }
}
