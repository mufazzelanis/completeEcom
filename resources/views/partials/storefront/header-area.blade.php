{{-- "Delivery to" area picker of the Clean header (desktop row and the phone top bar).
     Writes the same localStorage memory checkout reads (mv_checkout_v1.shipping_zone), so the
     area is already picked at checkout. $compact: the phone version (shorter label, full-width menu). --}}
@php
    $compact ??= false;
    $chxCur = setting('currency_symbol', '৳');
    $chxDhaka = ['days' => setting('delivery_days_dhaka') ?: '1-3', 'fee' => (int) setting('dhaka_charge', 60)];
    $chxOut = ['days' => setting('delivery_days_outside') ?: '2-5', 'fee' => (int) setting('outside_dhaka_charge', 120)];
    $chxFree = setting('free_shipping_enabled', '0') === '1' ? (int) setting('free_shipping_min', 0) : 0;
@endphp
@if(setting('shipping_method', 'zone') === 'zone')
<div @class(["chx-drop chx-area", "chx-area--m" => $compact]) x-data="{
                    open: false, zone: null,
                    init() { try { const d = JSON.parse(localStorage.getItem('mv_checkout_v1') || 'null'); if (d && (d.shipping_zone === 'dhaka' || d.shipping_zone === 'outside_dhaka')) this.zone = d.shipping_zone; } catch (e) {} },
                    pick(z) {
                        this.zone = z; this.open = false;
                        {{-- the same memory checkout reads, so the area is already picked there --}}
                        try { const d = JSON.parse(localStorage.getItem('mv_checkout_v1') || 'null') || {}; d.shipping_zone = z; d.saved_at = d.saved_at || Date.now(); localStorage.setItem('mv_checkout_v1', JSON.stringify(d)); } catch (e) {}
                    },
                 }" @click.outside="open = false" @keydown.escape="open = false">
                <button type="button" class="chx-area-btn" @click="open = !open" :aria-expanded="open" aria-haspopup="true" aria-label="Delivery to Bangladesh" :aria-label="'Delivery to ' + (zone === 'dhaka' ? 'Inside Dhaka' : (zone === 'outside_dhaka' ? 'Outside Dhaka' : 'Bangladesh'))">
                    <svg width="22" height="22" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17.66 16.66L13.41 20.9a2 2 0 01-2.83 0l-4.24-4.24a8 8 0 1111.32 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    <span class="chx-two">
                        <small>Delivery to</small>
                        <b><span x-text="zone === 'dhaka' ? 'Inside Dhaka' : (zone === 'outside_dhaka' ? 'Outside Dhaka' : 'Bangladesh')">Bangladesh</span> <i aria-hidden="true">▾</i></b>
                    </span>
                </button>
                <div class="chx-menu chx-area-menu" x-show="open" x-cloak x-transition.opacity.duration.150ms>
                    <p class="chx-menu-h">Where should we deliver?</p>
                    @foreach(['dhaka' => ['Inside Dhaka', '🏙️', $chxDhaka], 'outside_dhaka' => ['Outside Dhaka', '🚚', $chxOut]] as $z => [$zl, $zi, $zd])
                        <button type="button" @click="pick('{{ $z }}')" :class="zone === '{{ $z }}' && 'is-on'">
                            <span class="chx-mi">{{ $zi }}</span>
                            <span><b>{{ $zl }}</b><small>{{ $zd['days'] }} days · {{ $chxCur }}{{ $zd['fee'] }} delivery</small></span>
                            <span class="chx-tick" aria-hidden="true">✓</span>
                        </button>
                    @endforeach
                    <p class="chx-menu-f">💵 Cash on delivery everywhere @if($chxFree > 0)· Free delivery over {{ $chxCur }}{{ number_format($chxFree) }}@endif</p>
                </div>
            </div>
@endif
