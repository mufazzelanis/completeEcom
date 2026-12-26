<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\Access\Access;
use App\Support\Access\HideForbidden;
use App\Support\Access\PermissionCatalog;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Roles & permissions: every admin route is covered, and access follows roles, parents, extra roles and per-user changes. */
class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::set('two_factor_enabled', '0');
        Setting::set('timezone', 'Asia/Dhaka');
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    private function role(string $name, array $permissions, ?Role $parent = null): Role
    {
        $role = Role::create(['name' => $name, 'display_name' => ucfirst($name), 'can_access_admin' => true, 'is_system' => false, 'parent_id' => $parent?->id]);
        $role->syncPermissionIds($this->ids($permissions));
        Access::flush();

        return $role;
    }

    private function ids(array $names): array
    {
        $ids = DB::table('permissions')->whereIn('name', $names)->pluck('id')->all();
        $this->assertCount(count($names), $ids, 'unknown permission in: ' . implode(', ', $names));

        return $ids;
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role]);
    }

    public function test_every_admin_route_has_a_permission(): void
    {
        $this->artisan('access:audit')->assertSuccessful();
    }

    public function test_each_report_and_its_export_is_its_own_permission(): void
    {
        $this->role('viewer', ['reports.sales.daily-sales']);
        $u = $this->user('viewer');

        $this->actingAs($u)->get(route('admin.reports.show', ['sales', 'daily-sales']))->assertOk()
            ->assertDontSee('format=csv', false)
            ->assertDontSee(route('admin.reports.show', ['sales', 'monthly-sales']), false);
        $this->get(route('admin.reports.category', 'sales'))->assertRedirect(route('admin.reports.show', ['sales', 'daily-sales']));
        $this->get(route('admin.reports.show', ['sales', 'monthly-sales']))->assertForbidden();
        $this->get(route('admin.reports.category', 'finance'))->assertForbidden();
        $this->get(route('admin.reports.export', ['sales', 'daily-sales']))->assertForbidden();

        DB::table('role_permissions')->insert(['role' => 'viewer', 'role_id' => Role::where('name', 'viewer')->value('id'), 'permission_id' => $this->ids(['reports.export'])[0]]);
        Access::flush();
        $this->get(route('admin.reports.export', ['sales', 'daily-sales']))->assertOk();
        $this->get(route('admin.reports.export', ['sales', 'monthly-sales']))->assertForbidden();
    }

    public function test_each_settings_page_is_its_own_permission(): void
    {
        $this->role('seo', ['settings.seo']);
        $this->actingAs($this->user('seo'))->get(route('admin.settings.show', 'seo'))->assertOk()
            ->assertDontSee(route('admin.settings.show', 'payment'), false);
        $this->get(route('admin.settings.show', 'payment'))->assertForbidden();
    }

    public function test_a_user_without_the_dashboard_lands_on_a_page_they_can_open(): void
    {
        $this->role('tax', ['settings.tax']);
        $this->actingAs($this->user('tax'))->get(route('admin.dashboard'))->assertRedirect(route('admin.settings.show', 'tax'));
    }

    public function test_parent_roles_are_inherited_and_a_role_that_is_off_gives_nothing(): void
    {
        $base = $this->role('base', ['brands.view']);
        $mid = $this->role('mid', ['tags.view'], $base);
        $this->role('top', ['faqs.view'], $mid);
        $u = $this->user('top');
        $this->assertTrue($u->hasPermission('brands.view') && $u->hasPermission('tags.view') && $u->hasPermission('faqs.view'));

        $mid->update(['is_active' => false]);
        Access::flush();
        $this->assertTrue($u->hasPermission('faqs.view'));
        $this->assertFalse($u->hasPermission('tags.view'));
        $this->assertFalse($u->hasPermission('brands.view'));

        // a cycle written straight into the database must not hang
        $mid->update(['is_active' => true]);
        $base->update(['parent_id' => $mid->id]);
        Access::flush();
        $this->assertTrue($u->hasPermission('brands.view'));

        // and the editor refuses to create one
        $base->update(['parent_id' => null]);
        $this->actingAs($this->admin)->put(route('admin.roles.update', $base), ['display_name' => 'Base', 'parent_id' => $mid->id])->assertSessionHasErrors('parent_id');
    }

    public function test_extra_role_and_direct_changes_with_expiry_and_deny_wins(): void
    {
        $this->role('basic', ['orders.view', 'products.view']);
        $extra = $this->role('helper', ['brands.view', 'products.view']);
        $u = $this->user('basic');
        [$tag] = $this->ids(['tags.view']);
        [$product] = $this->ids(['products.view']);

        $this->actingAs($this->admin)->put(route('admin.users.access.update', $u), [
            'access_ready' => 1,
            'roles' => [['id' => $extra->id, 'until' => site_now()->addDay()->format('Y-m-d\TH:i')]],
            'overrides' => [
                ['id' => $tag, 'type' => 'grant', 'until' => site_now()->addHours(2)->format('Y-m-d\TH:i'), 'reason' => 'Covering for Rina'],
                ['id' => $product, 'type' => 'deny', 'until' => ''],
            ],
        ])->assertRedirect(route('admin.users.access', $u));

        $this->assertTrue($u->hasPermission('brands.view'));
        $this->assertTrue($u->hasPermission('tags.view'));
        $this->assertFalse($u->hasPermission('products.view'), 'a deny wins over two roles');
        $log = DB::table('permission_audit_logs')->where('event', 'user.access')->first();
        $this->assertSame($this->admin->id, $log->actor_id);
        $this->assertStringContainsString('Covering for Rina', $log->changes);

        // no flush here: each part must end by itself, whatever the cache holds
        $this->travel(3)->hours();
        app()->forgetInstance('access.memo');
        $this->assertFalse($u->hasPermission('tags.view'));
        $this->assertTrue($u->hasPermission('brands.view'));
        $this->travel(1)->days();
        app()->forgetInstance('access.memo');
        $this->assertFalse($u->hasPermission('brands.view'));
        $this->assertFalse($u->hasPermission('products.view'), 'no end date: still denied');

        $this->travelBack();
        $this->actingAs($this->admin)->get(route('admin.users.access', $u))->assertOk();
        $this->get(route('admin.access.audit'))->assertOk()->assertSee('Covering for Rina');
        $this->get(route('admin.access.matrix'))->assertOk();
        $this->get(route('admin.roles.index'))->assertOk();
    }

    public function test_role_editor_saves_clones_switches_and_deletes(): void
    {
        $this->actingAs($this->admin)->post(route('admin.roles.store'), [
            'display_name' => 'Packer', 'can_access_admin' => 1, 'color' => 'green', 'matrix_ready' => 1, 'permissions' => $this->ids(['orders.view', 'orders.status']),
        ])->assertRedirect(route('admin.roles.index'));
        $role = Role::where('name', 'packer')->firstOrFail();
        $u = $this->user('packer');
        $this->assertTrue($u->hasPermission('orders.status'));

        $data = ['display_name' => 'Packer', 'can_access_admin' => 1, 'color' => 'green'];
        $this->put(route('admin.roles.update', $role), $data + ['matrix_ready' => 1, 'permissions' => $this->ids(['orders.view'])]);
        $this->assertFalse($u->hasPermission('orders.status'));
        $this->assertTrue($u->hasPermission('orders.view'));

        // a form whose script did not run sends no permissions: keep what is there
        $this->put(route('admin.roles.update', $role), $data);
        $this->assertTrue($u->hasPermission('orders.view'));

        $this->post(route('admin.roles.clone', $role))->assertRedirect();
        $this->assertCount(1, Role::where('display_name', 'Packer (copy)')->firstOrFail()->ownPermissionIds());

        $this->post(route('admin.roles.toggle', $role));
        $this->assertFalse($u->hasPermission('orders.view'));

        $this->delete(route('admin.roles.destroy', $role));
        $this->assertSame('customer', $u->fresh()->role);
        $this->assertSame(['role.created', 'role.updated', 'role.cloned', 'role.disabled', 'role.deleted'], DB::table('permission_audit_logs')->orderBy('id')->pluck('event')->all());
    }

    public function test_nobody_can_give_more_than_they_have(): void
    {
        $lead = $this->role('lead', ['orders.view', 'users.view', 'users.create', 'users.edit', 'users.delete', 'users.access', 'roles.view', 'roles.create', 'roles.edit']);
        $weak = $this->role('weak', ['orders.view']);
        $strong = $this->role('strong', ['payments.refund']);
        $me = $this->user('lead');
        $worker = $this->user('weak');
        $boss = $this->user('strong');
        [$refund] = $this->ids(['payments.refund']);
        $this->actingAs($me);

        // roles: not a permission I lack, not a parent above me, not my own role, not a stronger one
        $this->put(route('admin.roles.update', $weak), ['display_name' => 'Weak', 'permissions' => [$refund]])->assertSessionHas('error');
        $this->put(route('admin.roles.update', $weak), ['display_name' => 'Weak', 'parent_id' => $strong->id])->assertSessionHas('error');
        $this->post(route('admin.roles.store'), ['display_name' => 'New', 'permissions' => [$refund]])->assertSessionHas('error');
        $this->put(route('admin.roles.update', $lead), ['display_name' => 'Lead'])->assertSessionHas('error');
        $this->put(route('admin.roles.update', $strong), ['display_name' => 'Strong'])->assertSessionHas('error');
        $this->post(route('admin.roles.clone', $strong))->assertSessionHas('error');
        $this->assertFalse($worker->hasPermission('payments.refund'));

        // users: same rules, and never myself or an admin
        $ready = ['access_ready' => 1];
        $this->put(route('admin.users.access.update', $worker), $ready + ['overrides' => [['id' => $refund, 'type' => 'grant']]])->assertSessionHas('error');
        $this->put(route('admin.users.access.update', $worker), $ready + ['roles' => [['id' => $strong->id]]])->assertSessionHas('error');
        $this->put(route('admin.users.access.update', $me), $ready)->assertSessionHas('error');
        $this->put(route('admin.users.access.update', $this->admin), $ready)->assertSessionHas('error');
        $this->put(route('admin.users.access.update', $boss), $ready)->assertSessionHas('error');
        $this->assertDatabaseCount('user_permissions', 0);
        $this->assertDatabaseCount('user_roles', 0);

        // the main role and sign-in details on the Edit User page
        $edit = fn (User $u, array $over) => $this->put(route('admin.users.update', $u), $over + ['name' => $u->name, 'email' => $u->email, 'role' => $u->role, 'is_active' => 1]);
        $edit($worker, ['role' => 'admin']);
        $edit($worker, ['role' => 'strong']);
        $edit($boss, ['email' => 'taken@example.com']);
        $this->assertSame('weak', $worker->fresh()->role);
        $this->assertNotSame('taken@example.com', $boss->fresh()->email);
        $this->post(route('admin.users.store'), ['name' => 'X', 'email' => 'x@example.com', 'password' => 'Str0ng-Passw0rd!', 'password_confirmation' => 'Str0ng-Passw0rd!', 'role' => 'admin']);
        $this->assertDatabaseMissing('users', ['email' => 'x@example.com']);
        $this->delete(route('admin.users.destroy', $boss));
        $this->assertDatabaseHas('users', ['id' => $boss->id]);

        // what they may do still works
        $this->put(route('admin.users.access.update', $worker), $ready + ['overrides' => [['id' => $this->ids(['users.view'])[0], 'type' => 'grant']]])->assertSessionHas('success');
        $this->assertTrue($worker->hasPermission('users.view'));
    }

    public function test_search_only_returns_what_the_user_may_open(): void
    {
        $this->role('catalog', ['dashboard.view', 'brands.view']);
        User::factory()->create(['name' => 'Secret Customer', 'role' => 'customer']);
        $u = $this->user('catalog');
        $this->actingAs($u)->getJson(route('admin.search.suggest', ['q' => 'Secret']))->assertOk()->assertJsonCount(0, 'customers');
        $this->actingAs($this->admin)->getJson(route('admin.search.suggest', ['q' => 'Secret']))->assertJsonCount(1, 'customers');

        $labels = array_column($this->actingAs($u)->getJson(route('admin.nav-index'))->json(), 'label');
        $this->assertContains('Brands', $labels);
        $this->assertNotContains('Orders', $labels);
    }

    public function test_sidebar_and_buttons_hide_what_the_user_may_not_use(): void
    {
        $this->role('reader', ['dashboard.view', 'brands.view']);
        $u = $this->user('reader');
        $this->actingAs($u)->get(route('admin.brands.index'))->assertOk()
            ->assertSee(route('admin.brands.index'), false)
            ->assertDontSee('data-nav-group="crm"', false)
            ->assertDontSee(route('admin.orders.index') . '"', false);

        $edit = '/admin/brands/1/edit';
        $delete = '<form x-data="{ a: b => 1 }" action="/admin/brands/1" method="POST"><input type="hidden" name="_method" value="DELETE"><button>Delete</button></form>';
        $out = HideForbidden::apply("<a href=\"{$edit}\">Edit</a><a href=\"{$edit}\">Pond's</a><a href=\"/admin/brands\">All</a>{$delete}<a href=\"/shop\">Shop</a>", $u);
        $this->assertStringContainsString("<a href=\"{$edit}\" data-no-access>Edit", $out);
        $this->assertStringContainsString("data-no-access=text tabindex=-1>Pond's", $out);
        $this->assertStringContainsString('<a href="/admin/brands">All', $out);
        $this->assertStringContainsString('method="POST" data-no-access>', $out);
        $this->assertStringContainsString('<a href="/shop">Shop', $out);

        // a form around a table keeps the table and only loses its submit button
        $bulk = HideForbidden::apply('<form action="/admin/orders/bulk-status" method="POST"><table><tr><td>1</td></tr></table><button type="submit">Apply</button><button type="button">Menu</button></form>', $u);
        $this->assertSame('<form action="/admin/orders/bulk-status" method="POST"><table><tr><td>1</td></tr></table><button type="submit" data-no-access>Apply</button><button type="button">Menu</button></form>', $bulk);
    }

    public function test_seeder_gives_defaults_once_and_never_overwrites_a_role(): void
    {
        $this->seed(PermissionSeeder::class);
        $manager = Role::where('name', 'manager')->firstOrFail();
        $this->assertTrue($this->user('manager')->hasPermission('payments.refund'));
        $this->assertFalse($this->user('manager')->hasPermission('settings.payment'));
        $this->assertFalse($this->user('staff')->hasPermission('reports.view'));

        $manager->syncPermissionIds($this->ids(['orders.view']));
        $this->seed(PermissionSeeder::class);
        $this->assertCount(1, $manager->ownPermissionIds());
        $this->assertSame(count(PermissionCatalog::all()), DB::table('permissions')->count());
    }
}
