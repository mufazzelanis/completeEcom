<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Daily clean-up of tables that only ever grew: expired cache rows, abandoned guest carts and
 * old log rows. Business records (orders, customers, audit log, CRM) are never touched here.
 * Deletes run in small batches so a big backlog never locks a table for long.
 */
class PruneLogs extends Command
{
    protected $signature = 'maintenance:prune-logs';

    protected $description = 'Delete expired cache rows, abandoned guest carts and old log rows';

    public function handle(): int
    {
        $now = now();
        $rules = [
            // table, date column, older than, extra condition
            ['cache', null, null, fn ($q) => $q->where('expiration', '<', time())],
            ['carts', 'created_at', $now->copy()->subDays(30), fn ($q) => $q->whereNull('user_id')],
            ['activity_logs', 'created_at', $now->copy()->subDays(30), fn ($q) => $q->where('is_bot', true)],
            ['activity_logs', 'created_at', $now->copy()->subDays(180), null],
            ['facebook_conversion_logs', 'sent_at', $now->copy()->subDays(90), null],
            ['admin_alerts', 'created_at', $now->copy()->subDays(90), fn ($q) => $q->whereNotNull('read_at')],
            ['access_block_hits', 'created_at', $now->copy()->subDays(90), null],
            ['notification_logs', 'sent_at', $now->copy()->subDays(180), null],
            ['login_activities', 'created_at', $now->copy()->subDays(365), null],
        ];

        foreach ($rules as [$table, $column, $before, $extra]) {
            if (! Schema::hasTable($table) || ($column && ! Schema::hasColumn($table, $column))) {
                continue;
            }
            $total = 0;
            do {
                $q = DB::table($table);
                if ($column) {
                    $q->where($column, '<', $before);
                }
                if ($extra) {
                    $extra($q);
                }
                // cache has no id column — delete by key
                $deleted = $table === 'cache'
                    ? DB::table('cache')->whereIn('key', (clone $q)->limit(1000)->pluck('key'))->delete()
                    : DB::table($table)->whereIn('id', (clone $q)->limit(1000)->pluck('id'))->delete();
                $total += $deleted;
            } while ($deleted === 1000);
            if ($total) {
                $this->line("{$table}: {$total} rows removed");
            }
        }

        $this->rotateLog();
        $this->call('queue:prune-failed', ['--hours' => 24 * 30]);

        return self::SUCCESS;
    }

    /** laravel.log only ever grew: over 10 MB it is put aside under its date, the three latest of those are kept. */
    private function rotateLog(): void
    {
        $log = storage_path('logs/laravel.log');
        if (is_file($log) && filesize($log) > 10 * 1048576 && @rename($log, storage_path('logs/laravel-old-' . now()->format('Y-m-d-His') . '.log'))) {
            $this->line('laravel.log put aside, a new one starts');
        }
        $old = glob(storage_path('logs/laravel-old-*.log')) ?: [];
        rsort($old);
        array_map('unlink', array_slice($old, 3));
    }
}
