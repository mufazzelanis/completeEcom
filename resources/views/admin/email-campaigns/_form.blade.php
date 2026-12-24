{{-- The campaign designer, shared by create and edit. Expects $campaign (unsaved on create),
     $templates (EmailDesign::templates()) and $counts (recipients per group).
     Left: details · blocks · recipients. Right (sticky): live preview (desktop / phone / inbox),
     spam warnings, test send and the deliverability check. The design posts as one JSON field;
     the server (EmailDesign) turns it into the email HTML, so the preview is the real email. --}}
@php
    $tz = setting('timezone', 'Asia/Dhaka');
    $legacy = !$campaign->design && $campaign->content ? [['type' => 'html', 'html' => $campaign->content]] : null;
    $blocks = old('design') ? json_decode(old('design'), true) : ($campaign->design ?: $legacy ?: []);
    $cfg = [
        'blocks' => $blocks ?: [],
        'fields' => [
            'name' => old('name', $campaign->name), 'subject' => old('subject', $campaign->subject), 'preheader' => old('preheader', $campaign->preheader),
            'from_name' => old('from_name', $campaign->from_name), 'from_email' => old('from_email', $campaign->from_email), 'reply_to' => old('reply_to', $campaign->reply_to),
            'recipient_type' => old('recipient_type', $campaign->recipient_type ?: 'customers'), 'custom_emails' => old('custom_emails', $campaign->custom_emails),
            'speed' => old('speed', $campaign->speedKey()),
            'scheduled_at' => old('scheduled_at', $campaign->scheduled_at?->copy()->timezone($tz)->format('Y-m-d\TH:i')),
        ],
        'counts' => $counts,
        'campaignAccount' => \App\Services\EmailCampaigns\CampaignMailer::enabled(),
        'templates' => collect($templates)->map(fn ($t, $k) => ['key' => $k, 'name' => $t['name'], 'subject' => $t['subject'], 'preheader' => $t['preheader'], 'blocks' => \App\Services\EmailCampaigns\EmailDesign::normalize($t['blocks'])])->values(),
        'shopUrl' => url('/shop'),
        'myEmail' => auth()->user()->email,
        'whatsappReady' => (bool) whatsapp_chat_url(),
        'urls' => [
            'preview' => route('admin.email-campaigns.preview'), 'test' => route('admin.email-campaigns.test'),
            'upload' => route('admin.email-campaigns.upload-image'), 'products' => route('admin.blog.product-search'),
            'deliverability' => route('admin.email-campaigns.deliverability'),
        ],
    ];
    $field = 'w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 px-3.5 py-2.5 text-sm text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-indigo-500';
    $small = 'w-full rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 px-3 py-2 text-sm text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-indigo-500';
    $label = 'block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1';
