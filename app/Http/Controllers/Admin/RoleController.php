<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\Access\Access;
use App\Support\Access\PermissionCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Roles, the roles × modules matrix and the permission history. A non-admin who manages roles
 * can never hand out more than they have, nor touch a role they hold or one above their own.
 */
class RoleController extends Controller
{
    public function index()
    {
        $roles = Role::with('parent')->orderByDesc('is_system')->orderBy('id')->get();
        $now = now();
        $userCounts = DB::table('users')->selectRaw('role, COUNT(*) n')->groupBy('role')->pluck('n', 'role');
        $active = fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $now);
        $extraCounts = DB::table('user_roles')->where($active)->selectRaw('role_id, COUNT(*) n')->groupBy('role_id')->pluck('n', 'role_id');
        $total = count(PermissionCatalog::all());
        $own = $this->ownSets();
        $counts = [];
        foreach ($roles as $r) {
            $counts[$r->id] = $r->name === 'admin' ? $total : count(array_unique(array_merge(...array_map(fn ($id) => $own[$id] ?? [], Access::withParents([$r->id])))));
        }

        // people whose access differs from their main role
        $extraRoles = DB::table('user_roles as ur')->join('roles as r', 'r.id', '=', 'ur.role_id')->where(fn ($q) => $q->whereNull('ur.expires_at')->orWhere('ur.expires_at', '>', $now))
            ->orderBy('r.display_name')->get(['ur.user_id', 'r.display_name', 'ur.expires_at'])->groupBy('user_id');
        $overrides = DB::table('user_permissions')->where($active)->selectRaw("user_id, SUM(type = 'grant') grants, SUM(type = 'deny') denies, MIN(expires_at) next_expiry")
            ->groupBy('user_id')->get()->keyBy('user_id');
        $special = User::whereIn('id', $extraRoles->keys()->merge($overrides->keys())->unique())->orderBy('name')->limit(100)->get(['id', 'name', 'email', 'role']);

