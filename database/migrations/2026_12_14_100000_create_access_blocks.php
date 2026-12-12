<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Admin → Block Center: IPs / IP ranges, devices and phone numbers the admin has stopped from
 * ordering or from opening the site, the attempts those blocks refused, and — on orders and live
 * visitors — which browser and device each one came from, so there is something to block.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('access_blocks')) {
            Schema::create('access_blocks', function (Blueprint $table) {
                $table->id();
                $table->string('type', 10);                    // ip | device | phone
                $table->string('value', 64);                   // IP or CIDR, visitor id, 01XXXXXXXXX
                $table->string('device_key', 40)->nullable();  // the same browser's localStorage id
                $table->string('device_fp', 32)->nullable();   // hardware fingerprint (not unique to one phone)
                $table->boolean('strict')->default(false);     // fingerprint alone is enough to refuse an order
                $table->string('seen_ip', 45)->nullable();     // the network the device was last known on
                $table->string('scope', 10)->default('orders'); // orders | site
                $table->string('label', 120)->nullable();      // "CPH2687 · Android 16 · Facebook app"
                $table->string('reason', 255)->nullable();
                $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('expires_at')->nullable()->index(); // null = until removed
                $table->unsignedInteger('hits')->default(0);
                $table->timestamp('last_hit_at')->nullable();
                $table->timestamps();
                $table->unique(['type', 'value']);
            });
        }

        if (! Schema::hasTable('access_block_hits')) {
            Schema::create('access_block_hits', function (Blueprint $table) {
                $table->id();
                $table->foreignId('access_block_id')->nullable()->constrained('access_blocks')->nullOnDelete();
                $table->string('kind', 10);              // order | site
                $table->string('matched_by', 12);        // ip | device | fingerprint | phone
                $table->string('ip_address', 45)->nullable();
                $table->string('visitor_id', 40)->nullable();
                $table->string('device_key', 40)->nullable();
                $table->string('device_fp', 32)->nullable();
                $table->string('phone', 20)->nullable();
                $table->string('user_agent', 255)->nullable();
                $table->string('path', 255)->nullable();
                $table->timestamp('created_at')->nullable()->index();
            });
        }

        foreach (['orders', 'live_visitors'] as $name) {
            $has = fn (string $column) => Schema::hasColumn($name, $column);
            Schema::table($name, function (Blueprint $table) use ($name, $has) {
                if ($name === 'orders') {
                    $has('ip_address') || $table->string('ip_address', 45)->nullable()->index();
                    $has('user_agent') || $table->string('user_agent', 255)->nullable();
                    $has('device_key') || $table->string('device_key', 40)->nullable()->index();
                }
                $has('visitor_id') || $table->string('visitor_id', 40)->nullable()->index();
                $has('device_fp') || $table->string('device_fp', 32)->nullable()->index();
            });
        }

        // Checkout already kept the IP and browser on the payment row — carry them to older orders.
        if (DB::getDriverName() === 'mysql') {
            DB::statement("UPDATE orders o JOIN payments p ON p.order_id = o.id
                SET o.ip_address = p.ip_address, o.user_agent = LEFT(p.user_agent, 255)
                WHERE o.ip_address IS NULL AND p.ip_address IS NOT NULL AND o.created_by IS NULL");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('access_block_hits');
        Schema::dropIfExists('access_blocks');
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn(['ip_address', 'user_agent', 'device_key', 'visitor_id', 'device_fp']));
        Schema::table('live_visitors', fn (Blueprint $t) => $t->dropColumn(['visitor_id', 'device_fp']));
    }
};
