{{-- "Get order updates on this phone". Shows itself only when it can really work: switched on in
     Settings, keys present, signed in, HTTPS, and a browser that supports it. --}}
@if(auth()->check() && \App\Services\Notifications\CustomerPush::ready())
<div x-data="mvPush()" x-show="state !== 'hidden'" x-cloak class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-800 p-4 text-left {{ $class ?? '' }}">
    <div class="flex items-start gap-3">
        <span class="text-2xl leading-none" aria-hidden="true">🔔</span>
        <div class="flex-1 min-w-0">
            <p class="text-sm font-semibold text-gray-900 dark:text-gray-100" x-text="state === 'on' ? 'Order updates are on for this device' : 'Get order updates on this device'"></p>
            <p class="text-xs text-gray-600 dark:text-gray-400 mt-0.5" x-text="text"></p>
            <button type="button" x-show="state === 'off'" @click="turnOn()" :disabled="busy"
                class="mt-3 inline-flex items-center justify-center min-h-[40px] px-4 rounded-xl bg-orange-600 hover:bg-orange-700 disabled:opacity-60 text-white text-sm font-semibold transition"
                x-text="busy ? 'Turning on…' : 'Turn on notifications'"></button>
            <button type="button" x-show="state === 'on'" @click="turnOff()" :disabled="busy"
                class="mt-2 text-xs font-medium text-gray-600 dark:text-gray-400 underline min-h-[32px]">Turn off</button>
        </div>
    </div>
</div>
<script>
window.mvPush = window.mvPush || function () {
    const cfg = {
        key: @json((string) config('admin_alerts.vapid.public_key')), user: @json((string) auth()->id()),
        sw: @json(route('push.sw', [], false)), on: @json(route('push.subscribe', [], false)), off: @json(route('push.unsubscribe', [], false)),
    };
    const OWNER = 'mv_push_user';
    const remember = (v) => { try { v ? localStorage.setItem(OWNER, v) : localStorage.removeItem(OWNER); } catch (e) {} };
    const owner = () => { try { return localStorage.getItem(OWNER); } catch (e) { return null; } };
    const bytes = (b64) => Uint8Array.from(atob((b64 + '='.repeat((4 - b64.length % 4) % 4)).replace(/-/g, '+').replace(/_/g, '/')), (c) => c.charCodeAt(0));
    const post = async (url, body) => {
        const r = await fetch(url, {
            method: 'POST', credentials: 'same-origin', body: JSON.stringify(body),
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
        });
        const data = await r.json().catch(() => ({}));
        if (!r.ok || !data.ok) throw new Error(data.message || 'Please reload the page and try again.');
    };
    const worker = async () => {
        const reg = await navigator.serviceWorker.register(cfg.sw, { scope: '/push/' });
        for (let i = 0; !reg.active && i < 100; i++) await new Promise((r) => setTimeout(r, 100));
        if (!reg.active) throw new Error('Your browser did not start notifications. Please try again.');
        return reg;
    };

    return {
        state: 'hidden', busy: false,
        text: 'We will tell you when your order is confirmed, sent and delivered.',

        async init() {
            try {
                if (!window.isSecureContext) return;
                const iphone = /iPhone|iPad/.test(navigator.userAgent) && !navigator.standalone;
                if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
                    if (iphone) { this.state = 'info'; this.text = 'On iPhone: tap Share, then "Add to Home Screen", open the shop from there and turn notifications on.'; }
                    return;
                }
                if (Notification.permission === 'denied') {
                    this.state = 'info'; this.text = 'Notifications are blocked for this site in your browser settings.';
                    return;
                }
                const reg = await navigator.serviceWorker.getRegistration('/push/');
                const sub = reg ? await reg.pushManager.getSubscription() : null;
                // somebody else signed in on this device: stop sending them the previous person's orders
                if (sub && owner() !== cfg.user) { await sub.unsubscribe(); remember(null); }
                this.state = sub && owner() === cfg.user ? 'on' : 'off';
            } catch (e) { this.state = 'hidden'; }
        },

        async turnOn() {
            this.busy = true;
            let sub = null;
            try {
                if (await Notification.requestPermission() !== 'granted') throw new Error('Please choose "Allow" when your browser asks.');
                const reg = await worker();
                sub = await reg.pushManager.getSubscription();
                if (sub) { await sub.unsubscribe(); } // may belong to old server keys
                sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: bytes(cfg.key) });
                await post(cfg.on, sub.toJSON());
                remember(cfg.user);
                this.state = 'on'; this.text = 'You will get a message here when something changes with your order.';
            } catch (e) {
                if (sub) sub.unsubscribe().catch(() => {});
                this.text = e.message || 'Something went wrong. Please try again.';
            }
            this.busy = false;
        },

        async turnOff() {
            this.busy = true;
            try {
                const reg = await navigator.serviceWorker.getRegistration('/push/');
                const sub = reg ? await reg.pushManager.getSubscription() : null;
                if (sub) { await post(cfg.off, { endpoint: sub.endpoint }).catch(() => {}); await sub.unsubscribe(); }
                remember(null);
                this.state = 'off'; this.text = 'Turned off. You can turn them on again at any time.';
            } catch (e) { this.text = 'Something went wrong. Please try again.'; }
            this.busy = false;
        },
    };
};
</script>
@endif
