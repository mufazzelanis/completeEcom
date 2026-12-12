<?php

namespace App\Services\Backup;

use App\Services\SearchConsole;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * The admin's own Google Drive, reached by "Sign in with Google" with the drive.file scope: the site
 * can only see and change the files it uploaded itself — never anything else in that Drive.
 *
 * The OAuth client (Client ID + secret) is the one already set up for Search Console, unless one is
 * pasted on the Backups page. Tokens live on the private disk, never in the database dump.
 */
class GoogleDrive
{
    public const OAUTH_FILE = 'backups/drive-oauth.json';
    private const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const SCOPE = 'https://www.googleapis.com/auth/drive.file';
    private const API = 'https://www.googleapis.com/drive/v3';
    private const UPLOAD = 'https://www.googleapis.com/upload/drive/v3/files';
    private const CHUNK = 8 * 1024 * 1024; // a multiple of 256 KB, as Google requires

    public static function oauth(): array
    {
        $disk = Storage::disk('private');
        $json = $disk->exists(self::OAUTH_FILE) ? json_decode((string) $disk->get(self::OAUTH_FILE), true) : null;

        return is_array($json) ? $json : [];
    }

    public static function saveOauth(array $data): void
    {
        Storage::disk('private')->put(self::OAUTH_FILE, json_encode($data));
    }

    public static function forget(): void
    {
        Storage::disk('private')->delete(self::OAUTH_FILE);
        Cache::forget('gdrive:token');
    }

    public static function connected(): bool
    {
        return ! empty(self::oauth()['refresh_token']);
    }

    public static function email(): ?string
    {
        return self::oauth()['email'] ?? null;
    }

    /** Client ID/secret: this page's own, else the Search Console sign-in's. */
    public static function client(): array
    {
        $o = self::oauth();
        $gsc = SearchConsole::oauth();

        return [
            'client_id' => $o['client_id'] ?? $gsc['client_id'] ?? '',
            'client_secret' => $o['client_secret'] ?? $gsc['client_secret'] ?? '',
        ];
    }

    public static function authUrl(string $redirectUri, string $state): string
    {
        return self::AUTH_URL . '?' . http_build_query([
            'client_id' => self::client()['client_id'],
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => self::SCOPE . ' openid email',
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
        ]);
    }

    public static function finishOauth(string $code, string $redirectUri): void
    {
        $c = self::client();
        $r = Http::asForm()->timeout(20)->post(self::TOKEN_URL, $c + [
            'code' => $code, 'redirect_uri' => $redirectUri, 'grant_type' => 'authorization_code',
        ]);
        if (! $r->ok() || ! $r->json('refresh_token')) {
            throw new RuntimeException('Google did not give access: ' . ($r->json('error_description') ?: $r->json('error') ?: $r->body()));
        }
        $email = null;
        if ($idToken = $r->json('id_token')) {
            $payload = json_decode(base64_decode(strtr(explode('.', $idToken)[1] ?? '', '-_', '+/')), true);
            $email = $payload['email'] ?? null;
        }
        self::saveOauth(array_merge(self::oauth(), $c, ['refresh_token' => $r->json('refresh_token'), 'email' => $email]));
        Cache::forget('gdrive:token');
    }

    private static function token(): string
    {
        return Cache::remember('gdrive:token', 3000, function () {
            $o = self::oauth();
            if (empty($o['refresh_token'])) {
                throw new RuntimeException('Google Drive is not connected — open Admin → Backups and press "Connect Google Drive".');
            }
            $r = Http::asForm()->timeout(20)->post(self::TOKEN_URL, self::client() + [
                'refresh_token' => $o['refresh_token'], 'grant_type' => 'refresh_token',
            ]);
            if (! $r->ok() || ! $r->json('access_token')) {
                throw new RuntimeException('Google Drive access expired or was removed — press "Connect Google Drive" again. (' . ($r->json('error_description') ?: $r->json('error') ?: $r->body()) . ')');
            }

            return $r->json('access_token');
        });
    }

    private static function api()
    {
        return Http::withToken(self::token())->acceptJson()->timeout(60);
    }

    private static function fail($r, string $what): never
    {
        throw new RuntimeException("Google Drive: could not {$what} (" . $r->status() . ': ' . ($r->json('error.message') ?: $r->body()) . ')');
    }

    /** The backup folder in the admin's Drive — made on first use, made again if it was deleted. */
    public static function folderId(): string
    {
        $o = self::oauth();
        if (! empty($o['folder_id'])) {
            $r = self::api()->get(self::API . '/files/' . $o['folder_id'], ['fields' => 'id,trashed']);
            if ($r->ok() && ! $r->json('trashed')) {
                return $o['folder_id'];
            }
        }
        $r = self::api()->post(self::API . '/files', [
            'name' => setting('site_name', config('app.name')) . ' Backups',
            'mimeType' => 'application/vnd.google-apps.folder',
        ]);
        if (! $r->successful()) {
            self::fail($r, 'create the backup folder');
        }
        self::saveOauth(array_merge($o, ['folder_id' => $r->json('id')]));

        return $r->json('id');
    }

    /** Resumable upload in 8 MB pieces, so a large image archive never has to fit in memory. */
    public static function upload(string $path, string $name, string $mime): array
    {
        $size = filesize($path);
        $start = self::api()
            ->withHeaders(['X-Upload-Content-Type' => $mime, 'X-Upload-Content-Length' => (string) $size])
            ->post(self::UPLOAD . '?uploadType=resumable', ['name' => $name, 'parents' => [self::folderId()]]);
        $session = $start->header('Location');
        if (! $start->successful() || ! $session) {
            self::fail($start, 'start the upload');
        }

        $fh = fopen($path, 'rb');
        try {
            $offset = 0;
            do {
                $chunk = (string) fread($fh, self::CHUNK);
                $end = $offset + strlen($chunk) - 1;
                $r = Http::withToken(self::token())->timeout(300)->withOptions(['allow_redirects' => false])
                    ->withHeaders(['Content-Range' => $size === 0 ? 'bytes */0' : "bytes {$offset}-{$end}/{$size}"])
                    ->withBody($chunk, $mime)->put($session);
                if ($r->status() !== 308 && ! $r->successful()) {
                    self::fail($r, "upload {$name}");
                }
                $offset = $end + 1;
            } while ($r->status() === 308);
        } finally {
            fclose($fh);
        }

        return $r->json() ?? [];
    }

    /** @return array<int, array{id:string,name:string,size:?string,createdTime:string,webViewLink:?string}> newest first */
    public static function files(): array
    {
        $r = self::api()->get(self::API . '/files', [
            'q' => "'" . self::folderId() . "' in parents and trashed = false",
            'orderBy' => 'createdTime desc',
            'pageSize' => 100,
            'fields' => 'files(id,name,size,createdTime,webViewLink)',
        ]);
        if (! $r->ok()) {
            self::fail($r, 'list the backups');
        }

        return $r->json('files') ?? [];
    }

    public static function delete(string $id): void
    {
        $r = self::api()->delete(self::API . '/files/' . $id);
        if (! $r->successful() && $r->status() !== 404) {
            self::fail($r, 'delete an old backup');
        }
    }
}
