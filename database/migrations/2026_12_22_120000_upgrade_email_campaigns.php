<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Email campaigns, grown up: a block design (with the HTML built from it), more recipient
 * groups (newsletter subscribers, a pasted list), a send speed, pause, per-recipient open /
 * click / unsubscribe tracking, per-link click counts and one suppression list that every
 * campaign respects (unsubscribed, bounced or hand-blocked addresses are never mailed again).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('email_campaigns', function (Blueprint $table) {
            $table->json('design')->nullable()->after('content');
            $table->string('reply_to')->nullable()->after('from_email');
            $table->mediumText('custom_emails')->nullable()->after('recipient_type');
            $table->unsignedSmallInteger('per_minute')->default(30)->after('custom_emails');
            $table->unsignedInteger('opened_count')->default(0)->after('failed_count');
            $table->unsignedInteger('clicked_count')->default(0)->after('opened_count');
            $table->unsignedInteger('unsubscribed_count')->default(0)->after('clicked_count');
        });
        DB::statement("ALTER TABLE email_campaigns MODIFY recipient_type ENUM('all', 'customers', 'new_30d', 'never_ordered', 'subscribers', 'everyone', 'custom') NOT NULL DEFAULT 'all'");
        DB::statement("ALTER TABLE email_campaigns MODIFY status ENUM('draft', 'scheduled', 'sending', 'paused', 'sent', 'failed') NOT NULL DEFAULT 'draft'");

        // one row per address per campaign from now on: drop any old duplicate (keep the first)
        DB::statement('DELETE l1 FROM email_campaign_logs l1 JOIN email_campaign_logs l2
            ON l1.campaign_id = l2.campaign_id AND l1.email = l2.email AND l1.id > l2.id');

        Schema::table('email_campaign_logs', function (Blueprint $table) {
            $table->string('name')->nullable()->after('email');
            $table->char('token', 32)->nullable()->unique()->after('name');
            $table->timestamp('opened_at')->nullable();
            $table->unsignedSmallInteger('open_count')->default(0);
            $table->timestamp('clicked_at')->nullable();
            $table->unsignedSmallInteger('click_count')->default(0);
            $table->timestamp('unsubscribed_at')->nullable();
            $table->unique(['campaign_id', 'email']);
        });
        DB::statement('ALTER TABLE email_campaign_logs MODIFY error VARCHAR(500) NULL');

        Schema::create('email_campaign_clicks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained('email_campaigns')->cascadeOnDelete();
            $table->foreignId('log_id')->nullable()->constrained('email_campaign_logs')->cascadeOnDelete();
            $table->string('url', 1000);
            $table->string('label', 40)->nullable(); // 'whatsapp', 'product', 'button', 'link'
            $table->timestamp('created_at')->useCurrent();
            $table->index(['campaign_id', 'label']);
        });

        Schema::create('email_suppressions', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('reason', 20); // unsubscribed, bounced, complained, manual
            $table->string('note')->nullable();
            $table->foreignId('campaign_id')->nullable()->constrained('email_campaigns')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_suppressions');
        Schema::dropIfExists('email_campaign_clicks');
        Schema::table('email_campaign_logs', function (Blueprint $table) {
            $table->dropUnique(['campaign_id', 'email']);
            $table->dropUnique(['token']);
            $table->dropColumn(['name', 'token', 'opened_at', 'open_count', 'clicked_at', 'click_count', 'unsubscribed_at']);
        });
        DB::statement('ALTER TABLE email_campaign_logs MODIFY error VARCHAR(255) NULL');
        DB::table('email_campaigns')->whereIn('recipient_type', ['subscribers', 'everyone', 'custom'])->update(['recipient_type' => 'all']);
        DB::table('email_campaigns')->where('status', 'paused')->update(['status' => 'draft']);
        DB::statement("ALTER TABLE email_campaigns MODIFY recipient_type ENUM('all', 'customers', 'new_30d', 'never_ordered') NOT NULL DEFAULT 'all'");
        DB::statement("ALTER TABLE email_campaigns MODIFY status ENUM('draft', 'scheduled', 'sending', 'sent', 'failed') NOT NULL DEFAULT 'draft'");
        Schema::table('email_campaigns', function (Blueprint $table) {
            $table->dropColumn(['design', 'reply_to', 'custom_emails', 'per_minute', 'opened_count', 'clicked_count', 'unsubscribed_count']);
        });
    }
};
