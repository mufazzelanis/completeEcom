<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * One-time clean-up: page links saved with escaped slashes (href="\/contact\/" → shown as
 * /pages/%5C/contact%5C, live Return Policy). New saves are cleaned by Page::fixLinks().
 */
return new class extends Migration
{
    public function up(): void
    {
        // a handful of pages — read each, write only those that change
        DB::table('pages')->whereNotNull('content')->orderBy('id')->get(['id', 'content'])->each(function ($p) {
            $fixed = \App\Models\Page::fixLinks($p->content);
            if ($fixed !== $p->content) {
                DB::table('pages')->where('id', $p->id)->update(['content' => $fixed]);
            }
        });
    }

    public function down(): void
    {
        // a data fix — nothing to undo
    }
};
