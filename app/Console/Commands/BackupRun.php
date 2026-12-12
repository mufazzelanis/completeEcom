<?php

namespace App\Console\Commands;

use App\Services\Backup\GoogleDrive;
use App\Services\Backup\SiteBackup;
use Illuminate\Console\Command;

/** Database + uploaded files → Google Drive. Scheduled weekly (bootstrap/app.php); also Admin → Backups → "Back up now". */
class BackupRun extends Command
{
    protected $signature = 'backup:run';

    protected $description = 'Back up the database and uploaded files to Google Drive';

    public function handle(): int
    {
        if (! GoogleDrive::connected()) {
            $this->warn('Google Drive is not connected (Admin → Backups). Nothing was backed up.');

            return self::FAILURE;
        }
        try {
            $this->info(SiteBackup::run());
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
