@extends('layouts.admin')
@section('title', $emailCampaign->name)

@section('content')
@php
    $c = $emailCampaign;
    $whatsappClicks = $links->where('label', 'whatsapp')->sum('people');
    $done = $c->sent_count + $c->failed_count;
    $pct = $c->recipient_count ? min(100, round($done / $c->recipient_count * 100)) : 0;
    $tabs = ['all' => 'All', 'sent' => 'Delivered', 'failed' => 'Not delivered', 'opened' => 'Opened', 'clicked' => 'Clicked', 'unsubscribed' => 'Unsubscribed', 'waiting' => 'Waiting'];
@endphp
<script>
window.campaignLive = function (url, status) {
    return {
        s: null, status,
        init() {
            if (!['sending', 'scheduled'].includes(status)) return;
            const tick = async () => {
                if (!document.body.contains(this.$el)) return; // left the page (Turbo)
                try {
                    const r = await fetch(url, { headers: { Accept: 'application/json' } });
                    this.s = await r.json();
                    if (this.s.status !== this.status) { window.location.reload(); return; }
                } catch (e) {}
                setTimeout(tick, 5000);
            };
            setTimeout(tick, 4000);
        },
    };
};
</script>

<div x-data="campaignLive(@js(route('admin.email-campaigns.stats', $c)), @js($c->status))">
    {{-- header --}}
    <div class="flex flex-wrap items-start gap-4 mb-5">
        <a href="{{ route('admin.email-campaigns.index') }}" class="mt-1 text-indigo-600 hover:text-indigo-700 text-sm flex items-center gap-2">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg> Back
        </a>
        <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="text-xl font-bold text-gray-800 dark:text-gray-100">{{ $c->name }}</h1>
                <span class="px-2.5 py-1 rounded-full text-xs font-semibold {{ $c->status_badge }}">{{ ucfirst($c->status) }}</span>
            </div>
            <p class="text-sm text-gray-500 mt-0.5 truncate">Subject: <span class="text-gray-700 dark:text-gray-300">{{ $c->subject }}</span></p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('admin.email-campaigns.view', $c) }}" target="_blank" class="px-3.5 py-2 rounded-xl text-sm font-medium bg-white dark:bg-gray-900 ring-1 ring-gray-200 dark:ring-gray-700 text-gray-700 dark:text-gray-200">View email</a>
            @if($c->editable())
                <a href="{{ route('admin.email-campaigns.edit', $c) }}" class="px-3.5 py-2 rounded-xl text-sm font-medium bg-white dark:bg-gray-900 ring-1 ring-gray-200 dark:ring-gray-700 text-gray-700 dark:text-gray-200">Edit &amp; test</a>
            @endif
            <form action="{{ route('admin.email-campaigns.duplicate', $c) }}" method="POST">@csrf<button class="px-3.5 py-2 rounded-xl text-sm font-medium bg-white dark:bg-gray-900 ring-1 ring-gray-200 dark:ring-gray-700 text-gray-700 dark:text-gray-200">Copy</button></form>
            @if($c->status === 'sending')
                <form action="{{ route('admin.email-campaigns.pause', $c) }}" method="POST">@csrf<button class="px-3.5 py-2 rounded-xl text-sm font-semibold bg-amber-500 hover:bg-amber-600 text-white">Pause</button></form>
            @elseif($c->status === 'paused')
                <form action="{{ route('admin.email-campaigns.resume', $c) }}" method="POST">@csrf<button class="px-3.5 py-2 rounded-xl text-sm font-semibold bg-indigo-600 hover:bg-indigo-700 text-white">Resume sending</button></form>
            @endif
            @if(in_array($c->status, ['sent', 'sending', 'paused'], true) && $failedCount > 0)
                <form action="{{ route('admin.email-campaigns.retry', $c) }}" method="POST" onsubmit="return uiConfirm(event, 'Try the not-delivered addresses again? (Bad addresses and unsubscribed people are never retried.)')">@csrf<button class="px-3.5 py-2 rounded-xl text-sm font-medium bg-white dark:bg-gray-900 ring-1 ring-red-200 dark:ring-red-500/40 text-red-600">Retry not delivered</button></form>
            @endif
        </div>
    </div>

    {{-- send box --}}
    @if($c->editable())
        <div class="rounded-2xl bg-gradient-to-r from-indigo-600 to-violet-600 text-white p-5 mb-5 flex flex-wrap items-center gap-4 shadow-sm">
            <div class="min-w-0 flex-1">
                <p class="font-semibold">Ready to send to {{ number_format($c->recipient_count) }} {{ Str::plural('person', $c->recipient_count) }}</p>
                <p class="text-sm text-indigo-100">{{ $c->recipientLabel() }} · {{ $c->per_minute }} per minute (about {{ max(1, (int) ceil($c->recipient_count / max(1, $c->per_minute))) }} min) · from {{ $c->from_name ?: config('mail.from.name') }} &lt;{{ $c->from_email ?: config('mail.from.address') }}&gt;
                    @if($c->status === 'scheduled') · starts by itself at {{ site_time($c->scheduled_at)->format('M d, Y H:i') }}@endif</p>
                @if(in_array(config('mail.default'), ['log', 'array'], true))
                    <p class="text-sm mt-1 font-semibold text-amber-200">⚠ The mail driver is "{{ config('mail.default') }}" — nothing will really be delivered. Set SMTP in Settings → Email first.</p>
                @endif
            </div>
            <form action="{{ route('admin.email-campaigns.send', $c) }}" method="POST" onsubmit="return uiConfirm(event, 'Send this email to {{ number_format($c->recipient_count) }} people now? This cannot be undone (you can pause it).')">
                @csrf
                <button type="submit" class="px-6 py-3 rounded-xl bg-white text-indigo-700 text-sm font-bold hover:bg-indigo-50 shadow">Send now</button>
            </form>
        </div>
    @endif

    {{-- progress --}}
    @if(in_array($c->status, ['sending', 'paused'], true))
        <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm p-5 mb-5">
            <div class="flex items-center justify-between text-sm mb-2">
                <span class="font-semibold text-gray-800 dark:text-gray-100">{{ $c->status === 'paused' ? 'Paused' : 'Sending…' }}</span>
                <span class="text-gray-500"><span x-text="s ? (s.sent + s.failed).toLocaleString() : '{{ number_format($done) }}'"></span> of {{ number_format($c->recipient_count) }}</span>
            </div>
            <div class="h-2.5 rounded-full bg-gray-100 dark:bg-gray-800 overflow-hidden">
                <div class="h-full rounded-full transition-all duration-700 {{ $c->status === 'paused' ? 'bg-amber-400' : 'bg-indigo-600' }}" style="width: {{ $pct }}%" :style="s && s.recipients ? 'width:' + Math.min(100, Math.round((s.sent + s.failed) / s.recipients * 100)) + '%' : ''"></div>
            </div>
            <p class="text-xs text-gray-500 mt-2">{{ $c->per_minute }} emails a minute. You can close this page — sending continues on the server.</p>
        </div>
    @endif

    {{-- numbers --}}
    <div class="grid grid-cols-2 sm:grid-cols-4 xl:grid-cols-7 gap-3 mb-5">
        @foreach([
            ['Recipients', number_format($c->recipient_count), '', 'text-gray-800 dark:text-gray-100', 'recipients'],
            ['Delivered', number_format($c->sent_count), $c->recipient_count ? round($c->sent_count / $c->recipient_count * 100, 1) . '%' : '', 'text-green-600', 'sent'],
            ['Not delivered', number_format($c->failed_count), $c->recipient_count ? round($c->failed_count / $c->recipient_count * 100, 1) . '%' : '', 'text-red-500', 'failed'],
            ['Opened', number_format($c->opened_count), $c->rate($c->opened_count) . '% of delivered', 'text-sky-600', 'opened'],
            ['Clicked', number_format($c->clicked_count), $c->rate($c->clicked_count) . '% of delivered', 'text-emerald-600', 'clicked'],
            ['WhatsApp taps', number_format($whatsappClicks), 'people who opened a chat', 'text-green-600', null],
            ['Unsubscribed', number_format($c->unsubscribed_count), $c->rate($c->unsubscribed_count) . '%', 'text-gray-500', 'unsubscribed'],
        ] as [$label, $value, $sub, $color, $live])
            <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm p-4">
                <p class="text-[11px] font-semibold text-gray-500 uppercase tracking-wider mb-1">{{ $label }}</p>
                <p class="text-2xl font-bold {{ $color }}" @if($live) x-text="s ? Number(s.{{ $live }}).toLocaleString() : '{{ $value }}'" @endif>{{ $value }}</p>
                @if($sub)<p class="text-[11px] text-gray-400 mt-0.5">{{ $sub }}</p>@endif
            </div>
        @endforeach
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-[minmax(0,1fr)_400px] gap-5 items-start">
        <div class="space-y-5 min-w-0">
            {{-- why not delivered --}}
            @if($reasons->isNotEmpty())
                <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm p-5">
                    <h2 class="font-semibold text-gray-800 dark:text-gray-100 mb-3">Why some weren't delivered</h2>
                    <ul class="space-y-2">
                        @foreach($reasons as $r)
                            <li class="flex gap-3 text-sm"><span class="shrink-0 min-w-[2.5rem] text-center px-2 py-0.5 rounded-lg bg-red-50 dark:bg-red-500/10 text-red-600 font-bold">{{ $r->n }}</span><span class="text-gray-700 dark:text-gray-300 break-words">{{ $r->error ?: 'Unknown error' }}</span></li>
                        @endforeach
                    </ul>
                    <p class="text-xs text-gray-400 mt-3">Bounces that arrive later (an "Undelivered Mail Returned" email in your inbox) can be pasted into the <a href="{{ route('admin.email-campaigns.suppressions') }}" class="underline">do-not-email list</a> as "Bounced" — they then show here and are never emailed again.</p>
                </section>
            @endif

            {{-- links --}}
            @if($links->isNotEmpty())
                <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm overflow-hidden">
                    <h2 class="font-semibold text-gray-800 dark:text-gray-100 px-5 pt-5 pb-3">What people clicked</h2>
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 dark:bg-gray-800/60 text-xs text-gray-500 uppercase tracking-wider"><tr><th class="px-5 py-2 text-left">Link</th><th class="px-5 py-2 text-center">People</th><th class="px-5 py-2 text-center">Clicks</th></tr></thead>
                        <tbody class="divide-y divide-gray-50 dark:divide-gray-800">
                            @foreach($links as $link)
                                <tr>
                                    <td class="px-5 py-2.5 min-w-0">
                                        <span class="inline-block px-2 py-0.5 rounded-md text-[11px] font-semibold mr-1.5 {{ $link->label === 'whatsapp' ? 'bg-green-100 text-green-700' : ($link->label === 'product' ? 'bg-indigo-50 text-indigo-600' : 'bg-gray-100 text-gray-600') }}">{{ ['whatsapp' => 'WhatsApp', 'product' => 'Product', 'link' => 'Link'][$link->label] ?? 'Link' }}</span>
                                        <a href="{{ $link->url }}" target="_blank" rel="noopener" class="text-gray-700 dark:text-gray-300 hover:text-indigo-600 break-all">{{ Str::limit(preg_replace('#^https?://(www\.)?#', '', urldecode($link->url)), 80) }}</a>
                                    </td>
                                    <td class="px-5 py-2.5 text-center font-semibold">{{ $link->people }}</td>
                                    <td class="px-5 py-2.5 text-center text-gray-500">{{ $link->clicks }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </section>
            @endif

            {{-- recipients --}}
            <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm overflow-hidden">
                <div class="px-5 pt-5 pb-3 flex flex-wrap items-center gap-3">
                    <h2 class="font-semibold text-gray-800 dark:text-gray-100">Recipients</h2>
                    <form method="GET" class="ml-auto flex gap-2">
                        <input type="hidden" name="filter" value="{{ $filter }}">
                        <input type="search" name="q" value="{{ $q }}" placeholder="Search email or name" class="rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 px-3 py-1.5 text-sm">
                    </form>
                </div>
                <div class="px-5 pb-3 flex flex-wrap gap-1.5">
                    @foreach($tabs as $key => $tabLabel)
                        @if($key === 'all' || ($counts[$key] ?? 0) > 0)
                            <a href="{{ route('admin.email-campaigns.show', [$c, 'filter' => $key, 'q' => $q ?: null]) }}" class="px-3 py-1.5 rounded-lg text-xs font-semibold transition {{ $filter === $key ? 'bg-indigo-600 text-white' : 'bg-gray-100 dark:bg-gray-800 text-gray-600 dark:text-gray-300 hover:bg-gray-200' }}">{{ $tabLabel }} <span class="opacity-70">{{ number_format($counts[$key] ?? 0) }}</span></a>
                        @endif
                    @endforeach
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 dark:bg-gray-800/60 text-xs text-gray-500 uppercase tracking-wider">
                            <tr><th class="px-5 py-2 text-left">Recipient</th><th class="px-5 py-2 text-left">Status</th><th class="px-5 py-2 text-left">Activity</th><th class="px-5 py-2 text-left">Sent</th></tr>
                        </thead>
                        <tbody class="divide-y divide-gray-50 dark:divide-gray-800">
                            @forelse($logs as $log)
                                @php [$stage, $badge] = $log->stage(); @endphp
                                <tr class="align-top">
                                    <td class="px-5 py-2.5"><p class="font-medium text-gray-800 dark:text-gray-100 break-all">{{ $log->email }}</p>@if($log->name)<p class="text-xs text-gray-400">{{ $log->name }}</p>@endif</td>
                                    <td class="px-5 py-2.5">
                                        <span class="inline-block px-2 py-0.5 rounded-full text-xs font-semibold {{ $badge }}">{{ $stage }}</span>
                                        @if($log->status === 'failed' && $log->error)<p class="text-xs text-red-500 mt-1 max-w-md break-words">{{ $log->error }}</p>@endif
                                    </td>
                                    <td class="px-5 py-2.5 text-xs text-gray-500">
                                        @if($log->opened_at)<p>Opened {{ site_time($log->opened_at)->format('M d, H:i') }}@if($log->open_count > 1) · {{ $log->open_count }}×@endif</p>@endif
                                        @if($log->clicked_at)<p class="text-emerald-600">Clicked {{ $log->click_count }}×</p>@endif
                                        @if(!$log->opened_at && !$log->clicked_at)—@endif
                                    </td>
                                    <td class="px-5 py-2.5 text-xs text-gray-400">{{ $log->sent_at ? site_time($log->sent_at)->format('M d, H:i') : '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="px-5 py-10 text-center text-gray-400">{{ $c->editable() ? 'Nobody yet — the list is made when you press Send.' : 'No one matches.' }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if($logs->hasPages())<div class="px-5 py-3 border-t border-gray-100 dark:border-gray-800">{{ $logs->links() }}</div>@endif
                <p class="px-5 py-3 text-[11px] text-gray-400 border-t border-gray-100 dark:border-gray-800">"Opened" is counted when the email's images load — Apple Mail loads them for privacy even if unread, and some apps block them, so treat opens as approximate. Clicks are exact.</p>
            </section>
        </div>

        {{-- right: details + preview --}}
        <aside class="space-y-5 xl:sticky xl:top-20" x-data="{ device: 'desktop' }">
            <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm p-5 text-sm space-y-2">
                <h2 class="font-semibold text-gray-800 dark:text-gray-100 mb-1">Details</h2>
                <div class="flex justify-between gap-3"><span class="text-gray-500">Recipients</span><span class="font-medium text-right">{{ $c->recipientLabel() }}</span></div>
                <div class="flex justify-between gap-3"><span class="text-gray-500">From</span><span class="font-medium text-right break-all">{{ $c->from_name ?: config('mail.from.name') }} &lt;{{ $c->from_email ?: config('mail.from.address') }}&gt;</span></div>
                @if($c->reply_to)<div class="flex justify-between gap-3"><span class="text-gray-500">Replies to</span><span class="font-medium text-right break-all">{{ $c->reply_to }}</span></div>@endif
                <div class="flex justify-between gap-3"><span class="text-gray-500">Speed</span><span class="font-medium">{{ $c->per_minute }} / minute</span></div>
                @if($c->sent_at)
                    <div class="flex justify-between gap-3"><span class="text-gray-500">Sent at</span><span class="font-medium">{{ site_time($c->sent_at)->format('M d, Y H:i') }}</span></div>
                @elseif($c->scheduled_at)
                    <div class="flex justify-between gap-3"><span class="text-gray-500">{{ $c->status === 'scheduled' ? 'Scheduled' : 'Started' }}</span><span class="font-medium text-purple-600">{{ site_time($c->scheduled_at)->format('M d, Y H:i') }}</span></div>
                @endif
                <div class="flex justify-between gap-3"><span class="text-gray-500">Created</span><span class="font-medium">{{ site_time($c->created_at)->format('M d, Y H:i') }}</span></div>
            </section>
            <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm overflow-hidden">
                <div class="flex items-center px-4 py-3 border-b border-gray-100 dark:border-gray-800">
                    <h3 class="text-sm font-semibold text-gray-800 dark:text-gray-100">The email</h3>
                    <div class="ml-auto inline-flex rounded-lg bg-gray-100 dark:bg-gray-800 p-0.5 text-xs font-semibold">
                        <button type="button" @click="device = 'desktop'" class="px-2.5 py-1.5 rounded-md" :class="device === 'desktop' ? 'bg-white dark:bg-gray-900 text-indigo-600 shadow-sm' : 'text-gray-500'">Computer</button>
                        <button type="button" @click="device = 'mobile'" class="px-2.5 py-1.5 rounded-md" :class="device === 'mobile' ? 'bg-white dark:bg-gray-900 text-indigo-600 shadow-sm' : 'text-gray-500'">Phone</button>
                    </div>
                </div>
                <div class="bg-gray-100 dark:bg-gray-950 p-3 flex justify-center">
                    <iframe src="{{ route('admin.email-campaigns.view', $c) }}" sandbox="allow-popups allow-popups-to-escape-sandbox" class="bg-white rounded-lg transition-all" :style="device === 'mobile' ? 'width:375px; height:640px' : 'width:100%; height:640px'" title="Email preview"></iframe>
                </div>
            </section>
        </aside>
    </div>
</div>
@endsection
