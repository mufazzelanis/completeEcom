<?php

namespace App\Models;

use App\Support\Access\PermissionCatalog;
use Illuminate\Database\Eloquent\Model;

class Permission extends Model
{
    protected $fillable = ['name', 'display_name', 'group', 'module_id', 'action', 'description', 'is_dangerous', 'sort_order'];

    protected $casts = ['is_dangerous' => 'boolean'];

    /**
     * Every permission laid out for the editors:
     * section => [module key => ['label' => ..., 'items' => [['id', 'name', 'label', 'danger'], ...]]]
     */
    public static function matrix(): array
    {
        $ids = static::pluck('id', 'name');
        $out = [];
        foreach (PermissionCatalog::all() as $name => $p) {
            if (! isset($ids[$name])) {
                continue; // not synced yet: php artisan access:sync
            }
            $out[$p['section']][$p['module']]['label'] ??= $p['module_label'];
            $out[$p['section']][$p['module']]['items'][] = [
                'id' => $ids[$name], 'name' => $name, 'label' => $p['label'], 'danger' => $p['dangerous'], 'action' => $p['action'],
            ];
        }

        return $out;
    }
}
