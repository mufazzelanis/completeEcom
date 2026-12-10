{{-- One desktop category dropdown (its whole sub-tree, any depth, as nested CSS-hover
     flyouts) — fetched on the first hover (layouts/app.blade.php + header-clean.blade.php,
     both via NavPanelController) instead of being in every page's HTML. --}}
<div class="h-1 bg-gradient-to-r from-orange-500 via-pink-500 to-orange-400"></div>
<div class="p-1.5 pt-2">
    @include('partials.storefront.nav-panel-items', ['items' => $navCat->children])
</div>
<div class="p-1.5 pt-0">
    <a href="{{ route('shop.category', $navCat->slug) }}"
       class="flex items-center justify-center gap-1.5 px-3 py-2.5 rounded-lg text-xs font-semibold text-orange-600 dark:text-orange-400 bg-orange-50/60 dark:bg-orange-500/10 hover:bg-orange-100 dark:hover:bg-orange-500/20 transition-colors">
        View All {{ $navCat->name }}
        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M17 8l4 4m0 0l-4 4m4-4H3"/></svg>
    </a>
</div>
