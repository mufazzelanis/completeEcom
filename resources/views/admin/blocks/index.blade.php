@extends('layouts.admin')
@section('title', 'Block Center')

@section('content')
@php
    $card = 'bg-white dark:bg-gray-900 rounded-2xl shadow-sm';
    $field = 'border border-gray-200 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500';
    $ghost = 'inline-flex items-center rounded-lg border border-gray-200 dark:border-gray-700 px-3 py-1.5 text-xs font-semibold text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-800 transition';
    $icons = ['ip' => '🌐', 'device' => '📱', 'phone' => '☎️'];
    $how = ['ip' => 'IP', 'device' => 'device', 'fingerprint' => 'similar device', 'phone' => 'phone number'];
    $durations = \App\Http\Controllers\Admin\AccessBlockController::DURATIONS;
    $canBlock = auth()->user()->hasPermission('orders.update');
    $tabs = ['all' => ['All', $stats['active']], 'device' => ['Devices', $counts['device'] ?? 0], 'phone' => ['Phone numbers', $counts['phone'] ?? 0], 'ip' => ['IP addresses', $counts['ip'] ?? 0], 'attempts' => ['Refused attempts', null]];
@endphp

<div class="mb-6">
    <h1 class="text-xl font-bold text-gray-900 dark:text-gray-100">Block Center</h1>
    <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Stop a device, phone number or IP from ordering, or from opening the site. Only what you add here is blocked — nothing happens automatically.</p>
</div>

