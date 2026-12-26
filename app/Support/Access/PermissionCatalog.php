<?php

namespace App\Support\Access;

use App\Reports\ReportRegistry;
use Illuminate\Routing\Route;

/**
 * The single source of truth for admin permissions.
 *
 * Every admin route maps to exactly one permission here (see forRoute()). A route that maps to
 * nothing is admin-only, so a new page is locked until someone adds it to this list; the
 * `access:audit` command and AccessControlTest catch that.
 *
 * Permission names are "<module>.<action>". Each report has its own "reports.<category>.<slug>"
 * and each settings page its own "settings.<group>". The list is synced to the permissions /
 * permission_modules tables by `php artisan access:sync`, which a migration also runs.
 */
class PermissionCatalog
{
    /** Readable labels for the common actions; a module can override them. */
    public const ACTIONS = [
        'view' => 'View', 'create' => 'Create', 'edit' => 'Edit', 'delete' => 'Delete', 'export' => 'Export',
        'approve' => 'Approve / reject', 'import' => 'Bulk import', 'status' => 'Change status',
    ];

    /** Route-name endings and the action they mean when a module does not say otherwise. */
    private const SUFFIX = [
        'index' => 'view', 'show' => 'view', 'data' => 'view', 'ids' => 'view', 'analytics' => 'view', 'stats' => 'view',
        'view' => 'view', 'logs' => 'view', 'report' => 'view', 'lookup' => 'view', 'feed' => 'view', 'summary' => 'view',
        'search' => 'view', 'suggest' => 'view', 'document' => 'view', 'preview' => 'view', 'orders' => 'view',
        'edit' => 'edit', 'create' => 'create', 'store' => 'create', 'duplicate' => 'create', 'quick-create' => 'create',
        'destroy' => 'delete', 'clear-all' => 'delete',
        'export' => 'export', 'download' => 'export',
    ];

    /** Routes every panel user may open (their own 2FA, alerts bell, PWA files). */
    public const ALWAYS = ['admin.two-factor.', 'admin.profile', 'admin.alerts.', 'admin.manifest', 'admin.sw'];

    /** Dangerous permissions are flagged in the role editor and the audit log. */
    private const DANGEROUS = [
        'users.delete', 'users.access', 'roles.create', 'roles.edit', 'roles.delete', 'payments.refund', 'vendors.payouts',
        'backups.run', 'backups.settings', 'settings.security', 'settings.payment', 'settings.api', 'settings.email',
        'settings.maintenance', 'payment_methods.edit', 'orders.delete', 'orders.purge', 'products.delete', 'reports.rebuild',
    ];

