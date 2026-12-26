{{-- "+ New": the things staff add every day, one click from any page. Only what the user may create. --}}
@php
    $newItems = array_filter([
        ['admin.orders.create', 'Order', 'M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z'],
        ['admin.products.create', 'Product', 'M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4'],
        ['admin.coupons.create', 'Coupon', 'M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z'],
        ['admin.custom-invoices.create', 'Custom invoice', 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
        ['admin.landing-pages.create', 'Landing page', 'M4 5a1 1 0 011-1h14a1 1 0 011 1v2a1 1 0 01-1 1H5a1 1 0 01-1-1V5zM4 13a1 1 0 011-1h6a1 1 0 011 1v6a1 1 0 01-1 1H5a1 1 0 01-1-1v-6zM16 13a1 1 0 011-1h2a1 1 0 011 1v6a1 1 0 01-1 1h-2a1 1 0 01-1-1v-6z'],
        ['admin.blog.posts.create', 'Blog post', 'M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z'],
    ], fn ($i) => auth()->user()->canRoute($i[0]));
@endphp
@if($newItems)
<div class="relative hidden sm:block" x-data="{ open: false }" @keydown.escape.window="open = false">
    <button type="button" class="a-btn is-primary" @click="open = !open" :aria-expanded="open.toString()" aria-haspopup="true">
        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 5v14m7-7H5"/></svg>New
    </button>
    <div x-show="open" x-cloak @click.outside="open = false" x-transition.origin.top.right.duration.120ms class="a-card absolute right-0 top-full mt-2 w-52 p-1.5 z-50">
        @foreach($newItems as [$r, $label, $icon])
            <a href="{{ route($r) }}" @click="open = false" class="flex items-center gap-2.5 px-3 py-2 rounded-lg text-sm font-medium text-gray-700 hover:bg-gray-50">
                <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $icon }}"/></svg>{{ $label }}
            </a>
        @endforeach
    </div>
</div>
@endif
