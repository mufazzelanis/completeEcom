@props(['title', 'subtitle' => null, 'viewAllUrl' => null, 'viewAllLabel' => 'View All', 'theme' => 'default', 'count' => null, 'spacing' => 'mb-5'])
<div class="flex items-end justify-between gap-3 {{ $spacing }} reveal">
    <div class="min-w-0">
        <div class="flex items-center gap-2.5">
            <span class="w-1.5 h-5 rounded-full flex-shrink-0 {{ $theme === 'sale' ? 'bg-[#fff]' : 'bg-gradient-to-b from-orange-500 to-red-500' }}"></span>
            <h2 class="text-lg md:text-xl font-extrabold tracking-tight truncate {{ $theme === 'sale' ? 'text-white' : 'text-gray-900 dark:text-white' }}">{{ $title }}</h2>
            {{-- A real count (not a fabricated "hot" tag) — a quiet abundance/trust signal
                 that costs nothing to show since the caller already queried it. --}}
            @if($count)
                <span class="hidden sm:inline-flex items-center text-[11px] font-bold px-2 py-0.5 rounded-full {{ $theme === 'sale' ? 'bg-white/20 text-white' : 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-400' }}">{{ number_format($count) }}</span>
            @endif
        </div>
        @if($subtitle)
            <p class="text-xs md:text-sm mt-0.5 ml-4 {{ $theme === 'sale' ? 'text-white/80' : 'text-gray-500 dark:text-gray-400' }}">{{ $subtitle }}</p>
        @endif
    </div>
    @if($viewAllUrl)
    <a href="{{ $viewAllUrl }}"
       class="group flex-shrink-0 inline-flex items-center gap-1 px-3.5 py-1.5 rounded-full text-xs font-bold transition
              {{ $theme === 'sale' ? 'bg-white/15 hover:bg-white/25 text-white' : 'bg-orange-50 hover:bg-orange-100 text-orange-700 dark:bg-orange-500/10 dark:hover:bg-orange-500/20 dark:text-orange-400' }}">
        {{ $viewAllLabel }}<span class="sr-only"> {{ $title }}</span>{{-- "See More Baby Care" for Google / screen readers, not a bare "See More" --}}
        <svg class="w-3.5 h-3.5 group-hover:translate-x-0.5 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/></svg>
    </a>
    @endif
</div>
