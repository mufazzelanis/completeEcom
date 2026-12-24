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
<style>
    .cl-bar { position: relative; height: 14px; border-radius: 999px; background: rgba(99,102,241,.12); overflow: visible; }
    .cl-fill { position: absolute; inset: 0 auto 0 0; border-radius: 999px; transition: width .9s cubic-bezier(.2,.8,.2,1);
        background: linear-gradient(90deg,#6366f1,#8b5cf6,#06b6d4); background-size: 200% 100%; animation: cl-flow 3s linear infinite; box-shadow: 0 0 18px rgba(99,102,241,.45); }
    .cl-fill::after { content: ''; position: absolute; inset: 0; border-radius: 999px; background: repeating-linear-gradient(45deg, rgba(255,255,255,.18) 0 10px, transparent 10px 20px); animation: cl-stripes 1s linear infinite; }
    .cl-paused .cl-fill { animation: none; background: #f59e0b; box-shadow: none; } .cl-paused .cl-fill::after { animation: none; }
    .cl-head { position: absolute; top: 50%; width: 30px; height: 30px; margin: -15px 0 0 -15px; border-radius: 999px; background: #fff; color: #6366f1; display: flex; align-items: center; justify-content: center;
        box-shadow: 0 4px 14px rgba(99,102,241,.45); transition: left .9s cubic-bezier(.2,.8,.2,1); animation: cl-bob 1.6s ease-in-out infinite; }
    .cl-paused .cl-head { animation: none; color: #f59e0b; }
    .cl-fly { position: absolute; top: -6px; pointer-events: none; color: #10b981; animation: cl-fly 1.6s ease-out forwards; }
    .cl-dot { width: 10px; height: 10px; border-radius: 999px; background: #10b981; position: relative; }
    .cl-dot::after { content: ''; position: absolute; inset: -5px; border-radius: 999px; border: 2px solid #10b981; animation: cl-ping 1.4s ease-out infinite; }
    .cl-dot.is-paused { background: #f59e0b; } .cl-dot.is-paused::after { border-color: #f59e0b; animation: none; opacity: 0; }
    .cl-dot.is-scheduled { background: #8b5cf6; } .cl-dot.is-scheduled::after { border-color: #8b5cf6; }
    .cl-new { animation: cl-in .6s ease-out; }
    .cl-spark { display: flex; align-items: flex-end; gap: 4px; height: 64px; }
    .cl-spark span { flex: 1; border-radius: 4px 4px 1px 1px; background: linear-gradient(180deg,#818cf8,#6366f1); min-height: 3px; transition: height .8s cubic-bezier(.2,.8,.2,1); }
    .cl-spark span.is-now { background: linear-gradient(180deg,#34d399,#10b981); }
    .cl-ring { transition: stroke-dashoffset .9s ease; }
    .cl-pop { animation: cl-pop .5s ease-out; }
    @keyframes cl-flow { to { background-position: -200% 0; } }
    @keyframes cl-stripes { to { background-position: 28px 0; } }
    @keyframes cl-bob { 0%,100% { transform: translateY(0) } 50% { transform: translateY(-3px) } }
    @keyframes cl-fly { 0% { transform: translate(0,0) scale(.6); opacity: 0 } 15% { opacity: 1 } 100% { transform: translate(120px,-46px) scale(1.1) rotate(12deg); opacity: 0 } }
    @keyframes cl-ping { 0% { transform: scale(.6); opacity: .9 } 100% { transform: scale(1.8); opacity: 0 } }
    @keyframes cl-in { 0% { transform: translateY(-8px); opacity: 0; background: rgba(16,185,129,.18) } 100% { transform: none; opacity: 1 } }
    @keyframes cl-pop { 0% { transform: scale(1) } 40% { transform: scale(1.18) } 100% { transform: scale(1) } }
    @media (prefers-reduced-motion: reduce) { .cl-fill, .cl-fill::after, .cl-head, .cl-dot::after, .cl-fly, .cl-new, .cl-pop { animation: none !important; } }
</style>
<script>
window.campaignLive = function (url, initial) {
    const keys = ['recipients', 'sent', 'failed', 'waiting', 'opened', 'clicked', 'unsubscribed'];
    return {
        s: initial, status: initial.status, offset: initial.now - Date.now(), clock: Date.now(),
        n: Object.fromEntries(keys.map(k => [k, initial[k] || 0])), seen: new Set((initial.recent || []).map(r => r.id)),
        fresh: [], flights: [], bump: {},
        init() {
            const live = ['sending', 'scheduled', 'paused'].includes(this.status);
            const timer = setInterval(() => {
                if (!document.body.contains(this.$el)) { clearInterval(timer); return; } // left the page (Turbo)
                this.clock = Date.now();
            }, 1000);
            if (!live) return;
            const poll = async () => {
                if (!document.body.contains(this.$el)) return;
                try {
                    const r = await fetch(url, { headers: { Accept: 'application/json' } });
                    if (r.ok) this.apply(await r.json());
                } catch (e) {}
                setTimeout(poll, this.status === 'paused' ? 15000 : 4000);
            };
            setTimeout(poll, 3000);
        },
        apply(next) {
            if (next.status !== this.status) { window.location.reload(); return; }
            const delivered = next.sent - this.s.sent;
            if (delivered > 0) for (let i = 0; i < Math.min(delivered, 4); i++) setTimeout(() => this.fly(), i * 350);
            this.fresh = (next.recent || []).filter(r => !this.seen.has(r.id)).map(r => r.id);
            this.fresh.forEach(id => this.seen.add(id));
            keys.forEach(k => { if (next[k] !== this.s[k]) { this.tween(k, next[k]); this.bump[k] = true; setTimeout(() => { this.bump[k] = false; }, 600); } });
            this.offset = next.now - Date.now();
            this.s = next;
        },
        tween(k, to) {
            const from = this.n[k], t0 = performance.now(), d = 700;
            const step = (t) => { const p = Math.min(1, (t - t0) / d); this.n[k] = Math.round(from + (to - from) * (1 - Math.pow(1 - p, 3))); if (p < 1) requestAnimationFrame(step); };
            requestAnimationFrame(step);
        },
        fly() { const id = Math.random(); this.flights.push(id); setTimeout(() => { this.flights = this.flights.filter(f => f !== id); }, 1700); },
        fmt(v) { return Number(v || 0).toLocaleString(); },
        get done() { return this.n.sent + this.n.failed; },
        get pct() { return this.s.recipients ? Math.min(100, (this.done / this.s.recipients) * 100) : 0; },
        until(ms) {
            if (!ms) return '—';
            const left = Math.round((ms - (this.clock + this.offset)) / 1000);
            if (left <= 0) return 'any second…';
            const h = Math.floor(left / 3600), m = Math.floor((left % 3600) / 60), s = left % 60;
            return h ? `${h}h ${String(m).padStart(2, '0')}m` : `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
        },
        ago(ts) {
            const s = Math.max(0, Math.round((this.clock + this.offset - ts) / 1000));
            return s < 60 ? `${s}s ago` : s < 3600 ? `${Math.floor(s / 60)}m ago` : `${Math.floor(s / 3600)}h ago`;
        },
        ring(used, cap) { const c = 2 * Math.PI * 22; return c - c * Math.min(1, cap ? used / cap : 0); },
        get sparkMax() { return Math.max(1, ...(this.s.timeline || [0])); },
        domainColor(d) { return ({ 'gmail.com': '#ea4335', 'yahoo.com': '#6001d2', 'outlook.com': '#0078d4', 'hotmail.com': '#0078d4', 'icloud.com': '#1f2937' })[d] || '#6366f1'; },
    };
};
</script>

<div x-data="campaignLive(@js(route('admin.email-campaigns.stats', $c)), @js($live))">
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
                <p class="text-sm text-indigo-100">{{ $c->recipientLabel() }} · {{ $c->speedLabel() }} ({{ $c->sendingTime() }}) · from {{ $c->from_name ?: config('mail.from.name') }} &lt;{{ $c->from_email ?: config('mail.from.address') }}&gt;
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

    {{-- live sending panel --}}
    @if(in_array($c->status, ['sending', 'paused'], true) || ($c->status === 'sent' && $c->sent_at && $c->sent_at->gt(now()->subHours(2))))
        <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm p-5 sm:p-6 mb-5 {{ $c->status === 'paused' ? 'cl-paused' : '' }}">
            {{-- headline --}}
            <div class="flex flex-wrap items-end gap-3 mb-5">
                <div class="min-w-0">
                    <div class="flex items-center gap-2.5">
                        <span class="cl-dot {{ $c->status === 'paused' ? 'is-paused' : '' }}"></span>
                        <span class="text-xs font-bold tracking-widest uppercase {{ $c->status === 'paused' ? 'text-amber-500' : ($c->status === 'sent' ? 'text-emerald-600' : 'text-emerald-500') }}">
                            {{ ['sending' => 'Sending live', 'paused' => 'Paused', 'sent' => 'Finished'][$c->status] }}
                        </span>
                    </div>
                    <p class="text-sm text-gray-500 mt-1">
                        <span x-show="s.waiting_for === 'hour'" x-cloak>Hourly limit reached — sending goes on by itself when the hour frees up.</span>
                        <span x-show="s.waiting_for === 'day'" x-cloak>Today's limit of the sending account reached — goes on by itself.</span>
                        <span x-show="!s.waiting_for">{{ $c->status === 'paused' ? 'Nothing is sent until you press Resume.' : ($c->status === 'sent' ? 'Every email has been handed to the mail server.' : 'Emails are going out one by one — you can close this page.') }}</span>
                    </p>
                </div>
                <div class="ml-auto text-right">
                    <p class="text-4xl font-black tracking-tight text-gray-900 dark:text-white tabular-nums"><span x-text="Math.floor(pct)">{{ (int) $pct }}</span><span class="text-xl text-gray-400">%</span></p>
                    <p class="text-xs text-gray-500 tabular-nums"><span x-text="fmt(done)">{{ number_format($done) }}</span> of <span x-text="fmt(s.recipients)">{{ number_format($c->recipient_count) }}</span> processed</p>
                </div>
            </div>

            {{-- the bar, with the envelope riding it --}}
            <div class="cl-bar mb-7">
                <div class="cl-fill" style="width: {{ $pct }}%" :style="`width:${pct}%`"></div>
                <template x-for="f in flights" :key="f"><svg class="cl-fly w-5 h-5" :style="`left:calc(${pct}% - 6px)`" fill="currentColor" viewBox="0 0 24 24"><path d="M2 5.5A2.5 2.5 0 014.5 3h15A2.5 2.5 0 0122 5.5v13a2.5 2.5 0 01-2.5 2.5h-15A2.5 2.5 0 012 18.5v-13zm2.2.3l7.2 5.6a1 1 0 001.2 0l7.2-5.6H4.2z"/></svg></template>
                <div class="cl-head" style="left: {{ $pct }}%" :style="`left:${Math.max(2, Math.min(98, pct))}%`">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                </div>
            </div>

            {{-- next / finish / hour / account --}}
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-5">
                <div class="rounded-xl bg-gray-50 dark:bg-gray-800/60 p-4">
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-gray-500">Next email in</p>
                    <p class="text-2xl font-bold text-indigo-600 tabular-nums mt-1" x-text="s.status === 'sending' ? until(s.next_at) : '—'">—</p>
                    <p class="text-[11px] text-gray-400 mt-0.5" x-text="s.waiting_for ? 'waiting for the limit to free up' : 'the server sends every minute'"></p>
                </div>
                <div class="rounded-xl bg-gray-50 dark:bg-gray-800/60 p-4">
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-gray-500">Finishes</p>
                    <p class="text-2xl font-bold text-gray-900 dark:text-white mt-1" x-text="s.finish_label || (s.status === 'sent' ? 'Done ✓' : '—')">{{ $live['finish_label'] ?? '—' }}</p>
                    <p class="text-[11px] text-gray-400 mt-0.5"><span x-show="s.finish_at" x-text="'≈ ' + until(s.finish_at) + ' left · '"></span><span x-text="fmt(s.waiting) + ' waiting'"></span></p>
                </div>
                <div class="rounded-xl bg-gray-50 dark:bg-gray-800/60 p-4 flex items-center gap-3">
                    <template x-if="s.hour_cap || s.day_cap">
                        <svg class="w-14 h-14 -rotate-90 shrink-0" viewBox="0 0 50 50"><circle cx="25" cy="25" r="22" fill="none" stroke="currentColor" stroke-width="5" class="text-gray-200 dark:text-gray-700"/>
                            <circle cx="25" cy="25" r="22" fill="none" stroke-width="5" stroke-linecap="round" class="cl-ring" :stroke="(s.hour_cap ? s.hour_used >= s.hour_cap : s.day_used >= s.day_cap) ? '#f59e0b' : '#10b981'"
                                    :stroke-dasharray="2 * Math.PI * 22" :stroke-dashoffset="s.hour_cap ? ring(s.hour_used, s.hour_cap) : ring(s.day_used, s.day_cap)"/></svg>
                    </template>
                    <div class="min-w-0">
                        <p class="text-[11px] font-semibold uppercase tracking-wider text-gray-500" x-text="s.hour_cap ? 'This hour' : (s.day_cap ? 'Last 24 hours' : 'Speed')"></p>
                        <p class="text-xl font-bold text-gray-900 dark:text-white tabular-nums mt-0.5" x-text="s.hour_cap ? `${s.hour_used} / ${s.hour_cap}` : (s.day_cap ? `${s.day_used} / ${s.day_cap}` : s.speed)"></p>
                        <p class="text-[11px] text-gray-400 truncate" x-text="s.hour_cap && s.day_cap ? `today ${s.day_used} / ${s.day_cap}` : 'all campaigns together'"></p>
                    </div>
                </div>
                <div class="rounded-xl bg-gray-50 dark:bg-gray-800/60 p-4 min-w-0">
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-gray-500">Sending through</p>
                    <p class="text-sm font-bold text-gray-900 dark:text-white mt-1.5 truncate" x-text="s.account">{{ $live['account'] }}</p>
                    <p class="text-[11px] text-gray-400 mt-0.5"><span x-text="s.speed"></span> · <a href="{{ route('admin.email-campaigns.account') }}" class="text-indigo-500 hover:underline">faster?</a></p>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)] gap-5">
                {{-- live feed --}}
                <div class="min-w-0">
                    <p class="text-xs font-semibold uppercase tracking-wider text-gray-500 mb-2">Live activity</p>
                    <ul class="divide-y divide-gray-100 dark:divide-gray-800 rounded-xl ring-1 ring-gray-100 dark:ring-gray-800 overflow-hidden">
                        <template x-for="r in s.recent" :key="r.id">
                            <li class="flex items-center gap-3 px-3 py-2.5 text-sm" :class="fresh.includes(r.id) ? 'cl-new' : ''">
                                <span class="shrink-0 w-7 h-7 rounded-full flex items-center justify-center text-white text-xs font-bold" :class="r.status === 'sent' ? 'bg-emerald-500' : 'bg-red-500'" x-text="r.status === 'sent' ? '✓' : '!'"></span>
                                <div class="min-w-0 flex-1">
                                    <p class="font-medium text-gray-800 dark:text-gray-100 truncate" x-text="r.name ? `${r.name} · ${r.email}` : r.email"></p>
                                    <p class="text-[11px] truncate" :class="r.status === 'sent' ? 'text-gray-400' : 'text-red-500'" x-text="r.status === 'sent' ? 'Delivered to the mail server' : r.error"></p>
                                </div>
                                <span x-show="r.clicked" class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-700">CLICKED</span>
                                <span x-show="r.opened && !r.clicked" class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-sky-100 text-sky-700">OPENED</span>
                                <span class="shrink-0 text-[11px] text-gray-400 tabular-nums w-14 text-right" :title="r.at" x-text="ago(r.ts)"></span>
                            </li>
                        </template>
                        <li x-show="!s.recent || !s.recent.length" class="px-3 py-6 text-center text-sm text-gray-400">The first emails appear here as they go out.</li>
                    </ul>
                </div>

                <div class="space-y-5 min-w-0">
                    {{-- last hour --}}
                    <div>
                        <div class="flex items-baseline justify-between mb-2">
                            <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">Last hour</p>
                            <p class="text-[11px] text-gray-400"><span x-text="(s.timeline || []).reduce((a, b) => a + b, 0)"></span> delivered · 5-min steps</p>
                        </div>
                        <div class="cl-spark">
                            <template x-for="(v, i) in s.timeline" :key="i"><span :class="i === 11 ? 'is-now' : ''" :style="`height:${Math.max(4, v / sparkMax * 100)}%`" :title="`${v} emails`"></span></template>
                        </div>
                        <div class="flex justify-between text-[10px] text-gray-400 mt-1"><span>60 min ago</span><span>now</span></div>
                    </div>
                    {{-- providers --}}
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wider text-gray-500 mb-2">By email provider</p>
                        <ul class="space-y-2">
                            <template x-for="d in s.domains" :key="d.domain">
                                <li class="text-sm">
                                    <div class="flex items-center gap-2 mb-1">
                                        <span class="w-5 h-5 rounded-full text-white text-[10px] font-bold flex items-center justify-center uppercase" :style="`background:${domainColor(d.domain)}`" x-text="d.domain.charAt(0)"></span>
                                        <span class="font-medium text-gray-700 dark:text-gray-200 truncate" x-text="d.domain"></span>
                                        <span class="ml-auto text-[11px] text-gray-400 tabular-nums" x-text="`${d.sent}/${d.total}` + (d.failed ? ` · ${d.failed} failed` : '') + (d.opened ? ` · ${d.opened} opened` : '')"></span>
                                    </div>
                                    <div class="h-1.5 rounded-full bg-gray-100 dark:bg-gray-800 overflow-hidden flex">
                                        <span class="h-full bg-emerald-500 transition-all duration-700" :style="`width:${d.sent / d.total * 100}%`"></span>
                                        <span class="h-full bg-red-400 transition-all duration-700" :style="`width:${d.failed / d.total * 100}%`"></span>
                                    </div>
                                </li>
                            </template>
                        </ul>
                    </div>
                </div>
            </div>
        </section>
    @elseif($c->status === 'scheduled')
        <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm p-5 mb-5 flex flex-wrap items-center gap-4">
            <span class="cl-dot is-scheduled"></span>
            <div><p class="font-semibold text-gray-800 dark:text-gray-100">Scheduled</p><p class="text-sm text-gray-500">Starts by itself at {{ site_time($c->scheduled_at)->format('M d, Y H:i') }}</p></div>
            <p class="ml-auto text-3xl font-black text-violet-600 tabular-nums" x-text="until(s.start_at)">—</p>
        </section>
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
        ] as [$label, $value, $sub, $color, $key])
            <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm p-4">
                <p class="text-[11px] font-semibold text-gray-500 uppercase tracking-wider mb-1">{{ $label }}</p>
                <p class="text-2xl font-bold tabular-nums {{ $color }}" @if($key) x-text="fmt(n.{{ $key }})" :class="bump.{{ $key }} ? 'cl-pop' : ''" @endif>{{ $value }}</p>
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
                <div class="flex justify-between gap-3"><span class="text-gray-500">Speed</span><span class="font-medium">{{ $c->speedLabel() }}</span></div>
                @if($c->sent_at)
                    <div class="flex justify-between gap-3"><span class="text-gray-500">Sent at</span><span class="font-medium">{{ site_time($c->sent_at)->format('M d, Y H:i') }}</span></div>
                @elseif($c->scheduled_at)
                    <div class="flex justify-between gap-3"><span class="text-gray-500">{{ $c->status === 'scheduled' ? 'Scheduled' : 'Started' }}</span><span class="font-medium text-purple-600">{{ site_time($c->scheduled_at)->format('M d, Y H:i') }}</span></div>
                @endif
                <div class="flex justify-between gap-3"><span class="text-gray-500">Created</span><span class="font-medium">{{ site_time($c->created_at)->format('M d, Y H:i') }}</span></div>
            </section>
            @php
                $safe = collect($safety);
                $safeOk = $safe->where('ok', true)->count();
            @endphp
            <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm p-5 text-sm" x-data="{ open: {{ $safe->contains(fn ($x) => $x['ok'] === false) ? 'true' : 'false' }} }">
                <button type="button" @click="open = !open" class="w-full flex items-center gap-3 text-left">
                    <span class="w-9 h-9 rounded-xl flex items-center justify-center text-white font-bold {{ $safeOk === $safe->count() ? 'bg-emerald-500' : ($safe->contains(fn ($x) => $x['ok'] === false) ? 'bg-red-500' : 'bg-amber-400') }}">{{ $safeOk === $safe->count() ? '✓' : '!' }}</span>
                    <span class="flex-1"><span class="block font-semibold text-gray-800 dark:text-gray-100">Inbox safety</span><span class="text-xs text-gray-500">{{ $safeOk }} of {{ $safe->count() }} checks passed</span></span>
                    <svg class="w-4 h-4 text-gray-400 transition" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </button>
                <div x-show="open" x-cloak class="mt-4 space-y-4">
                    <ul class="space-y-2.5">
                        @foreach($safety as $chk)
                            <li class="flex gap-2.5">
                                <span class="mt-0.5 shrink-0 w-4 h-4 rounded-full text-[10px] font-bold text-white flex items-center justify-center {{ $chk['ok'] === true ? 'bg-emerald-500' : ($chk['ok'] === null ? 'bg-amber-400' : 'bg-red-500') }}">{{ $chk['ok'] === true ? '✓' : '!' }}</span>
                                <span class="min-w-0"><span class="font-semibold text-gray-800 dark:text-gray-100">{{ $chk['label'] }}</span><span class="block text-xs text-gray-500 break-words">{{ $chk['detail'] }}</span></span>
                            </li>
                        @endforeach
                    </ul>
                    <div class="rounded-xl bg-emerald-50 dark:bg-emerald-500/10 p-3">
                        <p class="text-xs font-semibold text-emerald-700 dark:text-emerald-300 mb-1.5">Built in, on every email</p>
                        <ul class="text-[11px] text-emerald-800 dark:text-emerald-200 space-y-1">
                            <li>✓ One-click unsubscribe header (Gmail &amp; Yahoo rule)</li>
                            <li>✓ Plain-text copy next to the design</li>
                            <li>✓ Sent one by one, slowly — never a burst</li>
                            <li>✓ Unsubscribed &amp; bounced people never emailed again</li>
                            <li>✓ Mistyped domains caught before sending</li>
                            <li>✓ Pictures embedded, links on your own https address</li>
                        </ul>
                    </div>
                </div>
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
                    <iframe src="{{ route('admin.email-campaigns.view', $c) }}" sandbox="allow-popups allow-popups-to-escape-sandbox" class="bg-white rounded-lg transition-all max-w-full" :style="device === 'mobile' ? 'width:375px; height:640px' : 'width:100%; height:640px'" title="Email preview"></iframe>
                </div>
            </section>
        </aside>
    </div>
</div>
@endsection
