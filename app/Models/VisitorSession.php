<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One storefront visit (see the create_visitor_sessions migration and LiveVisitorController::ping). */
class VisitorSession extends Model
{
    public $timestamps = false;

    // explicit, not $guarded — see LiveVisitor (no information_schema lookup on every live ping)
    protected $fillable = ['visitor_key', 'user_id', 'is_team', 'source', 'device', 'landing_type', 'landing_url', 'pages', 'reached_product', 'reached_cart', 'reached_checkout', 'ordered', 'cart_max', 'started_at', 'last_seen_at'];

    protected $casts = [
        'is_team' => 'boolean',
        'reached_product' => 'boolean',
        'reached_cart' => 'boolean',
        'reached_checkout' => 'boolean',
        'ordered' => 'boolean',
        'cart_max' => 'decimal:2',
        'started_at' => 'datetime',
        'last_seen_at' => 'datetime',
    ];
}
