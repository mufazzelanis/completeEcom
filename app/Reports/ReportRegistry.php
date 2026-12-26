<?php

namespace App\Reports;

/**
 * The Report Center's catalogue: 13 categories, each a class in app/Reports/Categories whose
 * static reports() returns its ReportDefinitions. The admin sidebar, the category tabs, the
 * search box and the routes are all built from this list.
 */
class ReportRegistry
{
    /** slug => [label, class, svg path] — order = sidebar order. */
    public const CATEGORIES = [
        'sales' => ['Sales Reports', Categories\SalesReports::class, 'M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z'],
        'orders' => ['Order Reports', Categories\OrderReports::class, 'M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z'],
        'products' => ['Product Reports', Categories\ProductReports::class, 'M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4'],
        'inventory' => ['Inventory Reports', Categories\InventoryReports::class, 'M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4'],
        'customers' => ['Customer Reports', Categories\CustomerReports::class, 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z'],
        'marketing' => ['Marketing Reports', Categories\MarketingReports::class, 'M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z'],
        'finance' => ['Payment & Finance', Categories\FinanceReports::class, 'M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z'],
        'delivery' => ['Delivery Reports', Categories\DeliveryReports::class, 'M9 17a2 2 0 11-4 0 2 2 0 014 0zM19 17a2 2 0 11-4 0 2 2 0 014 0zM13 16V6a1 1 0 00-1-1H4a1 1 0 00-1 1v10a1 1 0 001 1h1m8-1a1 1 0 01-1 1H9m4-1V8a1 1 0 011-1h2.586a1 1 0 01.707.293l3.414 3.414a1 1 0 01.293.707V16a1 1 0 01-1 1h-1m-6-1a1 1 0 001 1h1'],
        'returns' => ['Return Reports', Categories\ReturnReports::class, 'M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6'],
        'website' => ['Website Reports', Categories\WebsiteReports::class, 'M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9'],
        'supplier' => ['Supplier Reports', Categories\SupplierReports::class, 'M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4'],
        'staff' => ['Staff Reports', Categories\StaffReports::class, 'M10 6H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V8a2 2 0 00-2-2h-5m-4 0V5a2 2 0 114 0v1m-4 0a2 2 0 104 0m-5 8a2 2 0 100-4 2 2 0 000 4zm0 0c1.306 0 2.417.835 2.83 2M9 14a3.001 3.001 0 00-2.83 2M15 11h3m-3 4h2'],
        'tax' => ['Tax & Accounting', Categories\TaxReports::class, 'M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z'],
    ];

    private static ?array $cache = null;

    /** @return array<string, array{label: string, icon: string, reports: array<string, ReportDefinition>}> */
    public static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $out = [];
        foreach (self::CATEGORIES as $slug => [$label, $class, $icon]) {
            $reports = [];
            if (class_exists($class)) {
                foreach ($class::reports() as $def) {
                    $def->category = $slug;
                    $reports[$def->slug] = $def;
                }
            }
            $out[$slug] = ['label' => $label, 'icon' => $icon, 'reports' => $reports];
        }

        return self::$cache = $out;
    }

    public static function find(string $category, string $slug): ?ReportDefinition
    {
        return self::all()[$category]['reports'][$slug] ?? null;
    }

    public static function count(): int
    {
        return array_sum(array_map(fn ($c) => count($c['reports']), self::all()));
    }

    /** Flat list for the search box: [category, slug, title, purpose, category label]. $categories = a filtered all(). */
    public static function index(?array $categories = null): array
    {
        $list = [];
        foreach ($categories ?? self::all() as $cat => $c) {
            foreach ($c['reports'] as $def) {
                $list[] = ['c' => $cat, 's' => $def->slug, 't' => $def->title, 'p' => $def->purpose, 'g' => $c['label'],
                    'u' => route('admin.reports.show', [$cat, $def->slug])];
            }
        }

        return $list;
    }
}
