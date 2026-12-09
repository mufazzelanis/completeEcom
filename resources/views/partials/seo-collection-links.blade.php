{{-- "Popular searches" — links to keyword pages (Admin → Keyword Pages) that cover these categories.
     Internal links are how Google finds the pages and learns what they're about. --}}
@php $scLinks = \App\Models\SeoCollection::forCategoryIds($categoryIds ?? []); @endphp
@if($scLinks->isNotEmpty())
<nav class="mt-8" aria-label="Popular searches">
    <h2 class="text-xs font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-2.5">Popular searches</h2>
    <div class="flex flex-wrap gap-2">
        @foreach($scLinks as $l)
            <a href="{{ route('collections.show', $l['slug']) }}" class="inline-flex px-3.5 py-1.5 rounded-full text-[13px] font-semibold bg-white dark:bg-gray-900 border border-gray-200 dark:border-white/10 text-gray-700 dark:text-gray-200 hover:border-orange-400 hover:text-orange-700 transition">{{ $l['title'] }}</a>
        @endforeach
    </div>
</nav>
@endif
