<?php

use App\Support\RichContent;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One-off repair of rich content saved before App\Support\RichContent existed: HTML that was
 * pasted as text (live: Terms & Conditions showed raw <h2>/<p> tags) and paragraphs carrying a
 * copied page's colours (live: Privacy Policy's dark bars, invisible headings). Only rows that
 * show one of those signs are touched; each is run through the same cleaner new saves use.
 * Written with the query builder so no model events (IndexNow pings, cache flushes) fire.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'pages' => ['content'],
        'blog_posts' => ['content', 'alt_content'],
        'landing_pages' => ['content'],
        'products' => ['description'],
        'seo_collections' => ['intro', 'content'],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            $columns = array_values(array_filter($columns, fn ($c) => Schema::hasTable($table) && Schema::hasColumn($table, $c)));
            if (!$columns) {
                continue;
            }
            DB::table($table)
                ->where(function ($q) use ($columns) {
                    foreach ($columns as $c) {
                        $q->orWhere($c, 'like', '%&lt;%&gt;%')
                            ->orWhere($c, 'like', '%<p %style=%')
                            ->orWhere($c, 'like', '%<div %style=%');
                    }
                })
                ->select(array_merge(['id'], $columns))
                ->orderBy('id')
                ->chunkById(200, function ($rows) use ($table, $columns) {
                    foreach ($rows as $row) {
                        $changes = [];
                        foreach ($columns as $c) {
                            if ($row->$c === null || $row->$c === '') {
                                continue;
                            }
                            $clean = RichContent::clean($row->$c);
                            if ($clean !== $row->$c) {
                                $changes[$c] = $clean;
                            }
                        }
                        if ($changes) {
                            DB::table($table)->where('id', $row->id)->update($changes);
                        }
                    }
                });
        }
    }

    public function down(): void
    {
        // content repair — nothing to undo
    }
};
