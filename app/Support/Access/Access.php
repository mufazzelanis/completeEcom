<?php

namespace App\Support\Access;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Who may do what. A user's permissions are:
 *   their primary role (users.role) + extra roles (user_roles, not expired)
 *   + every parent of those roles (roles.parent_id, inherited)
 *   + direct grants (user_permissions type=grant, not expired)
 *   − direct denies (user_permissions type=deny, not expired; a deny always wins)
 * The admin role has everything. The result is cached per user; any change to roles,
 * permissions or overrides bumps one version number so every cached set is rebuilt.
 */
class Access
{
    private const VERSION_KEY = 'access:version';

    /** Container key of the per-request memo: "user id:role" => permission set (name => true). */
    private const MEMO = 'access.memo';

    public static function isSuperAdmin(?User $user): bool
    {
        return $user !== null && $user->role === 'admin';
    }

    /**
     * Checks a permission expression:
     *   "orders.view"                       one permission
     *   "reports.sales.*"                   any permission under that prefix
     *   "reports.sales.daily-sales&reports.export"   all of them
     *   "*"                                 any panel user
     */
    public static function can(?User $user, string $expr): bool
    {
        if (! $user) {
            return false;
        }
        if (self::isSuperAdmin($user) || $expr === '*') {
            return true;
        }
        $set = self::permissionSet($user);
        foreach (explode('&', $expr) as $part) {
            if (str_ends_with($part, '.*')) {
                $prefix = substr($part, 0, -1);
                $any = false;
                foreach ($set as $name => $_) {
                    if (str_starts_with($name, $prefix)) {
                        $any = true;
                        break;
                    }
                }
                if (! $any) {
                    return false;
                }
            } elseif (! isset($set[$part])) {
                return false;
            }
        }

        return true;
    }

    /** May the user open this admin route? (Unknown routes are admin-only.) */
    public static function canRoute(?User $user, string $routeName, array $parameters = []): bool
    {
        if (self::isSuperAdmin($user)) {
            return true;
        }
        $route = app('router')->getRoutes()->getByName($routeName);
        if (! $route) {
            return false;
        }
        if ($parameters) {
            $route = clone $route;
            $route->parameters = $parameters + ($route->parameters ?? []);
        }
        $needed = PermissionCatalog::forRoute($route);

        return $needed !== null && self::can($user, $needed);
    }

    /** May the user open this admin URL? (search box entries, saved links) */
    public static function canUrl(?User $user, string $url, string $method = 'GET'): bool
    {
        if (self::isSuperAdmin($user)) {
            return true;
        }
        try {
            $route = app('router')->getRoutes()->match(\Illuminate\Http\Request::create($url, $method));
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
            return false;
        }
        $needed = PermissionCatalog::forRoute($route);

        return $needed !== null && self::can($user, $needed);
    }

    /** The first admin page this user may open: where a user without the dashboard lands. */
    public static function home(User $user): string
    {
        foreach (\App\Support\AdminNavIndex::all($user) as $item) {
            if (! in_array($item['url'], [route('admin.dashboard'), route('admin.alerts.index'), route('admin.profile'), route('admin.two-factor.show')], true)) {
                return $item['url'];
            }
        }

        return route('admin.two-factor.show');
    }

    /** Report Center categories with only the reports this user may open (empty ones removed). */
    public static function reports(?User $user): array
    {
        $out = [];
        foreach (\App\Reports\ReportRegistry::all() as $cat => $c) {
            $c['reports'] = array_filter($c['reports'], fn ($slug) => self::can($user, "reports.{$cat}.{$slug}"), ARRAY_FILTER_USE_KEY);
            if ($c['reports']) {
                $out[$cat] = $c;
            }
        }

        return $out;
    }

    /** The first settings page this user may open, or null. */
    public static function firstSettings(?User $user): ?string
    {
        foreach (PermissionCatalog::SETTINGS_GROUPS as $g) {
            if (self::can($user, "settings.{$g}")) {
                return $g;
            }
        }

        return null;
    }

    /** A role's permission names, its own plus everything inherited from its parents. */
    public static function rolePermissionNames(int $roleId): array
    {
        return DB::table('role_permissions as rp')->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->whereIn('rp.role_id', self::withParents([$roleId]))->distinct()->pluck('p.name')->all();
    }

    /** Role ids plus all their parents, any depth. $activeOnly: as compute() sees it, stopping at a role that is off. */
    public static function withParents(array $ids, bool $activeOnly = false): array
    {
        $parents = DB::table('roles')->when($activeOnly, fn ($q) => $q->where('is_active', true))->pluck('parent_id', 'id');
        $seen = [];
        foreach ($ids as $id) {
            for ($p = (int) $id; $p && $parents->has($p) && ! isset($seen[$p]); $p = (int) $parents[$p]) {
                $seen[$p] = true;
            }
        }

        return array_keys($seen);
    }

    /**
     * Nobody may hand out more than they have themselves: returns the permissions in $names the
     * actor lacks (always empty for an admin).
     */
    public static function beyond(User $actor, array $names): array
    {
        return self::isSuperAdmin($actor) ? [] : array_values(array_diff($names, array_keys(self::permissionSet($actor))));
    }

