{{-- Recursive — included by shop/_filters.blade.php for the top level, then by itself for
     every deeper level a category actually has. Plain radios in the same <form>, so this
     works exactly like the rest of the sidebar with JS entirely off; depth just controls the
     indent and a couple of size/weight tweaks so a 4th-level row still reads as "deeper" than
     a 2nd-level one instead of looking identical. --}}
@foreach($categories as $cat)
    @php $catOn = $currentCategorySlug === $cat->slug; @endphp
    <label class="flex items-center justify-between gap-2 cursor-pointer rounded-lg py-1.5 -mx-2 transition {{ $catOn ? 'bg-orange-50 border-l-2 border-orange-500' : 'hover:bg-gray-50 border-l-2 border-transparent' }}"
        style="padding-left: {{ 0.5 + $depth * 0.9 }}rem; padding-right: .5rem">
        <span class="flex items-center gap-2 min-w-0">
            <input type="radio" name="category" value="{{ $cat->slug }}" {{ $catOn ? 'checked' : '' }} @change="submitNow()"
                class="text-orange-500 focus:ring-orange-500 flex-shrink-0 {{ $depth > 0 ? 'w-3.5 h-3.5' : '' }}">
            <span class="{{ $depth > 0 ? 'text-[13px]' : 'text-sm' }} {{ $catOn ? 'text-orange-700 font-semibold' : ($depth > 0 ? 'text-gray-500' : 'text-gray-700') }} truncate">{{ $cat->name }}</span>
        </span>
        <span class="text-xs {{ $catOn ? 'text-orange-500' : 'text-gray-400' }} tabular-nums flex-shrink-0">{{ $cat->products_count }}</span>
    </label>
    @if($cat->children->isNotEmpty())
        @include('shop._category-level', ['categories' => $cat->children, 'currentCategorySlug' => $currentCategorySlug, 'depth' => $depth + 1])
    @endif
@endforeach
