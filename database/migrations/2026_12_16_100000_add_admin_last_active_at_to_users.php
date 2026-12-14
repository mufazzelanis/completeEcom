<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** When a staff account last used the admin panel — drives the idle auto-logout (AdminIdleLogout). */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'admin_last_active_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->timestamp('admin_last_active_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'admin_last_active_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('admin_last_active_at');
            });
        }
    }
};