    /** name => true for everything the user may do (admin: the whole catalog). */
    public static function permissionSet(User $user): array
    {
        // the role is part of the key, so changing users.role takes effect at once
        $memoKey = $user->id . ':' . $user->role;
        $memo = app()->bound(self::MEMO) ? app(self::MEMO) : [];
        if (isset($memo[$memoKey])) {
            return $memo[$memoKey];
        }
        if (self::isSuperAdmin($user)) {
            $set = array_fill_keys(array_keys(PermissionCatalog::all()), true);
            app()->instance(self::MEMO, [$memoKey => $set] + $memo);

            return $set;
        }
        $key = 'access:user:' . $memoKey . ':' . self::version();
        $set = Cache::get($key);
        if (! is_array($set)) {
            $c = self::compute($user);
            $set = array_fill_keys($c['names'], true);
            // an extra role or override that runs out sooner than 10 minutes ends the cache with it
            $ttl = 600;
            if ($c['next_expiry']) {
                $ttl = max(1, min($ttl, now()->diffInSeconds($c['next_expiry'], false)));
            }
            Cache::put($key, $set, (int) $ttl);
        }

        app()->instance(self::MEMO, [$memoKey => $set] + $memo);

        return $set;
    }

    /**
     * The full picture for one user, with where each permission comes from:
     * ['names' => [...], 'sources' => [name => ['Role: Manager', 'Granted directly', ...]], 'denied' => [...], 'roles' => [...]]
     */
    public static function compute(User $user): array
    {
        $now = now();
        $roleIds = [];
        $roleLabels = [];
        $primary = DB::table('roles')->where('name', $user->role)->where('is_active', true)->first(['id', 'display_name', 'parent_id']);
        if ($primary) {
            $roleIds[$primary->id] = 'Role: ' . $primary->display_name;
        }
        $extra = DB::table('user_roles as ur')->join('roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $user->id)->where('r.is_active', true)
            ->where(fn ($q) => $q->whereNull('ur.expires_at')->orWhere('ur.expires_at', '>', $now))
            ->get(['r.id', 'r.display_name', 'ur.expires_at']);
        foreach ($extra as $r) {
            $roleIds[$r->id] ??= 'Extra role: ' . $r->display_name . ($r->expires_at ? ' (until ' . site_time($r->expires_at)->format('d M Y') . ')' : '');
        }
        // parents, any depth, without looping forever on a bad cycle
        $parents = DB::table('roles')->where('is_active', true)->pluck('parent_id', 'id');
        $names = DB::table('roles')->pluck('display_name', 'id');
        foreach (array_keys($roleIds) as $id) {
            $seen = [$id => true];
            $label = $roleIds[$id];
            // (a parent that is switched off gives nothing and ends the chain)
            for ($p = $parents[$id] ?? null; $p && $parents->has($p) && ! isset($seen[$p]); $p = $parents[$p] ?? null) {
                $seen[$p] = true;
                $roleIds[$p] ??= 'Inherited from ' . ($names[$p] ?? '?') . ' (via ' . preg_replace('/^[^:]+: /', '', $label) . ')';
            }
        }
        foreach ($roleIds as $id => $label) {
            $roleLabels[] = $label;
        }

        $sources = [];
        if ($roleIds) {
            $rows = DB::table('role_permissions as rp')->join('permissions as p', 'p.id', '=', 'rp.permission_id')
                ->whereIn('rp.role_id', array_keys($roleIds))->get(['p.name', 'rp.role_id']);
            foreach ($rows as $r) {
                $sources[$r->name][] = $roleIds[$r->role_id];
            }
        }
        $overrides = DB::table('user_permissions as up')->join('permissions as p', 'p.id', '=', 'up.permission_id')
            ->where('up.user_id', $user->id)
            ->where(fn ($q) => $q->whereNull('up.expires_at')->orWhere('up.expires_at', '>', $now))
            ->get(['p.name', 'up.type', 'up.expires_at']);
        $denied = [];
        foreach ($overrides as $o) {
            $until = $o->expires_at ? ' until ' . site_time($o->expires_at)->format('d M Y H:i') : '';
            if ($o->type === 'deny') {
                $denied[$o->name] = 'Denied directly' . $until;
            } else {
                $sources[$o->name][] = 'Granted directly' . $until;
            }
        }
        $catalog = PermissionCatalog::all();
        $allowed = array_values(array_filter(array_keys($sources), fn ($n) => ! isset($denied[$n]) && isset($catalog[$n])));
        $expiries = array_filter(array_merge($extra->pluck('expires_at')->all(), $overrides->pluck('expires_at')->all()));
        $next = $expiries ? \Illuminate\Support\Carbon::parse(min($expiries)) : null;

        return ['names' => $allowed, 'sources' => $sources, 'denied' => $denied, 'roles' => $roleLabels, 'next_expiry' => $next];
    }

    public static function version(): int
    {
        return (int) Cache::get(self::VERSION_KEY, 1);
    }

    /** Call after any change to roles, role permissions, user roles or user overrides. */
    public static function flush(): void
    {
        app()->forgetInstance(self::MEMO);
        Cache::forever(self::VERSION_KEY, self::version() + 1);
    }

    /** Records who changed what (Roles › History). */
    public static function audit(string $event, string $subjectType, ?int $subjectId, array $changes = [], ?string $subjectLabel = null): void
    {
        DB::table('permission_audit_logs')->insert([
            'actor_id' => auth()->id(),
            'event' => $event,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'subject_label' => $subjectLabel ? mb_substr($subjectLabel, 0, 150) : null,
            'changes' => $changes ? json_encode($changes, JSON_UNESCAPED_UNICODE) : null,
            'ip' => request()?->ip(),
            'created_at' => now(),
        ]);
    }
}
