@extends('layouts.admin')
@section('title', 'Campaign sending account')

@section('content')
@php
    $in = 'w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 px-3 py-2 text-sm';
    $lb = 'block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1';
@endphp
<script>
window.campaignAccount = function (cfg, providers, testUrl) {
    return {
        ...cfg, providers, testTo: '', testing: false, testMsg: '', testOk: null,
        pick(p) {
            this.provider = p;
            const d = this.providers[p];
            if (d.host) this.host = d.host;
            this.port = d.port; this.encryption = d.encryption;
            this.daily = d.daily ?? ''; this.hourly = d.hourly ?? '';
        },
        async test() {
            this.testing = true; this.testMsg = ''; this.testOk = null;
            try {
                const r = await fetch(testUrl, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content }, body: JSON.stringify({ to: this.testTo }) });
                const j = await r.json();
                this.testOk = !!j.ok; this.testMsg = j.message || (j.errors ? Object.values(j.errors)[0][0] : 'Failed');
            } catch (e) { this.testOk = false; this.testMsg = 'Could not reach the server.'; }
            this.testing = false;
        },
    };
};
</script>

<div class="flex flex-wrap items-center gap-4 mb-5">
    <a href="{{ route('admin.email-campaigns.index') }}" class="text-indigo-600 hover:text-indigo-700 text-sm flex items-center gap-2">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg> Campaigns
    </a>
    <div>
        <h1 class="text-xl font-bold text-gray-800 dark:text-gray-100">Campaign sending account</h1>
        <p class="text-xs text-gray-500">Send campaigns faster through an email service — order and OTP emails keep using your main email.</p>
    </div>
</div>

