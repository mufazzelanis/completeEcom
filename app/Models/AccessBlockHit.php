<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One refused order or visit. Pruned after 90 days (maintenance:prune-logs). */
class AccessBlockHit extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    public function block()
    {
        return $this->belongsTo(AccessBlock::class, 'access_block_id');
    }
}
