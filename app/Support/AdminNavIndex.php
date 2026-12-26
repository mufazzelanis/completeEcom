<?php

namespace App\Support;

/**
 * Every navigable admin page, for the admin header's quick-search box. Served once by
 * GET admin/nav-index (fetched the first time the search box is used, then kept for the
 * session) instead of being embedded in every admin page's HTML.
 */
class AdminNavIndex
{
    /** @param \App\Models\User|null $user only the pages this user may open; null = every page */
    public static function all(?\App\Models\User $user = null): array
    {
        $list = self::pages();
        if ($user === null || \App\Support\Access\Access::isSuperAdmin($user)) {
            return $list;
        }

        return array_values(array_filter($list, fn ($item) => \App\Support\Access\Access::canUrl($user, $item['url'])));
    }

    private static function pages(): array
    {
        return array_merge([
            ['label' => 'Dashboard', 'url' => route('admin.dashboard'), 'group' => 'General'],
            ['label' => 'Live Visitors', 'url' => route('admin.live-visitors.index'), 'group' => 'General'],
            ['label' => 'Alerts (new orders & subscribers)', 'url' => route('admin.alerts.index'), 'group' => 'Notifications'],
            ['label' => 'Homepage Sections', 'url' => route('admin.home-sections.index'), 'group' => 'General'],
            ['label' => 'Categories', 'url' => route('admin.categories.index'), 'group' => 'Catalog'],
            ['label' => 'Subcategories', 'url' => route('admin.subcategories.index'), 'group' => 'Catalog'],
            ['label' => 'Reviews', 'url' => route('admin.reviews.index'), 'group' => 'Catalog'],
            ['label' => 'All Products', 'url' => route('admin.products.index'), 'group' => 'Products'],
            ['label' => 'Add Product', 'url' => route('admin.products.create'), 'group' => 'Products'],
            ['label' => 'Sale Products', 'url' => route('admin.sale-products.index'), 'group' => 'Products'],
            ['label' => 'Bulk Upload', 'url' => route('admin.products.bulk-upload'), 'group' => 'Products'],
            ['label' => 'Brands', 'url' => route('admin.brands.index'), 'group' => 'Products'],
            ['label' => 'Attributes', 'url' => route('admin.attributes.index'), 'group' => 'Products'],
            ['label' => 'Tags', 'url' => route('admin.tags.index'), 'group' => 'Products'],
            ['label' => 'CRM Dashboard', 'url' => route('admin.crm.dashboard'), 'group' => 'CRM'],
            ['label' => 'Customers (360)', 'url' => route('admin.crm.contacts.index'), 'group' => 'CRM'],
            ['label' => 'Leads Pipeline', 'url' => route('admin.crm.leads.index'), 'group' => 'CRM'],
            ['label' => 'Tasks & Follow-ups', 'url' => route('admin.crm.tasks.index'), 'group' => 'CRM'],
            ['label' => 'Segments', 'url' => route('admin.crm.segments.index'), 'group' => 'CRM'],
            ['label' => 'CRM Analytics', 'url' => route('admin.crm.analytics'), 'group' => 'CRM'],
            ['label' => 'CRM Settings', 'url' => route('admin.crm.settings'), 'group' => 'CRM'],
            ['label' => 'Stock Management', 'url' => route('admin.stock-management.index'), 'group' => 'Inventory'],
            ['label' => 'Stock History', 'url' => route('admin.stock-adjustments.index'), 'group' => 'Inventory'],
            ['label' => 'Stock Reasons', 'url' => route('admin.stock-reasons.index'), 'group' => 'Inventory'],
            ['label' => 'Low Stock Alerts', 'url' => route('admin.low-stock.index'), 'group' => 'Inventory'],
            ['label' => 'Warehouses', 'url' => route('admin.warehouses.index'), 'group' => 'Inventory'],
            ['label' => 'Multi-Warehouse', 'url' => route('admin.warehouse-stock.index'), 'group' => 'Inventory'],
            ['label' => 'Stock Transfers', 'url' => route('admin.stock-transfers.index'), 'group' => 'Inventory'],
            ['label' => 'Batch / Lot', 'url' => route('admin.batches.index'), 'group' => 'Inventory'],
            ['label' => 'Barcodes', 'url' => route('admin.barcodes.index'), 'group' => 'Inventory'],
            ['label' => 'SKU Management', 'url' => route('admin.sku-management.index'), 'group' => 'Inventory'],
            ['label' => 'Suppliers', 'url' => route('admin.suppliers.index'), 'group' => 'Inventory'],
            ['label' => 'Purchases', 'url' => route('admin.purchases.index'), 'group' => 'Inventory'],
            ['label' => 'All Vendors', 'url' => route('admin.vendors.index'), 'group' => 'Vendors'],
            ['label' => 'Seller Payments', 'url' => route('admin.vendor-payments.index'), 'group' => 'Vendors'],
            ['label' => 'Pending Vendor Products', 'url' => route('admin.products.index', ['approval_status' => 'pending']), 'group' => 'Vendors'],
            ['label' => 'Pending Vendor Categories', 'url' => route('admin.categories.index'), 'group' => 'Vendors'],
            ['label' => 'Orders', 'url' => route('admin.orders.index'), 'group' => 'Sales'],
            ['label' => 'Deleted Orders (trash)', 'url' => route('admin.orders.trash'), 'group' => 'Sales'],
            ['label' => 'Refund due — cancelled but paid orders', 'url' => route('admin.orders.index', ['refund' => 'due']), 'group' => 'Sales'],
            ['label' => 'Custom Invoices', 'url' => route('admin.custom-invoices.index'), 'group' => 'Sales'],
            ['label' => 'Incomplete Checkouts', 'url' => route('admin.checkout-leads.index'), 'group' => 'Sales'],
            ['label' => 'Stock Alerts', 'url' => route('admin.stock-alerts.index'), 'group' => 'Sales'],
            ['label' => 'New Custom Invoice', 'url' => route('admin.custom-invoices.create'), 'group' => 'Sales'],
            ['label' => 'Returns', 'url' => route('admin.returns.index'), 'group' => 'Sales'],
            ['label' => 'Payments', 'url' => route('admin.payments.index'), 'group' => 'Sales'],
            ['label' => 'Payment Methods', 'url' => route('admin.payment-methods.index'), 'group' => 'Sales'],
            ['label' => 'Coupons', 'url' => route('admin.coupons.index'), 'group' => 'Sales'],
            ['label' => 'Block Center (IP, device, phone block)', 'url' => route('admin.blocks.index'), 'group' => 'Fraud Checker'],
            ['label' => 'Fraud Checker', 'url' => route('admin.fraud-checker.index'), 'group' => 'Fraud Checker'],
            ['label' => 'Reports Overview', 'url' => route('admin.reports.index'), 'group' => 'Reports'],
            ['label' => 'SEO Insights (Google Search Console keywords)', 'url' => route('admin.seo-insights.index'), 'group' => 'Reports'],
            ['label' => 'Page Speed (real visitors, INP)', 'url' => route('admin.page-speed.index'), 'group' => 'Reports'],
            ['label' => 'Blog Posts', 'url' => route('admin.blog.posts.index'), 'group' => 'CMS'],
            ['label' => 'Blog Categories', 'url' => route('admin.blog.categories.index'), 'group' => 'CMS'],
            ['label' => 'AI Blog Dashboard', 'url' => route('admin.ai-blog.index'), 'group' => 'AI Blog'],
            ['label' => 'AI Blog Topic Planner', 'url' => route('admin.ai-blog.topics'), 'group' => 'AI Blog'],
            ['label' => 'AI Blog Weak Posts', 'url' => route('admin.ai-blog.weak'), 'group' => 'AI Blog'],
            ['label' => 'AI Blog Settings (API key, schedule)', 'url' => route('admin.ai-blog.settings'), 'group' => 'AI Blog'],
            ['label' => 'Banners', 'url' => route('admin.banners.index'), 'group' => 'CMS'],
            ['label' => 'Pages', 'url' => route('admin.pages.index'), 'group' => 'CMS'],
            ['label' => 'FAQs', 'url' => route('admin.faqs.index'), 'group' => 'CMS'],
            ['label' => 'Landing Pages', 'url' => route('admin.landing-pages.index'), 'group' => 'Landing Pages'],
            ['label' => 'Landing Report', 'url' => route('admin.landing-pages.report'), 'group' => 'Landing Pages'],
            ['label' => 'Landing Page Orders', 'url' => route('admin.landing-pages.orders'), 'group' => 'Landing Pages'],
            ['label' => 'Marketing Overview', 'url' => route('admin.marketing.index'), 'group' => 'Marketing'],
            ['label' => 'Flash Sales', 'url' => route('admin.flash-sales.index'), 'group' => 'Marketing'],
            ['label' => 'Promo Codes', 'url' => route('admin.promo-codes.index'), 'group' => 'Marketing'],
            ['label' => 'Bundles', 'url' => route('admin.bundles.index'), 'group' => 'Marketing'],
            ['label' => 'Cross-Sell / Upsell', 'url' => route('admin.cross-sell.index'), 'group' => 'Marketing'],
            ['label' => 'Referrals', 'url' => route('admin.referrals.index'), 'group' => 'Marketing'],
            ['label' => 'Email Campaigns', 'url' => route('admin.email-campaigns.index'), 'group' => 'Marketing'],
            ['label' => 'Notifications Overview', 'url' => route('admin.notifications.index'), 'group' => 'Notifications'],
            ['label' => 'Notification Templates', 'url' => route('admin.notifications.templates'), 'group' => 'Notifications'],
            ['label' => 'Delivery Logs', 'url' => route('admin.notifications.logs'), 'group' => 'Notifications'],
            ['label' => 'Notification Settings', 'url' => route('admin.notifications.settings'), 'group' => 'Notifications'],
            ['label' => 'Users', 'url' => route('admin.users.index'), 'group' => 'People'],
            ['label' => 'Roles & Permissions', 'url' => route('admin.roles.index'), 'group' => 'People'],
            ['label' => 'Permission Matrix (roles x modules)', 'url' => route('admin.access.matrix'), 'group' => 'People'],
            ['label' => 'Permission History (who changed access)', 'url' => route('admin.access.audit'), 'group' => 'People'],
            ['label' => 'Support Tickets', 'url' => route('admin.support-tickets.index'), 'group' => 'Support'],
            ['label' => 'Fraud Alerts', 'url' => route('admin.orders.index', ['fraud' => 1]), 'group' => 'Security'],
            ['label' => 'Activity Log', 'url' => route('admin.activity-logs.index'), 'group' => 'Security'],
            ['label' => 'Audit Logs', 'url' => route('admin.audit-logs.index'), 'group' => 'Security'],
            ['label' => 'Error Log', 'url' => route('admin.error-log.index'), 'group' => 'Security'],
            ['label' => 'Backups (Google Drive)', 'url' => route('admin.backups.index'), 'group' => 'Security'],
            // Settings sub-pages (labels match resources/views/admin/settings/layout.blade.php)
            ['label' => 'My profile & photo', 'url' => route('admin.profile'), 'group' => 'Settings'],
            ['label' => 'Two-Factor Authentication', 'url' => route('admin.two-factor.show'), 'group' => 'Settings'],
            ['label' => 'General Settings', 'url' => route('admin.settings.show', 'general'), 'group' => 'Settings'],
            ['label' => 'Branding Settings', 'url' => route('admin.settings.show', 'branding'), 'group' => 'Settings'],
            ['label' => 'Header Settings', 'url' => route('admin.settings.show', 'header'), 'group' => 'Settings'],
            ['label' => 'Footer Settings', 'url' => route('admin.settings.show', 'footer'), 'group' => 'Settings'],
            ['label' => 'Localization Settings', 'url' => route('admin.settings.show', 'localization'), 'group' => 'Settings'],
            ['label' => 'Languages', 'url' => route('admin.languages.index'), 'group' => 'Settings'],
            ['label' => 'Translations', 'url' => route('admin.translations.index'), 'group' => 'Settings'],
            ['label' => 'Currency Settings', 'url' => route('admin.settings.show', 'currency'), 'group' => 'Settings'],
            ['label' => 'Tax Settings', 'url' => route('admin.settings.show', 'tax'), 'group' => 'Settings'],
            ['label' => 'Shipping Settings', 'url' => route('admin.settings.show', 'shipping'), 'group' => 'Settings'],
            ['label' => 'Payment Gateway Settings', 'url' => route('admin.settings.show', 'payment'), 'group' => 'Settings'],
            ['label' => 'Order Settings', 'url' => route('admin.settings.show', 'orders'), 'group' => 'Settings'],
            ['label' => 'Invoice Settings', 'url' => route('admin.settings.show', 'invoice'), 'group' => 'Settings'],
            ['label' => 'Email & SMTP Settings', 'url' => route('admin.settings.show', 'email'), 'group' => 'Settings'],
            ['label' => 'SMS & WhatsApp Settings', 'url' => route('admin.settings.show', 'sms'), 'group' => 'Settings'],
            ['label' => 'Notification Channel Settings', 'url' => route('admin.settings.show', 'notifications'), 'group' => 'Settings'],
            ['label' => 'SEO Settings', 'url' => route('admin.settings.show', 'seo'), 'group' => 'Settings'],
            ['label' => 'Facebook Pixel Settings', 'url' => route('admin.settings.show', 'facebook_pixel'), 'group' => 'Settings'],
            ['label' => 'Google Analytics & Ads Settings', 'url' => route('admin.settings.show', 'google_ads'), 'group' => 'Settings'],
            ['label' => 'Advertisements Settings', 'url' => route('admin.settings.show', 'ads'), 'group' => 'Settings'],
            ['label' => 'Social Media Settings', 'url' => route('admin.settings.show', 'social'), 'group' => 'Settings'],
            ['label' => 'Page Settings', 'url' => route('admin.settings.show', 'pages'), 'group' => 'Settings'],
            ['label' => 'Theme & Design Settings', 'url' => route('admin.settings.show', 'theme'), 'group' => 'Settings'],
            ['label' => 'Security Settings', 'url' => route('admin.settings.show', 'security'), 'group' => 'Settings'],
            ['label' => 'Speed & Traffic (page cache)', 'url' => route('admin.settings.show', 'performance'), 'group' => 'Settings'],
            ['label' => 'Maintenance Settings', 'url' => route('admin.settings.show', 'maintenance'), 'group' => 'Settings'],
            ['label' => 'API & Integration Settings', 'url' => route('admin.settings.show', 'api'), 'group' => 'Settings'],
        ], self::reports());
    }

    /** Every Report Center report (and Expenses), searchable by name and purpose. */
    private static function reports(): array
    {
        $list = array_map(fn ($r) => ['label' => $r['t'] . ' (' . $r['p'] . ')', 'url' => $r['u'], 'group' => 'Reports · ' . $r['g']], \App\Reports\ReportRegistry::index());
        $list[] = ['label' => 'Expenses (business costs)', 'url' => route('admin.expenses.index'), 'group' => 'Reports'];

        return $list;
    }
}
