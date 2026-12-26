<?php

namespace Database\Seeders;

use App\Support\Access\PermissionSync;
use Illuminate\Database\Seeder;

/**
 * Writes the permission catalog and gives Manager and Staff their starting permissions.
 * Safe to run again: a role that already has any permission is left exactly as it is.
 */
class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        PermissionSync::run();
        PermissionSync::defaults();
    }
}
