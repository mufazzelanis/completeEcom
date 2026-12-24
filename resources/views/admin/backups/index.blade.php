@extends('layouts.admin')
@section('title', 'Backups')

@section('content')
@php
    $status = setting('backup_last_status');
    $lastAt = (int) setting('backup_last_at', '0');
    $okAt = (int) setting('backup_last_success_at', '0');
    $ago = fn ($ts) => $ts ? \Illuminate\Support\Carbon::createFromTimestamp($ts)->diffForHumans() : null;
    $nextRun = now('Asia/Dhaka')->next('Friday')->setTime(3, 0);
    if (now('Asia/Dhaka')->isFriday() && now('Asia/Dhaka')->hour < 3) $nextRun = now('Asia/Dhaka')->setTime(3, 0);
    $card = 'bg-white dark:bg-gray-900 border border-gray-100 dark:border-gray-800 rounded-2xl p-6';
@endphp
<div class="max-w-5xl space-y-6">
    <div>
        <h1 class="text-xl font-bold text-gray-900 dark:text-gray-100">🗄️ Backups</h1>
        <p class="text-sm text-gray-500 mt-1">Every week the database (orders, customers, products, settings) and the uploaded files (product photos, banners, logo) are copied to your Google Drive. If the server is lost or hacked, the site can be put back from these.</p>
    </div>

    {{-- Last run --}}
    @if($status)
        <div class="{{ $card }} flex items-start gap-4 {{ $status === 'failed' ? '!border-red-200 !bg-red-50 dark:!border-red-500/30 dark:!bg-red-950/30' : ($status === 'ok' ? '!border-emerald-200 dark:!border-emerald-500/30' : '') }}">
            <div class="text-2xl">{{ $status === 'ok' ? '✅' : ($status === 'failed' ? '⚠️' : '⏳') }}</div>
            <div class="min-w-0">
                <div class="font-semibold text-gray-900 dark:text-gray-100">
                    {{ $status === 'ok' ? 'Last backup succeeded' : ($status === 'failed' ? 'Last backup failed' : 'Backup running…') }}
                    <span class="font-normal text-sm text-gray-500">· {{ $ago($lastAt) }}</span>
                </div>
                <div class="text-sm text-gray-600 dark:text-gray-300 mt-1 break-words">{{ setting('backup_last_message') }}</div>
                @if($status === 'failed' && $okAt)<div class="text-xs text-gray-500 mt-1">Last successful backup: {{ $ago($okAt) }}</div>@endif
            </div>
        </div>
    @endif

    {{-- Google Drive --}}
    <div class="{{ $card }}">
        <h2 class="font-semibold text-gray-900 dark:text-gray-100 mb-1">Google Drive</h2>
        @if($connected)
            <p class="text-sm text-gray-600 dark:text-gray-300">Connected as <b>{{ $email ?? 'your Google account' }}</b>. Backups go to the folder <b>{{ setting('site_name', 'Site') }} Backups</b> in that Drive. The site can only see the files it uploaded there — nothing else in your Drive.</p>
            <div class="flex flex-wrap gap-3 mt-4">
                <form method="POST" action="{{ route('admin.backups.run') }}">@csrf
                    <button class="bg-orange-600 hover:bg-orange-700 text-white px-5 py-2.5 rounded-lg text-sm font-semibold disabled:opacity-50" @disabled($running)>{{ $running ? 'Backup running…' : 'Back up now' }}</button>
                </form>
                <form method="POST" action="{{ route('admin.backups.drive.disconnect') }}" onsubmit="return confirm('Disconnect Google Drive? Weekly backups stop until you connect again.')">@csrf @method('DELETE')
                    <button class="px-5 py-2.5 rounded-lg text-sm font-semibold border border-gray-200 dark:border-gray-700 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-800">Disconnect</button>
                </form>
            </div>
        @else
            <p class="text-sm text-gray-600 dark:text-gray-300">Not connected yet. One-time setup in Google Cloud (the same project as SEO Insights):</p>
            <ol class="list-decimal ml-5 mt-2 space-y-1 text-sm text-gray-600 dark:text-gray-300">
                <li>APIs &amp; Services → Library → <b>Google Drive API</b> → <b>Enable</b>.</li>
                <li>Clients → your OAuth client → <b>Authorized redirect URIs</b> → add <code class="bg-gray-100 dark:bg-gray-800 px-1.5 py-0.5 rounded text-xs select-all break-all">{{ $redirect }}</code> → Save.</li>
                <li>Press <b>Connect Google Drive</b> below and sign in with the Google account whose Drive should keep the backups.</li>
            </ol>
            <form method="POST" action="{{ route('admin.backups.drive.connect') }}" data-turbo="false" class="mt-4 space-y-3">@csrf
                @if($client['client_id'] && $client['client_secret'])
                    <p class="text-xs text-gray-500">Uses the Google client already saved for SEO Insights (<span class="font-mono">{{ \Illuminate\Support\Str::limit($client['client_id'], 24) }}</span>).</p>
                @else
                    <div class="grid sm:grid-cols-2 gap-3">
                        <input name="client_id" required placeholder="Client ID (….apps.googleusercontent.com)" class="w-full border rounded-lg px-3 py-2 text-sm font-mono dark:bg-gray-800 dark:border-gray-700">
                        <input name="client_secret" type="password" required placeholder="Client secret" autocomplete="off" class="w-full border rounded-lg px-3 py-2 text-sm font-mono dark:bg-gray-800 dark:border-gray-700">
                    </div>
                @endif
                <button class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2.5 rounded-lg text-sm font-semibold">Connect Google Drive</button>
            </form>
        @endif
    </div>

    {{-- Schedule & settings --}}
    <form method="POST" action="{{ route('admin.backups.settings') }}" class="{{ $card }} space-y-4">@csrf @method('PATCH')
        <h2 class="font-semibold text-gray-900 dark:text-gray-100">Schedule</h2>
        <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200">
            <input type="checkbox" name="enabled" value="1" class="rounded text-orange-600" @checked(setting('backup_enabled', '1') === '1')>
            Back up automatically every week — Friday 3:00 AM (Bangladesh time)
            @if($connected && setting('backup_enabled', '1') === '1')<span class="text-gray-400">· next: {{ $nextRun->format('D j M, g:i A') }}</span>@endif
        </label>
        <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200">
            <input type="checkbox" name="include_files" value="1" class="rounded text-orange-600" @checked(\App\Services\Backup\SiteBackup::includeFiles())>
            Include uploaded files (product photos, banners, logo) — not only the database
        </label>
        <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200">
            Keep the newest
            <input type="number" name="keep" min="1" max="12" value="{{ \App\Services\Backup\SiteBackup::keep() }}" class="w-20 border rounded-lg px-2 py-1.5 text-sm dark:bg-gray-800 dark:border-gray-700">
            backups in Drive (older ones are deleted)
        </label>
        <p class="text-xs text-gray-500">Not in the backup: the site's code (it is in GitHub) and the <code>.env</code> file (passwords and keys) — keep one copy of <code>.env</code> yourself in a safe place.</p>
        <button class="bg-gray-900 dark:bg-gray-700 hover:bg-gray-800 text-white px-5 py-2 rounded-lg text-sm font-semibold">Save</button>
    </form>

    {{-- Files in Drive --}}
    @if($connected)
        <div class="{{ $card }}">
            <h2 class="font-semibold text-gray-900 dark:text-gray-100 mb-3">Backups in Google Drive</h2>
            @if($driveError)
                <p class="text-sm text-red-600">{{ $driveError }}</p>
            @elseif(! $files)
                <p class="text-sm text-gray-500">None yet — press "Back up now".</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead><tr class="text-left text-xs text-gray-500 uppercase tracking-wider"><th class="py-2 pr-3">File</th><th class="py-2 px-3">Made</th><th class="py-2 pl-3 text-right">Size</th></tr></thead>
                        <tbody class="divide-y dark:divide-gray-800">
                            @foreach($files as $f)
                                <tr>
                                    <td class="py-2 pr-3">
                                        @if(!empty($f['webViewLink']))<a href="{{ $f['webViewLink'] }}" target="_blank" rel="noopener" class="text-blue-600 hover:underline font-mono text-xs">{{ $f['name'] }}</a>@else<span class="font-mono text-xs">{{ $f['name'] }}</span>@endif
                                    </td>
                                    <td class="py-2 px-3 text-gray-600 dark:text-gray-300 whitespace-nowrap">{{ \Illuminate\Support\Carbon::parse($f['createdTime'])->timezone('Asia/Dhaka')->format('j M Y, g:i A') }}</td>
                                    <td class="py-2 pl-3 text-right tabular-nums text-gray-600 dark:text-gray-300">{{ \App\Services\Backup\SiteBackup::size($f['size'] ?? 0) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="text-xs text-gray-500 mt-3">To restore: database → phpMyAdmin → Import the <code>.sql.gz</code> file. Files → unzip into <code>storage/app/public</code>.</p>
            @endif
        </div>
    @endif
</div>
@endsection
