@if(auth()->user()->canRoute('admin.cache.clear'))
<div class="relative hidden sm:block" x-data="{ open: false }" @keydown.escape.window="open = false">
    <button type="button" class="adm-ico" @click="open = !open" :aria-expanded="open.toString()" aria-haspopup="true" aria-label="Clear cache" title="Clear cache">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
    </button>
    <div x-show="open" x-cloak @click.outside="open = false" x-transition.origin.top.right.duration.120ms class="a-card absolute right-0 top-full mt-2 w-64 p-1.5 z-50">
        <p class="px-3 pt-1.5 pb-1 text-sm font-semibold text-gray-800 dark:text-gray-100">Clear cache</p>
        @include('partials.admin.cache-actions')
    </div>
</div>
@endif