@endphp
<script>
window.campaignDesigner = function (cfg) {
    const uid = () => Math.random().toString(36).slice(2, 9);
    const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
    const defaults = {
        heading: { text: 'Your headline', size: 'lg', align: 'left' },
        text: { text: 'Write your message here. Use **bold** for emphasis and [link text](https://…) for a link.', align: 'left' },
        image: { src: '', alt: '', link: '', rounded: true },
        button: { label: 'Shop now', url: cfg.shopUrl, color: '', align: 'center', full: false },
        whatsapp: { label: 'Chat with us on WhatsApp', message: 'Hi, I saw your email and want to know more.', number: '', note: 'We usually reply within minutes', align: 'center' },
        products: { ids: [], columns: 2, button: 'Buy now' },
        coupon: { code: 'SAVE10', title: 'Your discount code', note: 'Use it at checkout' },
        divider: {}, spacer: { height: 20 }, html: { html: '<p>Your custom HTML</p>' },
    };
    let timer = null, delivTimer = null, seq = 0;
    return {
        blocks: (cfg.blocks || []).map(b => ({ ...defaults[b.type], ...b, _id: uid(), _open: false })),
        f: cfg.fields, counts: cfg.counts, templates: cfg.templates, whatsappReady: cfg.whatsappReady, campaignAccount: !!cfg.campaignAccount,
        device: 'desktop', html: '', subjectSeen: '', warnings: [], loading: false, previewError: '',
        products: {}, search: { q: '', results: [], block: null, loading: false },
        test: { emails: cfg.myEmail || '', sending: false, msg: '', ok: true },
        deliv: { score: null, checks: [], loading: false },
        palette: false, insertAt: null, showTemplates: (cfg.blocks || []).length === 0, uploading: null, dirty: false,
        types: [
            { t: 'heading', l: 'Heading', i: 'M4 6h16M4 12h10' }, { t: 'text', l: 'Text', i: 'M4 6h16M4 10h16M4 14h12M4 18h8' },
            { t: 'image', l: 'Image / banner', i: 'M4 16l4.6-4.6a2 2 0 012.8 0L16 16m-2-2l1.6-1.6a2 2 0 012.8 0L20 14M14 8h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z' },
            { t: 'button', l: 'Button', i: 'M4 8h16v8H4zM9 12h6' }, { t: 'whatsapp', l: 'WhatsApp button', i: 'M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z' },
            { t: 'products', l: 'Products', i: 'M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z' }, { t: 'coupon', l: 'Coupon code', i: 'M7 7h.01M7 3h5a2 2 0 011.4.6l7 7a2 2 0 010 2.8l-7 7a2 2 0 01-2.8 0l-7-7A2 2 0 013 12V7a4 4 0 014-4z' },
            { t: 'divider', l: 'Divider', i: 'M4 12h16' }, { t: 'spacer', l: 'Space', i: 'M8 7l4-4 4 4M8 17l4 4 4-4' }, { t: 'html', l: 'Custom HTML', i: 'M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4' },
        ],
        init() {
            this.loadProducts(this.blocks.flatMap(b => b.type === 'products' ? b.ids : []));
            this.$watch('blocks', () => { this.dirty = true; this.queue(); });
            this.$watch('f.subject', () => this.queue());
            this.$watch('f.preheader', () => this.queue());
            this.$watch('f.from_email', () => { clearTimeout(delivTimer); delivTimer = setTimeout(() => this.checkDeliv(), 700); });
            this.refresh();
            this.checkDeliv();
            const leave = (e) => { if (this.dirty && !this.$root.dataset.saving && !confirm('Leave without saving this campaign?')) e.preventDefault(); };
            document.addEventListener('turbo:before-visit', leave);
            document.addEventListener('turbo:before-render', () => document.removeEventListener('turbo:before-visit', leave), { once: true });
        },
        get designJson() { return JSON.stringify(this.blocks.map(({ _id, _open, ...b }) => b)); },
        typeLabel(t) { return (this.types.find(x => x.t === t) || {}).l || t; },
        typeIcon(t) { return (this.types.find(x => x.t === t) || {}).i || ''; },
        summary(b) {
            const cut = s => (s || '').replace(/\*\*|\[|\]\([^)]*\)/g, '').slice(0, 60);
            const f = { heading: () => cut(b.text), text: () => cut(b.text), image: () => b.src ? 'Image set' : 'No image yet', button: () => b.label, whatsapp: () => b.label,
                products: () => ((b.ids || []).length || 'No') + ' product(s)', coupon: () => b.code, spacer: () => (b.height || 20) + 'px', html: () => 'HTML' }[b.type];
            return f ? (f() || '') : '';
        },
        add(type) {
            const b = { type, ...JSON.parse(JSON.stringify(defaults[type])), _id: uid(), _open: true };
            const at = this.insertAt === null ? this.blocks.length : this.insertAt + 1;
            this.blocks.forEach(x => x._open = false);
            this.blocks.splice(at, 0, b);
            this.palette = false; this.insertAt = null; this.showTemplates = false;
        },
        openPalette(at = null) { this.insertAt = at; this.palette = true; },
        move(i, d) { const j = i + d; if (j < 0 || j >= this.blocks.length) return; const [b] = this.blocks.splice(i, 1); this.blocks.splice(j, 0, b); },
        copy(i) { const b = JSON.parse(JSON.stringify(this.blocks[i])); b._id = uid(); this.blocks.splice(i + 1, 0, b); },
        remove(i) { if (confirm('Remove this block?')) this.blocks.splice(i, 1); },
        toggle(b) { const open = !b._open; this.blocks.forEach(x => x._open = false); b._open = open; },
        useTemplate(t) {
            if (this.blocks.length && !confirm('Replace the current design with "' + t.name + '"?')) return;
            this.blocks = t.blocks.map(b => ({ ...defaults[b.type], ...JSON.parse(JSON.stringify(b)), _id: uid(), _open: false }));
            if (!this.f.subject) this.f.subject = t.subject;
            if (!this.f.preheader) this.f.preheader = t.preheader;
            this.showTemplates = false;
            const p = this.blocks.find(b => b.type === 'products');
            if (p) { p._open = true; }
        },
        queue() { clearTimeout(timer); timer = setTimeout(() => this.refresh(), 550); },
        payload() {
            return { design: this.designJson, subject: this.f.subject, preheader: this.f.preheader, from_name: this.f.from_name, from_email: this.f.from_email, reply_to: this.f.reply_to };
        },
        async post(url, body) {
            const r = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() }, body: JSON.stringify(body) });
            const data = await r.json().catch(() => ({}));
            return { ok: r.ok, data };
        },
        async refresh() {
            const mine = ++seq;
            this.loading = true;
            try {
                const { ok, data } = await this.post(cfg.urls.preview, this.payload());
                if (mine !== seq) return;
                if (!ok) { this.previewError = data.message || 'Preview failed.'; return; }
                this.previewError = '';
                this.html = (data.html || '').replace('<head>', '<head><base target="_blank">');
                this.subjectSeen = data.subject; this.warnings = data.warnings || [];
            } catch (e) { this.previewError = 'Preview failed — check your connection.'; }
            finally { if (mine === seq) this.loading = false; }
        },
        async sendTest() {
            this.test.sending = true; this.test.msg = '';
            try {
                const { ok, data } = await this.post(cfg.urls.test, { ...this.payload(), test_emails: this.test.emails });
                this.test.ok = ok && data.ok !== false; this.test.msg = data.message || (ok ? 'Sent.' : 'Could not send.');
            } catch (e) { this.test.ok = false; this.test.msg = 'Could not send — check your connection.'; }
            this.test.sending = false;
        },
        async checkDeliv(fresh = false) {
            this.deliv.loading = true;
            try {
                const r = await fetch(cfg.urls.deliverability + '?from=' + encodeURIComponent(this.f.from_email || '') + (fresh ? '&fresh=1' : ''), { headers: { Accept: 'application/json' } });
                const d = await r.json(); this.deliv.score = d.score; this.deliv.checks = d.checks;
            } catch (e) { }
            this.deliv.loading = false;
        },
        async upload(b, ev) {
            const file = ev.target.files[0]; if (!file) return;
            this.uploading = b._id;
            const fd = new FormData(); fd.append('image', file);
            try {
                const r = await fetch(cfg.urls.upload, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() }, body: fd });
                const d = await r.json();
                if (r.ok) { b.src = d.url; if (!b.alt) b.alt = file.name.replace(/\.[^.]+$/, '').replace(/[-_]+/g, ' '); }
                else alert(d.message || 'Upload failed (JPG/PNG/WebP/GIF up to 4 MB).');
            } catch (e) { alert('Upload failed.'); }
            this.uploading = null; ev.target.value = '';
        },
        async loadProducts(ids) {
            ids = [...new Set(ids)].filter(id => !this.products[id]);
            if (!ids.length) return;
            const r = await fetch(cfg.urls.products + '?ids=' + ids.join(','), { headers: { Accept: 'application/json' } });
            (await r.json()).forEach(p => this.products[p.id] = p);
        },
        async findProducts(b) {
            this.search.block = b._id; this.search.loading = true;
            const r = await fetch(cfg.urls.products + '?q=' + encodeURIComponent(this.search.q), { headers: { Accept: 'application/json' } });
            this.search.results = await r.json();
            this.search.results.forEach(p => this.products[p.id] = p);
            this.search.loading = false;
        },
        pick(b, p) { if (!b.ids.includes(p.id) && b.ids.length < 12) b.ids.push(p.id); },
        unpick(b, id) { b.ids = b.ids.filter(x => x !== id); },
        moveProduct(b, i, d) { const j = i + d; if (j < 0 || j >= b.ids.length) return; const ids = [...b.ids]; [ids[i], ids[j]] = [ids[j], ids[i]]; b.ids = ids; },
        get customCount() {
            const list = (this.f.custom_emails || '').toLowerCase().split(/[\s,;]+/).filter(e => /^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(e));
            return new Set(list).size;
        },
        get recipientCount() { return this.f.recipient_type === 'custom' ? this.customCount : (this.counts[this.f.recipient_type] ?? 0); },
        get perHour() { const k = String(this.f.speed || 'h40'); const n = parseInt(k.slice(1), 10) || 40; return k[0] === 'h' ? n : n * 60; },
        get sendTime() { const m = Math.max(1, Math.ceil(this.recipientCount / this.perHour * 60)); return m >= 60 ? Math.floor(m / 60) + ' h' + (m % 60 ? ' ' + (m % 60) + ' min' : '') : m + ' min'; },
        insertToken(b, key, token) { b[key] = (b[key] || '') + token; },
        scoreColor() { const s = this.deliv.score ?? 0; return s >= 80 ? 'text-emerald-600' : s >= 50 ? 'text-amber-500' : 'text-red-500'; },
    };
};
</script>

