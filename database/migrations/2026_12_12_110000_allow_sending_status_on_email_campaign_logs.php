<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * EmailCampaignSender claims a batch by setting its rows to 'sending' before mailing them, but the
 * column only allowed pending/sent/failed — under MySQL strict mode every send failed right there.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE email_campaign_logs MODIFY status ENUM('pending', 'sending', 'sent', 'failed') NOT NULL DEFAULT 'pending'");
    }

    public function down(): void
    {
        DB::table('email_campaign_logs')->where('status', 'sending')->update(['status' => 'pending']);
        DB::statement("ALTER TABLE email_campaign_logs MODIFY status ENUM('pending', 'sent', 'failed') NOT NULL DEFAULT 'pending'");
    }
};
