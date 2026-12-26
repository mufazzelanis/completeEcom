{{-- The result of the last action. Success leaves by itself (not while the pointer is on it); a
     warning or an error stays until it is closed, so a long reason can be read. --}}
@php
    $flash = array_filter(['success' => session('success'), 'error' => session('error'), 'warning' => session('warning')], fn ($m) => is_string($m) && $m !== '');
    $flashIcon = [
        'success' => ['#059669', 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z'],
        'error' => ['#dc2626', 'M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z'],
        'warning' => ['#d97706', 'M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z'],
    ];
@endphp
@if($flash)
<div class="adm-flash">
    @foreach($flash as $type => $message)
    <div role="{{ $type === 'success' ? 'status' : 'alert' }}" x-data="{ show: true, t: null, go() { {{ $type === 'success' ? 'this.t = setTimeout(() => this.show = false, 6000)' : '' }} } }"
         x-init="go()" x-show="show" x-transition.opacity @mouseenter="clearTimeout(t)" @mouseleave="go()">
        <svg fill="none" stroke="{{ $flashIcon[$type][0] }}" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $flashIcon[$type][1] }}"/></svg>
        <p>{{ $message }}</p>
        <button type="button" @click="show = false" aria-label="Close"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
    </div>
    @endforeach
</div>
@endif
