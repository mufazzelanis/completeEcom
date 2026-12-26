<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Business expenses (Admin > Expenses) and their types — Expense and Profit & Loss reports. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expense_category_id')->constrained()->restrictOnDelete();
            $table->string('title', 150);
            $table->decimal('amount', 12, 2);
            $table->date('expense_date');
            $table->string('payment_method', 40)->nullable();
            $table->string('reference', 80)->nullable();
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['expense_date', 'expense_category_id']);
        });

        $now = now();
        $defaults = ['Rent', 'Salary', 'Marketing / Ads', 'Packaging', 'Courier / Delivery', 'Utilities',
            'Internet / Software', 'Office', 'Transport', 'Bank / Gateway Fees', 'Maintenance', 'Other'];
        DB::table('expense_categories')->insert(array_map(fn ($n, $i) => [
            'name' => $n, 'sort_order' => $i, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ], $defaults, array_keys($defaults)));
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('expense_categories');
    }
};
