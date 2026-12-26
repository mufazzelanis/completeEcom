<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One order in the trash: a full copy of its rows (see App\Services\OrderTrash). */
class DeletedOrder extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'snapshot' => 'array',
        'stock_returned' => 'boolean',
        'ordered_at' => 'datetime',
        'total' => 'decimal:2',
    ];

    public function deletedBy()
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    /** @return array<int,array> the order's lines as they were */
    public function lines(): array
    {
        return $this->snapshot['children']['order_items'] ?? [];
    }

    public function orderRow(): array
    {
        return $this->snapshot['order'] ?? [];
    }
}
