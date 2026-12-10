<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Real visitors' responsiveness (INP): one row per page view, the slowest tap/key on it and what
 * held it up — so "INP longer than 200 ms" in Search Console can be traced to an element/script.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('web_vitals', function (Blueprint $table) {
            $table->id();
            $table->string('path', 191);
            $table->string('page_type', 20)->default('other');
            $table->unsignedInteger('inp');            // ms, the slowest interaction on that page view
            $table->string('event', 20)->nullable();   // pointerup, click, keydown…
            $table->string('target', 191)->nullable(); // css-ish description of what was tapped
            $table->unsignedInteger('input_delay')->nullable();
            $table->unsignedInteger('processing')->nullable();
            $table->unsignedInteger('presentation')->nullable();
            $table->string('script', 255)->nullable(); // the script that ran longest during it (Long Animation Frames)
            $table->boolean('mobile')->default(true);
            $table->timestamp('created_at')->useCurrent()->index();
            $table->index(['page_type', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('web_vitals');
    }
};
