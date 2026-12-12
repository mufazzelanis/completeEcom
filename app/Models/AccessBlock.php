<?php

namespace App\Models;

use App\Services\AccessGuard;
use Illuminate\Database\Eloquent\Model;

/** One thing the admin has blocked (Admin → Block Center). Enforced by App\Services\AccessGuard. */
class AccessBlock extends Model
{
    public const TYPES = ['ip' => 'IP', 'device' => 'Device', 'phone' => 'Phone'];

    protected $fillable = [
        'type', 'value', 'device_key', 'device_fp', 'strict', 'seen_ip', 'scope', 'label', 'reason',
        'order_id', 'created_by', 'expires_at',
    ];

    protected $casts = ['strict' => 'boolean', 'expires_at' => 'datetime', 'last_hit_at' => 'datetime'];

    protected static function booted(): void
    {
        static::saved(fn () => AccessGuard::forget());
        static::deleted(fn () => AccessGuard::forget());
    }

    public function scopeActive($query)
    {
        return $query->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    public function scopeExpired($query)
    {
        return $query->whereNotNull('expires_at')->where('expires_at', '<=', now());
    }

    public function isActive(): bool
    {
        return ! $this->expires_at || $this->expires_at->isFuture();
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** What the admin sees as the name of this block. */
    public function title(): string
    {
        return $this->type === 'device' ? ($this->label ?: 'Unknown device') : $this->value;
    }
}
