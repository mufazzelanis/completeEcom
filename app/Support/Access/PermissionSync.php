<?php

namespace App\Support\Access;

use Illuminate\Support\Facades\DB;

/** Writes the PermissionCatalog into permission_modules / permissions (idempotent). */
class PermissionSync
{
    /** Kept from Manager: access control, vendor approval, sign-in/payment/system settings, deleting orders and users. */
    private const NOT_MANAGER = [
        'orders.delete', 'orders.restore', 'orders.purge', 'users.delete', 'users.access', 'vendors.approve', 'vendors.suspend',
        'email_campaigns.settings', 'ai_blog.settings', 'seo_insights.connect',
    ];

    private const NOT_MANAGER_MODULES = ['roles', 'settings', 'payment_methods', 'business', 'redirects', 'watermark', 'backups', 'system_logs'];

    private const STAFF = [
        'dashboard.view', 'live_visitors.view', 'activity_logs.view', 'products.view', 'categories.view', 'reviews.view', 'reviews.approve', 'stock_alerts.view',
        'orders.view', 'orders.create', 'orders.edit', 'orders.status', 'orders.notes', 'orders.invoice', 'checkout_leads.view', 'checkout_leads.edit',
        'returns.view', 'fraud.view', 'fraud.block', 'crm_contacts.view', 'crm_leads.view', 'crm_segments.view', 'crm_tasks.view',
        'email_campaigns.view', 'notifications.view', 'newsletter.view', 'referrals.view', 'support_tickets.view',
    ];

    /** @return array{modules:int, permissions:int, pruned:int} */
    public static function run(bool $prune = false): array
    {
        $now = now();
        $order = 0;
        $moduleIds = [];
        foreach (PermissionCatalog::modules() as $key => $m) {
            DB::table('permission_modules')->updateOrInsert(['key' => $key], [
                'label' => $m['label'], 'section' => $m['section'], 'sort_order' => ++$order, 'updated_at' => $now,
            ]);
            $moduleIds[$key] = DB::table('permission_modules')->where('key', $key)->value('id');
        }
        DB::table('permission_modules')->whereNull('created_at')->update(['created_at' => $now]);

        $order = 0;
        foreach (PermissionCatalog::all() as $name => $p) {
            $row = [
                'display_name' => $p['label'], 'group' => $p['module_label'], 'module_id' => $moduleIds[$p['module']] ?? null,
                'action' => mb_substr($p['action'], 0, 60), 'is_dangerous' => $p['dangerous'], 'sort_order' => ++$order, 'updated_at' => $now,
            ];
            if (DB::table('permissions')->where('name', $name)->exists()) {
                DB::table('permissions')->where('name', $name)->update($row);
            } else {
                DB::table('permissions')->insert($row + ['name' => $name, 'created_at' => $now]);
            }
        }

        $pruned = 0;
        if ($prune) {
            // removes role/user assignments of permissions that no longer exist (FK cascade)
            $pruned = DB::table('permissions')->whereNotIn('name', array_keys(PermissionCatalog::all()))->delete();
            DB::table('permission_modules')->whereNotIn('key', array_keys(PermissionCatalog::modules()))->delete();
        }
        Access::flush();

        return ['modules' => count($moduleIds), 'permissions' => count(PermissionCatalog::all()), 'pruned' => $pruned];
    }

    /** Starting permissions for Manager and Staff; a role that already has any is left as it is. */
    public static function defaults(): void
    {
        $manager = array_keys(array_filter(PermissionCatalog::all(),
            fn ($p, $name) => ! in_array($p['module'], self::NOT_MANAGER_MODULES, true) && ! in_array($name, self::NOT_MANAGER, true), ARRAY_FILTER_USE_BOTH));

        foreach (['manager' => $manager, 'staff' => self::STAFF] as $role => $names) {
            $roleId = DB::table('roles')->where('name', $role)->value('id');
            if (! $roleId || DB::table('role_permissions')->where('role_id', $roleId)->exists()) {
                continue;
            }
            DB::table('role_permissions')->insert(DB::table('permissions')->whereIn('name', $names)->pluck('id')
                ->map(fn ($id) => ['role' => $role, 'role_id' => $roleId, 'permission_id' => $id])->all());
        }
        Access::flush();
    }
}
