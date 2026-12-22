<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hourly sending speeds, for shared hosting with an hourly cap (Namecheap Stellar: 50 an hour
 * per domain, counting order and OTP mail too). Set = this many an hour across all campaigns;
 * null = the per_minute speed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('email_campaigns', function (Blueprint $table) {
            $table->unsignedSmallInteger('per_hour')->nullable()->after('per_minute');
        });
    }

    public function down(): void
    {
        Schema::table('email_campaigns', function (Blueprint $table) {
            $table->dropColumn('per_hour');
        });
    }
};