    /**
     * section => [module key => [label, actions (action => label|null), routes (prefix or exact name), map (route => action or full permission)]]
     */
    public static function sections(): array
    {
        $crud = ['view' => null, 'create' => null, 'edit' => null, 'delete' => null];

        return [
            'Overview' => [
                'dashboard' => ['Dashboard & search', ['view' => null], ['admin.dashboard', 'admin.dashboard.', 'admin.search.', 'admin.nav-index']],
                'live_visitors' => ['Live visitors', ['view' => null], ['admin.live-visitors.']],
                'activity_logs' => ['Activity & conversion logs', ['view' => null], ['admin.activity-logs.', 'admin.facebook-conversion-logs.']],
            ],
            'Catalog' => [
                'products' => ['Products', $crud + ['approve' => null, 'import' => 'Bulk upload'], ['admin.products.'], [
                    'admin.products.approve' => 'approve', 'admin.products.reject' => 'approve', 'admin.products.quick-stock' => 'stock.adjust',
                    'admin.products.bulk-upload' => 'import', 'admin.products.bulk-upload.import' => 'import', 'admin.products.bulk-upload.template' => 'import',
                    'admin.products.bulk-upload.status' => 'import', 'admin.products.bulk-upload.status-data' => 'import', 'admin.products.bundle-options' => 'view',
                ]],
                'categories' => ['Categories & subcategories', $crud + ['approve' => null], ['admin.categories.', 'admin.subcategories.'], [
                    'admin.categories.approve' => 'approve', 'admin.categories.reject' => 'approve',
                ]],
                'brands' => ['Brands', $crud, ['admin.brands.']],
                'attributes' => ['Attributes', $crud, ['admin.attributes.']],
                'tags' => ['Tags', $crud, ['admin.tags.']],
                'reviews' => ['Reviews', ['view' => null, 'edit' => null, 'delete' => null, 'approve' => null], ['admin.reviews.'], ['admin.reviews.approve' => 'approve']],
                'bundles' => ['Bundles', ['view' => null, 'edit' => 'Edit bundle items'], ['admin.bundles.'], ['admin.bundles.manage' => 'view']],
                'cross_sell' => ['Cross-sell', ['view' => null, 'edit' => null, 'delete' => null], ['admin.cross-sell.'], ['admin.cross-sell.manage' => 'view', 'admin.cross-sell.store' => 'edit']],
                'stock_alerts' => ['Back-in-stock requests', ['view' => null, 'edit' => 'Mark notified', 'delete' => null], ['admin.stock-alerts.']],
            ],
            'Sales' => [
                'orders' => ['Orders', ['view' => null, 'create' => 'Create order', 'edit' => 'Edit order', 'status' => null, 'notes' => 'Notes & remarks', 'invoice' => 'Print invoice', 'delete' => 'Delete (move to trash)', 'restore' => 'Restore from trash', 'purge' => 'Delete permanently'], ['admin.orders.'], [
                    'admin.orders.bulk-delete' => 'delete', 'admin.orders.trash' => 'delete', 'admin.orders.trash.restore' => 'restore', 'admin.orders.trash.purge' => 'purge',
                    'admin.orders.status' => 'status', 'admin.orders.bulk-status' => 'status', 'admin.orders.invoice' => 'invoice',
                    'admin.orders.note' => 'notes', 'admin.orders.remarks.store' => 'notes', 'admin.orders.remarks.destroy' => 'notes', 'admin.orders.remarks.pin' => 'notes',
                    'admin.orders.fraud-checker' => 'view', 'admin.orders.quick' => 'view', 'admin.orders.fraud-recheck' => 'edit',
                ]],
                'checkout_leads' => ['Incomplete orders (checkout leads)', ['view' => null, 'edit' => 'Follow up / settings'], ['admin.checkout-leads.']],
                'returns' => ['Returns & exchanges', ['view' => null, 'process' => 'Approve / process'], ['admin.returns.'], [
                    'admin.returns.approve' => 'process', 'admin.returns.complete' => 'process', 'admin.returns.inProgress' => 'process', 'admin.returns.reject' => 'process', 'admin.returns.status' => 'process',
                ]],
                'payments' => ['Payments', ['view' => null, 'verify' => 'Verify / reject', 'refund' => 'Refund'], ['admin.payments.'], [
                    'admin.payments.verify' => 'verify', 'admin.payments.reject' => 'verify', 'admin.payments.refund' => 'refund',
                ]],
                'coupons' => ['Coupons & promo codes', $crud + ['export' => 'Download codes'], ['admin.coupons.', 'admin.promo-codes.']],
                'custom_invoices' => ['Custom invoices', $crud + ['payment' => 'Record payment'], ['admin.custom-invoices.'], [
                    'admin.custom-invoices.pdf' => 'view', 'admin.custom-invoices.payment' => 'payment',
                ]],
                'fraud' => ['Fraud checker & block center', ['view' => null, 'block' => 'Block / unblock'], ['admin.fraud-checker.', 'admin.blocks.'], ['admin.fraud-checker.check' => 'view']],
                'flash_sales' => ['Flash sales', $crud, ['admin.flash-sales.'], ['admin.flash-sales.products.search' => 'view']],
                'sale_products' => ['Sale products', ['view' => null, 'edit' => null], ['admin.sale-products.'], ['admin.sale-products.clear-all' => 'edit']],
            ],
            'CRM & Messaging' => [
                'crm_contacts' => ['CRM customers', $crud + ['export' => null], ['admin.crm.dashboard', 'admin.crm.analytics', 'admin.crm.contacts.', 'admin.crm.activities.', 'admin.crm.tags.'], [
                    'admin.crm.contacts.activities.store' => 'edit', 'admin.crm.contacts.refresh' => 'edit', 'admin.crm.contacts.tags' => 'edit', 'admin.crm.contacts.bulk' => 'edit',
                    'admin.crm.tags.store' => 'edit', 'admin.crm.tags.update' => 'edit', 'admin.crm.tags.destroy' => 'edit',
                ]],
                'crm_leads' => ['CRM leads', $crud, ['admin.crm.leads.'], ['admin.crm.leads.activities.store' => 'edit', 'admin.crm.leads.convert' => 'edit', 'admin.crm.leads.move' => 'edit']],
                'crm_segments' => ['CRM segments', $crud + ['export' => null], ['admin.crm.segments.'], ['admin.crm.segments.presets' => 'create', 'admin.crm.segments.preview' => 'edit']],
                'crm_tasks' => ['CRM tasks', $crud, ['admin.crm.tasks.'], ['admin.crm.tasks.complete' => 'edit', 'admin.crm.tasks.reopen' => 'edit']],
                'crm_settings' => ['CRM settings', ['view' => null, 'edit' => null], ['admin.crm.settings', 'admin.crm.settings.']],
                'email_campaigns' => ['Email campaigns', $crud + ['send' => 'Send / pause / retry', 'settings' => 'Sending account'], ['admin.email-campaigns.'], [
                    'admin.email-campaigns.account' => 'settings', 'admin.email-campaigns.account.save' => 'settings', 'admin.email-campaigns.account.test' => 'settings',
                    'admin.email-campaigns.send' => 'send', 'admin.email-campaigns.pause' => 'send', 'admin.email-campaigns.resume' => 'send', 'admin.email-campaigns.retry' => 'send', 'admin.email-campaigns.test' => 'send',
                    'admin.email-campaigns.deliverability' => 'view', 'admin.email-campaigns.suppressions' => 'view', 'admin.email-campaigns.preview' => 'edit', 'admin.email-campaigns.upload-image' => 'edit',
                    'admin.email-campaigns.suppressions.store' => 'edit', 'admin.email-campaigns.suppressions.destroy' => 'edit',
                ]],
                'notifications' => ['Notification templates & logs', ['view' => null, 'edit' => null], ['admin.notifications.'], ['admin.notifications.templates.create' => 'view', 'admin.notifications.templates.edit' => 'view', 'admin.notifications.seed' => 'edit', 'admin.notifications.settings' => 'view']],
                'newsletter' => ['Newsletter subscribers', ['view' => null, 'delete' => null], ['admin.newsletter.']],
                'referrals' => ['Referrals', ['view' => null, 'edit' => 'Rewards & settings'], ['admin.referrals.'], ['admin.referrals.settings' => 'view']],
                'support_tickets' => ['Support tickets', ['view' => null, 'reply' => 'Reply / change status'], ['admin.support-tickets.'], ['admin.support-tickets.reply' => 'reply', 'admin.support-tickets.status' => 'reply']],
            ],
            'Content & Marketing' => [
                'marketing' => ['Marketing hub', ['view' => null], ['admin.marketing.']],
                'landing_pages' => ['Landing pages', $crud, ['admin.landing-pages.'], ['admin.landing-pages.preview-upload' => 'edit']],
                'home_sections' => ['Homepage sections', $crud, ['admin.home-sections.'], ['admin.home-sections.just-for-you' => 'edit']],
                'banners' => ['Banners', $crud, ['admin.banners.']],
                'promo_popups' => ['Promo popups', $crud, ['admin.promo-popups.'], ['admin.promo-popups.products' => 'view', 'admin.promo-popups.reset' => 'edit']],
                'pages' => ['CMS pages', $crud, ['admin.pages.']],
                'blog' => ['Blog posts & categories', $crud + ['analytics' => 'Blog analytics'], ['admin.blog.'], [
                    'admin.blog.analytics' => 'analytics', 'admin.blog.analytics.visits' => 'analytics', 'admin.blog.analytics.show' => 'analytics', 'admin.blog.product-search' => 'view',
                ]],
                'ai_blog' => ['AI blog writer', ['view' => null, 'edit' => 'Topics & runs', 'settings' => null], ['admin.ai-blog.'], [
                    'admin.ai-blog.settings' => 'settings', 'admin.ai-blog.settings.save' => 'settings', 'admin.ai-blog.settings.test' => 'settings', 'admin.ai-blog.weak' => 'view',
                    'admin.ai-blog.topics' => 'view', 'admin.ai-blog.suggest' => 'edit', 'admin.ai-blog.suggestions.add' => 'edit', 'admin.ai-blog.topics.store' => 'edit',
                ]],
                'faqs' => ['FAQs', $crud, ['admin.faqs.']],
                'seo_collections' => ['SEO collections', $crud, ['admin.seo-collections.']],
                'languages' => ['Languages', $crud, ['admin.languages.']],
                'translations' => ['Translations', ['view' => null, 'edit' => null], ['admin.translations.']],
            ],
            'Inventory' => [
                'stock' => ['Stock levels & adjustments', ['view' => null, 'adjust' => 'Adjust stock'], ['admin.stock-management.', 'admin.stock-adjustments.', 'admin.low-stock.', 'admin.barcodes.', 'admin.sku-management.', 'admin.warehouse-stock.'], [
                    'admin.stock-adjustments.create' => 'adjust',
                ], 'adjust'],
                'warehouses' => ['Warehouses', $crud, ['admin.warehouses.']],
                'stock_transfers' => ['Stock transfers', ['view' => null, 'create' => null, 'process' => 'Dispatch / complete / cancel'], ['admin.stock-transfers.'], [
                    'admin.stock-transfers.dispatch' => 'process', 'admin.stock-transfers.complete' => 'process', 'admin.stock-transfers.cancel' => 'process',
                ]],
                'batches' => ['Batches & expiry', $crud, ['admin.batches.']],
                'suppliers' => ['Suppliers', $crud, ['admin.suppliers.']],
                'purchases' => ['Purchases', $crud + ['receive' => 'Receive stock'], ['admin.purchases.'], ['admin.purchases.receive' => 'receive']],
                'stock_reasons' => ['Stock reasons', ['view' => null, 'edit' => null], ['admin.stock-reasons.']],
            ],
            'Reports & Finance' => [
                'reports' => ['Report Center', ['view' => 'Open Report Center', 'export' => 'Export CSV / Excel / print', 'rebuild' => 'Refresh report data'], ['admin.reports.'], [
                    'admin.reports.rebuild' => 'rebuild',
                ]],
                'expenses' => ['Expenses', $crud + ['types' => 'Manage expense types'], ['admin.expenses.', 'admin.expense-categories.'], [
                    'admin.expense-categories.store' => 'types', 'admin.expense-categories.destroy' => 'types',
                ]],
                'seo_insights' => ['SEO insights (Search Console)', ['view' => null, 'connect' => 'Connect / sync'], ['admin.seo-insights.'], [
                    'admin.seo-insights.connect' => 'connect', 'admin.seo-insights.disconnect' => 'connect', 'admin.seo-insights.oauth.start' => 'connect',
                    'admin.seo-insights.oauth.callback' => 'connect', 'admin.seo-insights.sync' => 'view', 'admin.seo-insights.test' => 'view',
                ]],
                'page_speed' => ['Page speed', ['view' => null], ['admin.page-speed.']],
            ],
            'People' => [
                'users' => ['Users', $crud + ['access' => 'Manage a user’s roles & permissions'], ['admin.users.'], ['admin.users.photo' => 'edit', 'admin.users.photo.remove' => 'edit', 'admin.users.access' => 'access', 'admin.users.access.update' => 'access']],
                'roles' => ['Roles & permissions', $crud + ['audit' => 'View permission history'], ['admin.roles.', 'admin.access.'], [
                    'admin.access.matrix' => 'view', 'admin.access.audit' => 'audit', 'admin.roles.clone' => 'create',
                ]],
                'vendors' => ['Vendors', ['view' => null, 'edit' => null, 'approve' => 'Approve / reject', 'suspend' => 'Suspend', 'payouts' => 'Payouts'], ['admin.vendors.', 'admin.vendor-payments.'], [
                    'admin.vendors.approve' => 'approve', 'admin.vendors.approve-profile' => 'approve', 'admin.vendors.reject' => 'approve', 'admin.vendors.reject-profile' => 'approve',
                    'admin.vendors.request-correction' => 'edit', 'admin.vendors.suspend' => 'suspend', 'admin.vendors.payout' => 'payouts', 'admin.vendor-payments.index' => 'payouts',
                ]],
            ],
            'Settings & System' => [
                'settings' => ['Settings pages', self::settingsActions(), ['admin.settings']],
                'payment_methods' => ['Payment methods', $crud, ['admin.payment-methods.']],
                'business' => ['Business info', ['view' => null, 'edit' => null], ['admin.business.']],
                'redirects' => ['Redirects & 404s', ['view' => null, 'edit' => null], ['admin.redirects.']],
                'watermark' => ['Image watermark', ['view' => null, 'edit' => null], ['admin.watermark.'], ['admin.watermark.preview' => 'view']],
                'backups' => ['Backups', ['view' => null, 'run' => 'Run backup', 'settings' => 'Backup settings'], ['admin.backups.'], [
                    'admin.backups.run' => 'run', 'admin.backups.settings' => 'settings', 'admin.backups.drive.connect' => 'settings',
                    'admin.backups.drive.disconnect' => 'settings', 'admin.backups.drive.callback' => 'settings',
                ]],
                'cache' => ['Cache', ['clear' => 'Clear cache'], ['admin.cache.'], ['admin.cache.clear' => 'clear']],
                'system_logs' => ['Error log & audit log', ['view' => null, 'solve' => 'Mark errors as solved'], ['admin.error-log.', 'admin.audit-logs.'], ['admin.error-log.solved' => 'solve']],
            ],
        ];
    }

