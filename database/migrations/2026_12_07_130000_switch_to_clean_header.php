<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Turns on the new "Clean" desktop header (delivery-area picker, labelled icons, category tabs).
 * Admin → Settings → Header → Header Layout switches back at any time; the previous value is
 * kept in "header_layout_backup" and restored by down().
 */
return new class extends Migration
{
    public function up(): void
    {
        $current = DB::table('settings')->where('key', 'header_layout')->value('value');
        if ($current === 'clean') {
            return;
        }
        DB::table('settings')->updateOrInsert(['key' => 'header_layout_backup'], ['value' => $current ?? 'default', 'group' => 'header', 'updated_at' => now(), 'created_at' => now()]);
        DB::table('settings')->updateOrInsert(['key' => 'header_layout'], ['value' => 'clean', 'group' => 'header', 'updated_at' => now(), 'created_at' => now()]);
        \App\Models\Setting::bust();
    }

    public function down(): void
    {
        $backup = DB::table('settings')->where('key', 'header_layout_backup')->value('value');
        DB::table('settings')->updateOrInsert(['key' => 'header_layout'], ['value' => $backup ?: 'default', 'updated_at' => now()]);
        \App\Models\Setting::bust();
    }
};