<div class="grid grid-cols-1 xl:grid-cols-[minmax(0,1fr)_380px] gap-5 items-start"
     x-data="campaignAccount(@js($cfg), @js($providers), @js(route('admin.email-campaigns.account.test')))">
    <div class="space-y-5 min-w-0">
        {{-- why --}}
        <section class="rounded-2xl p-5 bg-gradient-to-r from-indigo-600 to-violet-600 text-white shadow-sm">
            <p class="font-semibold">Why a separate account?</p>
            <p class="text-sm text-indigo-100 mt-1">Your main email ({{ $mainHost }}) is shared hosting: it allows about <b>50 emails an hour</b> for the whole domain, order and OTP emails included. Campaigns crawl and can block order emails. An email service sends hundreds an hour from servers built for it, and keeps your inbox reputation high.</p>
        </section>

        <form method="POST" action="{{ route('admin.email-campaigns.account.save') }}" class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm p-5 space-y-5">
            @csrf
            <label class="flex items-center gap-3 cursor-pointer">
                <input type="hidden" name="enabled" value="0">
                <input type="checkbox" name="enabled" value="1" x-model="enabled" class="w-5 h-5 rounded text-indigo-600">
                <span><span class="font-semibold text-gray-800 dark:text-gray-100">Send campaigns through this account</span>
                    <span class="block text-xs text-gray-500">Off = campaigns use your main email, at its hourly limit.</span></span>
            </label>

            <div>
                <span class="{{ $lb }}">Email service</span>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                    @foreach($providers as $key => $p)
                        <button type="button" @click="pick('{{ $key }}')" class="rounded-xl px-3 py-2.5 text-sm font-semibold text-left ring-1 transition"
                                :class="provider === '{{ $key }}' ? 'ring-2 ring-indigo-500 bg-indigo-50 dark:bg-indigo-500/10 text-indigo-700 dark:text-indigo-300' : 'ring-gray-200 dark:ring-gray-700 text-gray-700 dark:text-gray-200 hover:ring-indigo-300'">{{ $p['label'] }}</button>
                    @endforeach
                </div>
                <input type="hidden" name="provider" :value="provider">
            </div>

            <div class="grid sm:grid-cols-[minmax(0,1fr)_110px_130px] gap-3">
                <div><label class="{{ $lb }}">SMTP server</label><input name="host" x-model="host" class="{{ $in }}" placeholder="smtp-relay.brevo.com">@error('host')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror</div>
                <div><label class="{{ $lb }}">Port</label><input name="port" type="number" x-model="port" class="{{ $in }}"></div>
                <div><label class="{{ $lb }}">Security</label>
                    <select name="encryption" x-model="encryption" class="{{ $in }}"><option value="tls">TLS (587)</option><option value="ssl">SSL (465)</option><option value="none">None</option></select></div>
            </div>
            <div class="grid sm:grid-cols-2 gap-3">
                <div><label class="{{ $lb }}">SMTP login</label><input name="username" x-model="username" autocomplete="off" class="{{ $in }}" placeholder="e.g. 8a1b2c001@smtp-brevo.com"></div>
                <div><label class="{{ $lb }}">SMTP password / key</label>
                    <input name="password" type="password" autocomplete="new-password" class="{{ $in }}" :placeholder="has_password ? '•••••••• saved — leave empty to keep' : 'paste the SMTP key'"></div>
            </div>
            <div class="grid sm:grid-cols-2 gap-3">
                <div><label class="{{ $lb }}">Daily limit of this account</label><input name="daily" type="number" min="1" x-model="daily" class="{{ $in }}" placeholder="no limit">
                    <p class="text-[11px] text-gray-400 mt-1">Brevo free: 300 a day. Sending waits when it's reached and goes on by itself.</p></div>
                <div><label class="{{ $lb }}">Hourly limit (optional)</label><input name="hourly" type="number" min="1" x-model="hourly" class="{{ $in }}" placeholder="no limit"></div>
            </div>
            <div class="flex items-center gap-3">
                <button class="px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold">Save account</button>
                <span class="text-xs text-gray-500">The password is stored encrypted.</span>
            </div>
        </form>

        <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm p-5">
            <h2 class="font-semibold text-gray-800 dark:text-gray-100">Send a test through the account</h2>
            <p class="text-xs text-gray-500 mb-3">Save first, then send yourself a test. If it fails you see the mail server's own reason.</p>
            <div class="flex gap-2">
                <input type="email" x-model="testTo" placeholder="you@gmail.com" class="{{ $in }}">
                <button type="button" @click="test()" :disabled="testing || !testTo" class="shrink-0 px-4 rounded-xl bg-gray-900 dark:bg-white text-white dark:text-gray-900 text-sm font-semibold disabled:opacity-50" x-text="testing ? 'Sending…' : 'Send test'"></button>
            </div>
            <p x-show="testMsg" x-cloak class="text-sm mt-2" :class="testOk ? 'text-emerald-600' : 'text-red-500'" x-text="testMsg"></p>
        </section>
    </div>

    <aside class="space-y-5">
        <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm p-5 text-sm">
            <h2 class="font-semibold text-gray-800 dark:text-gray-100 mb-3">Set up Brevo (free, ~10 minutes)</h2>
            <ol class="space-y-2.5 list-decimal pl-5 text-gray-600 dark:text-gray-300">
                <li>Sign up at <b>brevo.com</b> (free plan: 300 emails a day).</li>
                <li><b>Senders, Domains &amp; IPs → Domains → Add a domain</b>: your shop domain. Add the records it shows (brevo-code, DKIM, DMARC) in your DNS, then press <b>Authenticate</b>.</li>
                <li><b>Senders</b>: add the address you send from (e.g. the one in your campaign's From).</li>
                <li><b>SMTP &amp; API → SMTP</b>: copy the <b>login</b> and <b>generate an SMTP key</b>. Paste both here, pick Brevo, save.</li>
                <li>Send a test above. Then pick a faster speed in your campaign.</li>
            </ol>
            <p class="text-[11px] text-gray-400 mt-3">More than 300 a day? Brevo's paid plans have no daily limit; Amazon SES costs about $0.10 per 1,000 emails.</p>
        </section>
        <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm p-5 text-sm">
            <h2 class="font-semibold text-gray-800 dark:text-gray-100 mb-3">Inbox readiness</h2>
            <ul class="space-y-2.5">
                @foreach($checks as $chk)
                    <li class="flex gap-2.5">
                        <span class="mt-0.5 shrink-0 w-4 h-4 rounded-full text-[10px] font-bold text-white flex items-center justify-center {{ $chk['ok'] === true ? 'bg-emerald-500' : ($chk['ok'] === null ? 'bg-amber-400' : 'bg-red-500') }}">{{ $chk['ok'] === true ? '✓' : '!' }}</span>
                        <span><span class="font-semibold text-gray-800 dark:text-gray-100">{{ $chk['label'] }}</span><span class="block text-xs text-gray-500 break-words">{{ $chk['detail'] }}</span></span>
                    </li>
                @endforeach
            </ul>
        </section>
    </aside>
</div>
@endsection
