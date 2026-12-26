{{-- Report Center top bar: breadcrumb + "find any report" search (all 75, by name or purpose;
     "/" or Ctrl+K focuses it). Used by the overview and every report page. --}}
@php $reportIndex = \App\Reports\ReportRegistry::index(\App\Support\Access\Access::reports(auth()->user())); @endphp
<div class="flex flex-wrap items-center justify-between gap-3">
    <nav class="flex items-center gap-1.5 text-sm text-gray-500 min-w-0" aria-label="Breadcrumb">
        @if(auth()->user()->canRoute('admin.reports.index'))<a href="{{ route('admin.reports.index') }}" class="hover:text-indigo-600 font-medium">Report Center</a>@else<span class="font-medium">Report Center</span>@endif
        @isset($cat)
            <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
            <a href="{{ route('admin.reports.category', $def->category) }}" class="hover:text-indigo-600 truncate">{{ $cat['label'] }}</a>
        @endisset
    </nav>

    <div class="relative w-full sm:w-80" x-data="{
            q: '', open: false, i: 0, all: @js($reportIndex),
            get hits() {
                const t = this.q.trim().toLowerCase();
                if (!t) return [];
                return this.all.filter(r => (r.t + ' ' + r.p + ' ' + r.g).toLowerCase().includes(t)).slice(0, 10);
            },
            go(r) { if (r) window.Turbo ? Turbo.visit(r.u) : (location.href = r.u); },
        }"
        @keydown.window="if ((($event.key === 'k' && ($event.ctrlKey || $event.metaKey)) || ($event.key === '/' && !['INPUT','TEXTAREA','SELECT'].includes(document.activeElement.tagName)))) { $event.preventDefault(); $refs.q.focus(); }"
        @click.outside="open = false">
        <svg class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
        <input x-ref="q" x-model="q" @focus="open = true" @input="open = true; i = 0"
               @keydown.arrow-down.prevent="i = Math.min(i + 1, hits.length - 1)" @keydown.arrow-up.prevent="i = Math.max(i - 1, 0)"
               @keydown.enter.prevent="go(hits[i])" @keydown.escape="open = false; $el.blur()"
               type="search" placeholder="Find a report… ( / )" aria-label="Find a report"
               class="w-full pl-9 pr-3 py-2 text-sm rounded-xl border border-gray-200 bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500">
        <div x-show="open && q.trim()" x-cloak class="absolute z-30 mt-1 w-full bg-white rounded-xl shadow-xl ring-1 ring-black/5 dark:ring-white/10 overflow-hidden max-h-96 overflow-y-auto">
            <template x-for="(r, n) in hits" :key="r.c + r.s">
                <a :href="r.u" @mouseenter="i = n" :class="i === n ? 'bg-indigo-50' : ''" class="block px-3 py-2">
                    <p class="text-sm font-medium text-gray-800" x-text="r.t"></p>
                    <p class="text-xs text-gray-500 truncate"><span x-text="r.g"></span> · <span x-text="r.p"></span></p>
                </a>
            </template>
            <p x-show="!hits.length" class="px-3 py-3 text-sm text-gray-500">No report matches.</p>
        </div>
    </div>
</div>
