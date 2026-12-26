<?php

use App\Support\Access\PermissionCatalog;
use App\Support\Access\PermissionSync;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Advanced roles & permissions: modules, role inheritance, extra roles per user with expiry,
 * expiring / explained per-user overrides and a permission history. The old broad permissions
 * (content.manage, settings.manage, reports.view…) are replaced by one permission per module
 * action, per report and per settings page — and every role and user keeps exactly the access
 * they had: each old permission is translated into the new ones that cover the same routes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permission_modules', function (Blueprint $t) {
            $t->id();
            $t->string('key', 60)->unique();
            $t->string('label', 120);
            $t->string('section', 60)->index();
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->timestamps();
        });

        Schema::table('permissions', function (Blueprint $t) {
            $t->foreignId('module_id')->nullable()->after('group')->constrained('permission_modules')->nullOnDelete();
            $t->string('action', 60)->nullable()->after('module_id');
            $t->string('description')->nullable()->after('action');
            $t->boolean('is_dangerous')->default(false)->after('description');
            $t->unsignedSmallInteger('sort_order')->default(0)->after('is_dangerous');
        });

        Schema::table('roles', function (Blueprint $t) {
            $t->foreignId('parent_id')->nullable()->after('description')->constrained('roles')->nullOnDelete();
            $t->string('color', 20)->nullable()->after('parent_id');
            $t->unsignedSmallInteger('priority')->default(0)->after('color');
            $t->boolean('is_active')->default(true)->after('is_system');
        });

        // role_permissions: a real foreign key to roles (the name column stays for old code)
        Schema::table('role_permissions', function (Blueprint $t) {
            $t->foreignId('role_id')->nullable()->after('role')->constrained('roles')->cascadeOnDelete();
        });
        DB::statement('UPDATE role_permissions rp JOIN roles r ON r.name = rp.role SET rp.role_id = r.id');
        DB::table('role_permissions')->whereNull('role_id')->delete(); // rows for roles that no longer exist
        Schema::table('role_permissions', function (Blueprint $t) {
            $t->unique(['role_id', 'permission_id']);
        });

        Schema::table('user_permissions', function (Blueprint $t) {
            $t->timestamp('expires_at')->nullable()->after('type');
            $t->string('reason')->nullable()->after('expires_at');
            $t->foreignId('granted_by')->nullable()->after('reason')->constrained('users')->nullOnDelete();
            $t->index(['user_id', 'expires_at']);
        });

        Schema::create('user_roles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $t->timestamp('expires_at')->nullable();
            $t->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['user_id', 'role_id']);
            $t->index(['role_id', 'expires_at']);
        });

        Schema::create('permission_audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('event', 60);
            $t->string('subject_type', 20); // role | user
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->string('subject_label', 150)->nullable();
            $t->json('changes')->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['subject_type', 'subject_id', 'created_at']);
            $t->index('created_at');
        });

        PermissionSync::run();
        $this->translateOldPermissions();
        PermissionSync::run(prune: true);

        // A new, empty shop: older migrations left Manager with only a few permissions, so start
        // it (and Staff) from the full defaults. A shop with users keeps exactly what was translated.
        if (! DB::table('users')->exists()) {
            DB::table('role_permissions')->whereIn('role', ['manager', 'staff'])->delete();
            PermissionSync::defaults();
        }
    }

    /**
     * Frozen when this migration was written, so it does not depend on what routes/web.php looks like
     * on the day it runs. Key: the old permission sets the pages needed ("a+b" = both, a space
     * separates pages with different needs); value: the new permissions covering those pages.
     */
    private const FROM_OLD = [
        'dashboard.view' => 'dashboard.view activity_logs.view live_visitors.view',
        'content.manage' => 'home_sections.view home_sections.create home_sections.edit home_sections.delete languages.view languages.create languages.edit languages.delete translations.view translations.edit brands.view brands.create brands.edit brands.delete attributes.view attributes.create attributes.edit attributes.delete tags.view tags.create tags.edit tags.delete sale_products.view sale_products.edit blog.analytics blog.view blog.create blog.edit blog.delete ai_blog.view ai_blog.edit banners.edit banners.view banners.create banners.delete pages.view pages.create pages.edit pages.delete seo_collections.view seo_collections.create seo_collections.edit seo_collections.delete landing_pages.view landing_pages.edit landing_pages.create landing_pages.delete faqs.view faqs.create faqs.edit faqs.delete marketing.view promo_popups.view promo_popups.create promo_popups.edit promo_popups.delete flash_sales.view flash_sales.create flash_sales.edit flash_sales.delete bundles.view bundles.edit cross_sell.view cross_sell.edit cross_sell.delete',
        'categories.create' => 'categories.create',
        'categories.view' => 'categories.view',
        'categories.edit' => 'categories.edit categories.approve',
        'categories.delete' => 'categories.delete',
        'products.view' => 'products.view stock_alerts.view',
        'products.create' => 'products.import products.create',
        'products.edit' => 'products.edit products.approve stock_alerts.edit stock_alerts.delete',
        'products.delete' => 'products.delete',
        'orders.update' => 'orders.create orders.edit orders.status orders.notes checkout_leads.edit fraud.block',
        'orders.view' => 'orders.view orders.invoice checkout_leads.view fraud.view',
        'orders.delete' => 'orders.delete',
        'users.create' => 'users.create',
        'users.view' => 'users.view',
        'users.edit' => 'users.edit',
        'users.delete' => 'users.delete',
        'coupons.create' => 'coupons.create',
        'coupons.view' => 'coupons.view coupons.export',
        'coupons.edit' => 'coupons.edit',
        'coupons.delete' => 'coupons.delete',
        'reviews.view' => 'reviews.view',
        'reviews.edit' => 'reviews.edit',
        'reviews.approve' => 'reviews.approve',
        'reviews.delete' => 'reviews.delete',
        'vendors.view' => 'vendors.view',
        'vendors.edit' => 'vendors.edit',
        'vendors.approve' => 'vendors.approve',
        'vendors.suspend' => 'vendors.suspend',
        'payments.manage payments.view' => 'vendors.payouts',
        'inventory.manage' => 'suppliers.view suppliers.create suppliers.edit suppliers.delete purchases.view purchases.create purchases.edit purchases.delete purchases.receive stock.view stock.adjust stock_reasons.view stock_reasons.edit warehouses.view warehouses.create warehouses.edit warehouses.delete stock_transfers.view stock_transfers.create stock_transfers.process batches.view batches.create batches.edit batches.delete',
        'settings.manage' => 'payment_methods.view payment_methods.create payment_methods.edit payment_methods.delete system_logs.view backups.view backups.settings backups.run email_campaigns.settings redirects.view redirects.edit business.view business.edit watermark.view watermark.edit',
        'payments.view' => 'payments.view',
        'payments.manage' => 'payments.verify payments.refund',
        'returns.view' => 'returns.view',
        'returns.manage' => 'returns.process',
        'crm.view' => 'support_tickets.view crm_contacts.view crm_contacts.export crm_leads.view crm_tasks.view crm_segments.view crm_segments.export referrals.view email_campaigns.view newsletter.view notifications.view',
        'crm.manage' => 'support_tickets.reply crm_contacts.create crm_contacts.edit crm_contacts.delete crm_leads.create crm_leads.edit crm_leads.delete crm_tasks.create crm_tasks.edit crm_tasks.delete crm_segments.create crm_segments.edit crm_segments.delete crm_settings.view crm_settings.edit email_campaigns.create email_campaigns.edit email_campaigns.send referrals.edit email_campaigns.delete newsletter.delete notifications.edit',
        'reports.view' => 'page_speed.view seo_insights.view',
        'reports.view+settings.manage' => 'seo_insights.connect',
        'expenses.manage' => 'expenses.view expenses.create expenses.edit expenses.delete expenses.types',
        'invoices.manage' => 'custom_invoices.view custom_invoices.create custom_invoices.payment custom_invoices.edit custom_invoices.delete',
        'content.manage+settings.manage' => 'ai_blog.settings',
        'users.manage_roles' => 'roles.view roles.create roles.edit roles.delete roles.audit users.access',
    ];

    /**
     * new permission => list of old-permission sets, one per page it covers (a page that needed
     * two old permissions, e.g. reports.view AND settings.manage, lists both).
     */
    private function requirements(): array
    {
        $req = [];
        foreach (self::FROM_OLD as $sets => $names) {
            foreach (explode(' ', $names) as $n) {
                $req[$n] = array_map(fn ($s) => explode('+', $s), explode(' ', $sets));
            }
        }
        $catalog = PermissionCatalog::all();
        foreach (array_keys($catalog) as $n) {
            if (str_starts_with($n, 'reports.')) {
                $req[$n] = [['reports.view']];
            } elseif (str_starts_with($n, 'settings.')) {
                $req[$n] = [['settings.manage']];
            }
        }

        return array_intersect_key($req, $catalog);
    }

    /** The new permissions a holder of these old permissions gets: only those whose every page they could open before. */
    private function translate(array $oldNames, array $req): array
    {
        $have = array_flip($oldNames);
        $out = [];
        foreach ($req as $new => $sets) {
            $ok = true;
            foreach ($sets as $set) {
                foreach ($set as $p) {
                    if (! isset($have[$p])) {
                        $ok = false;
                        break 2;
                    }
                }
            }
            if ($ok) {
                $out[] = $new;
            }
        }

        return $out;
    }

    private function translateOldPermissions(): void
    {
        $req = $this->requirements();
        $ids = DB::table('permissions')->pluck('id', 'name');
        $roleOld = DB::table('role_permissions as rp')->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->get(['rp.role', 'rp.role_id', 'p.name'])->groupBy('role_id');
        foreach ($roleOld as $roleId => $rows) {
            foreach ($this->translate($rows->pluck('name')->all(), $req) as $new) {
                DB::table('role_permissions')->insertOrIgnore(['role' => $rows[0]->role, 'role_id' => $roleId, 'permission_id' => $ids[$new]]);
            }
        }
        // Per-user changes. Given: like a role, only what the user's old permissions fully covered (never a
        // payout because they could see payments). Taken away: everything that needed the old permission.
        foreach (DB::table('user_permissions as up')->join('permissions as p', 'p.id', '=', 'up.permission_id')->get(['up.*', 'p.name'])->groupBy('user_id') as $userId => $rows) {
            $denied = $rows->where('type', 'deny')->pluck('name')->all();
            $new = ['deny' => array_keys(array_filter($req, fn ($sets) => array_intersect(array_merge(...$sets), $denied))),
                'grant' => $this->translate($rows->where('type', 'grant')->pluck('name')->all(), $req)];
            foreach ($new as $type => $names) { // deny first: it wins where both apply
                foreach ($names as $name) {
                    DB::table('user_permissions')->insertOrIgnore(['user_id' => $userId, 'permission_id' => $ids[$name], 'type' => $type,
                        'created_at' => now(), 'updated_at' => now()]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('permission_audit_logs');
        Schema::dropIfExists('user_roles');
        Schema::table('user_permissions', function (Blueprint $t) {
            $t->dropIndex(['user_id', 'expires_at']);
            $t->dropConstrainedForeignId('granted_by');
            $t->dropColumn(['expires_at', 'reason']);
        });
        // the foreign key first: MySQL will not drop an index a foreign key still uses
        Schema::table('role_permissions', function (Blueprint $t) {
            $t->dropForeign(['role_id']);
        });
        Schema::table('role_permissions', function (Blueprint $t) {
            $t->dropUnique(['role_id', 'permission_id']);
            $t->dropColumn('role_id');
        });
        Schema::table('roles', function (Blueprint $t) {
            $t->dropConstrainedForeignId('parent_id');
            $t->dropColumn(['color', 'priority', 'is_active']);
        });
        Schema::table('permissions', function (Blueprint $t) {
            $t->dropConstrainedForeignId('module_id');
            $t->dropColumn(['action', 'description', 'is_dangerous', 'sort_order']);
        });
        Schema::dropIfExists('permission_modules');
    }
};
