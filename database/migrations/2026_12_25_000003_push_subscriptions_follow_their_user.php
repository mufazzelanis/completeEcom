<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Deleting an account must take its push devices along; the old key refused the delete instead. */
return new class extends Migration
{
    public function up(): void
    {
        $this->rekey(true);
    }

    public function down(): void
    {
        $this->rekey(false);
    }

    private function rekey(bool $cascade): void
    {
        $old = collect(Schema::getForeignKeys('push_subscriptions'))->filter(fn ($k) => $k['columns'] === ['user_id']);
        Schema::table('push_subscriptions', function (Blueprint $table) use ($old, $cascade) {
            $old->each(fn ($k) => $table->dropForeign($k['name']));
            $key = $table->foreign('user_id')->references('id')->on('users');
            $cascade && $key->cascadeOnDelete();
        });
    }
};