<div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 mb-6">
    @foreach([['Active blocks', $stats['active'], null], ['Blocked from whole site', $stats['site'], '#dc2626'], ['Orders refused · 30 days', $stats['orders'], '#d97706'], ['Visits refused · 30 days', $stats['visits'], null]] as [$label, $n, $hex])
        <div class="{{ $card }} p-4 sm:p-5">
            <p class="text-xs text-gray-500 dark:text-gray-400">{{ $label }}</p>
            <p class="text-2xl font-bold tabular-nums mt-1 text-gray-900 dark:text-gray-100" @if($hex && $n) style="color:{{ $hex }}" @endif>{{ number_format($n) }}</p>
        </div>
    @endforeach
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
    {{-- ── Add ─────────────────────────────────────────────────────────── --}}
    <div class="space-y-6 min-w-0">
        @if($canBlock)
        @if($who)
        <form method="POST" action="{{ route('admin.blocks.store') }}" class="{{ $card }} p-5 space-y-4" style="box-shadow:0 0 0 2px #f97316"
              x-data="{ targets: @js(array_values(array_intersect((array) old('targets', isset($options['device']) ? ['device'] : []), array_keys($options)))), scope: @js(old('scope', 'orders')), days: @js((string) old('days', '30')) }">
            <div hidden>@csrf</div>
            <input type="hidden" name="{{ $sourceField[0] }}" value="{{ $sourceField[1] }}">
            <div class="flex items-start justify-between gap-3">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">Block {{ $sourceName }}</h2>
                <a href="{{ route('admin.blocks.index') }}" class="text-xs text-gray-500 hover:underline flex-shrink-0">Cancel</a>
            </div>
            @if($options)
                @include('admin.blocks._targets', ['options' => $options, 'hasFingerprint' => (bool) $who['device_fp']])
                @include('admin.blocks._choices', ['showScope' => "targets.some(t => t !== 'phone')"])
                <button :disabled="!targets.length" class="w-full bg-red-600 hover:bg-red-700 disabled:opacity-40 text-white rounded-lg py-2.5 text-sm font-semibold transition">Block</button>
            @else
                <p class="text-sm text-gray-500 dark:text-gray-400">Nothing was recorded here that can be blocked.</p>
            @endif
        </form>
        @else
        <form method="POST" action="{{ route('admin.blocks.store') }}" class="{{ $card }} p-5 space-y-4"
              x-data="{ type: @js(old('type', $tab === 'ip' ? 'ip' : 'phone')), scope: @js(old('scope', 'orders')), days: @js((string) old('days', '30')) }">
            <div hidden>@csrf</div>
            <h2 class="font-semibold text-gray-900 dark:text-gray-100">Add a block</h2>
            <div class="grid grid-cols-2 gap-1 rounded-xl bg-gray-100 dark:bg-gray-800 p-1">
                @foreach(['phone' => 'Phone number', 'ip' => 'IP or range'] as $val => $name)
                    <label class="relative cursor-pointer rounded-lg py-1.5 text-center text-sm font-medium transition focus-within:ring-2 focus-within:ring-orange-500/40"
                           :class="type === '{{ $val }}' ? 'bg-white dark:bg-gray-900 shadow-sm text-gray-900 dark:text-gray-100' : 'text-gray-500 dark:text-gray-400'">
                        <input type="radio" name="type" value="{{ $val }}" x-model="type" class="sr-only">{{ $name }}
                    </label>
                @endforeach
            </div>
            <div>
                <input type="text" name="value" required maxlength="64" value="{{ old('value') }}" autocomplete="off" aria-label="Phone number or IP"
                       :placeholder="type === 'ip' ? '103.88.12.40 or 103.88.12.0/24' : '01XXXXXXXXX'" class="{{ $field }} w-full font-mono">
                <p x-show="type === 'ip'" x-cloak class="text-xs text-gray-500 dark:text-gray-400 mt-1.5">Mobile data IPs are shared by many people. Prefer "Orders only" and a short time for them.</p>
            </div>
            @include('admin.blocks._choices', ['showScope' => "type === 'ip'"])
            <button class="w-full bg-red-600 hover:bg-red-700 text-white rounded-lg py-2.5 text-sm font-semibold transition">Block</button>
            <p class="text-xs text-gray-500 dark:text-gray-400">To block a <b>device</b>, open the <a href="{{ route('admin.orders.index') }}" class="text-orange-600 hover:underline">order</a> or find the person in <a href="{{ route('admin.live-visitors.index') }}" class="text-orange-600 hover:underline">Live Visitors</a>, then press Block there.</p>
        </form>
        @endif

        <form method="POST" action="{{ route('admin.blocks.message') }}" class="{{ $card }} p-5 space-y-3">
            <div hidden>@csrf @method('PATCH')</div>
            <div>
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">What a refused customer reads</h2>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">Shown when their order is refused. It doesn't say they are blocked.</p>
            </div>
            <textarea name="block_order_message" rows="3" maxlength="300" aria-label="Message" placeholder="{{ \App\Services\AccessGuard::message() }}" class="{{ $field }} w-full">{{ setting('block_order_message', '') }}</textarea>
            <button class="{{ $ghost }}">Save message</button>
        </form>
        @endif

        <details class="{{ $card }} p-5 text-sm text-gray-600 dark:text-gray-300">
            <summary class="cursor-pointer font-semibold text-gray-900 dark:text-gray-100">Good to know</summary>
            <ul class="mt-3 space-y-2 list-disc pl-4 text-xs leading-relaxed">
                <li><b>Device</b> is the best choice: it keeps working when they change IP or phone number. Another phone, or a fully cleared browser, counts as new.</li>
                <li>If a similar phone orders from the same Wi‑Fi as a blocked device, that order is refused too. On another network it is accepted, but marked in Fraud Analysis.</li>
                <li><b>Whole site</b> can't hide prices Google already shows, and they can return from another device.</li>
                <li>Signed-in staff, the admin panel and real Google/Bing crawlers are never refused.</li>
            </ul>
            <p class="mt-3 text-xs">Your IP now: <span class="font-mono break-all">{{ $myIp }}</span></p>
        </details>
    </div>

    {{-- ── List ────────────────────────────────────────────────────────── --}}
    <div class="lg:col-span-2 space-y-4 min-w-0">
        @if($canBlock)
        @foreach($ranges as $range => $r)
            <div class="rounded-2xl border border-amber-200 bg-amber-50 dark:bg-amber-950/30 dark:border-amber-900 p-4 flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-gray-700 dark:text-gray-200"><b>{{ $r['blocks']->count() }} blocked IPs</b> are neighbours. Block <span class="font-mono">{{ $range }}</span> (256 addresses) as one instead?</p>
                <form method="POST" action="{{ route('admin.blocks.merge') }}">@csrf<input type="hidden" name="range" value="{{ $range }}"><button class="{{ $ghost }}">Combine</button></form>
            </div>
        @endforeach
        @endif

        <div class="{{ $card }} overflow-hidden">
            <div class="flex gap-1 overflow-x-auto border-b border-gray-100 dark:border-gray-800 px-3">
                @foreach($tabs as $key => [$name, $n])
                    <a href="{{ route('admin.blocks.index', $key === 'all' ? [] : ['tab' => $key]) }}" @if($tab === $key) aria-current="page" @endif
                       class="flex-shrink-0 border-b-2 px-3 py-3 text-sm font-medium transition {{ $tab === $key ? 'border-orange-600 text-orange-600' : 'border-transparent text-gray-500 dark:text-gray-400 hover:text-gray-800 dark:hover:text-gray-200' }}">{{ $name }}@if($n !== null) <span class="text-xs opacity-70 tabular-nums">{{ $n }}</span>@endif</a>
                @endforeach
            </div>

            <form method="GET" action="{{ route('admin.blocks.index') }}" class="flex flex-wrap items-center gap-2 p-4">
                @if($tab !== 'all')<input type="hidden" name="tab" value="{{ $tab }}">@endif
                <input type="search" name="q" value="{{ $search }}" aria-label="Search" placeholder="{{ $tab === 'attempts' ? 'Search IP or phone' : 'Search IP, phone, device, order or reason' }}" class="{{ $field }} flex-1" style="min-width:12rem">
                @if($tab !== 'attempts')
                    <select name="show" aria-label="Filter" onchange="this.form.requestSubmit()" class="{{ $field }}" style="padding-right:2rem">
                        @foreach(['' => 'Active', 'orders' => 'Orders only', 'site' => 'Whole site', 'expired' => "Expired ({$expired})"] as $val => $name)
                            <option value="{{ $val }}" @selected($show === $val)>{{ $name }}</option>
                        @endforeach
                    </select>
                @endif
                <button class="{{ $ghost }}" style="padding-top:.6rem;padding-bottom:.6rem">Search</button>
            </form>

            @if($tab === 'attempts')
                <div class="divide-y divide-gray-100 dark:divide-gray-800 border-t border-gray-100 dark:border-gray-800">
                    @forelse($hits as $h)
                        @php $phoneLabel = \App\Support\DeviceLabel::from($h->user_agent); @endphp
                        <div class="flex flex-wrap items-center justify-between gap-3 p-4">
                            <div class="min-w-0 text-sm">
                                <p class="font-semibold text-gray-900 dark:text-gray-100">{{ $h->kind === 'order' ? '🛒 Order refused' : '🚫 Visit refused' }} <span class="font-normal text-gray-500 dark:text-gray-400">· {{ site_time($h->created_at)->format('d M, g:i A') }}</span></p>
                                <p class="text-gray-600 dark:text-gray-300 mt-0.5 break-words">{{ collect([$h->phone, $phoneLabel, $h->ip_address])->filter()->implode(' · ') }}</p>
                                <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5 break-all">Stopped by {{ $how[$h->matched_by] ?? $h->matched_by }} {{ $h->block ? '“' . $h->block->title() . '”' : '(block since removed)' }} · {{ $h->path }}</p>
                            </div>
                            @if($canBlock)<a href="{{ route('admin.blocks.index', ['hit' => $h->id]) }}" class="{{ $ghost }}">Block more</a>@endif
                        </div>
                    @empty
                        <p class="p-10 text-center text-sm text-gray-500 dark:text-gray-400">{{ $search !== '' ? 'Nothing matches.' : 'No refused attempts yet. They are kept for 90 days.' }}</p>
                    @endforelse
                </div>
            @else
                <div x-data="{ ids: [] }">
                    @if($canBlock)
                    <form id="bulk-unblock" method="POST" action="{{ route('admin.blocks.bulk') }}" x-show="ids.length" x-cloak class="flex items-center justify-between gap-3 px-4 py-2 bg-orange-50 dark:bg-orange-950/30 text-sm">
                        @csrf <input type="hidden" name="action" value="unblock">
                        <span class="text-gray-700 dark:text-gray-200"><b x-text="ids.length"></b> selected</span>
                        <button class="{{ $ghost }}">Unblock selected</button>
                    </form>
                    @endif
                    <div class="divide-y divide-gray-100 dark:divide-gray-800 border-t border-gray-100 dark:border-gray-800">
                        @forelse($blocks as $b)
                            @php
                                $site = $b->scope === 'site';
                                $on = $b->isActive();
                                $hex = ! $on ? '#64748b' : ($site ? '#dc2626' : '#d97706');
                            @endphp
                            <div class="flex gap-3 p-4">
                                @if($canBlock)<input type="checkbox" form="bulk-unblock" name="ids[]" value="{{ $b->id }}" x-model="ids" aria-label="Select {{ $b->title() }}" class="mt-1 rounded text-orange-600 focus:ring-orange-500">@endif
                                <div class="flex-1 min-w-0 flex flex-wrap items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="flex flex-wrap items-center gap-2">
                                            <span class="font-semibold text-gray-900 dark:text-gray-100 break-words {{ $b->type === 'device' ? '' : 'font-mono' }}">{{ $icons[$b->type] }} {{ $b->title() }}</span>
                                            <span class="rounded-full px-2 py-0.5 text-xs font-semibold" style="color:{{ $hex }};background:{{ $hex }}1a">{{ ! $on ? 'Expired' : ($site ? 'Whole site' : 'Orders only') }}</span>
                                            @if($b->strict)<span class="rounded-full px-2 py-0.5 text-xs font-semibold" style="color:#7c3aed;background:#7c3aed1a">Strict</span>@endif
                                        </p>
                                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">
                                            @if($b->order)<a href="{{ route('admin.orders.show', $b->order_id) }}" class="text-orange-600 hover:underline">#{{ $b->order->order_number }}</a> · @endif
                                            {{ $b->expires_at ? ($on ? 'until ' : 'ended ') . site_time($b->expires_at)->format('d M Y, g:i A') : 'permanent' }}
                                            · added {{ site_time($b->created_at)->format('d M Y') }}{{ $b->creator ? ' by ' . $b->creator->name : '' }}
                                        </p>
                                        @if($b->reason)<p class="text-sm text-gray-600 dark:text-gray-300 mt-1 break-words">{{ $b->reason }}</p>@endif
                                        <p class="text-xs mt-1 {{ $b->hits ? 'font-semibold text-gray-700 dark:text-gray-200' : 'text-gray-400' }}">{{ $b->hits ? 'Refused ' . number_format($b->hits) . ' ' . Str::plural('time', $b->hits) . ' · last ' . $b->last_hit_at?->diffForHumans() : 'Not tried since' }}</p>
                                    </div>
                                    @if($canBlock)
                                    <div class="flex flex-wrap items-center gap-2">
                                        <form method="POST" action="{{ route('admin.blocks.update', $b) }}">@csrf @method('PATCH')
                                            <select name="days" onchange="this.value !== '' && this.form.requestSubmit()" aria-label="Change how long" class="rounded-lg border border-gray-200 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200 py-1.5 pl-2 pr-7 text-xs">
                                                <option value="">{{ $on ? 'Change time' : 'Block again' }}</option>
                                                @foreach($durations as $d => $name)<option value="{{ $d }}">{{ $d ? $name . ' from now' : $name }}</option>@endforeach
                                            </select>
                                        </form>
                                        @if($b->type !== 'phone' && $on)
                                        <form method="POST" action="{{ route('admin.blocks.update', $b) }}">@csrf @method('PATCH')
                                            <input type="hidden" name="scope" value="{{ $site ? 'orders' : 'site' }}">
                                            <button class="{{ $ghost }}">{{ $site ? 'Orders only' : 'Block whole site' }}</button>
                                        </form>
                                        @endif
                                        <form method="POST" action="{{ route('admin.blocks.destroy', $b) }}">@csrf @method('DELETE')
                                            <button class="{{ $ghost }}" style="color:#059669;border-color:#05966955">{{ $on ? 'Unblock' : 'Remove' }}</button>
                                        </form>
                                    </div>
                                    @endif
                                </div>
                            </div>
                        @empty
                            <p class="p-10 text-center text-sm text-gray-500 dark:text-gray-400">{{ $search !== '' || $show !== '' ? 'Nothing matches.' : 'Nothing is blocked.' }}</p>
                        @endforelse
                    </div>
                </div>
                @if($expired && $canBlock)
                    <form method="POST" action="{{ route('admin.blocks.bulk') }}" class="flex items-center justify-between gap-3 p-4 border-t border-gray-100 dark:border-gray-800 text-xs text-gray-500 dark:text-gray-400">
                        @csrf <input type="hidden" name="action" value="clear-expired">
                        <span>{{ $expired }} {{ Str::plural('block', $expired) }} ran out and no longer {{ $expired === 1 ? 'applies' : 'apply' }}.</span>
                        <button class="{{ $ghost }}">Clear expired</button>
                    </form>
                @endif
            @endif
        </div>
        {{ ($hits ?? $blocks)->links() }}
    </div>
</div>
@endsection
