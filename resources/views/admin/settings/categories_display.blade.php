@extends('admin.settings.layout')
@section('settings-title', 'Category Display')

{{-- How categories are shown to shoppers: the home "Shop by Category" section (design, which
     categories, what each card says) and the All Categories page. Read by
     App\Support\CategoryShowcase and partials/home/categories.blade.php. --}}
@php
    $tree = \App\Support\CategoryShowcase::tree();
    $picked = \App\Support\CategoryShowcase::selectedIds();
    $homeStyle = \App\Support\CategoryShowcase::homeStyle();
    $pageStyle = \App\Support\CategoryShowcase::pageStyle();
    $styleInfo = [
        'cards' => ['Photo cards', 'Picture, name, product count and sub-categories. Two swipeable rows on phones, 6 × 2 grid on desktop.'],
        'bento' => ['Magazine (bento)', 'The first category as a big hero tile, the rest as photo tiles with the name over the picture.'],
        'circles' => ['Story circles', 'One swipeable row of round pictures with an animated ring — like social stories.'],
        'chips' => ['Compact chips', 'Small pills with icon, name and count. Lightest — takes the least space.'],
    ];
@endphp

@section('settings-content')
<form method="POST" action="{{ route('admin.settings.update', 'categories_display') }}"
      x-data="{
          style: @js($homeStyle),
          page: @js($pageStyle),
          source: @js(setting('home_categories_source', 'auto')),
          picked: @js($picked),
          filter: '',
          toggle(id) { const i = this.picked.indexOf(id); i === -1 ? this.picked.push(id) : this.picked.splice(i, 1); },
          move(id, d) { const i = this.picked.indexOf(id), j = i + d; if (i < 0 || j < 0 || j >= this.picked.length) return; [this.picked[i], this.picked[j]] = [this.picked[j], this.picked[i]]; },
      }">
@csrf @method('PATCH')
<input type="hidden" name="home_categories_ids" :value="picked.join(',')">

{{-- ── Home section ── --}}
<div class="bg-white rounded-xl shadow-sm border p-6 space-y-5">
    <div class="flex items-start justify-between gap-3 pb-2 border-b">
        <div>
            <h2 class="text-base font-semibold text-gray-900">Home page — "Shop by Category"</h2>
            <p class="text-xs text-gray-500 mt-0.5">Pick a design. Changes show on the home page as soon as you save.</p>
        </div>
        <a href="{{ route('home') }}#hk-title" target="_blank" rel="noopener" class="shrink-0 text-xs font-semibold text-orange-600 hover:underline">Preview home ↗</a>
    </div>

    <label class="flex items-center gap-2 cursor-pointer">
        <input type="hidden" name="home_categories_enabled" value="0">
        <input type="checkbox" name="home_categories_enabled" value="1" class="rounded text-orange-600" @checked(setting('home_categories_enabled', '1') == '1')>
        <span class="text-sm font-medium text-gray-700">Show the category section on the home page</span>
    </label>

    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3">
        @foreach($styleInfo as $key => [$label, $desc])
            <label class="cd-opt" :class="style === '{{ $key }}' && 'is-on'">
                <input type="radio" name="home_categories_style" value="{{ $key }}" x-model="style" class="sr-only">
                <span class="cd-prev cd-prev--{{ $key }}" aria-hidden="true">
                    @if($key === 'cards')
                        @for($i = 0; $i < 6; $i++)<i><b></b><s></s></i>@endfor
                    @elseif($key === 'bento')
                        @for($i = 0; $i < 5; $i++)<i></i>@endfor
                    @elseif($key === 'circles')
                        @for($i = 0; $i < 5; $i++)<i></i>@endfor
                    @else
                        @for($i = 0; $i < 7; $i++)<i></i>@endfor
                    @endif
                </span>
                <span class="flex items-center justify-between gap-2 mt-2.5">
                    <span class="text-sm font-semibold text-gray-800">{{ $label }}</span>
                    <span class="cd-dot"></span>
                </span>
                <span class="block text-xs text-gray-500 mt-0.5 leading-snug">{{ $desc }}</span>
            </label>
        @endforeach
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Section title</label>
            <input type="text" name="home_categories_title" value="{{ setting('home_categories_title') }}" placeholder="Shop by Category" class="w-full border rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-orange-500">
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Subtitle (Bangla works)</label>
            <input type="text" name="home_categories_subtitle" value="{{ setting('home_categories_subtitle') }}" placeholder="ক্যাটাগরি বেছে নিন — সব পণ্য এক জায়গায়" class="w-full border rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-orange-500">
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">How many categories</label>
            <input type="number" name="home_categories_limit" min="4" max="24" value="{{ setting('home_categories_limit', 12) }}" class="w-full border rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-orange-500">
            <p class="text-xs text-gray-400 mt-1">4–24. 12 fills the photo-card grid exactly (11 categories + "All categories").</p>
        </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        @foreach([
            'home_categories_show_count' => ['Show product counts', 'e.g. "628 items"'],
            'home_categories_show_subs' => ['Show sub-categories', 'A few sub-category names on each card'],
            'home_categories_hide_empty' => ['Hide empty categories', 'Categories with no products for sale are left out (home and All Categories page)'],
            'home_categories_animate' => ['Animations', 'Cards rise in one by one as the section scrolls into view'],
        ] as $key => [$label, $hint])
            <label class="flex items-start gap-2.5 border rounded-xl p-3 cursor-pointer hover:bg-gray-50">
                <input type="hidden" name="{{ $key }}" value="0">
                <input type="checkbox" name="{{ $key }}" value="1" class="mt-0.5 rounded text-orange-600" @checked(setting($key, '1') == '1')>
                <span><span class="block text-sm font-medium text-gray-800">{{ $label }}</span><span class="block text-xs text-gray-500">{{ $hint }}</span></span>
            </label>
        @endforeach
    </div>
