{{-- "Move to trash" dialog, for one order or many. Included once per page (order list, dashboard,
     order page) and opened with orderDelete({ ids, label, status, done }). --}}
@once
@if(auth()->user()->canRoute('admin.orders.destroy'))
<script>
    window.orderDelete = function (o) { window.dispatchEvent(new CustomEvent('order-delete', { detail: o })); };
    window.orderDeleteDialog = function (cfg) {
        return {
            open: false, busy: false, error: '', o: { ids: [] }, reason: '', other: '', stock: false,
            show(o) { this.o = o; this.reason = ''; this.other = ''; this.stock = false; this.error = ''; this.open = true; this.$nextTick(() => this.$refs.reason.focus()); },
            get many() { return this.o.ids.length > 1; },
            get sent() { return this.many || ['shipped', 'delivered'].includes(this.o.status); },
            get unsent() { return ['pending', 'processing'].includes(this.o.status); },
            async go() {
                if (this.busy) return;
                this.busy = true; this.error = '';
                try {
                    const r = await fetch(cfg.url, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                        body: JSON.stringify({ ids: this.o.ids, reason: this.reason === 'other' ? this.other : this.reason, return_stock: this.stock }),
                    });
                    const d = await r.json().catch(() => ({}));
                    if (!r.ok) throw new Error(d.message || 'Could not delete — please try again.');
                    this.open = false;
                    if (window.ordersListToast) ordersListToast(true, d.message);
                    const to = this.o.done || (location.pathname + location.search);
                    // long enough to read what was kept back
                    setTimeout(() => window.Turbo ? Turbo.visit(to, { action: this.o.done ? 'advance' : 'replace' }) : location.assign(to), d.skipped && d.skipped.length ? 3500 : 700);
                } catch (e) { this.error = e.message; } finally { this.busy = false; }
            },
        };
    };
</script>
<div x-data="orderDeleteDialog(@js(['url' => route('admin.orders.bulk-delete')]))" @order-delete.window="show($event.detail)" @keydown.escape.window="open = false">
    <div x-show="open" x-cloak x-transition.opacity class="fixed inset-0 z-[9990] flex items-end sm:items-center justify-center p-4 bg-gray-900/50" @click.self="open = false" role="dialog" aria-modal="true" aria-labelledby="od-title">
        <form class="a-card w-full max-w-md p-5 sm:p-6" @submit.prevent="go()">
            <div class="flex items-start gap-3">
                <span class="w-10 h-10 rounded-xl flex items-center justify-center flex-shrink-0" style="background: var(--a-bad-bg); color: var(--a-bad)">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                </span>
                <div class="min-w-0">
                    <h2 id="od-title" class="font-bold text-gray-900" x-text="many ? 'Delete ' + o.ids.length + ' orders?' : 'Delete order ' + (o.label || '') + '?'"></h2>
                    <p class="text-sm text-gray-600 mt-1">It leaves the order list, reports and customer history, and goes to Deleted Orders. You can restore it from there.</p>
                </div>
            </div>
            <label class="block mt-4 text-sm font-medium text-gray-700">Reason
                <select x-model="reason" x-ref="reason" class="mt-1 w-full border border-gray-200 rounded-xl px-3 py-2 text-sm">
                    <option value="">No reason</option>
                    @foreach(['Test order', 'Duplicate order', 'Fake order', 'Customer asked to remove it', 'Entered by mistake'] as $r)<option>{{ $r }}</option>@endforeach
                    <option value="other">Something else…</option>
                </select>
            </label>
            <input x-show="reason === 'other'" x-cloak x-model="other" maxlength="255" placeholder="Write the reason" aria-label="Reason" class="mt-2 w-full border border-gray-200 rounded-xl px-3 py-2 text-sm">
            <p class="text-xs text-gray-600 mt-3" x-show="many || unsent" x-text="many ? 'Pending and confirmed orders give their stock back automatically.' : 'Its stock goes back automatically.'"></p>
            <label class="flex items-start gap-2 mt-3 text-sm text-gray-700" x-show="sent">
                <input type="checkbox" x-model="stock" class="rounded mt-0.5 text-orange-600">
                <span x-text="many ? 'Also put back the stock of shipped and delivered orders' : 'Also put its products back in stock (they were already sent)'"></span>
            </label>
            <p x-show="error" x-cloak x-text="error" role="alert" class="mt-3 text-sm font-medium" style="color: var(--a-bad)"></p>
            <div class="flex justify-end gap-2 mt-5">
                <button type="button" class="a-btn" @click="open = false">Keep</button>
                <button type="submit" class="a-btn is-danger" :disabled="busy" x-text="busy ? 'Deleting…' : 'Move to trash'">Move to trash</button>
            </div>
        </form>
    </div>
</div>
@endif
@endonce
