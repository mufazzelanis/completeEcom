@extends('layouts.app')
@section('title', 'Checkout')

@push('meta')
{{-- Stock/pricing here can change between visits, and this is where CSRF-protected
     payment forms live — Turbo Drive (resources/js/app.js) should always fetch this
     page fresh, never show a cached snapshot from the back/forward cache. --}}
<meta name="turbo-cache-control" content="no-cache">
@endpush

@section('content')
<div class="max-w-[1200px] mx-auto px-4 py-8">
    <h1 class="text-2xl font-extrabold text-gray-900 mb-6">{{ ($isPreorder ?? false) ? 'Pre-order' : 'Checkout' }}</h1>
    @if($isPreorder ?? false)
        <div class="mb-6 rounded-2xl p-4 flex items-start gap-3" style="background: linear-gradient(135deg, rgba(124,58,237,.12), rgba(236,72,153,.08)); border: 1px solid rgba(124,58,237,.25);">
            <span class="text-2xl">📦</span>
            <div class="text-sm text-gray-700 dark:text-gray-200">
                <p class="font-bold text-gray-900 dark:text-white">You're pre-ordering an item that's out of stock right now</p>
                <p>Pay just the <strong>delivery charge</strong> now by bKash / Nagad to book it — the rest is paid when it reaches you. {{ setting('preorder_note', 'We ship as soon as the new stock arrives — usually within 7–15 days. We\'ll call you to confirm.') }}</p>
            </div>
        </div>
    @endif

    @if($errors->any())
        <div class="bg-red-50 border border-red-200 rounded-xl p-4 mb-6">
            <div class="flex items-start space-x-3">
                <svg class="w-5 h-5 text-red-500 mt-0.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <div>
                    <p class="text-sm font-semibold text-red-700 mb-1">Please fix the following errors:</p>
                    <ul class="list-disc list-inside space-y-1">
                        @foreach($errors->all() as $error)
                            <li class="text-sm text-red-600">{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    @endif

    {{-- (the "No separate registration needed!" box was removed — the same note sits right under the phone field) --}}

    @unless(session('buy_now'))
    @include('partials.coupon-box')
    @endunless

    @auth
    <div class="bg-white rounded-xl shadow-sm p-6 mb-6">
        <h3 class="font-semibold text-gray-800 mb-3 text-sm">Use Your Points</h3>
        <p class="text-xs text-gray-400 mb-3">Balance: <span class="font-semibold text-gray-600">{{ number_format($pointsBalance) }} pts</span></p>
        @if($pointsRedeemed > 0)
            <div class="flex items-center justify-between bg-green-50 border border-green-200 rounded-xl px-4 py-3">
                <div>
                    <p class="text-sm font-semibold text-green-700">{{ number_format($pointsRedeemed) }} pts applied</p>
                    <p class="text-xs text-green-500">-৳{{ number_format($pointsDiscount) }} discount</p>
                </div>
                <form action="{{ route('cart.points.remove') }}" method="POST">
                    @csrf @method('DELETE')
                    <button type="submit" class="text-red-400 hover:text-red-600 text-xs">Remove</button>
                </form>
            </div>
        @elseif($pointsBalance > 0)
            <form action="{{ route('cart.points') }}" method="POST" class="flex space-x-2">
                @csrf
                <input type="number" name="points" min="1" max="{{ $pointsBalance }}" placeholder="Points to use"
                    class="flex-1 min-w-0 border border-gray-200 rounded-xl px-4 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500">
                <button type="submit" class="bg-orange-500 text-white px-4 py-2 rounded-xl text-sm font-medium hover:bg-orange-600 transition flex-shrink-0">Apply</button>
            </form>
        @else
            <p class="text-xs text-gray-400">You don't have any points yet — earn points from purchases and referrals.</p>
        @endif
    </div>
    @endauth

    {{-- "Remember me on this device": the delivery details of the last order placed from this
         browser are kept in its localStorage only (never sent anywhere else) and filled into the
         empty fields next time — a returning customer just checks and taps Place Order. Skipped
         when the page came back with validation errors (those fields hold what they just typed).
         "Not you? Clear" forgets them. --}}
    <script>
    window.mvCheckoutMemory = {
        key: 'mv_checkout_v1',
        fields: ['shipping_name', 'shipping_phone', 'shipping_address', 'shipping_city', 'shipping_state', 'shipping_zip', 'shipping_email'],
        read: function () { try { return JSON.parse(localStorage.getItem(this.key) || 'null'); } catch (e) { return null; } },
        // Incomplete-checkout capture (Admin → Incomplete Checkouts): once the phone number is a
        // valid BD mobile, what's typed so far is sent — 1.5 s after typing stops, only when it
        // changed. The server ignores invalid numbers and empty carts.
        lastLead: '',
        leadTimer: null,
        sendLead: function (form, cmp) {
            var val = function (n) { var el = form.querySelector('[name="' + n + '"]'); return el ? el.value.trim() : ''; };
            var phone = val('shipping_phone').replace(/[০-৯]/g, function (d) { return '০১২৩৪৫৬৭৮৯'.indexOf(d); }).replace(/\D/g, '').replace(/^(?:00)?88/, '');
            if (!/^01[3-9]\d{8}$/.test(phone)) return;
            var body = JSON.stringify({ phone: phone, name: val('shipping_name'), address: val('shipping_address'), city: val('shipping_city'), zone: cmp.zone });
            if (body === this.lastLead) return;
            this.lastLead = body;
            var token = document.querySelector('meta[name="csrf-token"]');
            fetch(@js(route('checkout.lead')), {
                method: 'POST', credentials: 'same-origin', keepalive: true,
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token ? token.content : @js(csrf_token()) },
                body: body,
            }).catch(function () {});
        },
        init: function (cmp, skipFill) {
            var self = this, form = document.getElementById('checkout-form');
            if (!form) return;
            form.addEventListener('submit', function (e) { if (!e.defaultPrevented) { clearTimeout(self.leadTimer); self.save(form, cmp); } });
            var queueLead = function () { clearTimeout(self.leadTimer); self.leadTimer = setTimeout(function () { self.sendLead(form, cmp); }, 1500); };
            form.addEventListener('input', queueLead);
            form.addEventListener('change', queueLead);
            setTimeout(queueLead, 0); // details already filled in (remembered / logged in)
            var data = skipFill ? null : this.read();
            if (!data) return;
            var filled = false;
            this.fields.forEach(function (name) {
                var el = form.querySelector('[name="' + name + '"]');
                if (el && !el.value && data[name]) {
                    el.value = data[name];
                    el.dispatchEvent(new Event('input', { bubbles: true }));
                    filled = true;
                }
            });
            if (cmp.usesZones && (data.shipping_zone === 'dhaka' || data.shipping_zone === 'outside_dhaka')) cmp.zone = data.shipping_zone;
            cmp.remembered = filled;
        },
        save: function (form, cmp) {
            var data = { shipping_zone: cmp.zone, saved_at: Date.now() };
            this.fields.forEach(function (name) { var el = form.querySelector('[name="' + name + '"]'); if (el && el.value.trim()) data[name] = el.value.trim(); });
            try { localStorage.setItem(this.key, JSON.stringify(data)); } catch (e) {}
        },
        forget: function (cmp) {
            var data = this.read() || {}, form = document.getElementById('checkout-form');
            try { localStorage.removeItem(this.key); } catch (e) {}
            this.fields.forEach(function (name) {
                var el = form && form.querySelector('[name="' + name + '"]');
                if (el && data[name] && el.value === data[name] && !el.readOnly) { el.value = ''; el.dispatchEvent(new Event('input', { bubbles: true })); }
            });
            cmp.remembered = false;
        },
    };
    </script>

    @php
        // optional extras folded behind one "+ Add …" link so the form reads as name / phone / address
        $extraFields = collect(['state', 'zip', 'notes'])->filter(fn ($f) => $checkoutFields[$f]['mode'] === 'optional');
        $openExtras = $errors->hasAny(['shipping_state', 'shipping_zip', 'notes']) || old('shipping_state') || old('shipping_zip') || old('notes');
    @endphp
    {{-- Checkout fields that read as fields on a phone (live: white boxes with a hairline border on
         a white card, small grey labels — shoppers couldn't tell where to type). Page-local, so no
         other form changes. Error states (border-red-400) keep their red. --}}
    @push('head-styles')
    <style data-turbo-track="dynamic">
        #checkout-form { counter-reset: co-step; }
        /* numbered steps: 1 Contact · 2 Delivery address · 3 Payment */
        #checkout-form .co-card > h2 { display: flex; align-items: center; gap: .6rem; font-size: 1.05rem; font-weight: 800; color: #0f172a; }
        #checkout-form .co-card > h2::before { counter-increment: co-step; content: counter(co-step); flex-shrink: 0; width: 1.75rem; height: 1.75rem; border-radius: 999px; display: inline-flex; align-items: center; justify-content: center; font-size: .85rem; font-weight: 900; color: #fff; background: linear-gradient(135deg, rgb(var(--brand-500)), rgb(var(--brand-600))); box-shadow: 0 4px 10px -3px rgb(var(--brand-500))99; }
        #checkout-form .co-card { border: 1px solid #eef2f7; }
        /* labels: dark, bold, a touch bigger */
        #checkout-form .co-card label.block { font-size: .9rem !important; font-weight: 700 !important; color: #1e293b !important; margin-bottom: .4rem !important; }
        #checkout-form .co-card label.block .text-gray-400 { font-weight: 500; color: #94a3b8 !important; }
        /* fields: tinted, clearly bordered, finger-sized; 16px text so iPhones don't zoom in */
        #checkout-form .co-card :is(input[type="text"], input[type="tel"], input[type="email"], input[type="number"], textarea, select):not([readonly]) {
            width: 100%; min-height: 3.15rem; padding: .8rem 1rem; font-size: 1rem; line-height: 1.35; color: #0f172a;
            background: #f8fafc; border: 1.5px solid #cbd5e1; border-radius: .9rem; transition: border-color .15s, box-shadow .15s, background-color .15s;
        }
        #checkout-form .co-card textarea { min-height: 5rem; }
        #checkout-form .co-card :is(input, textarea).pl-11 { padding-left: 2.85rem !important; } /* room for the field icon */
        #checkout-form .co-card :is(input, textarea, select)::placeholder { color: #94a3b8; opacity: 1; }
        #checkout-form .co-card :is(input, textarea, select):not([type="radio"]):not([type="checkbox"]):hover { border-color: #94a3b8; }
        #checkout-form .co-card :is(input, textarea, select):not([type="radio"]):not([type="checkbox"]):focus {
            outline: none; background: #fff; border-color: rgb(var(--brand-500)); box-shadow: 0 0 0 4px rgb(var(--brand-500) / .15);
        }
        /* filled in and valid: a calm green edge and a tick — the shopper sees what's done */
        #checkout-form .co-card :is(input[type="text"], input[type="tel"], input[type="email"]):required:valid:not(:placeholder-shown):not(:focus):not(.border-red-400) {
            border-color: #22c55e; background: #f0fdf4 url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%2316a34a' stroke-width='3'%3E%3Cpath d='M5 12l5 5L20 7'/%3E%3C/svg%3E") no-repeat right .9rem center / 1rem; padding-right: 2.5rem;
        }
        #checkout-form .co-card :is(input, textarea).border-red-400 { border-color: #f87171 !important; background-color: #fef2f2 !important; }
        #checkout-form .co-card .relative > span.pointer-events-none { color: #64748b; }
        #checkout-form .co-hint { margin-top: .45rem; font-size: .78rem; line-height: 1.4; color: #475569; background: rgb(var(--brand-50)); border: 1px solid rgb(var(--brand-200)); border-radius: .7rem; padding: .45rem .65rem; }
        .dark #checkout-form .co-card { border-color: #1f2937; }
        .dark #checkout-form .co-card > h2 { color: #f8fafc; }
        .dark #checkout-form .co-card label.block { color: #e2e8f0 !important; }
        .dark #checkout-form .co-card :is(input[type="text"], input[type="tel"], input[type="email"], input[type="number"], textarea, select):not([readonly]) { background: #0f172a; border-color: #334155; color: #f1f5f9; }
        .dark #checkout-form .co-card :is(input, textarea, select):not([type="radio"]):not([type="checkbox"]):focus { background: #111827; }
        .dark #checkout-form .co-card :is(input[type="text"], input[type="tel"], input[type="email"]):required:valid:not(:placeholder-shown):not(:focus):not(.border-red-400) { background-color: #052e16; border-color: #16a34a; }
        .dark #checkout-form .co-card :is(input, textarea).border-red-400 { background-color: rgb(220 38 38 / .12) !important; }
        .dark #checkout-form .co-hint { background: rgb(var(--brand-950)); border-color: rgb(var(--brand-800)); color: rgb(var(--brand-300)); }
    </style>
    @endpush
    <form id="checkout-form" action="{{ route('checkout.store') }}" method="POST"
        data-show-loader data-loader-message="Placing your order&hellip;"
        x-init="window.mvCheckoutMemory && mvCheckoutMemory.init($data, {{ $errors->any() || session()->hasOldInput() ? 'true' : 'false' }}); $watch('zone', z => autoCity(z)); autoCity(zone)"
        x-data="{
            more: {{ $openExtras ? 'true' : 'false' }},
            remembered: false,
            // Inside Dhaka → City is obviously Dhaka; filled only into an empty box, and taken back
            // out again if they switch to Outside Dhaka without having typed anything themselves
            autoCity(z) {
                const el = document.getElementById('shipping_city');
                if (!el) return;
                if (z === 'dhaka' && !el.value.trim()) { el.value = 'Dhaka'; el.dataset.auto = '1'; }
                else if (z === 'outside_dhaka' && el.dataset.auto) { el.value = ''; delete el.dataset.auto; }
            },
            cs: '{!! html_entity_decode(setting('currency_symbol', '৳')) !!}',
            selected: '{{ old('payment_method', $paymentMethods->first()?->slug) }}',
            zone: '{{ $defaultZone }}',
            usesZones: {{ $usesZones ? 'true' : 'false' }},
            subtotal: {{ $subtotal }},
            discount: {{ $discount }},
            shippingByZone: {{ Js::from($shippingByZone) }},
            advanceByZone: {{ Js::from($advanceByZone ?? []) }},
            flatAdvance: {{ (float) ($flatAdvance ?? 0) }},
            // pre-order: what's sent now (the area's delivery charge + the method's fee)
            get advanceNow() { return (this.usesZones ? (this.advanceByZone[this.zone] ?? 0) : this.flatAdvance) + (parseFloat(this.current.charge) || 0) },
            flatShipping: {{ $usesZones ? 0 : $shipping }},
            methods:  {{ Js::from($paymentMethods->map(fn($m) => [
                'slug'           => $m->slug,
                'name'           => $m->name,
                'type'           => $m->type,
                'description'    => $m->description,
                'instructions'   => $m->instructions,
                'account_name'   => $m->account_name,
                'account_number' => $m->account_number,
                'bank_name'      => $m->bank_name,
                'charge'         => $methodCharges[$m->slug] ?? 0,
            ])) }},
            methodChargesByZone: {{ Js::from($usesZones ? [
                'dhaka' => $methodChargesByZone['dhaka'],
                'outside_dhaka' => $methodChargesByZone['outside_dhaka'],
            ] : (object) []) }},
            get shipping() { return this.usesZones ? (this.shippingByZone[this.zone] ?? 0) : this.flatShipping },
            get base() { return this.subtotal - this.discount + this.shipping },
            get current() {
                const m = this.methods.find(m => m.slug === this.selected) || {};
                if (this.usesZones) {
                    const charges = this.methodChargesByZone[this.zone] || {};
                    return { ...m, charge: charges[this.selected] ?? 0 };
                }
                return m;
            },
            get total() { return this.base + (parseFloat(this.current.charge) || 0) },
            needsTxn(type) { return ['mobile_banking','bank_transfer'].includes(type) }
        }">
        @csrf
        <div class="grid grid-cols-1 lg:grid-cols-5 gap-8">
            <div class="lg:col-span-3 space-y-6">
                {{-- Guest Info --}}
                @if(!auth()->check())
                <div class="co-card bg-white dark:bg-gray-900 rounded-xl shadow-sm p-4 sm:p-6">
                    <h2 class="text-lg font-bold text-gray-800 dark:text-gray-100 mb-4">Contact Information</h2>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1.5">{{ $checkoutFields['name']['label'] }} <span class="text-red-500">*</span></label>
                            <div class="relative">
                                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-gray-400 dark:text-gray-500">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                                </span>
                                <input type="text" name="shipping_name" id="shipping_name"
                                    value="{{ old('shipping_name') }}" placeholder="{{ $checkoutFields['name']['placeholder'] }}"
                                    class="w-full border rounded-xl pl-11 pr-4 py-3 sm:py-3.5 text-base dark:bg-gray-800 dark:text-gray-100 dark:placeholder:text-gray-500 focus:outline-none focus:ring-4 focus:ring-orange-500/10 focus:border-orange-500 transition {{ $errors->has('shipping_name') ? 'border-red-400 bg-red-50 dark:bg-red-950/20' : 'border-gray-200 dark:border-gray-700' }}">
                            </div>
                            @error('shipping_name')<p class="text-red-500 text-xs mt-1.5">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1.5">{{ $checkoutFields['phone']['label'] }} <span class="text-red-500">*</span></label>
                            <div class="relative">
                                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-gray-400 dark:text-gray-500">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
                                </span>
                                <input type="tel" inputmode="tel" name="shipping_phone" id="shipping_phone"
                                    value="{{ old('shipping_phone') }}" placeholder="{{ $checkoutFields['phone']['placeholder'] }}"
                                    class="w-full border rounded-xl pl-11 pr-4 py-3 sm:py-3.5 text-base dark:bg-gray-800 dark:text-gray-100 dark:placeholder:text-gray-500 focus:outline-none focus:ring-4 focus:ring-orange-500/10 focus:border-orange-500 transition {{ $errors->has('shipping_phone') ? 'border-red-400 bg-red-50 dark:bg-red-950/20' : 'border-gray-200 dark:border-gray-700' }}">
                            </div>
                            @error('shipping_phone')<p class="text-red-500 text-xs mt-1.5">{{ $message }}</p>@enderror
                            @include('checkout._phone-verify')
                            @include('partials.phone-live-check', ['selector' => '#shipping_phone'])
                            <p class="co-hint">📲 Order updates come to this number — and it's your login next time (no password, no separate sign-up).</p>
                        </div>
                    </div>
                </div>
                @endif

                <div class="co-card bg-white rounded-xl shadow-sm p-4 sm:p-6">
                    <h2 class="text-lg font-bold text-gray-800 mb-4">Shipping Address</h2>

                    <div x-show="remembered" x-cloak class="flex flex-wrap items-center justify-between gap-2 rounded-xl px-4 py-2.5 mb-4 text-sm"
                         style="background: rgba(16, 185, 129, .1); border: 1px solid rgba(16, 185, 129, .3);">
                        <span class="text-gray-700 dark:text-gray-200">✓ Filled in from your last order on this device — please check before ordering.</span>
                        <button type="button" @click="mvCheckoutMemory.forget($data)" class="font-semibold underline text-gray-600 dark:text-gray-300">Not you? Clear</button>
                    </div>

                    @if($addresses->isNotEmpty())
                        <div class="mb-4">
                            <label class="block text-sm font-medium text-gray-700 mb-2">Use saved address</label>
                            <div class="space-y-2">
                                @foreach($addresses as $address)
                                    <label class="flex items-start space-x-3 cursor-pointer bg-gray-50 rounded-xl p-4 hover:bg-orange-50 transition"
                                        onclick="fillAddress({{ json_encode($address) }})">
                                        <input type="radio" name="saved_address" value="{{ $address->id }}" class="mt-1 text-orange-500">
                                        <div class="text-sm">
                                            <p class="font-semibold text-gray-800">{{ $address->name }}</p>
                                            <p class="text-gray-500">{{ $address->address_line1 }}, {{ $address->city }}</p>
                                            <p class="text-gray-500">{{ $address->phone }}</p>
                                        </div>
                                    </label>
                                @endforeach
                            </div>
                            <p class="text-xs text-gray-400 mt-2">Or fill in a new address below</p>
                        </div>
                    @endif

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        @if(auth()->check())
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1.5">{{ $checkoutFields['name']['label'] }} <span class="text-red-500">*</span></label>
                            <div class="relative">
                                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-gray-400 dark:text-gray-500">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                                </span>
                                <input type="text" name="shipping_name" id="shipping_name"
                                    value="{{ old('shipping_name', auth()->user()->name) }}" placeholder="{{ $checkoutFields['name']['placeholder'] }}"
                                    class="w-full border rounded-xl pl-11 pr-4 py-3 sm:py-3.5 text-base dark:bg-gray-800 dark:text-gray-100 dark:placeholder:text-gray-500 focus:outline-none focus:ring-4 focus:ring-orange-500/10 focus:border-orange-500 transition {{ $errors->has('shipping_name') ? 'border-red-400 bg-red-50 dark:bg-red-950/20' : 'border-gray-200 dark:border-gray-700' }}">
                            </div>
                            @error('shipping_name')<p class="text-red-500 text-xs mt-1.5">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1.5">{{ $checkoutFields['phone']['label'] }}
                                @if($checkoutFields['phone']['mode'] === 'required')<span class="text-red-500">*</span>@else <span class="text-gray-400">(optional)</span>@endif
                            </label>
                            <div class="relative">
                                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-gray-400 dark:text-gray-500">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
                                </span>
                                <input type="tel" inputmode="tel" name="shipping_phone" id="shipping_phone"
                                    value="{{ old('shipping_phone', auth()->user()->phone) }}"
                                    placeholder="{{ $checkoutFields['phone']['placeholder'] }}"
                                    @if($checkoutFields['phone']['mode'] === 'required') required @endif
                                    class="w-full border rounded-xl pl-11 pr-4 py-3 sm:py-3.5 text-base dark:bg-gray-800 dark:text-gray-100 dark:placeholder:text-gray-500 focus:outline-none focus:ring-4 focus:ring-orange-500/10 focus:border-orange-500 transition {{ $errors->has('shipping_phone') ? 'border-red-400 bg-red-50 dark:bg-red-950/20' : 'border-gray-200 dark:border-gray-700' }}">
                            </div>
                            @error('shipping_phone')<p class="text-red-500 text-xs mt-1.5">{{ $message }}</p>@enderror
                            @include('checkout._phone-verify')
                            @include('partials.phone-live-check', ['selector' => '#shipping_phone'])
                        </div>
                        @endif
                        @if($checkoutFields['address']['mode'] !== 'hidden')
                        <div class="sm:col-span-2">
                            <label class="block text-sm font-medium text-gray-700 mb-1">{{ $checkoutFields['address']['label'] }}
                                @if($checkoutFields['address']['mode'] === 'required')<span class="text-red-500">*</span>@else <span class="text-gray-400">(optional)</span>@endif
                            </label>
                            <input type="text" name="shipping_address" id="shipping_address"
                                value="{{ old('shipping_address') }}"
                                placeholder="{{ $checkoutFields['address']['placeholder'] }}"
                                @if($checkoutFields['address']['mode'] === 'required') required @endif
                                class="w-full border rounded-lg px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500 {{ $errors->has('shipping_address') ? 'border-red-400 bg-red-50' : 'border-gray-200' }}">
                            @error('shipping_address')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                        </div>
                        @endif
                        @if($checkoutFields['city']['mode'] !== 'hidden')
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">{{ $checkoutFields['city']['label'] }}
                                @if($checkoutFields['city']['mode'] === 'required')<span class="text-red-500">*</span>@else <span class="text-gray-400">(optional)</span>@endif
                            </label>
                            <input type="text" name="shipping_city" id="shipping_city" @input="delete $el.dataset.auto"
                                value="{{ old('shipping_city') }}" placeholder="{{ $checkoutFields['city']['placeholder'] }}"
                                @if($checkoutFields['city']['mode'] === 'required') required @endif
                                class="w-full border rounded-lg px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500 {{ $errors->has('shipping_city') ? 'border-red-400 bg-red-50' : 'border-gray-200' }}">
                            @error('shipping_city')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                        </div>
                        @endif
                        @if($checkoutFields['email']['mode'] !== 'hidden')
                        <div class="sm:col-span-2">
                            <label class="block text-sm font-medium text-gray-700 mb-1">{{ $checkoutFields['email']['label'] }}
                                @if($checkoutFields['email']['mode'] === 'required')<span class="text-red-500">*</span>@else <span class="text-gray-400">(optional — we'll email your order updates)</span>@endif
                            </label>
                            <input type="email" name="shipping_email" id="shipping_email"
                                value="{{ old('shipping_email', auth()->user()->email ?? '') }}"
                                placeholder="{{ $checkoutFields['email']['placeholder'] }}"
                                @if($checkoutFields['email']['mode'] === 'required') required @endif
                                class="w-full border rounded-lg px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500 {{ $errors->has('shipping_email') ? 'border-red-400 bg-red-50' : 'border-gray-200' }}">
                            @error('shipping_email')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                        </div>
                        @endif
                        @if($usesZones)
                        <div class="sm:col-span-2">
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1.5">Delivery Area <span class="text-red-500">*</span></label>
                            <div class="grid grid-cols-2 gap-3">
                                <label class="relative flex flex-col gap-1 border-2 rounded-xl px-4 py-3 cursor-pointer transition"
                                    :class="zone === 'dhaka' ? 'border-orange-500 bg-orange-50 dark:bg-orange-500/10' : 'border-gray-200 dark:border-gray-700 hover:border-gray-300 dark:hover:border-gray-600'">
                                    <input type="radio" name="shipping_zone" value="dhaka" x-model="zone" required class="absolute top-3 right-3 w-4 h-4 text-orange-600 focus:ring-orange-500">
                                    <span class="text-sm font-medium text-gray-600 dark:text-gray-400 pr-6">Inside Dhaka</span>
                                    <span class="text-xl font-extrabold" :class="zone === 'dhaka' ? 'text-orange-600' : 'text-gray-900 dark:text-gray-100'">৳{{ number_format($shippingByZone['dhaka']) }}</span>
                                </label>
                                <label class="relative flex flex-col gap-1 border-2 rounded-xl px-4 py-3 cursor-pointer transition"
                                    :class="zone === 'outside_dhaka' ? 'border-orange-500 bg-orange-50 dark:bg-orange-500/10' : 'border-gray-200 dark:border-gray-700 hover:border-gray-300 dark:hover:border-gray-600'">
                                    <input type="radio" name="shipping_zone" value="outside_dhaka" x-model="zone" required class="absolute top-3 right-3 w-4 h-4 text-orange-600 focus:ring-orange-500">
                                    <span class="text-sm font-medium text-gray-600 dark:text-gray-400 pr-6">Outside Dhaka</span>
                                    <span class="text-xl font-extrabold" :class="zone === 'outside_dhaka' ? 'text-orange-600' : 'text-gray-900 dark:text-gray-100'">৳{{ number_format($shippingByZone['outside_dhaka']) }}</span>
                                </label>
                            </div>
                            <p x-show="!zone" x-cloak class="text-xs text-orange-600 mt-1.5">Choose your delivery area to see the delivery charge.</p>
                            @error('shipping_zone')<p class="text-red-500 text-xs mt-1.5">{{ $message }}</p>@enderror
                        </div>
                        @endif
                        @if($checkoutFields['state']['mode'] !== 'hidden')
                        <div @if($checkoutFields['state']['mode'] === 'optional') x-show="more" x-cloak @endif>
                            <label class="block text-sm font-medium text-gray-700 mb-1">{{ $checkoutFields['state']['label'] }}
                                @if($checkoutFields['state']['mode'] === 'required')<span class="text-red-500">*</span>@endif
                            </label>
                            <input type="text" name="shipping_state" id="shipping_state"
                                value="{{ old('shipping_state') }}" placeholder="{{ $checkoutFields['state']['placeholder'] }}"
                                @if($checkoutFields['state']['mode'] === 'required') required @endif
                                class="w-full border rounded-lg px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500 {{ $errors->has('shipping_state') ? 'border-red-400 bg-red-50' : 'border-gray-200' }}">
                            @error('shipping_state')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                        </div>
                        @endif
                        @if($checkoutFields['zip']['mode'] !== 'hidden')
                        <div @if($checkoutFields['zip']['mode'] === 'optional') x-show="more" x-cloak @endif>
                            <label class="block text-sm font-medium text-gray-700 mb-1">{{ $checkoutFields['zip']['label'] }}
                                @if($checkoutFields['zip']['mode'] === 'required')<span class="text-red-500">*</span>@endif
                            </label>
                            <input type="text" name="shipping_zip" id="shipping_zip"
                                value="{{ old('shipping_zip') }}" placeholder="{{ $checkoutFields['zip']['placeholder'] }}"
                                @if($checkoutFields['zip']['mode'] === 'required') required @endif
                                class="w-full border rounded-lg px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500 {{ $errors->has('shipping_zip') ? 'border-red-400 bg-red-50' : 'border-gray-200' }}">
                            @error('shipping_zip')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                        </div>
                        @endif
                        @if($checkoutFields['country']['mode'] !== 'hidden')
                        <div x-show="more" x-cloak>
                            <label class="block text-sm font-medium text-gray-700 mb-1">{{ $checkoutFields['country']['label'] }}</label>
                            <input type="text" name="shipping_country" value="Bangladesh" readonly
                                class="w-full border border-gray-100 rounded-lg px-4 py-2.5 text-sm bg-gray-50 text-gray-500">
                        </div>
                        @else
                        <input type="hidden" name="shipping_country" value="Bangladesh">
                        @endif
                    </div>

                    @if($extraFields->isNotEmpty())
                        <button type="button" x-show="!more" @click="more = true" class="mt-4 block text-left text-sm font-semibold text-orange-600 hover:underline">
                            + Add {{ $extraFields->map(fn ($f) => strtolower($checkoutFields[$f]['label']))->join(', ', ' or ') }} <span class="font-normal text-gray-400">(optional)</span>
                        </button>
                    @endif

                    @if($checkoutFields['notes']['mode'] !== 'hidden')
                    <div class="mt-4" @if($checkoutFields['notes']['mode'] === 'optional') x-show="more" x-cloak @endif>
                        <label class="block text-sm font-medium text-gray-700 mb-1">{{ $checkoutFields['notes']['label'] }}
                            @if($checkoutFields['notes']['mode'] === 'required')<span class="text-red-500">*</span>@else <span class="text-gray-400">(optional)</span>@endif
                        </label>
                        <textarea name="notes" rows="2" placeholder="{{ $checkoutFields['notes']['placeholder'] }}"
                            @if($checkoutFields['notes']['mode'] === 'required') required @endif
                            class="w-full border rounded-lg px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500 {{ $errors->has('notes') ? 'border-red-400 bg-red-50' : 'border-gray-200' }}">{{ old('notes') }}</textarea>
                        @error('notes')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                    </div>
                    @endif
                </div>

                <div class="co-card bg-white rounded-xl shadow-sm p-4 sm:p-6">
                    <h2 class="text-lg font-bold text-gray-800 mb-4">Payment Method</h2>

                    @error('payment_method')
                        <p class="text-red-500 text-xs mb-3 bg-red-50 border border-red-200 rounded-lg px-3 py-2">{{ $message }}</p>
                    @enderror

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-5">
                        @foreach($paymentMethods as $pm)
                        <label @click="selected = '{{ $pm->slug }}'"
                            class="flex items-center space-x-3 border rounded-xl p-4 cursor-pointer transition"
                            :class="selected === '{{ $pm->slug }}' ? 'border-orange-500 bg-orange-50 shadow-sm' : 'border-gray-200 hover:border-orange-300'">
                            <input type="radio" name="payment_method" value="{{ $pm->slug }}"
                                {{ old('payment_method', $paymentMethods->first()?->slug) === $pm->slug ? 'checked' : '' }}
                                x-model="selected" class="text-orange-500 sr-only">
                            <div class="flex-shrink-0 w-10 h-10 rounded-lg overflow-hidden flex items-center justify-center
                                @if($pm->type === 'cod') bg-green-100
                                @elseif($pm->type === 'mobile_banking') bg-pink-100
                                @elseif($pm->type === 'card') bg-purple-100
                                @else bg-blue-100 @endif">
                                @if($pm->logo)
                                    <img src="{{ image_thumb($pm->logo, 96) }}" alt="" width="32" height="32" class="w-8 h-8 object-contain">
                                @elseif($pm->type === 'cod')
                                    <svg class="w-5 h-5 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                                @elseif($pm->type === 'mobile_banking')
                                    <svg class="w-5 h-5 text-pink-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                                @else
                                    <svg class="w-5 h-5 text-purple-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
                                @endif
                            </div>
                            <div class="flex-1 min-w-0">
                                <p class="font-semibold text-gray-800 text-sm">{{ $pm->name }}</p>
                                <p class="text-xs text-gray-400">{{ $pm->description }}</p>
                                @if($pm->charge_type !== 'none')
                                    <p class="text-xs text-orange-700 mt-0.5">
                                        + {{ $pm->charge_type === 'percent' ? $pm->charge_value . '%' : '৳' . number_format($pm->charge_value, 2) }} fee
                                    </p>
                                @endif
                            </div>
                            <div :class="selected === '{{ $pm->slug }}' ? 'text-orange-500' : 'text-transparent'">
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
                            </div>
                        </label>
                        @endforeach
                    </div>

                    <div x-show="current.instructions" x-cloak
                        class="bg-blue-50 border border-blue-200 rounded-xl p-4 mb-4">
                        <p class="text-xs font-semibold text-blue-700 mb-1" x-text="current.name + ' Instructions'"></p>
                        <template x-if="current.account_number">
                            <div class="bg-white border border-blue-200 rounded-lg p-3 mb-2 flex items-center justify-between">
                                <div>
                                    <p class="text-xs text-gray-500" x-text="current.type === 'mobile_banking' ? 'Send to this number' : 'Account Number'"></p>
                                    <p class="font-bold text-gray-900 text-lg font-mono" x-text="current.account_number"></p>
                                    <p class="text-xs text-gray-400" x-text="current.account_name"></p>
                                </div>
                                <svg class="w-6 h-6 text-blue-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                            </div>
                        </template>
                        <p class="text-xs text-blue-700 whitespace-pre-line" x-text="current.instructions"></p>
                    </div>

                    @if($isPreorder ?? false)
                        {{-- pre-order: only the delivery charge (+ the method's fee) is sent now --}}
                        <div class="rounded-xl p-4 mb-4" style="background: rgba(124,58,237,.08); border: 1px solid rgba(124,58,237,.3);">
                            <p class="text-sm font-bold text-violet-700 dark:text-violet-300">📦 Pre-order — pay only the delivery charge now</p>
                            <div class="mt-2 grid grid-cols-2 gap-3 text-center">
                                <div class="rounded-lg bg-white dark:bg-gray-900 p-3">
                                    <p class="text-[11px] uppercase tracking-wide text-gray-500">Send now by <span x-text="current.name"></span></p>
                                    <p class="text-2xl font-extrabold text-violet-700 dark:text-violet-300" x-text="cs + Math.round(advanceNow).toLocaleString('en-US')"></p>
                                </div>
                                <div class="rounded-lg bg-white dark:bg-gray-900 p-3">
                                    <p class="text-[11px] uppercase tracking-wide text-gray-500">Pay on delivery</p>
                                    <p class="text-2xl font-extrabold text-gray-900 dark:text-white" x-text="cs + Math.max(0, Math.round(total - advanceNow)).toLocaleString('en-US')"></p>
                                </div>
                            </div>
                            <ol class="mt-3 text-xs text-gray-600 dark:text-gray-300 space-y-1 list-decimal list-inside">
                                <li>Open <strong x-text="current.name"></strong> → <strong>Send Money</strong> to the number above</li>
                                <li>Send exactly the "Send now" amount</li>
                                <li>Type the <strong>Transaction ID</strong> and the number you sent from below</li>
                            </ol>
                            <p class="mt-2 text-xs text-gray-500">{{ setting('preorder_note', 'We ship as soon as the new stock arrives — usually within 7–15 days. We\'ll call you to confirm.') }}</p>
                        </div>
                    @endif

                    <div x-show="needsTxn(current.type)" x-cloak class="space-y-3">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Transaction ID *</label>
                                <input type="text" name="transaction_id" value="{{ old('transaction_id') }}"
                                    placeholder="e.g. 8M3R6TXYZ"
                                    class="w-full border rounded-lg px-4 py-2.5 text-sm font-mono focus:outline-none focus:ring-2 focus:ring-orange-500 @error('transaction_id') border-red-400 bg-red-50 @else border-gray-200 @enderror">
                                @error('transaction_id')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Your Mobile Number *</label>
                                <input type="text" name="sender_number" value="{{ old('sender_number') }}"
                                    placeholder="01XXXXXXXXX"
                                    class="w-full border rounded-lg px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500 @error('sender_number') border-red-400 bg-red-50 @else border-gray-200 @enderror">
                                @error('sender_number')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                            </div>
                        </div>
                        <p class="text-xs text-gray-400">Your order will be confirmed after we verify your payment (usually within 1–2 hours).</p>
                    </div>

                    <div x-show="current.type === 'cod'" x-cloak
                        class="bg-green-50 border border-green-200 rounded-xl p-3 flex items-center space-x-3">
                        <svg class="w-5 h-5 text-green-500 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <p class="text-sm text-green-700">Pay in cash when your order arrives. No advance payment needed.</p>
                    </div>
                </div>
            </div>

            <div class="lg:col-span-2">
                <div class="bg-white rounded-xl shadow-sm p-6 lg:sticky lg:top-24">
                    <h2 class="text-lg font-bold text-gray-800 mb-4">Order Summary</h2>
                    @include('partials.free-delivery-progress', ['subtotal' => $subtotal, 'class' => 'mb-4', 'showLink' => true])

                    <div class="space-y-3 mb-4 max-h-48 lg:max-h-64 overflow-y-auto">
                        @foreach($cartItems as $item)
                            <div class="flex items-center space-x-3">
                                <div class="w-12 h-12 bg-gray-100 rounded-lg overflow-hidden flex-shrink-0 p-1">
                                    @if($item->product->image)
                                        <img src="{{ image_thumb($item->product->image, 200) }}" alt="" class="w-full h-full object-contain">
                                    @endif
                                </div>
                                <div class="flex-1 min-w-0">
                                    <p class="text-sm text-gray-700 truncate">{{ $item->product->name }}</p>
                                    @if($item->combination?->label)
                                        <p class="text-xs text-gray-400 truncate">{{ $item->combination->label }}</p>
                                    @endif
                                    <p class="text-xs text-gray-400">× {{ $item->quantity }}</p>
                                </div>
                                <span class="text-sm font-semibold text-gray-900 flex-shrink-0">৳{{ number_format($item->subtotal) }}</span>
                            </div>
                        @endforeach
                    </div>

                    <div class="border-t border-gray-100 pt-4 space-y-2 text-sm">
                        <div class="flex justify-between text-gray-600">
                            <span>Subtotal</span>
                            <span>৳{{ number_format($subtotal) }}</span>
                        </div>
                        @if(($discount - $pointsDiscount) > 0)
                            <div class="flex justify-between text-green-600">
                                <span>Discount ({{ $coupon ?? $promoCode }})</span>
                                <span>-৳{{ number_format($discount - $pointsDiscount) }}</span>
                            </div>
                        @endif
                        @if($pointsDiscount > 0)
                            <div class="flex justify-between text-green-600">
                                <span>Points Discount</span>
                                <span>-৳{{ number_format($pointsDiscount) }}</span>
                            </div>
                        @endif
                        <div class="flex justify-between text-gray-600">
                            <span x-text="usesZones ? (zone === 'outside_dhaka' ? 'Shipping (Outside Dhaka)' : (zone === 'dhaka' ? 'Shipping (Inside Dhaka)' : 'Shipping')) : 'Shipping'">Shipping</span>
                            <span x-text="usesZones && !zone ? 'Choose area' : (shipping > 0 ? cs + shipping.toLocaleString('en-US') : 'Free')">৳{{ number_format($shipping) }}</span>
                        </div>
                        <div class="flex justify-between text-orange-600" x-show="(current.charge||0) > 0" x-cloak>
                            <span x-text="(current.name || 'Payment') + ' Fee'"></span>
                            <span x-text="cs + parseFloat(current.charge||0).toFixed(2)"></span>
                        </div>
                        <div class="border-t border-gray-100 pt-2 flex justify-between font-bold text-gray-900 text-base">
                            <span>Total</span>
                            <span x-text="cs + total.toLocaleString('en-US', {minimumFractionDigits:0, maximumFractionDigits:0})">৳{{ number_format($base) }}</span>
                        </div>
                    </div>

                    {{-- Desktop only now — mobile gets a bar fixed to the bottom of the
                         screen instead (below), so a mobile shopper never has to scroll
                         back down to this card after filling in the form above it. --}}
                    <button type="submit"
                        class="hidden lg:flex w-full mt-6 bg-orange-500 text-white py-3 rounded-xl font-bold hover:bg-orange-600 active:bg-orange-700 transition items-center justify-center space-x-2">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <span>Place Order</span>
                    </button>

                    @include('partials.order-trust', [
                        'class' => 'mt-5',
                        'waText' => "Hi, I'd like to order:\n" . $cartItems->map(fn ($i) => '• ' . $i->product->name . ($i->combination?->label ? ' (' . $i->combination->label . ')' : '') . ' × ' . $i->quantity)->implode("\n") . "\nTotal: ৳" . number_format($base),
                    ])

                    <p class="text-xs text-gray-400 text-center mt-3">
                        By placing an order you agree to our Terms &amp; Conditions
                    </p>
                </div>
            </div>
        </div>

        {{-- Mobile sticky "Place Order" bar — teleported to <body> (same reason every
             other fixed-position overlay in this app is: an ancestor with a transform/
             backdrop-filter would otherwise become its containing block instead of the
             viewport) but still reads this <form>'s own Alpine scope (cs/total), since
             teleporting moves the DOM node, not the component's data binding. The button
             itself is associated by form="checkout-form" rather than nesting inside
             <form>, since after teleporting it's no longer a descendant of it in the DOM.
             Sits at bottom-20 — same clearance partials.storefront.bottom-nav's other
             floating siblings (Chat/Back-to-top) already use to stay above that bar. --}}
        <template x-teleport="body">
            <div class="lg:hidden fixed inset-x-0 bottom-20 z-40 px-3" data-focus-bar>
                <div class="max-w-md mx-auto bg-white/95 dark:bg-gray-900/95 backdrop-blur-xl backdrop-saturate-150 rounded-2xl shadow-2xl shadow-black/15 dark:shadow-black/40 ring-1 ring-black/5 dark:ring-white/10 pl-4 pr-2 py-2 flex items-center gap-3">
                    <div class="flex-1 min-w-0">
                        <p class="text-[11px] text-gray-400 dark:text-gray-500 leading-none">Total</p>
                        <p class="text-base font-extrabold text-gray-900 dark:text-white leading-tight truncate" x-text="cs + total.toLocaleString('en-US', {minimumFractionDigits:0, maximumFractionDigits:0})">{{ setting('currency_symbol', '৳') }}{{ number_format($base) }}</p>
                    </div>
                    <button type="submit" form="checkout-form"
                        class="flex-shrink-0 bg-orange-500 text-white pl-5 pr-4 py-3 rounded-xl font-bold hover:bg-orange-600 active:bg-orange-700 active:scale-95 transition-all shadow-lg shadow-orange-600/20 flex items-center gap-1.5">
                        <span>Place Order</span>
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/></svg>
                    </button>
                </div>
            </div>
        </template>
    </form>

    {{-- Mobile only: room at the bottom so the last card in the form (Order Summary)
         never sits hidden behind the fixed bar above, or behind the bottom nav below it. --}}
    <div class="lg:hidden h-24" aria-hidden="true"></div>
</div>

<script>
function fillAddress(address) {
    const setVal = (id, val) => { const el = document.getElementById(id); if (el) el.value = val || ''; };
    setVal('shipping_name', address.name);
    setVal('shipping_phone', address.phone);
    setVal('shipping_address', address.address_line1);
    setVal('shipping_city', address.city);
    setVal('shipping_state', address.state);
    setVal('shipping_zip', address.zip);
}
</script>

@php
    // Covers both the cart-checkout and buy-now paths — both land on this page,
    // whichever cart items resolveCheckoutItems() (CheckoutController) built.
    $trackedItems = $cartItems->map(fn ($item) => [
        'id'       => (string) $item->product_id,
        'name'     => $item->product->name,
        'price'    => (float) $item->unit_price,
        'quantity' => $item->quantity,
    ])->values();
    // Full GA4 items (brand, category, variant — same shape/ID as every other event)
    $cartItems->pluck('product')->filter()->each->loadMissing('brand', 'category');
    $gaItems = $cartItems->map(fn ($item) => tracking_item($item->product, [
        'price' => (float) $item->unit_price,
        'quantity' => (int) $item->quantity,
        'item_variant' => $item->combination?->label,
    ]))->values();
@endphp
<script>
(function () {
    var items = @json($trackedItems);
    var value = {{ (float) $subtotal }};
    var currency = {!! Js::from(setting('currency_code', 'BDT')) !!};

    if (typeof fbq === 'function') {
        // eventID matches the server-side Conversions API call CheckoutController@index
        // already fired for this same page load, so Meta merges the pair into one event.
        fbq('track', 'InitiateCheckout', {
            content_ids: items.map(function (i) { return i.id; }), content_type: 'product',
            num_items: items.reduce(function (n, i) { return n + i.quantity; }, 0),
            value: value, currency: currency,
        }, { eventID: {!! Js::from($fbInitiateCheckoutEventId) !!} });
    }
    // GA4 + GTM (GTM previously got {id, name} items, which GA4 tags can't read)
    window.mvTrack('begin_checkout', { value: value, items: @json($gaItems) });
})();
</script>
@endsection
