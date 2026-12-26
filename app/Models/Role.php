<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Role extends Model
{
    /** Badge colours offered in the role editor (every class is written out for Tailwind). */
    public const COLORS = [
        'indigo' => ['bg-indigo-100 text-indigo-700', 'bg-indigo-500'],
        'blue' => ['bg-blue-100 text-blue-700', 'bg-blue-500'],
        'green' => ['bg-green-100 text-green-700', 'bg-green-500'],
        'orange' => ['bg-orange-100 text-orange-700', 'bg-orange-500'],
        'red' => ['bg-red-100 text-red-700', 'bg-red-500'],
        'purple' => ['bg-purple-100 text-purple-700', 'bg-purple-500'],
        'gray' => ['bg-gray-100 text-gray-600', 'bg-gray-500'],
    ];

    private const DEFAULT_COLORS = ['admin' => 'red', 'manager' => 'purple', 'staff' => 'blue', 'customer' => 'gray', 'vendor' => 'green'];

    protected $fillable = ['name', 'display_name', 'description', 'can_access_admin', 'is_system', 'parent_id', 'color', 'priority', 'is_active'];

    protected $casts = ['can_access_admin' => 'boolean', 'is_system' => 'boolean', 'is_active' => 'boolean', 'parent_id' => 'integer'];

    protected $attributes = ['is_active' => true];

    public function parent()
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** Users who have this as an extra role (users.role is the primary one). */
    public function extraUsers()
    {
        return $this->belongsToMany(User::class, 'user_roles')->withPivot(['expires_at', 'assigned_by']);
    }

    public function colorKey(): string
    {
        $c = $this->color ?: (self::DEFAULT_COLORS[$this->name] ?? 'indigo');

        return isset(self::COLORS[$c]) ? $c : 'indigo';
    }

    public function badgeClass(): string
    {
        return self::COLORS[$this->colorKey()][0];
    }

    /** The role's own permission ids (without what it inherits). */
    public function ownPermissionIds(): array
    {
        return DB::table('role_permissions')->where('role_id', $this->id)->pluck('permission_id')->map(fn ($i) => (int) $i)->all();
    }

    /** Replaces the role's own permissions; returns the names added and removed. */
    public function syncPermissionIds(array $ids): array
    {
        $ids = DB::table('permissions')->whereIn('id', array_map('intval', $ids))->pluck('id')->map(fn ($i) => (int) $i)->all();
        $before = $this->ownPermissionIds();
        $add = array_values(array_diff($ids, $before));
        $remove = array_values(array_diff($before, $ids));
        DB::transaction(function () use ($add, $remove) {
            DB::table('role_permissions')->where('role_id', $this->id)->whereIn('permission_id', $remove)->delete();
            DB::table('role_permissions')->insert(array_map(fn ($id) => ['role' => $this->name, 'role_id' => $this->id, 'permission_id' => $id], $add));
        });
        $names = DB::table('permissions')->whereIn('id', array_merge($add, $remove))->pluck('name', 'id');

        return [
            'added' => array_map(fn ($i) => $names[$i], $add),
            'removed' => array_map(fn ($i) => $names[$i], $remove),
        ];
    }
}