        return view('admin.roles.index', compact('roles', 'userCounts', 'extraCounts', 'counts', 'total', 'extraRoles', 'overrides', 'special'));
    }

    public function create()
    {
        return $this->form(new Role(['can_access_admin' => true]), []);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request, null);
        if ($e = $this->tooMuch($request, $data['parent_id'], [])) {
            return $e;
        }
        $role = DB::transaction(function () use ($data, $request) {
            $role = Role::create($data + ['name' => $this->uniqueSlug(Str::slug($data['display_name'], '_') ?: 'role'), 'is_system' => false]);
            $diff = $role->syncPermissionIds((array) $request->input('permissions', []));
            Access::audit('role.created', 'role', $role->id, array_filter(['added' => $diff['added'], 'parent' => $role->parent?->display_name]), $role->display_name);

            return $role;
        });
        Access::flush();

        return redirect()->route('admin.roles.index')->with('success', "Role '{$role->display_name}' created.");
    }

    public function edit(Role $role)
    {
        if ($e = $this->guardRole($role)) {
            return $e;
        }

        return $this->form($role, $role->ownPermissionIds());
    }

    public function update(Request $request, Role $role)
    {
        if ($e = $this->guardRole($role)) {
            return $e;
        }
        $data = $this->validated($request, $role);
        $before = $role->ownPermissionIds();
        if ($e = $this->tooMuch($request, $data['parent_id'], $before)) {
            return $e;
        }
        DB::transaction(function () use ($role, $data, $request) {
            $oldParent = $role->parent?->display_name;
            $role->fill($data);
            $fields = [];
            foreach ($role->getDirty() as $k => $v) {
                $fields[$k] = $k === 'parent_id' ? [$oldParent, Role::find($v)?->display_name] : [$role->getOriginal($k), $role->$k];
            }
            $role->save();
            // the marker is set by the editor's script: a page whose script failed must not wipe the role
            $diff = $request->has('permissions') || $request->boolean('matrix_ready')
                ? $role->syncPermissionIds((array) $request->input('permissions', [])) : ['added' => [], 'removed' => []];
            $changes = array_filter(['added' => $diff['added'], 'removed' => $diff['removed'], 'fields' => $fields]);
            if ($changes) {
                Access::audit('role.updated', 'role', $role->id, $changes, $role->display_name);
            }
        });
        Access::flush();

        return redirect()->route('admin.roles.edit', $role)->with('success', "{$role->display_name} saved. The change is already in effect.");
    }

    /** A copy of the role with the same permissions and parent, ready to adjust. */
    public function clone(Role $role)
    {
        if ($e = $this->guardRole($role, holding: true)) {
            return $e;
        }
        $label = $role->display_name . ' (copy)';
        for ($i = 2; Role::where('display_name', $label)->exists(); $i++) {
            $label = "{$role->display_name} (copy {$i})";
        }
        $copy = DB::transaction(function () use ($role, $label) {
            $copy = Role::create([
                'name' => $this->uniqueSlug(Str::slug($label, '_') ?: 'role'), 'display_name' => $label, 'description' => $role->description, 'parent_id' => $role->parent_id,
                'color' => $role->colorKey(), 'can_access_admin' => $role->can_access_admin, 'is_system' => false, 'is_active' => true,
            ]);
            $diff = $copy->syncPermissionIds($role->ownPermissionIds());
            Access::audit('role.cloned', 'role', $copy->id, ['from' => $role->display_name, 'added' => $diff['added']], $copy->display_name);

            return $copy;
        });
        Access::flush();

        return redirect()->route('admin.roles.edit', $copy)->with('success', 'Copied. Rename it and adjust the permissions.');
    }

    /** Switch a role off (its users lose what it gives) or on again, keeping its settings. */
    public function toggle(Role $role)
    {
        if ($e = $this->guardRole($role)) {
            return $e;
        }
        $role->update(['is_active' => ! $role->is_active]);
        Access::audit($role->is_active ? 'role.enabled' : 'role.disabled', 'role', $role->id, [], $role->display_name);
        Access::flush();

        return back()->with('success', "{$role->display_name} is now " . ($role->is_active ? 'on.' : 'off: it gives no permissions until you switch it on.'));
    }

    public function destroy(Role $role)
    {
        if ($role->is_system) {
            return back()->with('error', 'System roles cannot be deleted.');
        }
        if ($e = $this->guardRole($role)) {
            return $e;
        }
        $userCount = User::where('role', $role->name)->count();
        DB::transaction(function () use ($role, $userCount) {
            User::where('role', $role->name)->update(['role' => 'customer']);
            $names = DB::table('role_permissions as rp')->join('permissions as p', 'p.id', '=', 'rp.permission_id')->where('rp.role_id', $role->id)->pluck('p.name')->all();
            Access::audit('role.deleted', 'role', $role->id, ['removed' => $names, 'users_moved_to_customer' => $userCount], $role->display_name);
            $role->delete(); // role_permissions and user_roles go with it (FK)
        });
        Access::flush();

        return redirect()->route('admin.roles.index')
            ->with('success', "Role '{$role->display_name}' deleted." . ($userCount > 0 ? " {$userCount} user(s) moved to Customer." : ''));
    }

    /** Every role against every permission, inherited ones included. */
    public function matrix()
    {
        $roles = Role::where('can_access_admin', true)->orderByDesc('is_system')->orderBy('id')->get();
        $own = $this->ownSets();
        $sets = [];
        foreach ($roles as $r) {
            foreach (Access::withParents([$r->id]) as $id) {
                foreach ($own[$id] ?? [] as $pid) {
                    $sets[$r->id][$pid] = $id === $r->id ? 'own' : ($sets[$r->id][$pid] ?? 'inherited');
                }
            }
        }

        return view('admin.roles.matrix', ['roles' => $roles, 'sets' => $sets, 'matrix' => Permission::matrix()]);
    }

    public function history(Request $request)
    {
        $s = fn (string $k) => is_string($request->input($k)) ? trim($request->input($k)) : '';
        $q = DB::table('permission_audit_logs as l')->leftJoin('users as u', 'u.id', '=', 'l.actor_id')->select('l.*', 'u.name as actor_name');
        if ($s('event') !== '') {
            $q->where('l.event', $s('event'));
        }
        if ($s('type') !== '') {
            $q->where('l.subject_type', $s('type'));
        }
        if ($s('q') !== '') {
            $like = '%' . addcslashes($s('q'), '%_\\') . '%';
            $q->where(fn ($w) => $w->where('l.subject_label', 'like', $like)->orWhere('u.name', 'like', $like)->orWhere('l.changes', 'like', $like));
        }
        if ($from = from_site_time($s('from'))) {
            $q->where('l.created_at', '>=', $from);
        }
        if ($to = from_site_time($s('to'), true)) {
            $q->where('l.created_at', '<=', $to);
        }
        $logs = $q->orderByDesc('l.id')->paginate(30)->withQueryString();
        $events = DB::table('permission_audit_logs')->distinct()->orderBy('event')->pluck('event');

        return view('admin.roles.history', ['logs' => $logs, 'events' => $events, 'catalog' => PermissionCatalog::all()]);
    }

    private function form(Role $role, array $assigned)
    {
        $own = $this->ownSets();
        $sets = [];
        $blocked = $role->exists ? $this->descendants($role->id) : [];
        $parents = Role::where('name', '!=', 'admin')->whereNotIn('id', $blocked)->orderBy('display_name')->get();
        foreach ($parents as $p) {
            $sets[$p->id] = array_values(array_unique(array_merge([], ...array_map(fn ($id) => $own[$id] ?? [], Access::withParents([$p->id])))));
        }
        $me = auth()->user();

        return view('admin.roles.form', [
            'role' => $role, 'assigned' => array_map('intval', (array) old('permissions', $assigned)), 'matrix' => Permission::matrix(), 'parents' => $parents, 'parentSets' => $sets,
            // what a non-admin may hand out; null = everything
            'allowed' => $me->isAdmin() ? null : Permission::whereIn('name', $me->effectivePermissions())->pluck('id')->all(),
        ]);
    }

    /** role id => its own permission ids */
    private function ownSets(): array
    {
        return DB::table('role_permissions')->whereNotNull('role_id')->get(['role_id', 'permission_id'])
            ->groupBy('role_id')->map(fn ($g) => $g->pluck('permission_id')->map(fn ($i) => (int) $i)->all())->all();
    }

    /** The role and every role below it: none of these can be its parent. */
    private function descendants(int $id): array
    {
        $all = Role::pluck('parent_id', 'id');
        $out = [$id];
        for ($i = 0; $i < count($out); $i++) {
            foreach ($all as $child => $parent) {
                if ((int) $parent === $out[$i] && ! in_array($child, $out, true)) {
                    $out[] = $child;
                }
            }
        }

        return $out;
    }

    private function validated(Request $request, ?Role $role): array
    {
        $request->validate([
            'display_name' => [$role?->is_system ? 'nullable' : 'required', 'string', 'max:100', Rule::unique('roles', 'display_name')->ignore($role?->id)],
            'description' => 'nullable|string|max:255',
            'can_access_admin' => 'boolean',
            'color' => ['nullable', Rule::in(array_keys(Role::COLORS))],
            'parent_id' => ['nullable', 'integer', Rule::exists('roles', 'id')->where(fn ($q) => $q->where('name', '!=', 'admin')),
                Rule::notIn($role ? $this->descendants($role->id) : [])],
            'permissions' => 'array',
            'permissions.*' => 'integer',
        ], ['parent_id.not_in' => 'A role cannot inherit from itself or from a role below it.']);

        $data = [
            'description' => $request->input('description'),
            'color' => $request->input('color') ?: ($role?->color),
            'parent_id' => $request->filled('parent_id') ? (int) $request->input('parent_id') : null,
        ];
        if (! $role?->is_system) { // a system role keeps its name and panel access
            $data += ['display_name' => $request->input('display_name'), 'can_access_admin' => $request->boolean('can_access_admin')];
        }

        return $data;
    }

    /** Stops a non-admin from putting permissions they lack into a role. */
    private function tooMuch(Request $request, ?int $parentId, array $before)
    {
        $new = array_diff(array_map('intval', (array) $request->input('permissions', [])), $before);
        $names = DB::table('permissions')->whereIn('id', $new)->pluck('name')->all();
        if ($parentId) {
            $names = array_merge($names, Access::rolePermissionNames($parentId));
        }
        $beyond = Access::beyond(auth()->user(), $names);

        return $beyond ? back()->withInput()->with('error', 'You can only give permissions you have yourself. Not allowed: ' . implode(', ', array_slice($beyond, 0, 5)) . (count($beyond) > 5 ? '…' : '')) : null;
    }

    /** Admin is fixed; a non-admin cannot change a role they hold ($holding: except to copy it) or one stronger than theirs. */
    private function guardRole(Role $role, bool $holding = false)
    {
        $me = auth()->user();
        $to = fn (string $msg) => redirect()->route('admin.roles.index')->with('error', $msg);
        if ($role->name === 'admin') {
            return $to('The Admin role always has every permission and cannot be changed.');
        }
        if ($me->isAdmin()) {
            return null;
        }
        $mine = DB::table('user_roles')->where('user_id', $me->id)->pluck('role_id')->all();
        $mine[] = (int) DB::table('roles')->where('name', $me->role)->value('id');
        if (! $holding && in_array($role->id, Access::withParents($mine), true)) {
            return $to('You cannot change a role you have yourself.');
        }
        if (Access::beyond($me, Access::rolePermissionNames($role->id))) {
            return $to('This role has permissions you do not have, so only an admin can change it.');
        }

        return null;
    }

    private function uniqueSlug(string $slug): string
    {
        $original = $slug;
        for ($i = 1; Role::where('name', $slug)->exists(); $i++) {
            $slug = $original . '_' . $i;
        }

        return $slug;
    }
}
