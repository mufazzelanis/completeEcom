<?php

namespace App\Console\Commands;

use App\Support\Access\PermissionSync;
use Illuminate\Console\Command;

class AccessSync extends Command
{
    protected $signature = 'access:sync {--prune : Also delete permissions no longer in the catalog (and their assignments)}';

    protected $description = 'Write the permission catalog (modules, actions, every report and settings page) to the database';

    public function handle(): int
    {
        $r = PermissionSync::run((bool) $this->option('prune'));
        $this->info("{$r['modules']} modules, {$r['permissions']} permissions" . ($this->option('prune') ? ", {$r['pruned']} removed" : '') . '.');

        return self::SUCCESS;
    }
}
