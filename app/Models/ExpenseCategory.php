<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An expense type (Rent, Salary, Ads…) — expenses belong to one. */
class ExpenseCategory extends Model
{
    protected $fillable = ['name', 'sort_order', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function expenses()
    {
        return $this->hasMany(Expense::class);
    }
}
