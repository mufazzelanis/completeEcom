<?php

use App\Support\Access\PermissionSync;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 1. Cancelling an order fails its unpaid payment (App\Services\OrderPaymentSync). The old
 *    payment state is kept next to it, so re-opening the order puts exactly that back.
 * 2. deleted_orders: the trash. A deleted order leaves the live tables completely (reports,
 *    CRM and stock lists need no "not deleted" filter) and is kept here in full, so it can be
 *    restored with the same ids.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('orders', 'payment_before_cancel')) {
            Schema::table('orders', fn (Blueprint $t) => $t->string('payment_before_cancel', 20)->nullable()->after('payment_status'));
        }
        if (! Schema::hasColumn('payments', 'status_before_cancel')) {
            Schema::table('payments', fn (Blueprint $t) => $t->string('status_before_cancel', 20)->nullable()->after('status'));
        }

        if (! Schema::hasTable('deleted_orders')) {
            Schema::create('deleted_orders', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('order_id')->unique();
                $t->string('order_number')->index();
                $t->string('customer_name')->nullable();
                $t->string('customer_phone')->nullable()->index();
                $t->string('status', 20);
                $t->string('payment_status', 20);
                $t->decimal('total', 12, 2)->default(0);
                $t->unsignedInteger('items_count')->default(0);
                $t->timestamp('ordered_at')->nullable();
                // true: deleting gave the stock back, so restoring takes it again
                $t->boolean('stock_returned')->default(false);
                $t->string('reason')->nullable();
                $t->longText('snapshot');
                $t->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamps();
                $t->index('created_at');
            });
        }

        // orders.restore / orders.purge
        if (Schema::hasTable('permission_modules')) {
            PermissionSync::run();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('deleted_orders');
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn('payment_before_cancel'));
        Schema::table('payments', fn (Blueprint $t) => $t->dropColumn('status_before_cancel'));
    }
};
