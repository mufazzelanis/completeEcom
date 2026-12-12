<?php

namespace App\Support;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;

/**
 * A small JSON file on the private disk kept encrypted with APP_KEY — Google OAuth refresh
 * tokens (Search Console, Drive backups). Anyone who gets a copy of storage/ (a stray backup,
 * a misconfigured server) can't use the token without the .env key too.
 * Files written before this (plain JSON) are still read, and become encrypted on next save.
 */
class SecretFile
{
    public static function read(string $path): array
    {
        $disk = Storage::disk('private');
        if (! $disk->exists($path)) {
            return [];
        }
        $raw = (string) $disk->get($path);

        try {
            $raw = Crypt::decryptString($raw);
        } catch (\Throwable) {
            // an older plain-JSON file (or APP_KEY changed) — use it as it is
        }
        $json = json_decode($raw, true);

        return is_array($json) ? $json : [];
    }

    public static function write(string $path, array $data): void
    {
        Storage::disk('private')->put($path, Crypt::encryptString(json_encode($data)));
    }
}
