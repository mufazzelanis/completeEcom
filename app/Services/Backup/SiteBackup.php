<?php

namespace App\Services\Backup;

use App\Models\Setting;
use App\Services\AdminAlerts\AdminAlerts;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * One backup run: the database (.sql.gz) and, if switched on, the uploaded files — product photos,
 * banners, logos (storage/app/public as a .zip) — sent to Google Drive, keeping the newest few.
 *
 * Not in it: the code (that is in git) and .env (secrets — keep your own copy of it somewhere safe).
 * The status of the last run is kept in settings for the admin page; a failure also rings the
 * admin bell.
 */
class SiteBackup
{
    /** thumbs/ is rebuilt from the originals on demand — no need to carry it every week */
    private const SKIP_DIRS = ['thumbs'];

    public static function keep(): int
    {
        return max(1, min(12, (int) setting('backup_keep', '4')));
    }

    public static function includeFiles(): bool
    {
        return setting('backup_include_files', '1') === '1';
    }

    public static function running(): bool
    {
        return setting('backup_last_status') === 'running' && (int) setting('backup_started_at', '0') > now()->subHours(3)->timestamp;
    }

    /** @return string a one-line summary of what was saved */
    public static function run(): string
    {
        $lock = Cache::lock('site-backup', 3 * 3600);
        if (! $lock->get()) {
            throw new RuntimeException('A backup is already running.');
        }
        @set_time_limit(0);
        @ini_set('memory_limit', '512M');

        $dir = storage_path('app/private/backups/tmp');
        File::ensureDirectoryExists($dir);
        $stamp = now('Asia/Dhaka')->format('Y-m-d_Hi');
        $prefix = Str::slug(setting('site_name', config('app.name'))) ?: 'site';
        $made = [];
        self::status('running', 'Backup started…');
        Setting::set('backup_started_at', (string) now()->timestamp, 'backup');

        try {
            $db = "{$dir}/{$prefix}-database-{$stamp}.sql.gz";
            $made[] = $db;
            $tables = DatabaseDumper::dump($db);
            GoogleDrive::upload($db, basename($db), 'application/gzip');
            $summary = "Database: {$tables} tables, " . self::size(filesize($db));

            if (self::includeFiles()) {
                $zip = "{$dir}/{$prefix}-files-{$stamp}.zip";
                $made[] = $zip;
                $count = self::zipUploads($zip);
                GoogleDrive::upload($zip, basename($zip), 'application/zip');
                $summary .= " · Files: {$count} files, " . self::size(filesize($zip));
            }

            $removed = self::prune();
            self::status('ok', $summary . ($removed ? " · {$removed} old backup file(s) removed" : ''));
            Setting::set('backup_last_success_at', (string) now()->timestamp, 'backup');

            return $summary;
        } catch (\Throwable $e) {
            self::status('failed', $e->getMessage());
            AdminAlerts::notify('backup', '⚠️ Weekly backup failed', Str::limit($e->getMessage(), 180), route('admin.backups.index'));
            throw $e;
        } finally {
            foreach ($made as $f) {
                @unlink($f);
            }
            $lock->release();
        }
    }

    /** storage/app/public → zip. Photos are already compressed, so they are stored, not squeezed again. */
    private static function zipUploads(string $path): int
    {
        $root = storage_path('app/public');
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Cannot create the files archive.');
        }
        $count = 0;
        if (is_dir($root)) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if (! $file->isFile()) {
                    continue;
                }
                $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
                if (in_array(explode('/', $rel)[0], self::SKIP_DIRS, true)) {
                    continue;
                }
                $zip->addFile($file->getPathname(), $rel);
                $zip->setCompressionName($rel, preg_match('/\.(jpe?g|png|webp|gif|avif|mp4|webm|zip|gz|pdf)$/i', $rel) ? ZipArchive::CM_STORE : ZipArchive::CM_DEFLATE);
                $count++;
            }
        }
        if (! $zip->close()) {
            throw new RuntimeException('Cannot finish the files archive (disk full?).');
        }

        return $count;
    }

    /** Keep the newest N of each kind (database / files) in the Drive folder. */
    private static function prune(): int
    {
        $removed = 0;
        foreach (collect(GoogleDrive::files())->groupBy(fn ($f) => str_contains($f['name'], '-files-') ? 'files' : 'database') as $group) {
            foreach ($group->slice(self::keep()) as $old) {
                GoogleDrive::delete($old['id']);
                $removed++;
            }
        }

        return $removed;
    }

    private static function status(string $status, string $message): void
    {
        Setting::set('backup_last_status', $status, 'backup');
        Setting::set('backup_last_message', Str::limit($message, 500), 'backup');
        Setting::set('backup_last_at', (string) now()->timestamp, 'backup');
    }

    public static function size(int|float|string|null $bytes): string
    {
        $bytes = (float) $bytes;
        foreach (['B', 'KB', 'MB', 'GB'] as $u) {
            if ($bytes < 1024 || $u === 'GB') {
                return ($u === 'B' ? (int) $bytes : number_format($bytes, 1)) . " {$u}";
            }
            $bytes /= 1024;
        }

        return '';
    }
}
