<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per order (1:1): when it was confirmed / shipped / cancelled, why it was cancelled,
 * and which courier carried it at what cost. Kept out of `orders` so that table stays lean;
 * filled by App\Models\Order (status changes) and the admin order page (courier details).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_fulfillments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 120)->nullable();
            $table->string('courier', 40)->nullable();
            $table->string('tracking_number', 80)->nullable();
            $table->decimal('courier_charge', 10, 2)->nullable();
            $table->timestamps();

            $table->index(['courier', 'shipped_at']);
            $table->index('shipped_at');
            $table->index(['cancel_reason', 'cancelled_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_fulfillments');
    }
};
