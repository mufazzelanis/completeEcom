{{-- Order page → which phone/browser and IP the order came from, other orders tied to it, and the
     block form. Data: App\Services\BlockTargets. --}}
@php
    $who = \App\Services\BlockTargets::who($order);
    $options = \App\Services\BlockTargets::options($who);
    $related = \App\Services\BlockTargets::related($order);
    $canBlock = auth()->user()->hasPermission('orders.update');
    $statusHex = ['delivered' => '#059669', 'cancelled' => '#dc2626', 'refunded' => '#dc2626'];
    $bad = $related->whereIn('status', ['cancelled', 'refunded'])->count();
    $blockedNow = collect($options)->filter(fn ($o) => $o['blocked'])->keys()->map(fn ($t) => ['ip' => 'IP', 'phone' => 'phone number', 'device' => 'device'][$t]);
@endphp
<div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm p-6" x-data="{ open: {{ $errors->has('targets') ? 'true' : 'false' }}, targets: @js(isset($options['device']) ? ['device'] : []), scope: 'orders', days: '30' }">
    <div class="flex items-start justify-between gap-3 mb-3">
        <h2 class="font-semibold text-gray-800 dark:text-gray-100">Device</h2>
        @if($canBlock && $options)
            <button type="button" @click="open = !open" :aria-expanded="open" x-text="open ? 'Close' : 'Block…'"
                    class="text-xs font-semibold px-3 py-1.5 rounded-lg border border-red-200 dark:border-red-900 text-red-600 hover:bg-red-50 dark:hover:bg-red-950/40 transition">Block…</button>
        @endif
    </div>

    <p class="text-sm font-semibold text-gray-900 dark:text-gray-100 break-words">{{ $who['label'] ?: ($order->created_by ? 'Entered by staff' : 'Not recorded') }}</p>
    @if($who['ip'])
        <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">IP <a href="{{ route('admin.activity-logs.index', ['ip' => $who['ip']]) }}" class="font-mono hover:underline break-all">{{ $who['ip'] }}</a></p>
    @endif
    @if(! isset($options['device']) && ! $order->created_by)
        <p class="text-xs text-gray-400 mt-1">This order has no device id, so only the phone number{{ $who['ip'] ? ' or IP' : '' }} can be blocked.</p>
    @endif

    @if($blockedNow->isNotEmpty())
        <p class="mt-3 rounded-lg px-3 py-2 text-xs font-semibold" style="color:#dc2626;background:#dc26261a">Blocked: {{ $blockedNow->join(', ') }} · <a href="{{ route('admin.blocks.index') }}" class="underline">Block Center</a></p>
    @endif

    @if($canBlock && $options)
    <form x-show="open" x-cloak method="POST" action="{{ route('admin.blocks.store') }}" class="mt-4 pt-4 border-t border-gray-100 dark:border-gray-800 space-y-4">
        <div hidden>@csrf</div>
        <input type="hidden" name="order" value="{{ $order->id }}">
        <input type="hidden" name="stay" value="1">
        @include('admin.blocks._targets', ['options' => $options, 'hasFingerprint' => (bool) $who['device_fp']])
        @include('admin.blocks._choices', ['showScope' => "targets.some(t => t !== 'phone')"])
        <button :disabled="!targets.length" class="w-full bg-red-600 hover:bg-red-700 disabled:opacity-40 text-white rounded-lg py-2.5 text-sm font-semibold transition">Block</button>
        <p class="text-xs text-gray-400">This order itself is not changed.</p>
    </form>
    @endif

    @if($related->isNotEmpty())
        <div class="mt-4 pt-4 border-t border-gray-100 dark:border-gray-800">
            <p class="text-xs font-semibold text-gray-600 dark:text-gray-300 mb-2">{{ $related->count() }}{{ $related->count() === 12 ? '+' : '' }} connected {{ Str::plural('order', $related->count()) }}@if($bad)<span style="color:#dc2626"> · {{ $bad }} cancelled</span>@endif</p>
            <ul class="space-y-2.5">
                @foreach($related as $o)
                    <li class="text-xs">
                        <div class="flex items-center justify-between gap-2">
                            <a href="{{ route('admin.orders.show', $o) }}" class="font-semibold text-indigo-600 hover:underline truncate">{{ $o->order_number }}</a>
                            <span class="flex-shrink-0 font-semibold" style="color:{{ $statusHex[$o->status] ?? '#64748b' }}">{{ ucfirst($o->status) }}</span>
                        </div>
                        <p class="text-gray-500 dark:text-gray-400 truncate">{{ $o->shipping_name }} · {{ $o->shipping_phone }} · ৳{{ number_format($o->total) }} · {{ site_time($o->created_at)->format('d M') }}</p>
                        <p class="text-gray-400">{{ implode(' · ', $o->link_reasons) }}</p>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
</div>
