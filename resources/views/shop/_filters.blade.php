{{--
    Shop sidebar filters — progressive enhancement throughout: every control is a normal
    radio/checkbox/number input inside a plain GET <form>, so it works with JS entirely off
    (same as before). With JS on, `$drawer ? false : true` ($autoSubmit) wires each control to
    submit the moment it changes — Turbo Drive (already active site-wide, see layouts/app's
    turbo-visit-control usage) turns that into a smooth morph-navigation rather than a hard
    reload, so results update live without an extra "Apply" click. Used in two places
    (shop/index.blade.php): the always-visible desktop sidebar ($drawer=false, auto-submit) and
    the mobile slide-over sheet ($drawer=true — choose several things, then one sticky "Apply").
--}}
@once
<style>
    /* Dual-handle price slider: two overlapping <input type=range> with the track itself
       made click-through (pointer-events:none on the input) so only each thumb — re-enabled
       individually below — is grabbable; otherwise the top slider would swallow every click/
       drag before it could ever reach the one underneath. */
    .price-range::-webkit-slider-thumb { -webkit-appearance: none; pointer-events: auto; width: 16px; height: 16px; border-radius: 9999px; background: #f97316; border: 2px solid #fff; box-shadow: 0 1px 3px rgba(0,0,0,.3); cursor: pointer; }
    .price-range::-moz-range-thumb { pointer-events: auto; width: 16px; height: 16px; border-radius: 9999px; background: #f97316; border: 2px solid #fff; box-shadow: 0 1px 3px rgba(0,0,0,.3); cursor: pointer; }
    .price-range::-webkit-slider-runnable-track { background: transparent; }
    .price-range::-moz-range-track { background: transparent; }
</style>
@endonce
@php $autoSubmit = ! ($drawer ?? false); @endphp
<form action="{{ route('shop.index') }}" method="GET" id="{{ ($drawer ?? false) ? 'filter-form-drawer' : 'filter-form' }}"
    x-data="{
        autoSubmit: {{ $autoSubmit ? 'true' : 'false' }},
        priceTimer: null,
        submitNow() { if (this.autoSubmit) this.$root.requestSubmit(); },
        submitSoon() { if (!this.autoSubmit) return; clearTimeout(this.priceTimer); this.priceTimer = setTimeout(() => this.$root.requestSubmit(), 500); },
    }">

    <div class="mb-5">
        <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider mb-2">Search</label>
        <div class="relative">
            <svg class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 10a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Search products..."
                class="w-full border border-gray-200 rounded-lg pl-9 pr-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500">
        </div>
    </div>

    <div class="mb-5">
        <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider mb-2">Quick Filters</label>
        <div class="space-y-1">
            @foreach([
                ['in_stock', 'In Stock Only', 'M5 13l4 4L19 7'],
                ['on_sale', 'On Sale', 'M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z'],
                ['featured', 'Featured', 'M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.196-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118l-3.976-2.888c-.783-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z'],
            ] as [$name, $label, $icon])
                <label class="flex items-center gap-2.5 cursor-pointer select-none rounded-lg px-2 py-1.5 -mx-2 transition {{ request()->boolean($name) ? 'bg-orange-50' : 'hover:bg-gray-50' }}">
                    <input type="checkbox" name="{{ $name }}" value="1" {{ request()->boolean($name) ? 'checked' : '' }}
                        @change="submitNow()" class="rounded text-orange-500 focus:ring-orange-500 focus:ring-offset-0">
                    <svg class="w-4 h-4 {{ request()->boolean($name) ? 'text-orange-500' : 'text-gray-400' }} flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="{{ $icon }}"/></svg>
                    <span class="text-sm {{ request()->boolean($name) ? 'text-orange-700 font-medium' : 'text-gray-700' }}">{{ $label }}</span>
                </label>
            @endforeach
        </div>
    </div>

    <div class="mb-5" x-data="{ expanded: true }">
        <button type="button" @click="expanded = !expanded"
            class="flex items-center justify-between w-full text-xs font-semibold text-gray-500 uppercase tracking-wider mb-2">
            <span>Category</span>
            <svg class="w-3.5 h-3.5 transition-transform" :class="expanded ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
        </button>
        <div x-show="expanded" x-collapse class="space-y-0.5 max-h-64 overflow-y-auto pr-1 -mr-1">
            {{-- request()->query('category') ?? the bound $category's own slug — on a dedicated
                 /shop/category/{category} page there is no ?category= query string at all (the
                 category comes from the route itself), so without this fallback NONE of these
                 radios reflected the page actually being filtered to it: "All Categories" showed
                 checked instead, and that's the value a submit here when changing some OTHER
                 filter (price, brand, sort…) silently carried along — broadening the results to
                 every category and making the category filter look totally broken. Same fallback
                 the Brand section below already used for /brand/{brand}. --}}
            @php $currentCategorySlug = request()->query('category') ?? ($category->slug ?? null); @endphp
            @php $noCat = !$currentCategorySlug; @endphp
            <label class="flex items-center justify-between gap-2 cursor-pointer rounded-lg px-2 py-1.5 -mx-2 transition {{ $noCat ? 'bg-orange-50 border-l-2 border-orange-500' : 'hover:bg-gray-50 border-l-2 border-transparent' }}">
                <span class="flex items-center gap-2 min-w-0">
                    <input type="radio" name="category" value="" {{ $noCat ? 'checked' : '' }} @change="submitNow()" class="text-orange-500 focus:ring-orange-500 flex-shrink-0">
                    <span class="text-sm {{ $noCat ? 'text-orange-700 font-semibold' : 'text-gray-700' }} truncate">All Categories</span>
                </span>
            </label>
            @foreach($categories as $cat)
                @php $catOn = $currentCategorySlug === $cat->slug; @endphp
                <label class="flex items-center justify-between gap-2 cursor-pointer rounded-lg px-2 py-1.5 -mx-2 transition {{ $catOn ? 'bg-orange-50 border-l-2 border-orange-500' : 'hover:bg-gray-50 border-l-2 border-transparent' }}">
                    <span class="flex items-center gap-2 min-w-0">
                        <input type="radio" name="category" value="{{ $cat->slug }}" {{ $catOn ? 'checked' : '' }} @change="submitNow()" class="text-orange-500 focus:ring-orange-500 flex-shrink-0">
                        <span class="text-sm {{ $catOn ? 'text-orange-700 font-semibold' : 'text-gray-700' }} truncate">{{ $cat->name }}</span>
                    </span>
                    <span class="text-xs {{ $catOn ? 'text-orange-500' : 'text-gray-400' }} tabular-nums flex-shrink-0">{{ $cat->products_count }}</span>
                </label>
                @foreach($cat->children as $child)
                    @php $childOn = $currentCategorySlug === $child->slug; @endphp
                    <label class="flex items-center justify-between gap-2 cursor-pointer rounded-lg px-2 py-1.5 pl-6 -mx-2 transition {{ $childOn ? 'bg-orange-50 border-l-2 border-orange-500' : 'hover:bg-gray-50 border-l-2 border-transparent' }}">
                        <span class="flex items-center gap-2 min-w-0">
                            <input type="radio" name="category" value="{{ $child->slug }}" {{ $childOn ? 'checked' : '' }} @change="submitNow()" class="text-orange-500 focus:ring-orange-500 flex-shrink-0 w-3.5 h-3.5">
                            <span class="text-[13px] {{ $childOn ? 'text-orange-700 font-semibold' : 'text-gray-500' }} truncate">{{ $child->name }}</span>
                        </span>
                        <span class="text-xs {{ $childOn ? 'text-orange-500' : 'text-gray-400' }} tabular-nums flex-shrink-0">{{ $child->products_count }}</span>
                    </label>
                @endforeach
            @endforeach
        </div>
    </div>

    @if($brands->count() > 0)
    <div class="mb-5" x-data="{ expanded: true }">
        <button type="button" @click="expanded = !expanded"
            class="flex items-center justify-between w-full text-xs font-semibold text-gray-500 uppercase tracking-wider mb-2">
            <span>Brand</span>
            <svg class="w-3.5 h-3.5 transition-transform" :class="expanded ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
        </button>
        <div x-show="expanded" x-collapse class="space-y-0.5 max-h-48 overflow-y-auto pr-1 -mr-1">
            {{-- request()->query('brand'), not request('brand') — on /brand/{brand} the route
                 parameter is also named "brand", so the plain helper resolved the bound Brand
                 model instead of the (absent) query string there, and no slug ever matched it:
                 every radio here silently showed unchecked on a page that's visiting a brand. --}}
            @php $noBrand = !(request()->query('brand') ?? ($currentBrand->slug ?? null)); @endphp
            <label class="flex items-center gap-2 cursor-pointer rounded-lg px-2 py-1.5 -mx-2 transition {{ $noBrand ? 'bg-orange-50 border-l-2 border-orange-500' : 'hover:bg-gray-50 border-l-2 border-transparent' }}">
                <input type="radio" name="brand" value="" {{ $noBrand ? 'checked' : '' }} @change="submitNow()" class="text-orange-500 focus:ring-orange-500">
                <span class="text-sm {{ $noBrand ? 'text-orange-700 font-semibold' : 'text-gray-700' }} truncate">All Brands</span>
            </label>
            @foreach($brands as $brand)
                @php $brandOn = (request()->query('brand') ?? ($currentBrand->slug ?? null)) === $brand->slug; @endphp
                <label class="flex items-center gap-2 cursor-pointer rounded-lg px-2 py-1.5 -mx-2 transition {{ $brandOn ? 'bg-orange-50 border-l-2 border-orange-500' : 'hover:bg-gray-50 border-l-2 border-transparent' }}">
                    <input type="radio" name="brand" value="{{ $brand->slug }}" {{ $brandOn ? 'checked' : '' }} @change="submitNow()" class="text-orange-500 focus:ring-orange-500">
                    <span class="text-sm {{ $brandOn ? 'text-orange-700 font-semibold' : 'text-gray-700' }} truncate">{{ $brand->name }}</span>
                </label>
            @endforeach
        </div>
    </div>
    @endif

    {{-- Dual-handle slider as a visual, quick-drag layer over the same min/max number
         inputs — no new JS dependency, two native <input type=range> kept in sync with the
         real fields via Alpine so a screen reader / no-JS visitor still gets plain, fully
         usable number boxes; the slider just makes "roughly this price range" a one-gesture
         thing instead of typing two numbers. --}}
    <div class="mb-5" x-data="{
            max: {{ max(1, (int) ($priceMax ?? 10000)) }},
            lo: {{ (int) request('min_price', 0) }},
            hi: {{ request()->filled('max_price') ? (int) request('max_price') : (int) max(1, (int) ($priceMax ?? 10000)) }},
            get loPct() { return this.max ? (this.lo / this.max * 100) : 0 },
            get hiPct() { return this.max ? (this.hi / this.max * 100) : 100 },
            clampLo() { if (this.lo > this.hi) this.lo = this.hi; if (this.lo < 0) this.lo = 0; },
            clampHi() { if (this.hi < this.lo) this.hi = this.lo; if (this.hi > this.max) this.hi = this.max; },
        }">
        <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider mb-2">Price Range (৳)</label>

        <div class="relative h-1.5 mb-4 mt-3">
            <div class="absolute inset-0 rounded-full bg-gray-200"></div>
            <div class="absolute h-full rounded-full bg-orange-500" :style="`left:${loPct}%; right:${100 - hiPct}%`"></div>
            <input type="range" min="0" :max="max" step="{{ max(1, round(($priceMax ?? 1000) / 200)) }}" x-model.number="lo"
                @input="clampLo()" @change="submitNow()"
                class="price-range absolute inset-x-0 top-1/2 -translate-y-1/2 w-full appearance-none bg-transparent pointer-events-none">
            <input type="range" min="0" :max="max" step="{{ max(1, round(($priceMax ?? 1000) / 200)) }}" x-model.number="hi"
                @input="clampHi()" @change="submitNow()"
                class="price-range absolute inset-x-0 top-1/2 -translate-y-1/2 w-full appearance-none bg-transparent pointer-events-none">
        </div>

        <div class="flex items-center gap-2">
            <input type="number" name="min_price" x-model.number="lo" @input.debounce.500ms="clampLo(); submitSoon()" placeholder="Min" min="0"
                class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500">
            <span class="text-gray-400 text-sm">–</span>
            <input type="number" name="max_price" x-model.number="hi" @input.debounce.500ms="clampHi(); submitSoon()" placeholder="Max" min="0"
                class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500">
        </div>
    </div>

    @if($tags->count() > 0)
    <div class="mb-5" x-data="{ expanded: false }">
        <button type="button" @click="expanded = !expanded"
            class="flex items-center justify-between w-full text-xs font-semibold text-gray-500 uppercase tracking-wider mb-2">
            <span>Tags</span>
            <svg class="w-3.5 h-3.5 transition-transform" :class="expanded ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
        </button>
        <div x-show="expanded" x-collapse class="flex flex-wrap gap-1.5">
            @foreach($tags->take(20) as $tag)
                <label class="cursor-pointer">
                    <input type="radio" name="tag" value="{{ $tag->slug }}"
                        {{ request('tag') === $tag->slug ? 'checked' : '' }} @change="submitNow()" class="sr-only peer">
                    <span class="inline-block px-2.5 py-1 rounded-full text-xs border border-gray-200 text-gray-600 peer-checked:bg-orange-500 peer-checked:text-white peer-checked:border-orange-500 hover:border-orange-300 transition cursor-pointer">{{ $tag->name }}</span>
                </label>
            @endforeach
            <label class="cursor-pointer">
                <input type="radio" name="tag" value="" {{ !request('tag') ? 'checked' : '' }} @change="submitNow()" class="sr-only peer">
                <span class="inline-block px-2.5 py-1 rounded-full text-xs border border-gray-200 text-gray-500 peer-checked:bg-gray-700 peer-checked:text-white peer-checked:border-gray-700 hover:border-gray-400 transition cursor-pointer">All</span>
            </label>
        </div>
    </div>
    @endif

    <div class="mb-5">
        <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider mb-2">Sort By</label>
        <select name="sort" @change="submitNow()" class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500">
            @php $defaultSort = request()->filled('search') ? 'relevance' : \App\Support\Popularity::defaultSort(); $curSort = request('sort', $defaultSort) === 'popular' ? 'trending' : request('sort', $defaultSort); @endphp
            @if(request()->filled('search'))
            <option value="relevance"  {{ request('sort', $defaultSort) === 'relevance' ? 'selected' : '' }}>Best match</option>
            @endif
            <option value="trending"   {{ $curSort === 'trending'   ? 'selected' : '' }}>🔥 Trending</option>
            <option value="latest"     {{ $curSort === 'latest'     ? 'selected' : '' }}>Newest</option>
            <option value="price_low"  {{ request('sort') === 'price_low'  ? 'selected' : '' }}>Price: Low to High</option>
            <option value="price_high" {{ request('sort') === 'price_high' ? 'selected' : '' }}>Price: High to Low</option>
            <option value="name"       {{ request('sort') === 'name'       ? 'selected' : '' }}>Name A–Z</option>
        </select>
    </div>

    @unless($drawer ?? false)
    <button type="submit" class="w-full bg-orange-500 text-white py-2.5 rounded-lg text-sm font-medium hover:bg-orange-600 transition">
        Apply Filters
    </button>
    @if($activeFilters > 0)
        <a href="{{ route('shop.index') }}" class="block text-center text-sm text-gray-500 mt-2 hover:text-gray-700">Clear All Filters</a>
    @endif
    @endunless
</form>
