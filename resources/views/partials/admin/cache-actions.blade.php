{{-- The three "Clear cache" choices (App\Support\CacheCleaner). Sent in the background, so a form being
     filled in on the page behind is not lost. --}}
<div x-data="{
        busy: '', note: '', bad: false,
        async clear(scope, url) {
            if (this.busy) return;
            this.busy = scope; this.note = ''; this.bad = false;
            try {
                const r = await fetch(url, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content } });
                const d = await r.json().catch(() => ({}));
                this.bad = ! r.ok;
                this.note = r.ok ? d.message : (r.status === 419 ? 'Your session ended. Reload the page and try again.' : r.status === 429 ? 'Too many tries. Wait a minute.' : 'The cache was not cleared. Try again.');
            } catch (e) { this.bad = true; this.note = 'No connection. Try again.'; }
            this.busy = '';
        }
     }">
    @foreach(\App\Support\CacheCleaner::SCOPES as $scope => [$label, $about])
        <button type="button" @click="clear('{{ $scope }}', @js(route('admin.cache.clear', $scope)))" :disabled="busy !== ''"
                class="flex items-start gap-2.5 w-full text-left px-3 py-2 rounded-lg text-sm hover:bg-gray-50 dark:hover:bg-gray-700">
            <svg class="w-4 h-4 mt-0.5 flex-shrink-0 text-gray-500" :class="busy === '{{ $scope }}' && 'animate-spin'" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
            <span class="min-w-0"><span class="block font-medium text-gray-700 dark:text-gray-200">{{ $label }}</span><span class="block text-xs text-gray-500 dark:text-gray-400">{{ $about }}</span></span>
        </button>
    @endforeach
    <p x-show="note" x-cloak x-text="note" role="status" class="px-3 py-2 text-sm font-medium" :class="bad ? 'text-red-600 dark:text-red-400' : 'text-green-600 dark:text-green-400'"></p>
</div>