</div>

{{-- ── Which categories ── --}}
<div class="bg-white rounded-xl shadow-sm border p-6 space-y-4">
    <h2 class="text-base font-semibold text-gray-900 pb-2 border-b">Which categories show on the home page</h2>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <label class="flex items-start gap-3 border rounded-xl p-4 cursor-pointer transition" :class="source === 'auto' ? 'border-orange-500 bg-orange-50' : 'border-gray-200'">
            <input type="radio" name="home_categories_source" value="auto" x-model="source" class="mt-1">
            <span><span class="block text-sm font-semibold text-gray-800">Automatic</span><span class="block text-xs text-gray-500 mt-0.5">Top-level categories in their sort order (Catalog → Categories).</span></span>
        </label>
        <label class="flex items-start gap-3 border rounded-xl p-4 cursor-pointer transition" :class="source === 'manual' ? 'border-orange-500 bg-orange-50' : 'border-gray-200'">
            <input type="radio" name="home_categories_source" value="manual" x-model="source" class="mt-1">
            <span><span class="block text-sm font-semibold text-gray-800">Pick by hand</span><span class="block text-xs text-gray-500 mt-0.5">Choose the categories and their order yourself.</span></span>
        </label>
    </div>

    <div x-show="source === 'manual'" x-cloak class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div>
            <div class="flex items-center justify-between mb-2">
                <p class="text-sm font-semibold text-gray-700">All categories</p>
                <input type="search" x-model="filter" placeholder="Filter…" class="border rounded-lg px-2.5 py-1 text-xs w-36">
            </div>
            <div class="border rounded-xl divide-y max-h-80 overflow-y-auto">
                @foreach($tree as $c)
                    <label class="flex items-center gap-2.5 px-3 py-2 text-sm cursor-pointer hover:bg-gray-50" x-show="!filter || @js(mb_strtolower($c['name'])).includes(filter.toLowerCase())">
                        <input type="checkbox" class="rounded text-orange-600" :checked="picked.includes({{ $c['id'] }})" @change="toggle({{ $c['id'] }})">
                        <span>{{ $c['icon'] }}</span>
                        <span class="flex-1 truncate">{{ $c['name'] }}</span>
                        <span class="text-xs {{ $c['total'] ? 'text-gray-400' : 'text-red-400' }}">{{ $c['total'] }} items</span>
                    </label>
                @endforeach
            </div>
        </div>
        <div>
            <p class="text-sm font-semibold text-gray-700 mb-2">Shown, in this order <span class="text-gray-400 font-normal" x-text="'(' + picked.length + ')'"></span></p>
            <ol class="border rounded-xl divide-y min-h-[3rem]">
                <template x-for="(id, i) in picked" :key="id">
                    <li class="flex items-center gap-2 px-3 py-2 text-sm">
                        <span class="w-5 text-xs text-gray-400" x-text="i + 1"></span>
                        <span class="flex-1 truncate" x-text="({{ Js::from($tree->pluck('name', 'id')) }})[id] || ('#' + id)"></span>
                        <button type="button" @click="move(id, -1)" :disabled="i === 0" class="w-7 h-7 rounded border text-gray-500 disabled:opacity-30" aria-label="Move up">↑</button>
                        <button type="button" @click="move(id, 1)" :disabled="i === picked.length - 1" class="w-7 h-7 rounded border text-gray-500 disabled:opacity-30" aria-label="Move down">↓</button>
                        <button type="button" @click="toggle(id)" class="w-7 h-7 rounded border text-red-500" aria-label="Remove">✕</button>
                    </li>
                </template>
                <li x-show="!picked.length" class="px-3 py-3 text-xs text-gray-400">Tick categories on the left. Nothing ticked = automatic.</li>
            </ol>
        </div>
    </div>
</div>

