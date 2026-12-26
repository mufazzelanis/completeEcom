<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One permission given to (grant) or taken from (deny) a single user, optionally until a date. */
class UserPermission extends Model
{
    protected $fillable = ['user_id', 'permission_id', 'type', 'expires_at', 'reason', 'granted_by'];

    protected $casts = ['expires_at' => 'datetime'];

    public function permission()
    {
        return $this->belongsTo(Permission::class);
    }
}
