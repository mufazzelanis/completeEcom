@extends('layouts.admin')
@section('title', $collection->exists ? 'Edit Keyword Page' : 'New Keyword Page')

@php
    $c = $collection;
    $input = 'w-full border border-gray-200 dark:border-gray-700 dark:bg-gray-800 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500';
    $faqs = old('faqs', $c->faqs ?: []);
    if (!$faqs) {
        $faqs = [['q' => '', 'a' => ''], ['q' => '', 'a' => ''], ['q' => '', 'a' => '']];
    }
    $catNames = $categories->pluck('name', 'id');
@endphp

@section('content')
{{-- defined before the form so Alpine finds it, also on Turbo visits --}}
<script>
window.scForm = (init) => ({
    ...init,
    preview: { count: 0, items: [] },
    pinnedList: [],
    loading: false,
    find: '',
    found: [],
    introText: '',
    contentText: '',
    init() {
        this.load();
        // the rich editors aren't Alpine-bound — read their text for the score
        const read = (k) => (this.$root.querySelector(`[data-sc-editor="${k}"] .note-editable`)?.innerText || '').trim();
        const tick = () => { this.introText = read('intro'); this.contentText = read('content'); };
        tick(); setInterval(tick, 1500);
    },
    slugify(s) { return (s || '').toString().toLowerCase().trim().replace(/[^a-z0-9\s-]/g, '').replace(/[\s_-]+/g, '-').replace(/^-+|-+$/g, ''); },
    syncSlug() { if (!this.slugTouched) this.slug = this.slugify(this.kw || this.title); },
    get autoTitle() {
        const raw = this.title || 'Page title';
        const h = /bangladesh|\bbd\b/i.test(raw) ? raw : `${raw} in Bangladesh`, t = raw;
        return [`${h} (${this.year}) | ${this.site}`, `${h} | ${this.site}`, `${t} | ${this.site}`].find(v => v.length <= 65) || `${t} | ${this.site}`;
    },
    get serpTitle() { return this.metaTitle || this.autoTitle; },
    get serpDesc() { return this.metaDesc || this.introText.slice(0, 155) || 'Write an intro or a meta description — Google shows it under the title.'; },
    len(v, ideal, max) { const n = (v || '').length; return n === 0 ? 'text-gray-400' : n > max ? 'text-red-500' : n >= ideal ? 'text-green-600' : 'text-amber-500'; },
    words(t) { return (t || '').split(/\s+/).filter(Boolean).length; },
    has(hay, kw) { return !!kw && (hay || '').toLowerCase().includes(kw.toLowerCase().trim()); },
    get checks() {
        const kw = (this.kw || '').trim();
        const kwSlug = this.slugify(kw);
        const desc = this.metaDesc || this.introText.slice(0, 155);
        const total = this.words(this.introText) + this.words(this.contentText);
        const faqs = this.faqs.filter(f => f.q.trim() && f.a.trim()).length;
        return [
            { label: 'Focus keyword set', ok: kw.length >= 3, w: 10 },
            { label: 'Keyword in the heading (H1)', ok: this.has(this.title, kw), w: 15 },
            { label: 'Keyword in the URL', ok: !!kwSlug && (this.slug || '').includes(kwSlug.split('-').slice(0, 3).join('-')), w: 8 },
            { label: 'Keyword in the Google title', ok: this.has(this.serpTitle, kw), w: 12 },
            { label: 'Keyword in the description', ok: this.has(desc, kw), w: 8 },
            { label: 'Keyword in the first sentence of the intro', ok: this.has(this.introText.split(/[.!?।\n]/)[0], kw), w: 8 },
            { label: 'Google title 30–65 characters', ok: this.serpTitle.length >= 30 && this.serpTitle.length <= 65, w: 5 },
            { label: 'Description 120–160 characters', ok: desc.length >= 120 && desc.length <= 160, w: 5 },
            { label: `At least 6 products (${this.preview.count})`, ok: this.preview.count >= 6, w: 10 },
            { label: `300+ words of text (${total})`, ok: total >= 300, w: 12 },
            { label: `3+ FAQs (${faqs})`, ok: faqs >= 3, w: 7 },
        ];
    },
    get score() { return this.checks.reduce((s, c) => s + (c.ok ? c.w : 0), 0); },
    get scoreColor() { return this.score >= 80 ? '#16a34a' : this.score >= 50 ? '#f59e0b' : '#ef4444'; },
    async post(body) {
        const r = await fetch(this.previewUrl, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '' }, body: JSON.stringify(body) });
        return r.ok ? r.json() : null;
    },
    async load() {
        this.loading = true;
        const d = await this.post({ rule_search: this.ruleSearch, rule_category_ids: this.cats, rule_brand_ids: this.brands, pinned_product_ids: this.pinned.join(','), min_price: this.minPrice, max_price: this.maxPrice, in_stock_only: this.inStock ? 1 : 0, product_limit: this.limit });
        this.loading = false;
        if (d) { this.preview = d; this.pinnedList = d.pinned; }
    },
    async lookup() {
        if (this.find.trim().length < 2) { this.found = []; return; }
        const d = await this.post({ find: this.find });
        this.found = (d?.found || []).filter(p => !this.pinned.includes(p.id));
    },
    pin(p) { this.pinned.push(p.id); this.find = ''; this.found = []; this.load(); },
    unpin(id) { this.pinned = this.pinned.filter(x => x !== id); this.load(); },
    movePin(i, d) { const j = i + d; if (j < 0 || j >= this.pinned.length) return; [this.pinned[i], this.pinned[j]] = [this.pinned[j], this.pinned[i]]; this.load(); },
});
</script>
<form method="POST" action="{{ $c->exists ? route('admin.seo-collections.update', $c) : route('admin.seo-collections.store') }}"
    x-data="scForm({
        title: @js(old('title', $c->title)),
        slug: @js(old('slug', $c->slug)),
        kw: @js(old('focus_keyword', $c->focus_keyword)),
        metaTitle: @js(old('meta_title', $c->meta_title)),
        metaDesc: @js(old('meta_description', $c->meta_description)),
        ruleSearch: @js(old('rule_search', $c->rule_search)),
        cats: @js(array_map('strval', old('rule_category_ids', $c->rule_category_ids ?? []))),
        brands: @js(array_map('strval', old('rule_brand_ids', $c->rule_brand_ids ?? []))),
        pinned: @js(old('pinned_product_ids') ? array_map('intval', explode(',', old('pinned_product_ids'))) : ($c->pinned_product_ids ?? [])),
        minPrice: @js(old('min_price', $c->min_price)),
        maxPrice: @js(old('max_price', $c->max_price)),
        inStock: @js((bool) old('in_stock_only', $c->in_stock_only)),
        limit: @js((int) old('product_limit', $c->product_limit ?: 24)),
        faqs: @js(array_values($faqs)),
        slugTouched: @js((bool) $c->exists),
        site: @js(setting('site_name', 'Mitavin')),
        base: @js(url('/collections') . '/'),
        previewUrl: @js(route('admin.seo-collections.preview')),
        year: {{ now()->year }},
    })">
    @csrf
    @if($c->exists) @method('PUT') @endif
    <input type="hidden" name="pinned_product_ids" :value="pinned.join(',')">

    @if($errors->any())
        <div class="mb-4 bg-red-50 text-red-700 text-sm rounded-xl px-4 py-3">{{ $errors->first() }}</div>
    @endif

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6 items-start">
        {{-- ───────── Main ───────── --}}
        <div class="xl:col-span-2 space-y-6">
            {{-- Keyword + title --}}
            <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm p-6 space-y-4">
                <div>
                    <label class="block text-sm font-semibold text-gray-800 dark:text-gray-200 mb-1">🎯 Focus keyword</label>
                    <input type="text" name="focus_keyword" x-model="kw" @input="syncSlug()" maxlength="255" class="{{ $input }}" placeholder="e.g. best sunscreen for oily skin">
                    <p class="text-xs text-gray-500 mt-1">The exact phrase people type into Google. One page = one phrase.</p>
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-800 dark:text-gray-200 mb-1">Page heading (H1) <span class="text-red-500">*</span></label>
                    <input type="text" name="title" x-model="title" @input="syncSlug()" required maxlength="255" class="{{ $input }} text-base font-semibold" placeholder="e.g. Best Sunscreen for Oily Skin in Bangladesh">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">URL</label>
                    <div class="flex items-center rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden focus-within:ring-2 focus-within:ring-orange-500">
                        <span class="px-3 text-xs text-gray-400 bg-gray-50 dark:bg-gray-800 py-2.5 whitespace-nowrap" x-text="base"></span>
                        <input type="text" name="slug" x-model="slug" @input="slugTouched = true" class="flex-1 min-w-0 px-3 py-2.5 text-sm bg-transparent focus:outline-none" placeholder="auto from keyword">
                    </div>
                </div>
            </div>

            {{-- Intro --}}
            <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm p-6" data-sc-editor="intro">
                <label class="block text-sm font-semibold text-gray-800 dark:text-gray-200 mb-1">Intro <span class="text-xs font-normal text-gray-500">— shown above the products</span></label>
                <p class="text-xs text-gray-500 mb-2">2–4 sentences. Use the keyword in the first sentence and answer what the searcher wants to know.</p>
                @include('partials.rich-editor', ['name' => 'intro', 'id' => 'intro', 'value' => old('intro', $c->intro), 'height' => 140, 'placeholder' => 'Looking for the best … in Bangladesh? Here are the original …'])
            </div>

            {{-- Products --}}
            <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm p-6 space-y-5">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h3 class="text-sm font-semibold text-gray-800 dark:text-gray-200">Products on this page</h3>
                        <p class="text-xs text-gray-500">A product is listed when it matches <b>any</b> rule below. Ordered by trending; pinned ones always come first.</p>
                    </div>
                    <span class="shrink-0 text-xs font-bold px-2.5 py-1 rounded-full" :class="preview.count >= 6 ? 'bg-green-100 text-green-700' : 'bg-amber-100 text-amber-700'" x-text="loading ? '…' : preview.count + ' products'"></span>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 uppercase tracking-wider mb-1">Search phrases</label>
                    <input type="text" name="rule_search" x-model="ruleSearch" @input.debounce.500ms="load()" class="{{ $input }}" placeholder="sunscreen, sun block, spf 50">
                    <p class="text-xs text-gray-500 mt-1">Comma-separated. A product is listed when its <b>name</b> has every word of a phrase. Start a word with a minus to leave products out — e.g. <code>-wash, -shampoo</code>.</p>
                </div>

                <div class="grid md:grid-cols-2 gap-4">
                    <div x-data="{ f: '' }">
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 uppercase tracking-wider mb-1">Categories <span class="normal-case font-normal" x-show="cats.length" x-text="'(' + cats.length + ')'"></span></label>
                        <input type="search" x-model="f" placeholder="Filter…" class="{{ $input }} !py-1.5 mb-2">
                        <div class="max-h-48 overflow-y-auto rounded-xl border border-gray-100 dark:border-gray-800 p-2 space-y-0.5">
                            @foreach($categories as $cat)
                                <label class="flex items-center gap-2 px-2 py-1 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-800 cursor-pointer text-sm" x-show="!f || @js(mb_strtolower($cat->name)).includes(f.toLowerCase())">
                                    <input type="checkbox" name="rule_category_ids[]" value="{{ $cat->id }}" x-model="cats" @change="load()" class="rounded text-orange-600">
                                    <span class="text-gray-700 dark:text-gray-300">{{ $cat->name }}</span>
                                    @if($cat->parent_id)<span class="text-[10px] text-gray-400">in {{ $catNames[$cat->parent_id] ?? '' }}</span>@endif
                                </label>
                            @endforeach
                        </div>
                    </div>
                    <div x-data="{ f: '' }">
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 uppercase tracking-wider mb-1">Brands <span class="normal-case font-normal" x-show="brands.length" x-text="'(' + brands.length + ')'"></span></label>
                        <input type="search" x-model="f" placeholder="Filter…" class="{{ $input }} !py-1.5 mb-2">
                        <div class="max-h-48 overflow-y-auto rounded-xl border border-gray-100 dark:border-gray-800 p-2 space-y-0.5">
                            @foreach($brands as $b)
                                <label class="flex items-center gap-2 px-2 py-1 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-800 cursor-pointer text-sm" x-show="!f || @js(mb_strtolower($b->name)).includes(f.toLowerCase())">
                                    <input type="checkbox" name="rule_brand_ids[]" value="{{ $b->id }}" x-model="brands" @change="load()" class="rounded text-orange-600">
                                    <span class="text-gray-700 dark:text-gray-300">{{ $b->name }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="grid grid-cols-2 md:grid-cols-4 gap-3 items-end">
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Min price</label>
                        <input type="number" name="min_price" x-model="minPrice" @input.debounce.500ms="load()" min="0" class="{{ $input }}">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Max price</label>
                        <input type="number" name="max_price" x-model="maxPrice" @input.debounce.500ms="load()" min="0" class="{{ $input }}">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Show up to</label>
                        <input type="number" name="product_limit" x-model="limit" @input.debounce.500ms="load()" min="4" max="60" class="{{ $input }}">
                    </div>
                    <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300 pb-2.5">
                        <input type="checkbox" name="in_stock_only" value="1" x-model="inStock" @change="load()" class="rounded text-orange-600"> In stock only
                    </label>
                </div>

                {{-- Pin --}}
                <div>
                    <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 uppercase tracking-wider mb-1">📌 Pinned products <span class="normal-case font-normal">— always shown first, in this order</span></label>
                    <div class="relative">
                        <input type="search" x-model="find" @input.debounce.300ms="lookup()" placeholder="Search a product to pin…" class="{{ $input }}">
                        <div x-show="found.length" @click.outside="found = []" class="absolute z-20 left-0 right-0 mt-1 bg-white dark:bg-gray-800 rounded-xl shadow-lg border border-gray-100 dark:border-gray-700 max-h-64 overflow-y-auto">
                            <template x-for="p in found" :key="p.id">
                                <button type="button" @click="pin(p)" class="block w-full text-left px-3 py-2 text-sm hover:bg-orange-50 dark:hover:bg-gray-700" x-text="p.name"></button>
                            </template>
                        </div>
                    </div>
                    <div class="mt-2 space-y-1" x-show="pinnedList.length">
                        <template x-for="(p, i) in pinnedList" :key="p.id">
                            <div class="flex items-center gap-2 px-3 py-1.5 rounded-lg bg-orange-50 dark:bg-gray-800 text-sm">
                                <span class="text-xs text-gray-400 w-5" x-text="i + 1"></span>
                                <span class="flex-1 truncate text-gray-800 dark:text-gray-200" x-text="p.name"></span>
                                <button type="button" @click="movePin(i, -1)" class="text-gray-400 hover:text-gray-700 px-1" title="Up">↑</button>
                                <button type="button" @click="movePin(i, 1)" class="text-gray-400 hover:text-gray-700 px-1" title="Down">↓</button>
                                <button type="button" @click="unpin(p.id)" class="text-red-400 hover:text-red-600 px-1" title="Remove">✕</button>
                            </div>
                        </template>
                    </div>
                </div>

                {{-- Preview --}}
                <div class="rounded-xl bg-gray-50 dark:bg-gray-800/60 p-3">
                    <p class="text-xs font-semibold text-gray-500 mb-2">Preview — first products shoppers will see</p>
                    <p class="text-xs text-gray-400" x-show="!loading && !preview.items.length">No products yet — add a search phrase, a category or a brand.</p>
                    <div class="grid grid-cols-4 sm:grid-cols-8 gap-2">
                        <template x-for="p in preview.items" :key="p.id">
                            <div class="text-center">
                                <div class="aspect-square rounded-lg bg-white dark:bg-gray-900 overflow-hidden flex items-center justify-center">
                                    <img x-show="p.image" :src="p.image" alt="" class="w-full h-full object-contain" loading="lazy">
                                </div>
                                <p class="text-[10px] text-gray-600 dark:text-gray-400 mt-1 line-clamp-2 leading-tight" x-text="p.name"></p>
                            </div>
                        </template>
                    </div>
                </div>
            </div>

            {{-- Guide --}}
            <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm p-6" data-sc-editor="content">
                <label class="block text-sm font-semibold text-gray-800 dark:text-gray-200 mb-1">Buying guide <span class="text-xs font-normal text-gray-500">— shown below the products</span></label>
                <p class="text-xs text-gray-500 mb-2">This is what makes Google rank the page: 300+ words, use H2 headings (How to choose, Price in Bangladesh, How to spot a fake…), mention the keyword naturally 2–4 times. Link to a few products.</p>
                @include('partials.rich-editor', ['name' => 'content', 'id' => 'content', 'value' => old('content', $c->content), 'height' => 320, 'placeholder' => 'How to choose the right …'])
            </div>

            {{-- FAQ --}}
            <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm p-6">
                <div class="flex items-center justify-between mb-1">
                    <h3 class="text-sm font-semibold text-gray-800 dark:text-gray-200">FAQs</h3>
                    <button type="button" @click="faqs.push({ q: '', a: '' })" class="text-xs font-semibold text-orange-600 hover:underline">+ Add question</button>
                </div>
                <p class="text-xs text-gray-500 mb-3">Questions people really ask ("Which sunscreen is best for oily skin?", "Is X original in Bangladesh?"). 3–6 is ideal. Marked up for Google automatically.</p>
                <div class="space-y-3">
                    <template x-for="(f, i) in faqs" :key="i">
                        <div class="rounded-xl border border-gray-100 dark:border-gray-800 p-3 space-y-2">
                            <div class="flex gap-2">
                                <input type="text" :name="`faqs[${i}][q]`" x-model="f.q" placeholder="Question" class="{{ $input }} font-medium">
                                <button type="button" @click="faqs.splice(i, 1)" class="text-red-400 hover:text-red-600 px-2" title="Remove">✕</button>
                            </div>
                            <textarea :name="`faqs[${i}][a]`" x-model="f.a" rows="2" placeholder="Answer" class="{{ $input }}"></textarea>
                        </div>
                    </template>
                </div>
            </div>
        </div>

        {{-- ───────── Side ───────── --}}
        <div class="space-y-6 xl:sticky xl:top-4">
            <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm p-6 space-y-4">
                <label class="flex items-center justify-between gap-2 cursor-pointer">
                    <span class="text-sm font-semibold text-gray-800 dark:text-gray-200">Live on the site</span>
                    <input type="checkbox" name="is_active" value="1" class="rounded text-orange-600 w-5 h-5" @checked(old('is_active', $c->is_active ?? true))>
                </label>
                <div class="flex gap-2">
                    <button type="submit" class="flex-1 bg-orange-600 hover:bg-orange-700 text-white py-2.5 rounded-xl text-sm font-semibold">{{ $c->exists ? 'Save' : 'Create page' }}</button>
                    @if($c->exists)
                        <a href="{{ $c->url }}" target="_blank" rel="noopener" class="px-4 py-2.5 rounded-xl text-sm font-semibold border border-gray-200 dark:border-gray-700 text-gray-700 dark:text-gray-300 hover:border-orange-400">View ↗</a>
                    @endif
                </div>
                <a href="{{ route('admin.seo-collections.index') }}" class="block text-center text-xs text-gray-500 hover:text-orange-600">← All keyword pages</a>
            </div>

            {{-- SEO score --}}
            <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm p-6">
                <div class="flex items-center gap-4 mb-4">
                    <div class="relative w-16 h-16 shrink-0">
                        <svg viewBox="0 0 36 36" class="w-16 h-16 -rotate-90">
                            <circle cx="18" cy="18" r="15.9" fill="none" stroke="currentColor" stroke-width="3" class="text-gray-100 dark:text-gray-800"/>
                            <circle cx="18" cy="18" r="15.9" fill="none" stroke-width="3" stroke-linecap="round" :stroke="scoreColor" :stroke-dasharray="`${score} 100`" style="transition: stroke-dasharray .4s"/>
                        </svg>
                        <span class="absolute inset-0 flex items-center justify-center text-lg font-black" :style="`color:${scoreColor}`" x-text="score"></span>
                    </div>
                    <div>
                        <p class="font-semibold text-gray-900 dark:text-white">SEO score</p>
                        <p class="text-xs text-gray-500" x-text="score >= 80 ? 'Great — ready to rank' : (score >= 50 ? 'Good start — fix the red items' : 'Needs work')"></p>
                    </div>
                </div>
                <ul class="space-y-1.5">
                    <template x-for="ck in checks" :key="ck.label">
                        <li class="flex items-start gap-2 text-xs">
                            <span class="mt-px" x-text="ck.ok ? '✅' : '⚪'"></span>
                            <span :class="ck.ok ? 'text-gray-500 line-through decoration-gray-300' : 'text-gray-800 dark:text-gray-200'" x-text="ck.label"></span>
                        </li>
                    </template>
                </ul>
            </div>

            {{-- Google preview --}}
            <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm p-6 space-y-3">
                <p class="text-sm font-semibold text-gray-800 dark:text-gray-200">Google preview</p>
                <div class="rounded-xl border border-gray-100 dark:border-gray-800 p-3">
                    <p class="text-[11px] text-gray-500 truncate" x-text="base + (slug || 'your-page')"></p>
                    <p class="text-[#1a0dab] dark:text-blue-400 text-base leading-snug mt-0.5 line-clamp-2" x-text="serpTitle"></p>
                    <p class="text-xs text-gray-600 dark:text-gray-400 mt-1 line-clamp-3" x-text="serpDesc"></p>
                </div>
                <div>
                    <div class="flex justify-between text-xs mb-1"><label class="font-medium text-gray-600 dark:text-gray-400">Meta title</label><span :class="len(serpTitle, 30, 65)" x-text="serpTitle.length + '/65'"></span></div>
                    <input type="text" name="meta_title" x-model="metaTitle" maxlength="255" class="{{ $input }}" :placeholder="autoTitle">
                </div>
                <div>
                    <div class="flex justify-between text-xs mb-1"><label class="font-medium text-gray-600 dark:text-gray-400">Meta description</label><span :class="len(metaDesc, 120, 160)" x-text="(metaDesc || '').length + '/160'"></span></div>
                    <textarea name="meta_description" x-model="metaDesc" rows="3" maxlength="500" class="{{ $input }}" placeholder="Leave empty to use the intro"></textarea>
                </div>
            </div>
        </div>
    </div>
</form>

@endsection
