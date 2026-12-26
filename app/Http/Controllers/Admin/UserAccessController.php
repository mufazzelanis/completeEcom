<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UserPermission;
use App\Support\Access\Access;
use App\Support\Access\PermissionCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** One user's access: extra roles and single permissions given or taken away, each optionally until a date. */
class UserAccessController extends Controller
{
    public function edit(User $user)
    {
        if ($e = $this->guard($user)) {
            return $e;
        }
        $roles = Role::where('name', '!=', 'admin')->orderBy('display_name')->get();
        $own = DB::table('role_permissions')->whereNotNull('role_id')->get(['role_id', 'permission_id'])->groupBy('role_id');
        $sets = [];
        foreach ($roles as $r) {
            $sets[$r->id] = collect(Access::withParents([$r->id], true))->flatMap(fn ($id) => ($own[$id] ?? collect())->pluck('permission_id'))->map(fn ($i) => (int) $i)->unique()->values()->all();
        }
        $local = fn ($t) => $t ? site_time($t)->format('Y-m-d\TH:i') : '';
        $extra = DB::table('user_roles')->where('user_id', $user->id)->get()
            ->map(fn ($r) => ['id' => (int) $r->role_id, 'until' => $local($r->expires_at)])->values();
        $overrides = $user->userPermissions()->get()
            ->map(fn ($o) => ['id' => (int) $o->permission_id, 'type' => $o->type, 'until' => $local($o->expires_at), 'reason' => (string) $o->reason])->values();
        $me = auth()->user();

        return view('admin.users.access', [
            'user' => $user, 'roles' => $roles, 'primary' => Role::where('name', $user->role)->first(), 'sets' => $sets, 'extra' => $extra, 'overrides' => $overrides,
            'matrix' => Permission::matrix(), 'now' => site_now()->format('Y-m-d\TH:i'),
            'allowed' => $me->isAdmin() ? null : Permission::whereIn('name', $me->effectivePermissions())->pluck('id')->all(),
            'logs' => DB::table('permission_audit_logs as l')->leftJoin('users as u', 'u.id', '=', 'l.actor_id')->where('l.subject_type', 'user')->where('l.subject_id', $user->id)
                ->orderByDesc('l.id')->limit(5)->get(['l.*', 'u.name as actor_name']),
            'catalog' => PermissionCatalog::all(),
        ]);
    }

    public function update(Request $request, User $user)
    {
        if ($e = $this->guard($user)) {
            return $e;
        }
        $request->validate([
            'access_ready' => 'required', // set by the page's script; without it an empty form would clear everything
            'roles' => 'array', 'roles.*.id' => 'required|integer|exists:roles,id', 'roles.*.until' => 'nullable|date',
            'overrides' => 'array', 'overrides.*.id' => 'required|integer|exists:permissions,id', 'overrides.*.type' => 'required|in:grant,deny',
            'overrides.*.until' => 'nullable|date', 'overrides.*.reason' => 'nullable|string|max:255',
        ]);
        $me = auth()->user();
        $roleNames = Role::pluck('display_name', 'id');
        $primaryId = (int) Role::where('name', $user->role)->value('id');
        $permNames = Permission::pluck('name', 'id');

        $newRoles = collect($request->input('roles', []))->keyBy('id')->except([$primaryId]);
        $oldRoles = DB::table('user_roles')->where('user_id', $user->id)->get()->keyBy('role_id');
        $newOver = collect($request->input('overrides', []))->keyBy('id');
        $oldOver = $user->userPermissions()->get()->keyBy('permission_id');

        // no admin through the side door, and nothing beyond what the person giving it has
        if ($newRoles->has((int) Role::where('name', 'admin')->value('id'))) {
            return back()->withInput()->with('error', 'Admin cannot be an extra role. Make it the main role on the Edit User page.');
        }
        $giving = $newOver->where('type', 'grant')->keys()->map(fn ($id) => $permNames[$id])->all();
        foreach ($newRoles->keys()->all() as $id) {
            $giving = array_merge($giving, Access::rolePermissionNames((int) $id));
        }
        if ($beyond = Access::beyond($me, $giving)) {
            return back()->withInput()->with('error', 'You can only give permissions you have yourself. Not allowed: ' . implode(', ', array_slice($beyond, 0, 5)) . (count($beyond) > 5 ? '…' : ''));
        }

        $changes = [];
        DB::transaction(function () use ($user, $me, $newRoles, $oldRoles, $newOver, $oldOver, $roleNames, $permNames, &$changes) {
            $say = fn ($until) => $until ? ' (until ' . site_time($until)->format('d M Y H:i') . ')' : '';
            $same = fn ($a, $b) => ($a ? \Illuminate\Support\Carbon::parse($a)->format('Y-m-d H:i') : null) === ($b ? \Illuminate\Support\Carbon::parse($b)->format('Y-m-d H:i') : null);

            foreach ($oldRoles->keys()->diff($newRoles->keys()) as $id) {
                DB::table('user_roles')->where('user_id', $user->id)->where('role_id', $id)->delete();
                $changes['roles_removed'][] = $roleNames[$id] ?? "#{$id}";
            }
            foreach ($newRoles as $id => $r) {
                $until = from_site_time($r['until'] ?? null);
                $old = $oldRoles[$id] ?? null;
                if ($old && $same($old->expires_at, $until)) {
                    continue;
                }
                DB::table('user_roles')->updateOrInsert(['user_id' => $user->id, 'role_id' => $id],
                    ['expires_at' => $until, 'assigned_by' => $me->id, 'updated_at' => now()] + ($old ? [] : ['created_at' => now()]));
                $changes['roles_added'][] = $roleNames[$id] . $say($until);
            }

            foreach ($oldOver->keys()->diff($newOver->keys()) as $id) {
                $oldOver[$id]->delete();
                $changes['back_to_role'][] = $permNames[$id];
            }
            foreach ($newOver as $id => $o) {
                $until = from_site_time($o['until'] ?? null);
                $reason = trim((string) ($o['reason'] ?? '')) ?: null;
                $old = $oldOver[$id] ?? null;
                if ($old && $old->type === $o['type'] && $old->reason === $reason && $same($old->expires_at, $until)) {
                    continue;
                }
                UserPermission::updateOrCreate(['user_id' => $user->id, 'permission_id' => $id],
                    ['type' => $o['type'], 'expires_at' => $until, 'reason' => $reason, 'granted_by' => $me->id]);
                $changes[$o['type'] === 'grant' ? 'granted' : 'denied'][] = $permNames[$id] . $say($until) . ($reason ? " — {$reason}" : '');
            }
            if ($changes) {
                Access::audit('user.access', 'user', $user->id, $changes, $user->name);
            }
        });
        Access::flush();

        return redirect()->route('admin.users.access', $user)->with('success', $changes ? 'Access saved. The change is already in effect.' : 'Nothing was changed.');
    }

    private function guard(User $user)
    {
        $me = auth()->user();
        $to = fn (string $msg) => redirect()->route('admin.users.index')->with('error', $msg);
        if ($user->id === $me->id) {
            return $to('You cannot change your own access.');
        }
        if ($user->isAdmin()) {
            return $to('An admin always has every permission. Change the main role first to limit it.');
        }
        if (Access::beyond($me, $user->effectivePermissions())) {
            return $to('This user has permissions you do not have, so only an admin can change their access.');
        }

        return null;
    }
}
