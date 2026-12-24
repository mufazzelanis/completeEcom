@extends('layouts.admin')
@section('title', 'Edit — '.$product->name)

@section('content')
<div class="max-w-5xl">
    <a href="{{ route('admin.products.index') }}" class="text-indigo-600 hover:text-indigo-700 text-sm flex items-center space-x-2 mb-6">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
        <span>Back to Products</span>
    </a>
    @if($errors->any())
    <div class="bg-red-50 border border-red-200 rounded-xl p-4 mb-6">
        <ul class="list-disc list-inside space-y-1">@foreach($errors->all() as $e)<li class="text-sm text-red-600">{{ $e }}</li>@endforeach</ul>
    </div>
    @endif
    <div id="ajax-error-summary" class="hidden bg-red-50 border border-red-200 rounded-xl p-4 mb-6 text-sm text-red-600"></div>

    {{-- What people search on Google to find this product (Admin → SEO Insights) — right here
         while writing the description / SEO title, so the real words customers use go in. --}}
    @php $gscQueries = \App\Http\Controllers\Admin\SeoInsightsController::forProduct($product->id); @endphp
    @if($gscQueries->isNotEmpty())
    <details class="mb-6 rounded-xl border border-indigo-100 bg-indigo-50/60 dark:bg-indigo-500/10 dark:border-indigo-900" open>
        <summary class="px-4 py-3 cursor-pointer text-sm font-bold text-indigo-900 dark:text-indigo-200 flex items-center justify-between gap-2">
            <span>🔎 Google searches that show this product <span class="font-medium text-indigo-600 dark:text-indigo-300">(last 90 days)</span></span>
            <a href="{{ route('admin.seo-insights.index') }}" class="text-xs font-semibold text-indigo-600 hover:underline">SEO Insights →</a>
        </summary>
        <div class="px-4 pb-4">
            <div class="flex flex-wrap gap-1.5">
                @foreach($gscQueries as $q)
                    <span class="inline-flex items-center gap-1 rounded-full bg-white dark:bg-gray-900 border border-indigo-100 dark:border-indigo-900 px-2.5 py-1 text-xs text-gray-700 dark:text-gray-200"
                          title="{{ number_format($q->i) }} impressions · {{ $q->c }} clicks">
                        {{ $q->q }} <b style="color:{{ $q->p <= 3 ? '#059669' : ($q->p <= 10 ? '#2563eb' : ($q->p <= 20 ? '#d97706' : '#6b7280')) }}">#{{ number_format($q->p, 0) }}</b>
                    </span>
                @endforeach
            </div>
            <p class="text-xs text-indigo-800/80 dark:text-indigo-300/80 mt-2">Use these exact words naturally in the <b>SEO title</b>, the first paragraph of the <b>description</b> and a short FAQ. #number = average Google position (1–10 is page 1).</p>
        </div>
    </details>
    @endif

    <form action="{{ route('admin.products.update', $product) }}" method="POST" enctype="multipart/form-data" id="product-form"
        x-data="{
            productType: '{{ old('type', $product->type ?? 'simple') }}',
            colors: {{ Js::from($variantMatrix['colors']) }},
            sizes: {{ Js::from($variantMatrix['sizes']) }},
            combinations: {{ Js::from($variantMatrix['combinations']) }},
            bundleItems: {{ Js::from($product->bundleItems->map(fn($b) => ['product_id' => $b->item_product_id, 'quantity' => $b->quantity, 'discount_pct' => $b->discount_pct])->toArray()) }},
            faqs: {{ Js::from($product->faqs->map(fn($f) => ['question' => $f->question, 'answer' => $f->answer])->toArray()) }},
            specs: {{ Js::from($product->specs->map(fn($s) => ['key' => $s->spec_key, 'value' => $s->spec_value])->toArray()) }},
            selectedTags: {{ Js::from($product->tags->map(fn($t) => ['id' => $t->id, 'name' => $t->name])->toArray()) }},
            tagQuery: '',
            showTagDropdown: false,
            creatingTag: false,
            allTags: {{ Js::from($allTags) }},
            allProducts: [],
            bundleOptionsLoading: false,
            // The bundle-item picker's product list (every simple product) is fetched only when
            // the product actually is a bundle — embedding all ~2,300 products in every
            // create/edit page made it ~300 KB heavier and seconds slower to open.
            async loadBundleOptions() {
                if (this.allProducts.length || this.bundleOptionsLoading) return;
                this.bundleOptionsLoading = true;
                try {
                    const res = await fetch('{{ route('admin.products.bundle-options', ['except' => $product->id]) }}', { headers: { 'Accept': 'application/json' } });
                    if (res.ok) this.allProducts = await res.json();
                } finally { this.bundleOptionsLoading = false; }
            },
            attributeNames: {{ Js::from($attributeNames) }},
            get tagSuggestions() {
                if (!this.tagQuery.trim()) return this.allTags.filter(t => !this.selectedTags.find(s=>s.id===t.id));
                const q = this.tagQuery.toLowerCase();
                return this.allTags.filter(t => t.name.toLowerCase().includes(q) && !this.selectedTags.find(s=>s.id===t.id));
            },
            get exactTagMatch() {
                const q = this.tagQuery.trim().toLowerCase();
                return q ? this.allTags.find(t => t.name.toLowerCase() === q) : null;
            },
            addTag(tag) { this.selectedTags.push(tag); this.tagQuery=''; this.showTagDropdown=false; },
            removeTag(id) { this.selectedTags = this.selectedTags.filter(t=>t.id!==id); },
            async createTag() {
                const name = this.tagQuery.trim();
                if (!name || this.creatingTag) return;
                const existing = this.exactTagMatch;
                if (existing) { this.addTag(existing); return; }
                this.creatingTag = true;
                try {
                    const res = await fetch('{{ route('admin.tags.quick-create') }}', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
                        body: JSON.stringify({ name }),
                    });
                    if (res.ok) {
                        const tag = await res.json();
                        this.allTags.push(tag);
                        this.addTag(tag);
                    }
                } finally {
                    this.creatingTag = false;
                }
            },
            addColor() { this.colors.push({ id:'', name:'', hex_code:'#6366f1', is_active:true }); this.rebuildCombinations(); },
            removeColor(i) {
                this.colors.splice(i, 1);
                this.combinations = this.combinations
                    .filter(c => c.color_index !== i)
                    .map(c => ({ ...c, color_index: (c.color_index !== null && c.color_index > i) ? c.color_index - 1 : c.color_index }));
                this.rebuildCombinations();
            },
            addSize() { this.sizes.push({ id:'', name:'', is_active:true }); this.rebuildCombinations(); },
            removeSize(i) {
                this.sizes.splice(i, 1);
                this.combinations = this.combinations
                    .filter(c => c.size_index !== i)
                    .map(c => ({ ...c, size_index: (c.size_index !== null && c.size_index > i) ? c.size_index - 1 : c.size_index }));
                this.rebuildCombinations();
            },
            rebuildCombinations() {
                const colorIdxs = this.colors.length ? this.colors.map((_, i) => i) : [null];
                const sizeIdxs = this.sizes.length ? this.sizes.map((_, i) => i) : [null];
                const wanted = [];
                for (const ci of colorIdxs) {
                    for (const si of sizeIdxs) {
                        if (ci === null && si === null) continue;
                        wanted.push(ci + '|' + si);
                    }
                }
                const existingByKey = {};
                this.combinations.forEach(c => { existingByKey[c.color_index + '|' + c.size_index] = c; });
                this.combinations = wanted.map(key => {
                    if (existingByKey[key]) return existingByKey[key];
                    const [ciRaw, siRaw] = key.split('|');
                    return {
                        id: '', color_index: ciRaw === 'null' ? null : parseInt(ciRaw),
                        size_index: siRaw === 'null' ? null : parseInt(siRaw),
                        sku: '', price: '', stock: 0, is_active: true,
                    };
                });
            },
            addBundleItem() { this.bundleItems.push({ product_id:'', quantity:1, discount_pct:0 }); },
            addFaq() { this.faqs.push({ question:'', answer:'' }); },
            addSpec() { this.specs.push({ key:'', value:'' }); },
            specKeyFilter(q) { return this.attributeNames.filter(n => n.toLowerCase().includes(q.toLowerCase())).slice(0,6); },

            // Product Readiness checklist + Live Preview — lifted up here (rather than kept
            // in each field's own local x-data, as these used to be) so one set of fields
            // can be read from several sibling cards at once.
            name: {{ Js::from((string) old('name', $product->name)) }},
            shortDescription: {{ Js::from(old('short_description', $product->short_description ?? '')) }},
            descriptionLength: {{ strlen(trim(strip_tags(old('description', $product->description ?? '')))) }},
            price: '{{ old('price', $product->price) }}',
            salePrice: '{{ old('sale_price', $product->sale_price) }}',
            preview: {{ Js::from($product->image ? Storage::url($product->image) : null) }},
            onFiles(fileList) {
                const file = fileList && fileList[0];
                if (!file || !file.type.startsWith('image/')) return;
                const dt = new DataTransfer(); dt.items.add(file);
                $refs.mainImageInput.files = dt.files;
                const reader = new FileReader();
                reader.onload = e => this.preview = e.target.result;
                reader.readAsDataURL(file);
            },
            clearImage() { this.preview = null; $refs.mainImageInput.value = ''; },
            {{-- Category picker: a chain of plain selects, one per depth, each showing the
                 previous level's children — grows for as long as the chosen node has children,
                 so it works whether the tree is 1 level deep or 5. allSubs is already a full
                 parent_id → children map for EVERY category regardless of depth (not just
                 top-level's own), so nothing server-side had to change for this to generalize. --}}
            allSubs: {{ Js::from($allSubcategories) }},
            categoryTree: {{ Js::from($categoryTree->map(fn($c) => ['id' => $c->id, 'name' => $c->name])->values()) }},
            categoryPath: {{ Js::from($categoryPath) }},
            get categoryLevels() {
                const levels = []; let options = this.categoryTree; let depth = 0;
                while (options && options.length) {
                    levels.push({ depth, options, value: this.categoryPath[depth] ?? '' });
                    const chosen = this.categoryPath[depth];
                    if (!chosen) break;
                    options = this.allSubs[chosen] || [];
                    depth++;
                }
                return levels;
            },
            setCategoryLevel(depth, value) {
                this.categoryPath = this.categoryPath.slice(0, depth);
                if (value) this.categoryPath.push(Number(value));
            },
            // category_id is always the chosen path's root; subcategory_id is however deep it
            // goes (or empty for a top-level-only pick) — same two columns as before, just no
            // longer assumed to be exactly 1 level apart.
            get categoryId() { return this.categoryPath[0] ?? '' },
            get subcategoryId() { return this.categoryPath.length > 1 ? this.categoryPath[this.categoryPath.length - 1] : '' },
            brandId: '{{ old('brand_id', $product->brand_id) }}',
            allBrands: {{ Js::from($brands) }},
            get brandName() { return this.allBrands.find(b => b.id == this.brandId)?.name || ''; },
            livePreviewOpen: false,
            get completenessChecks() {
                return [
                    { label: 'Product name', ok: this.name.trim().length > 0 },
                    { label: 'Main image', ok: !!this.preview },
                    { label: 'Short description', ok: this.shortDescription.trim().length > 0 },
                    { label: 'Full description', ok: this.descriptionLength > 20 },
                    { label: 'Price', ok: parseFloat(this.price) > 0 },
                    { label: 'Category', ok: this.categoryId !== '' },
                ];
            },
            get completenessPercent() {
                const checks = this.completenessChecks;
                return Math.round((checks.filter(c => c.ok).length / checks.length) * 100);
            },
        }"
        @submit="if (productType === 'variable' && combinations.length === 0) { alert('Add at least one color or size for this variable product.'); $event.preventDefault(); }
                 else if (productType === 'bundle' && bundleItems.length === 0) { alert('Add at least one item to this bundle.'); $event.preventDefault(); }">
        @include('admin.products._form')
    </form>
</div>

@push('scripts')
<script>
    function generateProductSku() {
        const nameInput = document.getElementById('product-name-input');
        const skuInput = document.getElementById('product-sku-input');
        const base = (nameInput.value || 'PROD')
            .toUpperCase()
            .replace(/[^A-Z0-9]+/g, '-')
            .replace(/^-+|-+$/g, '')
            .split('-')
            .filter(Boolean)
            .slice(0, 3)
            .join('-');
        const rand = Math.floor(1000 + Math.random() * 9000);
        skuInput.value = `${base || 'PROD'}-${rand}`;
    }
    function autofillProductSeo() {
        const name = document.getElementById('product-name-input')?.value || '';
        const shortDesc = document.querySelector('[name="short_description"]')?.value || '';
        const descriptionHtml = document.querySelector('[name="description"]')?.value || '';
        const plainDescription = descriptionHtml.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();

        const fill = (selector, value) => {
            const el = document.querySelector(selector);
            if (el && !el.value.trim() && value) { el.value = value; return true; }
            return false;
        };

        let count = 0;
        if (fill('[name="meta_title"]', name)) count++;
        if (fill('[name="meta_description"]', shortDesc)) count++;
        if (fill('[name="og_title"]', name)) count++;
        if (fill('[name="og_description"]', shortDesc)) count++;
        if (fill('[name="twitter_title"]', name)) count++;
        if (fill('[name="twitter_description"]', shortDesc)) count++;
        if (fill('[name="image_alt"]', name)) count++;
        if (fill('[name="image_title"]', name)) count++;
        if (fill('[name="ai_summary"]', shortDesc)) count++;
        if (fill('[name="ai_overview"]', plainDescription)) count++;

        // Everything below needs the form's reactive Alpine state (main image preview,
        // brand selection, tag list) — read directly via Alpine's public $data() API
        // rather than duplicating that state here.
        const form = document.getElementById('product-form');
        const data = window.Alpine ? Alpine.$data(form) : null;
        if (data) {
            let imageUrl = '';
            if (data.preview && !data.preview.startsWith('data:') && !data.preview.startsWith('blob:')) {
                imageUrl = data.preview.startsWith('http') ? data.preview : window.location.origin + data.preview;
            }
            if (fill('[name="og_image"]', imageUrl)) count++;
            if (fill('[name="twitter_image"]', imageUrl)) count++;
            if (fill('[name="focus_keyword"]', data.brandName || name.split(' ').slice(0, 3).join(' '))) count++;

            // Tags: select any existing tag whose name appears in the product name or
            // brand — a plain substring match, not a guess, so it never adds a tag the
            // name doesn't actually mention.
            const haystack = (name + ' ' + (data.brandName || '')).toLowerCase();
            data.allTags.forEach((tag) => {
                if (haystack.includes(tag.name.toLowerCase()) && !data.selectedTags.find((t) => t.id === tag.id)) {
                    data.selectedTags.push(tag);
                    count++;
                }
            });
        }

        if (window.productFormToast) productFormToast(true, count > 0 ? `Auto-filled ${count} field(s) — review before saving.` : 'Nothing to fill — fields are already set or there\'s not enough info yet.');
    }
    // once per window: this script re-runs on every Turbo visit, and stacked listeners would save N times
    if (!window.__productFormSaveKey) {
        window.__productFormSaveKey = true;
        document.addEventListener('keydown', function (e) {
            if ((e.ctrlKey || e.metaKey) && e.key === 's') {
                const form = document.getElementById('product-form');
                if (form) { e.preventDefault(); form.requestSubmit(); }
            }
        });
    }
</script>
@endpush
@endsection
