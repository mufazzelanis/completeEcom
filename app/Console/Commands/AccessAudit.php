<?php

namespace App\Console\Commands;

use App\Support\Access\PermissionCatalog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/** Lists admin routes the permission catalog does not cover (they are admin-only until added). */
class AccessAudit extends Command
{
    protected $signature = 'access:audit {--list : Print every admin route with its permission}';

    protected $description = 'Check that every admin route has a permission and every permission exists in the database';

    public function handle(): int
    {
        $catalog = PermissionCatalog::all();
        $missing = [];
        $rows = [];
        foreach (Route::getRoutes() as $route) {
            $name = $route->getName();
            if (! $name || ! str_starts_with($name, 'admin.')) {
                continue;
            }
            $needed = PermissionCatalog::forRoute($route);
            if ($needed === null && ! str_starts_with($name, 'admin.settings') && ! str_starts_with($name, 'admin.reports.')) {
                $missing[] = $name;
            }
            foreach (explode('&', (string) $needed) as $p) {
                if ($p && $p !== '*' && ! str_ends_with($p, '.*') && ! isset($catalog[$p])) {
                    $missing[] = "{$name} → unknown permission {$p}";
                }
            }
            $rows[] = [$name, implode(',', $route->methods()), $needed ?? '— admin only —'];
        }
        if ($this->option('list')) {
            $this->table(['Route', 'Methods', 'Permission'], $rows);
        }
        $inDb = DB::table('permissions')->pluck('name')->flip();
        $notSynced = array_values(array_filter(array_keys($catalog), fn ($n) => ! isset($inDb[$n])));

        if ($missing) {
            $this->error(count($missing) . ' admin route(s) have no permission:');
            foreach ($missing as $m) {
                $this->line("  {$m}");
            }
        }
        if ($notSynced) {
            $this->warn(count($notSynced) . ' permission(s) not in the database yet — run php artisan access:sync');
        }
        if (! $missing && ! $notSynced) {
            $this->info(count($rows) . ' admin routes, all covered by ' . count($catalog) . ' permissions.');
        }

        return $missing || $notSynced ? self::FAILURE : self::SUCCESS;
    }
}