    /** Settings groups (Admin › Settings › …) — each its own permission "settings.<group>". */
    public const SETTINGS_GROUPS = [
        'general', 'branding', 'header', 'footer', 'localization', 'currency', 'tax', 'shipping', 'payment', 'orders', 'invoice',
        'email', 'sms', 'seo', 'social', 'notifications', 'theme', 'security', 'maintenance', 'api', 'pages',
        'facebook_pixel', 'google_ads', 'ads', 'fraud_checker', 'categories_display', 'shop_ranking', 'performance',
    ];

    private static function settingsActions(): array
    {
        $a = [];
        foreach (self::SETTINGS_GROUPS as $g) {
            $a[$g] = ucwords(str_replace('_', ' ', $g));
        }

        return $a;
    }

    /**
     * Every permission: name => [module, action, label, section, module label, dangerous].
     * Report permissions are added per category from the Report Center registry.
     */
    public static function all(): array
    {
        static $all = null;
        if ($all !== null) {
            return $all;
        }
        $all = [];
        foreach (self::sections() as $section => $modules) {
            foreach ($modules as $key => $m) {
                foreach ($m[1] as $action => $label) {
                    $name = "{$key}.{$action}";
                    $all[$name] = ['module' => $key, 'action' => $action, 'label' => $label ?? (self::ACTIONS[$action] ?? ucfirst($action)),
                        'section' => $section, 'module_label' => $m[0], 'dangerous' => in_array($name, self::DANGEROUS, true)];
                }
            }
            if ($section === 'Reports & Finance') {
                foreach (ReportRegistry::CATEGORIES as $cat => [$catLabel]) {
                    foreach (array_keys(ReportRegistry::all()[$cat]['reports'] ?? []) as $slug) {
                        $def = ReportRegistry::find($cat, $slug);
                        $all["reports.{$cat}.{$slug}"] = ['module' => "reports_{$cat}", 'action' => $slug, 'label' => $def?->title ?? $slug,
                            'section' => 'Reports', 'module_label' => "Reports · {$catLabel}", 'dangerous' => false];
                    }
                }
            }
        }

        return $all;
    }

