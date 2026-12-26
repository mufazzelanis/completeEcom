{{-- Permission grid: sections › modules › one button per permission. $bulk = show "all / none" buttons. --}}
@php $sid = fn ($s) => 'perm-' . \Illuminate\Support\Str::slug($s); @endphp
<div class="bg-white rounded-2xl shadow-sm p-3 sm:p-4 flex flex-wrap items-center gap-3">
    <div class="relative flex-1 min-w-[14rem]">
        <svg class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
        <input type="search" x-model.debounce.120ms="q" @keydown.enter.prevent placeholder="Find a permission: refund, courier report, tax…" aria-label="Find a permission"
               class="w-full pl-9 pr-3 py-2 text-sm rounded-xl border border-gray-200 bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500">
    </div>
    <div class="flex flex-wrap gap-1" role="group" aria-label="Show">
        @foreach(['all' => 'All', 'on' => 'Allowed', 'off' => 'Not allowed', 'sensitive' => 'Sensitive'] + (empty($bulk) ? ['changed' => 'Changed for this user'] : []) as $k => $l)
            <button type="button" @click="show = '{{ $k }}'" :aria-pressed="show === '{{ $k }}'" :class="show === '{{ $k }}' ? 'bg-gray-800 text-white dark:bg-gray-200 dark:text-gray-900' : 'text-gray-600 hover:bg-gray-100'" class="px-3 py-1.5 rounded-lg text-xs font-medium transition">{{ $l }}</button>
        @endforeach
    </div>
</div>

<div class="lg:grid lg:grid-cols-[13rem_minmax(0,1fr)] gap-4 items-start">
    <nav class="hidden lg:block sticky top-0 bg-white rounded-2xl shadow-sm p-2" aria-label="Permission sections">
        @foreach($matrix as $section => $modules)
            <button type="button" @click="jump('{{ $sid($section) }}')" class="w-full text-left px-3 py-2 rounded-lg hover:bg-gray-50 transition">
                <span class="flex items-center justify-between gap-2 text-sm text-gray-700"><span class="truncate">{{ $section }}</span><span class="text-xs text-gray-400 tabular-nums" x-text="sectionCount(@js($section))"></span></span>
                <span class="block h-1 rounded-full bg-gray-200 mt-1.5 overflow-hidden"><span class="block h-full bg-indigo-500 rounded-full transition-all" :style="'width:' + sectionPct(@js($section)) + '%'"></span></span>
            </button>
        @endforeach
    </nav>

    <div class="space-y-4 min-w-0">
        @foreach($matrix as $section => $modules)
            <section id="{{ $sid($section) }}" x-show="sectionVisible(@js($section))" class="bg-white rounded-2xl shadow-sm scroll-mt-4">
                <header class="flex items-center justify-between gap-3 px-4 py-3 border-b border-gray-100">
                    <button type="button" @click="closed[@js($section)] = !closed[@js($section)]" :aria-expanded="open(@js($section))" class="flex items-center gap-2 min-w-0 text-left">
                        <svg class="w-4 h-4 text-gray-400 transition-transform shrink-0" :class="open(@js($section)) ? '' : '-rotate-90'" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                        <h2 class="font-semibold text-gray-800 truncate">{{ $section }}</h2>
                        <span class="text-xs text-gray-400 tabular-nums" x-text="sectionCount(@js($section))"></span>
                    </button>
                    @if(!empty($bulk))
                        <div class="flex gap-3 text-xs font-medium shrink-0">
                            <button type="button" @click="setMany(ids(@js($section)), true)" class="text-indigo-600 hover:underline">Allow all</button>
                            <button type="button" @click="setMany(ids(@js($section)), false)" class="text-gray-500 hover:underline">Clear</button>
                        </div>
                    @endif
                </header>
                <div x-show="open(@js($section))" class="divide-y divide-gray-100">
                    @foreach($modules as $key => $m)
                        <div x-show="moduleVisible('{{ $key }}')" class="px-4 py-3 sm:flex sm:gap-4">
                            <div class="sm:w-48 shrink-0 mb-2 sm:mb-0 flex sm:block items-center justify-between gap-2">
                                <p class="text-sm font-medium text-gray-700 leading-snug">{{ str_replace('Reports · ', '', $m['label']) }}</p>
                                @if(!empty($bulk))
                                    <button type="button" @click="setMany(PERM_GRID.modules['{{ $key }}'], !moduleAll('{{ $key }}'))" class="text-xs text-gray-400 hover:text-indigo-600 tabular-nums"><span x-text="moduleCount('{{ $key }}')"></span> · <span x-text="moduleAll('{{ $key }}') ? 'clear' : 'allow all'"></span></button>
                                @else
                                    <span class="text-xs text-gray-400 tabular-nums" x-text="moduleCount('{{ $key }}')"></span>
                                @endif
                            </div>
                            <div class="flex flex-wrap gap-1.5 content-start">
                                @foreach($m['items'] as $i)
                                    <button type="button" role="checkbox" x-show="visible({{ $i['id'] }})" @click="toggle({{ $i['id'] }})" :aria-checked="allowedNow({{ $i['id'] }})" :class="cls({{ $i['id'] }})" :title="tip({{ $i['id'] }})"
                                            class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg text-xs font-medium border transition focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" :d="icon({{ $i['id'] }})"/></svg>
                                        {{ $i['label'] }}
                                        @if($i['danger'])<span class="w-1.5 h-1.5 rounded-full bg-red-500 shrink-0" title="Sensitive"></span><span class="sr-only">(sensitive)</span>@endif
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endforeach
        <p x-show="!Object.keys(PERM_GRID.sections).some(s => sectionVisible(s))" x-cloak class="bg-white rounded-2xl shadow-sm p-8 text-center text-sm text-gray-500">No permission matches. Clear the search or choose “All”.</p>
    </div>
</div>
