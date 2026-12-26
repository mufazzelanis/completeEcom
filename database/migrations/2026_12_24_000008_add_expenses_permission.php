<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** "Manage Expenses" permission (Admin > Expenses), granted to managers like reports.view. */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        DB::table('permissions')->insertOrIgnore([
            'name' => 'expenses.manage', 'display_name' => 'Manage Expenses', 'group' => 'Reports', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $id = DB::table('permissions')->where('name', 'expenses.manage')->value('id');
        if ($id) {
            DB::table('role_permissions')->insertOrIgnore(['role' => 'manager', 'permission_id' => $id]);
        }
    }

    public function down(): void
    {
        DB::table('permissions')->where('name', 'expenses.manage')->delete();
    }
};