{{-- ── All Categories page ── --}}
<div class="bg-white rounded-xl shadow-sm border p-6 space-y-4">
    <div class="flex items-start justify-between gap-3 pb-2 border-b">
        <h2 class="text-base font-semibold text-gray-900">All Categories page</h2>
        <a href="{{ route('categories.index') }}" target="_blank" rel="noopener" class="shrink-0 text-xs font-semibold text-orange-600 hover:underline">Preview page ↗</a>
    </div>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <label class="flex items-start gap-3 border rounded-xl p-4 cursor-pointer transition" :class="page === 'showcase' ? 'border-orange-500 bg-orange-50' : 'border-gray-200'">
            <input type="radio" name="categories_page_style" value="showcase" x-model="page" class="mt-1">
            <span><span class="block text-sm font-semibold text-gray-800">Showcase (recommended)</span><span class="block text-xs text-gray-500 mt-0.5">Search box, quick-jump chips, photo-banner cards with every sub-category and its product count.</span></span>
        </label>
        <label class="flex items-start gap-3 border rounded-xl p-4 cursor-pointer transition" :class="page === 'classic' ? 'border-orange-500 bg-orange-50' : 'border-gray-200'">
            <input type="radio" name="categories_page_style" value="classic" x-model="page" class="mt-1">
            <span><span class="block text-sm font-semibold text-gray-800">Classic list</span><span class="block text-xs text-gray-500 mt-0.5">The earlier compact cards with sub-category pills.</span></span>
        </label>
    </div>
</div>

<div class="flex justify-end">
    <button type="submit" class="px-6 py-2.5 bg-orange-600 text-white rounded-lg text-sm font-semibold hover:bg-orange-700">Save Category Display</button>
</div>
</form>

<style>
    .cd-opt { display: block; padding: .75rem; border-radius: .9rem; border: 1.5px solid #e5e7eb; cursor: pointer; transition: border-color .15s, box-shadow .15s, transform .15s; }
    .cd-opt:hover { transform: translateY(-2px); }
    .cd-opt.is-on { border-color: rgb(var(--brand-500)); box-shadow: 0 0 0 3px rgb(var(--brand-500) / .15); }
    .cd-dot { width: 1rem; height: 1rem; border-radius: 50%; border: 2px solid #d1d5db; flex-shrink: 0; }
    .cd-opt.is-on .cd-dot { border: 5px solid rgb(var(--brand-600)); }
    .cd-prev { display: grid; gap: 4px; height: 5.2rem; padding: 6px; border-radius: .6rem; background: #f8fafc; overflow: hidden; }
    .cd-prev i { display: block; border-radius: 4px; background: linear-gradient(135deg, rgb(var(--brand-200)), rgb(var(--brand-400))); }
    .cd-prev--cards { grid-template-columns: repeat(3, 1fr); grid-template-rows: repeat(2, 1fr); }
    .cd-prev--cards i { background: #fff; box-shadow: inset 0 0 0 1px #e2e8f0; display: flex; flex-direction: column; overflow: hidden; }
    .cd-prev--cards b { flex: 1; background: linear-gradient(135deg, rgb(var(--brand-100)), rgb(var(--brand-300))); }
    .cd-prev--cards s { height: 5px; margin: 3px; width: 60%; border-radius: 2px; background: #94a3b8; }
    .cd-prev--bento { grid-template-columns: repeat(4, 1fr); grid-template-rows: repeat(2, 1fr); }
    .cd-prev--bento i:first-child { grid-column: span 2; grid-row: span 2; background: linear-gradient(135deg, rgb(var(--brand-400)), rgb(var(--brand-700))); }
    .cd-prev--bento i:nth-child(3), .cd-prev--bento i:nth-child(5) { background: linear-gradient(135deg, rgb(var(--secondary-200)), rgb(var(--secondary-400))); }
    .cd-prev--circles { grid-template-columns: repeat(5, 1fr); align-items: center; }
    .cd-prev--circles i { aspect-ratio: 1; border-radius: 50%; background: #fff; box-shadow: 0 0 0 2px rgb(var(--brand-500)), inset 0 0 0 3px #fff; background-image: linear-gradient(135deg, rgb(var(--brand-100)), rgb(var(--brand-300))); }
    .cd-prev--chips { display: flex; flex-wrap: wrap; align-content: center; gap: 5px; }
    .cd-prev--chips i { height: 14px; border-radius: 999px; background: rgb(var(--brand-100)); box-shadow: inset 0 0 0 1px rgb(var(--brand-300)); }
    .cd-prev--chips i:nth-child(odd) { width: 34%; } .cd-prev--chips i:nth-child(even) { width: 24%; }
    .dark .cd-opt { border-color: #374151; }
    .dark .cd-opt.is-on { border-color: rgb(var(--brand-500)); }
    .dark .cd-dot { border-color: #4b5563; }
    .dark .cd-opt.is-on .cd-dot { border-color: rgb(var(--brand-600)); }
    .dark .cd-prev { background: #1f2937; }
    .dark .cd-prev--cards i { background: #111827; box-shadow: inset 0 0 0 1px #374151; }
</style>
@endsection
