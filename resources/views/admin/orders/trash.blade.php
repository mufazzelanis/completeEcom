@extends('layouts.admin')
@section('title', 'Deleted Orders')

@section('content')
@php
    $tz = site_tz();
    $canRestore = auth()->user()->canRoute('admin.orders.trash.restore');
    $canPurge = auth()->user()->canRoute('admin.orders.trash.purge');
    $label = ['pending' => 'Pending', 'processing' => 'Confirmed', 'shipped' => 'Shipped', 'delivered' => 'Delivered', 'cancelled' => 'Cancelled', 'refunded' => 'Refunded'];
@endphp
<div x-data="{ ids: @js($orders->pluck('id')), sel: [], purging: null, word: '',
        toggle(id) { this.sel = this.sel.includes(id) ? this.sel.filter(i => i !== id) : [...this.sel, id]; },
        purge(ids) { this.purging = ids; this.word = ''; this.$nextTick(() => this.$refs.word.focus()); } }"
     @keydown.escape.window="purging = null">

    <div class="flex flex-wrap items-end justify-between gap-3 mb-5">
        <div>
            <h1 class="a-title">Deleted orders</h1>
            <p class="a-sub">{{ number_format($stats->n) }} order{{ (int) $stats->n === 1 ? '' : 's' }} worth ৳{{ number_format((float) $stats->total) }}. They stay here until somebody restores them or deletes them permanently.</p>
        </div>
        <a href="{{ route('admin.orders.index') }}" class="a-btn">← Orders</a>
    </div>

    <form method="GET" class="flex gap-2 mb-4">
        <input type="search" name="search" value="{{ request('search') }}" placeholder="Order no, name or phone…" aria-label="Search deleted orders" class="flex-1 max-w-sm border border-gray-200 rounded-xl px-3 py-2 text-sm bg-white">
        <button type="submit" class="a-btn">Search</button>
        @if(request('search'))<a href="{{ route('admin.orders.trash') }}" class="a-btn">Clear</a>@endif
    </form>

    @if($canRestore || $canPurge)
    <div x-show="sel.length" x-cloak class="a-card flex flex-wrap items-center gap-2 px-4 py-3 mb-3 sticky top-0 z-20">
        <span class="text-sm font-bold text-gray-900 mr-1" x-text="sel.length + ' selected'"></span>
        @if($canRestore)
        <form method="POST" action="{{ route('admin.orders.trash.restore') }}">@csrf
            <template x-for="id in sel" :key="id"><input type="hidden" name="ids[]" :value="id"></template>
            <button type="submit" class="a-btn">Restore</button>
        </form>
        @endif
        @if($canPurge)<button type="button" class="a-btn is-danger-soft" @click="purge(sel)">Delete permanently</button>@endif
        <button type="button" class="ml-auto text-sm text-gray-500" @click="sel = []">Clear</button>
    </div>
    @endif

    <div class="a-card overflow-hidden divide-y divide-gray-100">
        @if($orders->isNotEmpty() && ($canRestore || $canPurge))
        <label class="flex items-center gap-3 px-4 sm:px-5 py-2.5 text-xs font-semibold text-gray-500" style="background: var(--a-soft)">
            <input type="checkbox" class="rounded text-orange-600" :checked="ids.length && ids.every(i => sel.includes(i))" @change="sel = $event.target.checked ? [...ids] : []"> Select all on this page
        </label>
        @endif
        @forelse($orders as $o)
        <div class="flex items-start gap-3 px-4 sm:px-5 py-4">
            @if($canRestore || $canPurge)<input type="checkbox" class="rounded mt-1 text-orange-600" aria-label="Select {{ $o->order_number }}" :checked="sel.includes({{ $o->id }})" @change="toggle({{ $o->id }})">@endif
            <div class="flex-1 min-w-0">
                <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
                    <span class="font-bold text-gray-900">{{ $o->order_number }}</span>
                    <span class="a-pill">{{ $label[$o->status] ?? $o->status }}</span>
                    <span class="a-pill {{ ['paid' => 'is-good', 'failed' => 'is-bad', 'pending' => 'is-warn'][$o->payment_status] ?? '' }}">Payment {{ $o->payment_status }}</span>
                    <span class="ml-auto font-bold text-gray-900">৳{{ number_format((float) $o->total) }}</span>
                </div>
                <p class="text-sm text-gray-600 mt-1">{{ $o->customer_name }}@if($o->customer_phone) · {{ $o->customer_phone }}@endif · ordered {{ $o->ordered_at?->timezone($tz)->format('d M Y') }}</p>
                <p class="text-xs text-gray-500 mt-1">Deleted {{ $o->created_at->timezone($tz)->format('d M Y, g:i A') }}{{ $o->deletedBy ? ' by ' . $o->deletedBy->name : '' }}{{ $o->reason ? ' — ' . $o->reason : '' }}{{ $o->stock_returned ? ' · stock was put back' : '' }}</p>
                <details class="mt-2 text-sm">
                    <summary class="cursor-pointer text-xs font-semibold" style="color: var(--ink-brand)">{{ $o->items_count }} item{{ $o->items_count === 1 ? '' : 's' }}</summary>
                    <ul class="mt-1.5 space-y-1 text-gray-600">
                        @foreach($o->lines() as $l)
                            <li class="flex justify-between gap-3"><span class="min-w-0">{{ $l['product_name'] ?? '' }} × {{ $l['quantity'] ?? '' }}</span><span>৳{{ number_format((float) ($l['subtotal'] ?? 0)) }}</span></li>
                        @endforeach
                        @if($addr = trim(($o->orderRow()['shipping_address'] ?? '') . ', ' . ($o->orderRow()['shipping_city'] ?? ''), ', '))<li class="text-xs text-gray-500 pt-1">{{ $addr }}</li>@endif
                    </ul>
                </details>
                <div class="flex flex-wrap gap-2 mt-3">
                    @if($canRestore)
                    <form method="POST" action="{{ route('admin.orders.trash.restore') }}">@csrf<input type="hidden" name="ids[]" value="{{ $o->id }}"><button type="submit" class="a-btn">Restore</button></form>
                    @endif
                    @if($canPurge)<button type="button" class="a-btn is-danger-soft" @click="purge([{{ $o->id }}])">Delete permanently</button>@endif
                </div>
            </div>
        </div>
        @empty
        <div class="px-6 py-16 text-center">
            <p class="font-semibold text-gray-800">{{ request('search') ? 'No deleted order matches' : 'The trash is empty' }}</p>
            <p class="text-sm text-gray-500 mt-1">Orders you delete from the order list come here first.</p>
        </div>
        @endforelse
    </div>
    @if($orders->hasPages())<div class="mt-4">{{ $orders->links() }}</div>@endif

    @if($canPurge)
    <div x-show="purging" x-cloak x-transition.opacity class="fixed inset-0 z-[9990] flex items-end sm:items-center justify-center p-4 bg-gray-900/50" @click.self="purging = null" role="dialog" aria-modal="true" aria-labelledby="pg-title">
        <form method="POST" action="{{ route('admin.orders.trash.purge') }}" class="a-card w-full max-w-md p-5 sm:p-6">
            @csrf @method('DELETE')
            <template x-for="id in (purging || [])" :key="id"><input type="hidden" name="ids[]" :value="id"></template>
            <h2 id="pg-title" class="font-bold text-gray-900" x-text="'Delete ' + (purging || []).length + ' order' + ((purging || []).length === 1 ? '' : 's') + ' permanently?'"></h2>
            <p class="text-sm text-gray-600 mt-1">The items, payments, notes and history are erased. This cannot be undone.</p>
            <label class="block mt-4 text-sm font-medium text-gray-700">Type DELETE to continue
                <input name="confirm" x-model="word" x-ref="word" autocomplete="off" class="mt-1 w-full border border-gray-200 rounded-xl px-3 py-2 text-sm">
            </label>
            <div class="flex justify-end gap-2 mt-5">
                <button type="button" class="a-btn" @click="purging = null">Keep</button>
                <button type="submit" class="a-btn is-danger" :disabled="word !== 'DELETE'">Delete permanently</button>
            </div>
        </form>
    </div>
    @endif
</div>
@endsection
