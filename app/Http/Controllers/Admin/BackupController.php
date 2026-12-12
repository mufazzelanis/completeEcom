<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\Backup\GoogleDrive;
use App\Services\Backup\SiteBackup;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Admin → Security → Backups: connect Google Drive, see the backups, run one now. */
class BackupController extends Controller
{
    public function index()
    {
        $files = [];
        $driveError = null;
        if (GoogleDrive::connected()) {
            try {
                $files = GoogleDrive::files();
            } catch (\Throwable $e) {
                $driveError = $e->getMessage();
            }
        }

        return view('admin.backups.index', [
            'connected' => GoogleDrive::connected(),
            'email' => GoogleDrive::email(),
            'client' => GoogleDrive::client(),
            'redirect' => route('admin.backups.drive.callback'),
            'files' => $files,
            'driveError' => $driveError,
            'running' => SiteBackup::running(),
        ]);
    }

    public function connect(Request $request)
    {
        $request->validate([
            'client_id' => 'nullable|string|max:255|ends_with:.apps.googleusercontent.com',
            'client_secret' => 'nullable|string|max:255',
        ], ['client_id.ends_with' => 'The Client ID ends with .apps.googleusercontent.com — copy it from Google Cloud → Clients.']);

        if ($request->filled('client_id')) {
            $o = GoogleDrive::oauth();
            $sameClient = ($o['client_id'] ?? null) === trim($request->client_id);
            GoogleDrive::saveOauth(['client_id' => trim($request->client_id),
                'client_secret' => trim((string) $request->client_secret) ?: ($sameClient ? ($o['client_secret'] ?? '') : '')]
                + ($sameClient ? array_intersect_key($o, array_flip(['refresh_token', 'email', 'folder_id'])) : []));
        }
        $c = GoogleDrive::client();
        if ($c['client_id'] === '' || $c['client_secret'] === '') {
            return back()->with('error', 'Paste the Google Client ID and Client secret first (the same ones used for SEO Insights).');
        }

        $state = Str::random(40);
        session(['gdrive_oauth_state' => $state]);

        return redirect()->away(GoogleDrive::authUrl(route('admin.backups.drive.callback'), $state));
    }

    public function callback(Request $request)
    {
        $home = redirect()->route('admin.backups.index');
        if (! $request->filled('state') || $request->state !== session()->pull('gdrive_oauth_state')) {
            return $home->with('error', 'The Google sign-in link expired — press "Connect Google Drive" again.');
        }
        if ($request->filled('error')) {
            return $home->with('error', 'Google sign-in was cancelled (' . $request->error . ').');
        }
        try {
            GoogleDrive::finishOauth((string) $request->code, route('admin.backups.drive.callback'));
            GoogleDrive::folderId(); // proves the access works and makes the folder now
        } catch (\Throwable $e) {
            return $home->with('error', $e->getMessage());
        }

        return $home->with('success', 'Google Drive connected (' . (GoogleDrive::email() ?? 'your account') . '). Press "Back up now" to make the first backup.');
    }

    public function disconnect()
    {
        GoogleDrive::forget();

        return back()->with('success', 'Google Drive disconnected. Backups already in Drive stay there.');
    }

    public function settings(Request $request)
    {
        $data = $request->validate(['keep' => 'required|integer|min:1|max:12']);
        Setting::set('backup_keep', (string) $data['keep'], 'backup');
        Setting::set('backup_include_files', $request->boolean('include_files') ? '1' : '0', 'backup');
        Setting::set('backup_enabled', $request->boolean('enabled') ? '1' : '0', 'backup');

        return back()->with('success', 'Backup settings saved.');
    }

    public function run()
    {
        if (! GoogleDrive::connected()) {
            return back()->with('error', 'Connect Google Drive first.');
        }
        if (SiteBackup::running()) {
            return back()->with('error', 'A backup is already running — refresh this page in a few minutes.');
        }
        // after the page has gone out: a backup takes minutes, a page request must not wait for it
        ignore_user_abort(true);
        after_response(fn () => SiteBackup::run());

        return back()->with('success', 'Backup started. It takes a few minutes — refresh this page to see the result.');
    }
}