<div x-data="campaignDesigner(@js($cfg))" class="grid grid-cols-1 xl:grid-cols-[minmax(0,1fr)_minmax(0,440px)] 2xl:grid-cols-[minmax(0,1fr)_520px] gap-5 items-start"
     @beforeunload.window="if (dirty && !$root.dataset.saving) { $event.preventDefault(); $event.returnValue = ''; }">
    <div class="space-y-5 min-w-0">
        @if($errors->any())
            <div class="rounded-2xl bg-red-50 dark:bg-red-500/10 ring-1 ring-red-200 dark:ring-red-500/30 p-4 text-sm text-red-700 dark:text-red-300">
                <p class="font-semibold mb-1">Please fix:</p>
                <ul class="list-disc pl-5 space-y-0.5">@foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach</ul>
            </div>
        @endif

        {{-- 1. Details --}}
        <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm p-5 sm:p-6 space-y-4">
            <div class="flex items-center gap-3">
                <span class="w-7 h-7 rounded-full bg-indigo-600 text-white text-xs font-bold flex items-center justify-center">1</span>
                <h2 class="font-semibold text-gray-800 dark:text-gray-100">Campaign details</h2>
            </div>
            <div>
                <label class="{{ $label }}">Campaign name <span class="text-red-500">*</span> <span class="font-normal text-gray-400">— only you see this</span></label>
                <input type="text" name="name" x-model="f.name" required maxlength="255" placeholder="e.g. Winter skincare offer — Dec" class="{{ $field }}">
            </div>
            <div>
                <div class="flex items-baseline justify-between">
                    <label class="{{ $label }}">Subject line <span class="text-red-500">*</span></label>
                    <span class="text-[11px]" :class="(f.subject || '').length > 70 ? 'text-amber-600' : 'text-gray-400'" x-text="(f.subject || '').length + ' / ~50 best'"></span>
                </div>
                <input type="text" name="subject" x-model="f.subject" required maxlength="255" placeholder="What people see in their inbox — try @{{first_name}}" class="{{ $field }}">
                <p class="text-[11px] text-gray-400 mt-1">Tip: add <button type="button" class="font-mono text-indigo-600 hover:underline" @click="f.subject = (f.subject || '') + ' @{{first_name}}'">@{{first_name}}</button> — every person sees their own name.</p>
            </div>
            <div>
                <label class="{{ $label }}">Preheader <span class="font-normal text-gray-400">— the grey line after the subject in the inbox</span></label>
                <input type="text" name="preheader" x-model="f.preheader" maxlength="255" placeholder="e.g. 20% off today only — free delivery inside Dhaka" class="{{ $field }}">
            </div>
        </section>

        {{-- 2. Design --}}
        <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm p-5 sm:p-6 space-y-4">
            <div class="flex items-center gap-3">
                <span class="w-7 h-7 rounded-full bg-indigo-600 text-white text-xs font-bold flex items-center justify-center">2</span>
                <h2 class="font-semibold text-gray-800 dark:text-gray-100">Design the email</h2>
                <button type="button" @click="showTemplates = !showTemplates" class="ml-auto text-xs font-semibold text-indigo-600 hover:underline">Templates</button>
            </div>
            <input type="hidden" name="design" :value="designJson">

            {{-- templates --}}
            <div x-show="showTemplates" x-cloak class="grid sm:grid-cols-2 gap-3">
                <template x-for="t in templates" :key="t.key">
                    <button type="button" @click="useTemplate(t)" class="text-left rounded-xl ring-1 ring-gray-200 dark:ring-gray-700 hover:ring-indigo-500 hover:bg-indigo-50/50 dark:hover:bg-indigo-500/10 p-4 transition">
                        <span class="block text-sm font-semibold text-gray-800 dark:text-gray-100" x-text="t.name"></span>
                        <span class="block text-xs text-gray-500 mt-0.5 truncate" x-text="t.subject || 'Start from scratch'"></span>
                        <span class="block text-[11px] text-gray-400 mt-1" x-text="t.blocks.length + ' blocks'"></span>
                    </button>
                </template>
            </div>

            {{-- blocks --}}
            <div class="space-y-2">
                <template x-for="(b, i) in blocks" :key="b._id">
                    <div class="rounded-xl ring-1 transition" :class="b._open ? 'ring-indigo-400 bg-indigo-50/30 dark:bg-indigo-500/5' : 'ring-gray-200 dark:ring-gray-700'">
                        <div class="flex items-center gap-2 px-3 py-2.5 cursor-pointer select-none" @click="toggle(b)">
                            <span class="w-8 h-8 shrink-0 rounded-lg flex items-center justify-center" :class="b.type === 'whatsapp' ? 'bg-green-100 text-green-700 dark:bg-green-500/15 dark:text-green-300' : 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300'">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" :d="typeIcon(b.type)"/></svg>
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm font-semibold text-gray-800 dark:text-gray-100" x-text="typeLabel(b.type)"></span>
                                <span class="block text-xs text-gray-500 truncate" x-text="summary(b)"></span>
                            </span>
                            <span class="flex items-center gap-0.5" @click.stop>
                                <button type="button" @click="move(i, -1)" :disabled="i === 0" class="p-1.5 rounded-lg text-gray-400 hover:text-gray-700 hover:bg-gray-100 dark:hover:bg-gray-800 disabled:opacity-30" title="Move up"><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 15l7-7 7 7"/></svg></button>
                                <button type="button" @click="move(i, 1)" :disabled="i === blocks.length - 1" class="p-1.5 rounded-lg text-gray-400 hover:text-gray-700 hover:bg-gray-100 dark:hover:bg-gray-800 disabled:opacity-30" title="Move down"><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg></button>
                                <button type="button" @click="copy(i)" class="p-1.5 rounded-lg text-gray-400 hover:text-gray-700 hover:bg-gray-100 dark:hover:bg-gray-800" title="Duplicate"><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg></button>
                                <button type="button" @click="remove(i)" class="p-1.5 rounded-lg text-gray-400 hover:text-red-600 hover:bg-red-50 dark:hover:bg-red-500/10" title="Remove"><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.9 12.1A2 2 0 0116.1 21H7.9a2 2 0 01-2-1.9L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg></button>
                            </span>
                        </div>

                        <div x-show="b._open" x-cloak class="px-3 pb-4 pt-1 space-y-3 border-t border-gray-100 dark:border-gray-800">
                            {{-- heading --}}
                            <template x-if="b.type === 'heading'">
                                <div class="space-y-3 pt-2">
                                    <input type="text" x-model="b.text" maxlength="300" class="{{ $small }}" placeholder="Headline">
                                    <div class="flex flex-wrap gap-2">
                                        <select x-model="b.size" class="{{ $small }} !w-auto"><option value="xl">Big</option><option value="lg">Medium</option><option value="md">Small</option></select>
                                        <select x-model="b.align" class="{{ $small }} !w-auto"><option value="left">Left</option><option value="center">Center</option><option value="right">Right</option></select>
                                        <button type="button" @click="insertToken(b, 'text', ' @{{first_name}}')" class="text-xs font-mono text-indigo-600 hover:underline">+ @{{first_name}}</button>
                                    </div>
                                </div>
                            </template>
                            {{-- text --}}
                            <template x-if="b.type === 'text'">
                                <div class="space-y-2 pt-2">
                                    <textarea x-model="b.text" rows="6" maxlength="6000" class="{{ $small }} leading-relaxed"></textarea>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <select x-model="b.align" class="{{ $small }} !w-auto"><option value="left">Left</option><option value="center">Center</option><option value="right">Right</option></select>
                                        <button type="button" @click="insertToken(b, 'text', '@{{first_name}}')" class="text-xs font-mono text-indigo-600 hover:underline">+ @{{first_name}}</button>
                                        <span class="text-[11px] text-gray-400"><b>**bold**</b> · <span class="font-mono">[text](https://link)</span> · blank line = new paragraph</span>
                                    </div>
                                </div>
                            </template>
                            {{-- image --}}
                            <template x-if="b.type === 'image'">
                                <div class="space-y-3 pt-2">
                                    <template x-if="b.src"><img :src="b.src" alt="" class="w-full max-h-48 object-contain rounded-lg bg-gray-50 dark:bg-gray-800"></template>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <label class="inline-flex items-center gap-2 px-3 py-2 rounded-lg bg-indigo-600 text-white text-xs font-semibold cursor-pointer hover:bg-indigo-700">
                                            <span x-text="uploading === b._id ? 'Uploading…' : (b.src ? 'Change image' : 'Upload image')"></span>
                                            <input type="file" accept="image/*" class="hidden" @change="upload(b, $event)">
                                        </label>
                                        <span class="text-[11px] text-gray-400">Best: 1200 px wide, under 500 KB</span>
                                    </div>
                                    <div><label class="{{ $label }}">…or image URL</label><input type="url" x-model="b.src" class="{{ $small }}" placeholder="https://…"></div>
                                    <div class="grid sm:grid-cols-2 gap-2">
                                        <div><label class="{{ $label }}">Link when tapped</label><input type="url" x-model="b.link" class="{{ $small }}" placeholder="https://… (optional)"></div>
                                        <div><label class="{{ $label }}">Description (alt text)</label><input type="text" x-model="b.alt" class="{{ $small }}" placeholder="Shown if images are off"></div>
                                    </div>
                                    <label class="inline-flex items-center gap-2 text-xs text-gray-600 dark:text-gray-300"><input type="checkbox" x-model="b.rounded" class="rounded"> Rounded corners</label>
                                </div>
                            </template>
                            {{-- button --}}
                            <template x-if="b.type === 'button'">
                                <div class="space-y-3 pt-2">
                                    <div class="grid sm:grid-cols-2 gap-2">
                                        <div><label class="{{ $label }}">Button text</label><input type="text" x-model="b.label" maxlength="80" class="{{ $small }}"></div>
                                        <div><label class="{{ $label }}">Link</label><input type="url" x-model="b.url" class="{{ $small }}" placeholder="https://…"></div>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-3">
                                        <select x-model="b.align" class="{{ $small }} !w-auto"><option value="left">Left</option><option value="center">Center</option><option value="right">Right</option></select>
                                        <label class="inline-flex items-center gap-2 text-xs text-gray-600 dark:text-gray-300"><input type="color" :value="b.color || '#4f46e5'" @input="b.color = $event.target.value" class="w-8 h-8 rounded border-0 bg-transparent"> Colour</label>
                                        <button type="button" x-show="b.color" @click="b.color = ''" class="text-xs text-gray-500 hover:underline">use brand colour</button>
                                        <label class="inline-flex items-center gap-2 text-xs text-gray-600 dark:text-gray-300"><input type="checkbox" x-model="b.full" class="rounded"> Full width</label>
                                    </div>
                                </div>
                            </template>
                            {{-- whatsapp --}}
                            <template x-if="b.type === 'whatsapp'">
                                <div class="space-y-3 pt-2">
                                    <p x-show="!whatsappReady && !b.number" class="text-xs rounded-lg bg-amber-50 dark:bg-amber-500/10 text-amber-800 dark:text-amber-200 p-2.5">No shop WhatsApp number found — add it in <a href="{{ route('admin.settings.show', 'social') }}" class="underline font-semibold">Settings → Social (WhatsApp)</a>, or type one below.</p>
                                    <div class="grid sm:grid-cols-2 gap-2">
                                        <div><label class="{{ $label }}">Button text</label><input type="text" x-model="b.label" maxlength="80" class="{{ $small }}"></div>
                                        <div><label class="{{ $label }}">WhatsApp number <span class="font-normal text-gray-400">— empty = shop's number</span></label><input type="tel" x-model="b.number" class="{{ $small }}" placeholder="01XXXXXXXXX or 8801XXXXXXXXX"></div>
                                    </div>
                                    <div><label class="{{ $label }}">Message already typed for the customer</label><textarea x-model="b.message" rows="2" maxlength="500" class="{{ $small }}" placeholder="Hi, I saw your email offer…"></textarea>
                                        <p class="text-[11px] text-gray-400 mt-1">Opens WhatsApp (app on phones, WhatsApp Web on computers) with this text ready — they just press send. Clicks are counted on the report.</p></div>
                                    <div class="grid sm:grid-cols-2 gap-2">
                                        <div><label class="{{ $label }}">Small note under it</label><input type="text" x-model="b.note" maxlength="200" class="{{ $small }}" placeholder="optional"></div>
                                        <div><label class="{{ $label }}">Position</label><select x-model="b.align" class="{{ $small }}"><option value="left">Left</option><option value="center">Center</option><option value="right">Right</option></select></div>
                                    </div>
                                </div>
                            </template>
                            {{-- products --}}
                            <template x-if="b.type === 'products'">
                                <div class="space-y-3 pt-2">
                                    <div class="space-y-1.5">
                                        <template x-for="(id, pi) in b.ids" :key="id">
                                            <div class="flex items-center gap-2 rounded-lg bg-white dark:bg-gray-800 ring-1 ring-gray-200 dark:ring-gray-700 p-1.5">
                                                <img :src="products[id]?.image || ''" alt="" class="w-9 h-9 rounded object-cover bg-gray-100 dark:bg-gray-700">
                                                <span class="flex-1 min-w-0"><span class="block text-xs font-semibold text-gray-800 dark:text-gray-100 truncate" x-text="products[id]?.name || ('#' + id)"></span>
                                                    <span class="block text-[11px] text-gray-500" x-text="products[id] ? '৳' + Number(products[id].price).toLocaleString() + (products[id].stock > 0 ? '' : ' · out of stock') : ''"></span></span>
                                                <button type="button" @click="moveProduct(b, pi, -1)" class="p-1 text-gray-400 hover:text-gray-700">↑</button>
                                                <button type="button" @click="moveProduct(b, pi, 1)" class="p-1 text-gray-400 hover:text-gray-700">↓</button>
                                                <button type="button" @click="unpick(b, id)" class="p-1 text-gray-400 hover:text-red-600">✕</button>
                                            </div>
                                        </template>
                                        <p x-show="!b.ids.length" class="text-xs text-gray-500">No products yet — search below and tap to add (up to 12).</p>
                                    </div>
                                    <div class="flex gap-2">
                                        <input type="search" x-model="search.q" @keydown.enter.prevent="findProducts(b)" @focus="search.block !== b._id && findProducts(b)" class="{{ $small }}" placeholder="Search products by name or SKU…">
                                        <button type="button" @click="findProducts(b)" class="px-3 rounded-lg bg-gray-900 dark:bg-white text-white dark:text-gray-900 text-xs font-semibold">Search</button>
                                    </div>
                                    <div x-show="search.block === b._id && search.results.length" class="max-h-56 overflow-y-auto grid grid-cols-1 sm:grid-cols-2 gap-1.5">
                                        <template x-for="p in search.results" :key="p.id">
                                            <button type="button" @click="pick(b, p)" class="flex items-center gap-2 text-left rounded-lg p-1.5 ring-1 transition" :class="b.ids.includes(p.id) ? 'ring-indigo-400 bg-indigo-50 dark:bg-indigo-500/10' : 'ring-gray-200 dark:ring-gray-700 hover:ring-indigo-300'">
                                                <img :src="p.image || ''" alt="" class="w-9 h-9 rounded object-cover bg-gray-100 dark:bg-gray-700">
                                                <span class="min-w-0"><span class="block text-xs font-medium text-gray-800 dark:text-gray-100 truncate" x-text="p.name"></span><span class="block text-[11px] text-gray-500" x-text="'৳' + Number(p.price).toLocaleString()"></span></span>
                                            </button>
                                        </template>
                                    </div>
                                    <div class="grid sm:grid-cols-2 gap-2">
                                        <div><label class="{{ $label }}">Layout</label><select x-model.number="b.columns" class="{{ $small }}"><option :value="2">2 per row (1 on phones)</option><option :value="1">1 per row, large</option></select></div>
                                        <div><label class="{{ $label }}">Button text</label><input type="text" x-model="b.button" maxlength="40" class="{{ $small }}"></div>
                                    </div>
                                </div>
                            </template>
                            {{-- coupon --}}
                            <template x-if="b.type === 'coupon'">
                                <div class="grid sm:grid-cols-3 gap-2 pt-2">
                                    <div><label class="{{ $label }}">Code</label><input type="text" x-model="b.code" maxlength="40" class="{{ $small }} font-mono uppercase"></div>
                                    <div><label class="{{ $label }}">Title</label><input type="text" x-model="b.title" maxlength="120" class="{{ $small }}"></div>
                                    <div><label class="{{ $label }}">Note</label><input type="text" x-model="b.note" maxlength="300" class="{{ $small }}" placeholder="Valid till 31 Dec"></div>
                                    <p class="sm:col-span-3 text-[11px] text-gray-400">Create the code itself in <a href="{{ route('admin.promo-codes.index') }}" class="underline">Promo Codes</a> first.</p>
                                </div>
                            </template>
                            {{-- spacer --}}
                            <template x-if="b.type === 'spacer'">
                                <div class="pt-2"><label class="{{ $label }}">Height: <span x-text="b.height + 'px'"></span></label><input type="range" min="4" max="80" x-model.number="b.height" class="w-full"></div>
                            </template>
                            <template x-if="b.type === 'divider'"><p class="pt-2 text-xs text-gray-500">A thin line to separate sections.</p></template>
                            {{-- html --}}
                            <template x-if="b.type === 'html'">
                                <div class="pt-2 space-y-1"><textarea x-model="b.html" rows="10" class="{{ $small }} font-mono text-xs"></textarea>
                                    <p class="text-[11px] text-gray-400">Use tables and inline styles — many mail apps ignore &lt;style&gt;, flexbox and scripts.</p></div>
                            </template>
                            <button type="button" @click="openPalette(i)" class="text-xs font-semibold text-indigo-600 hover:underline">+ Add a block below this one</button>
                        </div>
                    </div>
                </template>

                <p x-show="!blocks.length && !showTemplates" class="text-sm text-gray-500 text-center py-6">The email is empty — pick a template or add blocks.</p>
            </div>

            {{-- add block --}}
            <div>
                <button type="button" @click="palette ? palette = false : openPalette(null)" class="w-full rounded-xl border-2 border-dashed border-gray-200 dark:border-gray-700 hover:border-indigo-400 py-3 text-sm font-semibold text-gray-500 hover:text-indigo-600 transition">
                    <span x-text="palette ? 'Close' : '+ Add block'"></span><span x-show="palette && insertAt !== null" class="font-normal"> (below block <span x-text="insertAt + 1"></span>)</span>
                </button>
                <div x-show="palette" x-cloak x-transition class="mt-2 grid grid-cols-2 sm:grid-cols-5 gap-2">
                    <template x-for="t in types" :key="t.t">
                        <button type="button" @click="add(t.t)" class="flex flex-col items-center gap-1.5 rounded-xl ring-1 p-3 text-center transition" :class="t.t === 'whatsapp' ? 'ring-green-300 hover:bg-green-50 dark:hover:bg-green-500/10' : 'ring-gray-200 dark:ring-gray-700 hover:ring-indigo-400 hover:bg-indigo-50/50 dark:hover:bg-indigo-500/10'">
                            <svg class="w-5 h-5" :class="t.t === 'whatsapp' ? 'text-green-600' : 'text-gray-500'" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" :d="t.i"/></svg>
                            <span class="text-xs font-semibold text-gray-700 dark:text-gray-200" x-text="t.l"></span>
                        </button>
                    </template>
                </div>
            </div>
        </section>

        {{-- 3. Recipients & sending --}}
        <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm p-5 sm:p-6 space-y-4">
            <div class="flex items-center gap-3">
                <span class="w-7 h-7 rounded-full bg-indigo-600 text-white text-xs font-bold flex items-center justify-center">3</span>
                <h2 class="font-semibold text-gray-800 dark:text-gray-100">Who gets it, and how it's sent</h2>
            </div>
            <div class="grid sm:grid-cols-2 gap-2">
                @foreach(\App\Models\EmailCampaign::RECIPIENT_TYPES as $type => $typeLabel)
                    <label class="flex items-center gap-3 rounded-xl ring-1 p-3 cursor-pointer transition" :class="f.recipient_type === '{{ $type }}' ? 'ring-indigo-500 bg-indigo-50/50 dark:bg-indigo-500/10' : 'ring-gray-200 dark:ring-gray-700'">
                        <input type="radio" name="recipient_type" value="{{ $type }}" x-model="f.recipient_type" class="text-indigo-600">
                        <span class="flex-1 text-sm text-gray-800 dark:text-gray-100">{{ $typeLabel }}</span>
                        @if($type !== 'custom')<span class="text-xs font-semibold text-gray-500">{{ number_format($counts[$type] ?? 0) }}</span>@endif
                    </label>
                @endforeach
            </div>
            <div x-show="f.recipient_type === 'custom'" x-cloak>
                <label class="{{ $label }}">Email addresses <span class="font-normal text-gray-400">— one per line, or separated by commas</span></label>
                <textarea name="custom_emails" x-model="f.custom_emails" rows="6" class="{{ $small }} font-mono text-xs" placeholder="rahim@example.com&#10;karim@example.com"></textarea>
                <p class="text-[11px] text-gray-500 mt-1"><b x-text="customCount"></b> valid unique address(es). Only email people who agreed to hear from you — unsubscribed and blocked addresses are skipped automatically.</p>
            </div>
            <p class="text-sm text-gray-600 dark:text-gray-300 rounded-xl bg-gray-50 dark:bg-gray-800 p-3">
                <b x-text="recipientCount.toLocaleString()"></b> people · about <b x-text="sendTime"></b> to send at <b x-text="perHour.toLocaleString()"></b> an hour.
                People who unsubscribed or are on the <a href="{{ route('admin.email-campaigns.suppressions') }}" class="text-indigo-600 underline">do-not-email list</a> are skipped.
            </p>
            <div class="grid sm:grid-cols-3 gap-3">
                <div><label class="{{ $label }}">From name</label><input type="text" name="from_name" x-model="f.from_name" maxlength="100" class="{{ $small }}" placeholder="{{ config('mail.from.name') }}"></div>
                <div><label class="{{ $label }}">From email <span class="font-normal text-gray-400">— your own domain</span></label><input type="email" name="from_email" x-model="f.from_email" class="{{ $small }}" placeholder="{{ config('mail.from.address') }}"></div>
                <div><label class="{{ $label }}">Replies go to</label><input type="email" name="reply_to" x-model="f.reply_to" class="{{ $small }}" placeholder="{{ setting('mail_reply_to') ?: 'same as From' }}"></div>
            </div>
            <div class="grid sm:grid-cols-2 gap-3">
                <div>
                    <label class="{{ $label }}">Sending speed</label>
                    <select name="speed" x-model="f.speed" class="{{ $small }}">
                        @foreach(\App\Models\EmailCampaign::SPEEDS as $key => $speedLabel)<option value="{{ $key }}" @selected($cfg['fields']['speed'] === $key)>{{ $speedLabel }}</option>@endforeach
                    </select>
                    <p x-show="!campaignAccount && String(f.speed).startsWith('m')" x-cloak class="text-[11px] rounded-lg bg-amber-50 dark:bg-amber-500/10 text-amber-800 dark:text-amber-200 p-2 mt-1.5">⚠ Campaigns use your main email, which allows about 50 an hour — this speed would bounce. Pick an hourly speed, or <a href="{{ route('admin.email-campaigns.account') }}" class="underline font-semibold">set up a campaign sending account</a> to send faster.</p>
                    <p class="text-[11px] text-gray-400 mt-1">Your host's hourly limit also covers order and OTP emails — leave room (Stellar: 50/hour → pick 40). Hourly speeds count all campaigns together.</p>
                </div>
                <div>
                    <label class="{{ $label }}">Schedule <span class="font-normal text-gray-400">— optional ({{ $tz }})</span></label>
                    <input type="datetime-local" name="scheduled_at" value="{{ $cfg['fields']['scheduled_at'] }}" x-model="f.scheduled_at" class="{{ $small }}">
                    <p class="text-[11px] text-gray-400 mt-1">Empty = save as draft and send from the next page. With a time, it starts by itself.</p>
                </div>
            </div>
        </section>

        <div class="flex flex-wrap items-center gap-3">
            <button type="submit" @click="$root.dataset.saving = '1'" class="px-6 py-3 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold shadow-sm transition">
                <span x-text="f.scheduled_at ? 'Save & schedule' : 'Save campaign'"></span>
            </button>
            <a href="{{ $campaign->exists ? route('admin.email-campaigns.show', $campaign) : route('admin.email-campaigns.index') }}" class="px-5 py-3 rounded-xl bg-gray-100 dark:bg-gray-800 text-gray-700 dark:text-gray-200 text-sm font-semibold">Cancel</a>
            <span class="text-xs text-gray-500">You'll see a final summary and a Send button after saving — nothing is sent yet.</span>
        </div>
    </div>

    {{-- Preview (sticky) --}}
    <aside class="space-y-4 xl:sticky xl:top-20">
        <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm overflow-hidden">
            <div class="flex items-center gap-2 px-4 py-3 border-b border-gray-100 dark:border-gray-800">
                <h3 class="text-sm font-semibold text-gray-800 dark:text-gray-100">Preview</h3>
                <span x-show="loading" class="text-[11px] text-gray-400">updating…</span>
                <div class="ml-auto inline-flex rounded-lg bg-gray-100 dark:bg-gray-800 p-0.5 text-xs font-semibold">
                    @foreach(['desktop' => 'Computer', 'mobile' => 'Phone', 'inbox' => 'Inbox'] as $d => $dl)
                        <button type="button" @click="device = '{{ $d }}'" class="px-2.5 py-1.5 rounded-md transition" :class="device === '{{ $d }}' ? 'bg-white dark:bg-gray-900 text-indigo-600 shadow-sm' : 'text-gray-500'">{{ $dl }}</button>
                    @endforeach
                </div>
            </div>
            <p x-show="previewError" x-text="previewError" class="text-xs text-red-600 px-4 pt-3"></p>
            {{-- computer --}}
            <div x-show="device === 'desktop'" class="bg-gray-100 dark:bg-gray-950 p-3">
                <div class="rounded-lg overflow-hidden ring-1 ring-gray-200 dark:ring-gray-800 bg-white">
                    <div class="flex items-center gap-1.5 px-3 py-2 bg-gray-50 border-b border-gray-200"><span class="w-2.5 h-2.5 rounded-full bg-red-400"></span><span class="w-2.5 h-2.5 rounded-full bg-amber-400"></span><span class="w-2.5 h-2.5 rounded-full bg-green-400"></span>
                        <span class="ml-2 text-[11px] text-gray-500 truncate" x-text="subjectSeen"></span></div>
                    <iframe :srcdoc="html" sandbox="allow-popups allow-popups-to-escape-sandbox" class="w-full bg-white" style="height:70vh; min-height:520px;" title="Desktop preview"></iframe>
                </div>
            </div>
            {{-- phone --}}
            <div x-show="device === 'mobile'" x-cloak class="bg-gray-100 dark:bg-gray-950 py-5 flex justify-center">
                <div class="relative rounded-[2.4rem] bg-gray-900 p-2.5 shadow-xl" style="width:395px; max-width:100%;">
                    <div class="absolute top-3.5 left-1/2 -translate-x-1/2 w-24 h-5 rounded-full bg-black z-10"></div>
                    <div class="rounded-[1.9rem] overflow-hidden bg-white">
                        <div class="h-9 bg-white"></div>
                        <iframe :srcdoc="html" sandbox="allow-popups allow-popups-to-escape-sandbox" class="block bg-white" style="width:375px; max-width:100%; height:640px;" title="Phone preview"></iframe>
                    </div>
                </div>
            </div>
            {{-- inbox --}}
            <div x-show="device === 'inbox'" x-cloak class="p-4 bg-gray-100 dark:bg-gray-950">
                <p class="text-[11px] text-gray-500 mb-2">How it looks in the inbox list (Gmail-style):</p>
                <div class="rounded-xl bg-white dark:bg-gray-900 ring-1 ring-gray-200 dark:ring-gray-800 divide-y divide-gray-100 dark:divide-gray-800">
                    <div class="flex items-start gap-3 p-3 opacity-50"><span class="w-9 h-9 rounded-full bg-gray-200 dark:bg-gray-700 shrink-0"></span><span class="text-sm text-gray-500">Other email · Your order has shipped</span></div>
                    <div class="flex items-start gap-3 p-3 bg-indigo-50/40 dark:bg-indigo-500/5">
                        <span class="w-9 h-9 rounded-full bg-indigo-600 text-white flex items-center justify-center font-bold shrink-0" x-text="(f.from_name || '{{ addslashes(config('mail.from.name')) }}').charAt(0).toUpperCase()"></span>
                        <span class="min-w-0 flex-1">
                            <span class="flex items-baseline gap-2"><b class="text-sm text-gray-900 dark:text-gray-100 truncate" x-text="f.from_name || '{{ addslashes(config('mail.from.name')) }}'"></b><span class="ml-auto text-[11px] text-gray-500">10:24 AM</span></span>
                            <span class="block text-sm font-semibold text-gray-900 dark:text-gray-100 truncate" x-text="subjectSeen || '(no subject)'"></span>
                            <span class="block text-sm text-gray-500 truncate" x-text="f.preheader || 'No preheader — the inbox shows the first words of the email here.'"></span>
                        </span>
                    </div>
                    <div class="flex items-start gap-3 p-3 opacity-50"><span class="w-9 h-9 rounded-full bg-gray-200 dark:bg-gray-700 shrink-0"></span><span class="text-sm text-gray-500">Another email · Weekly report</span></div>
                </div>
            </div>
            <div x-show="warnings.length" class="px-4 py-3 border-t border-gray-100 dark:border-gray-800 bg-amber-50/60 dark:bg-amber-500/5">
                <p class="text-xs font-semibold text-amber-800 dark:text-amber-200 mb-1">Before you send</p>
                <ul class="text-xs text-amber-800 dark:text-amber-200 list-disc pl-4 space-y-0.5"><template x-for="w in warnings"><li x-text="w"></li></template></ul>
            </div>
        </section>

        {{-- test send --}}
        <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm p-4 space-y-2">
            <h3 class="text-sm font-semibold text-gray-800 dark:text-gray-100">Send a test</h3>
            <p class="text-xs text-gray-500">Check it on your own phone and computer before sending to customers. Up to 5 addresses, marked [TEST].</p>
            <div class="flex gap-2">
                <input type="text" x-model="test.emails" class="{{ $small }}" placeholder="you@example.com, other@gmail.com">
                <button type="button" @click="sendTest()" :disabled="test.sending" class="shrink-0 px-4 rounded-lg bg-gray-900 dark:bg-white text-white dark:text-gray-900 text-xs font-semibold disabled:opacity-50" x-text="test.sending ? 'Sending…' : 'Send test'"></button>
            </div>
            <p x-show="test.msg" x-text="test.msg" class="text-xs" :class="test.ok ? 'text-green-600' : 'text-red-600'"></p>
        </section>

        {{-- deliverability --}}
        <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm p-4 space-y-3">
            <div class="flex items-center gap-3">
                <div class="relative w-12 h-12 shrink-0">
                    <svg viewBox="0 0 36 36" class="w-12 h-12 -rotate-90"><circle cx="18" cy="18" r="15.5" fill="none" stroke="currentColor" stroke-width="3" class="text-gray-100 dark:text-gray-800"/>
                        <circle cx="18" cy="18" r="15.5" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" :stroke-dasharray="((deliv.score || 0) * 0.974) + ' 100'" :class="scoreColor()"/></svg>
                    <span class="absolute inset-0 flex items-center justify-center text-xs font-bold" :class="scoreColor()" x-text="deliv.score ?? '…'"></span>
                </div>
                <div class="min-w-0">
                    <h3 class="text-sm font-semibold text-gray-800 dark:text-gray-100">Inbox readiness</h3>
                    <p class="text-xs text-gray-500">For the From address above — what Gmail &amp; Yahoo check before they accept bulk mail.</p>
                </div>
                <button type="button" @click="checkDeliv(true)" class="ml-auto text-xs font-semibold text-indigo-600 hover:underline" x-text="deliv.loading ? '…' : 'Re-check'"></button>
            </div>
            <ul class="space-y-2">
                <template x-for="c in deliv.checks" :key="c.key">
                    <li class="flex gap-2">
                        <span class="mt-0.5 w-4 h-4 shrink-0 rounded-full flex items-center justify-center text-[10px] font-bold text-white" :class="c.ok === true ? 'bg-emerald-500' : (c.ok === null ? 'bg-amber-400' : 'bg-red-500')" x-text="c.ok === true ? '✓' : (c.ok === null ? '?' : '!')"></span>
                        <span class="min-w-0"><span class="block text-xs font-semibold text-gray-800 dark:text-gray-100" x-text="c.label"></span><span class="block text-[11px] text-gray-500 break-words" x-text="c.detail"></span></span>
                    </li>
                </template>
            </ul>
        </section>
    </aside>
</div>