    /** Modules in display order: key => [label, section]. */
    public static function modules(): array
    {
        $out = [];
        foreach (self::all() as $p) {
            $out[$p['module']] ??= ['label' => $p['module_label'], 'section' => $p['section']];
        }

        return $out;
    }

    /**
     * The permission a route needs: a name, '*' for any panel user, or null when the route is
     * not in the catalog (then only an admin may open it).
     */
    public static function forRoute(?Route $route): ?string
    {
        $name = $route?->getName();
        if (! $name) {
            return null;
        }
        foreach (self::ALWAYS as $p) {
            if ($name === rtrim($p, '.') || str_starts_with($name, $p)) {
                return '*';
            }
        }

        // Report Center: one permission per report, the category page needs any report in it.
        if (str_starts_with($name, 'admin.reports.')) {
            $cat = self::param($route, 'category') ?? ($route->defaults['category'] ?? null);
            $slug = self::param($route, 'report');
            return match (true) {
                $name === 'admin.reports.rebuild' => 'reports.rebuild',
                $name === 'admin.reports.index' => 'reports.view',
                $cat && $slug && $name === 'admin.reports.export' => "reports.{$cat}.{$slug}&reports.export",
                $cat && $slug => "reports.{$cat}.{$slug}",
                str_ends_with($name, '.download') => 'reports.export',
                (bool) $cat => "reports.{$cat}.*",
                default => 'reports.view',
            };
        }

        if ($name === 'admin.settings' || str_starts_with($name, 'admin.settings.')) {
            $group = (string) (self::param($route, 'group') ?? 'general');
            return match ($name) {
                'admin.settings.test-email' => 'settings.email',
                'admin.settings.test-telegram', 'admin.settings.test-telegram-order' => 'settings.notifications',
                default => in_array($group, self::SETTINGS_GROUPS, true) ? "settings.{$group}" : null,
            };
        }

        return self::resolveName($name);
    }

