<?php

namespace App\Support;

use Illuminate\Filesystem\Filesystem;

/**
 * Windows only (bound in AppServiceProvider): two tabs opening the same page for the first time both
 * write its compiled template, and Windows refuses to rename over a file another process has open
 * ("Access is denied") — one of the two visitors got a 500. Linux swaps the file atomically, so
 * production never needs this.
 */
class SteadyFilesystem extends Filesystem
{
    public function replace($path, $content, $mode = null)
    {
        $path = realpath($path) ?: $path;
        $temp = tempnam(dirname($path), basename($path));
        @chmod($temp, $mode ?? 0777 - umask());
        file_put_contents($temp, $content);

        for ($try = 1; $try <= 20; $try++) {
            if (@rename($temp, $path)) {
                return;
            }
            clearstatcache(true, $path);
            // the other request already wrote exactly this file — nothing left to do
            if (@file_get_contents($path) === $content) {
                @unlink($temp);

                return;
            }
            usleep(25000);
        }

        @unlink($temp);
        throw new \RuntimeException("Could not write {$path}: another program is holding it open.");
    }
}