    /** A route parameter, or null when the route is not bound to a request (sidebar checks, audits). */
    private static function param(Route $route, string $key): ?string
    {
        try {
            $v = $route->parameter($key);
        } catch (\LogicException) {
            $v = $route->parameters[$key] ?? null;
        }

        return $v === null ? null : (string) (is_object($v) ? ($v->getRouteKey() ?? '') : $v);
    }

    /** Catalog lookup by route name alone (cached per request). */
    public static function resolveName(string $name): ?string
    {
        static $cache = [];
        if (array_key_exists($name, $cache)) {
            return $cache[$name];
        }
        $best = null;
        $bestLen = -1;
        foreach (self::sections() as $modules) {
            foreach ($modules as $key => $m) {
                $map = $m[3] ?? [];
                if (isset($map[$name])) {
                    $a = $map[$name];
                    return $cache[$name] = str_contains($a, '.') ? $a : "{$key}.{$a}";
                }
                foreach ($m[2] as $prefix) {
                    $hit = $name === rtrim($prefix, '.') || (str_ends_with($prefix, '.') && str_starts_with($name, $prefix));
                    if ($hit && strlen($prefix) > $bestLen) {
                        $bestLen = strlen($prefix);
                        $best = [$key, $m, $prefix];
                    }
                }
            }
        }
        if (! $best) {
            return $cache[$name] = null;
        }
        [$key, $m, $prefix] = $best;
        $actions = $m[1];
        $last = substr($name, strrpos($name, '.') + 1);
        $action = self::SUFFIX[$last] ?? null;
        $writes = array_values(array_diff(array_keys($actions), ['view']));
        $fallbackWrite = $m[4] ?? (array_key_exists('edit', $actions) ? 'edit' : ($writes[0] ?? null));
        if ($action === null || ! array_key_exists($action, $actions)) {
            // a GET page without a known ending is viewing; anything else is a change
            $route = app('router')->getRoutes()->getByName($name);
            $isGet = $route && in_array('GET', $route->methods(), true);
            $action = $isGet && array_key_exists('view', $actions) && ! in_array($action, ['create', 'delete'], true) ? 'view' : $fallbackWrite;
        }

        return $cache[$name] = $action ? "{$key}.{$action}" : null;
    }
}
