@extends('admin.settings.layout')
@section('settings-title', 'Shop Sorting')

{{-- How /shop, category and brand pages order products when the shopper hasn't picked a sort.
     Read by App\Support\Popularity and ShopController. --}}
@php
    use App\Support\Popularity;
    $top = \App\Models\Product::active()->orderByDesc('popularity_score')->limit(15)
        ->get(['id', 'name', 'slug', 'image', 'popularity_score', 'views', 'stock']);
    // The breakdown columns are extra detail — if collecting them fails, the settings above must still open
    $signalsError = null;
    try {
        $signals = $top->isNotEmpty() ? \Illuminate\Support\Facades\Cache::remember('popularity_signals_admin', 600, fn () => Popularity::signals()) : [];
    } catch (\Throwable $e) {
        report($e);
        $signals = [];
        $signalsError = $e->getMessage();
    }
    $stamp = (int) setting(Popularity::STAMP, '0');
    $labels = ['sold_30' => 'Sold 30d', 'carts' => 'Carts 14d', 'wish_30' => 'Wishlist 30d', 'viewers' => 'Viewers 14d', 'searched' => 'Searches'];
@endphp

@section('settings-content')
<form method="POST" action="{{ route('admin.settings.update', 'shop_ranking') }}" class="space-y-6">
@csrf @method('PATCH')

<div class="bg-white rounded-xl shadow-sm border p-6 space-y-5">
    <div class="pb-2 border-b">
        <h2 class="text-base font-semibold text-gray-900">Default product order</h2>
        <p class="text-xs text-gray-500 mt-0.5">Used on Shop / All Products, category and brand pages when the shopper hasn't chosen a sort. A category or brand's own manual order (sort order) still comes first.</p>
    </div>

    @php $cur = Popularity::defaultSort(); @endphp
    <div class="grid sm:grid-cols-2 gap-3">
        @foreach([
            'trending' => ['🔥 Trending (recommended)', 'Most-wanted first: recent sales, add-to-carts, wishlists, product views, what people search for and good ratings. New products get a short boost so they are seen too. Updates every hour.'],
            'latest'   => ['🆕 Newest first', 'The most recently added products first — the old behaviour.'],
        ] as $key => [$label, $desc])
            <label class="flex gap-3 p-4 rounded-xl border cursor-pointer transition has-[:checked]:border-orange-500 has-[:checked]:bg-orange-50/60 dark:has-[:checked]:bg-orange-500/10 hover:border-gray-300 dark:hover:border-gray-600">
                <input type="radio" name="shop_default_sort" value="{{ $key }}" class="mt-1 text-orange-600" @checked($cur === $key)>
                <span>
                    <span class="block text-sm font-semibold text-gray-900">{{ $label }}</span>
                    <span class="block text-xs text-gray-500 mt-1 leading-relaxed">{{ $desc }}</span>
                </span>
            </label>
        @endforeach
    </div>

    <div class="grid sm:grid-cols-2 gap-4 pt-2">
        <label class="flex items-center gap-2 cursor-pointer">
            <input type="hidden" name="shop_trending_badge" value="0">
            <input type="checkbox" name="shop_trending_badge" value="1" class="rounded text-orange-600" @checked(setting('shop_trending_badge', '1') === '1')>
            <span class="text-sm font-medium text-gray-700">Show a "🔥 TRENDING" badge on the top products</span>
        </label>
        <label class="flex items-center gap-2 text-sm text-gray-700">
            Badge on the top
            <input type="number" name="shop_trending_badge_count" min="1" max="50" value="{{ setting('shop_trending_badge_count', '10') }}" class="w-20 border border-gray-200 rounded-lg px-2 py-1.5 text-sm">
            products
        </label>
    </div>
</div>

<div class="flex justify-end">
    <button type="submit" class="bg-orange-600 hover:bg-orange-700 text-white px-6 py-2.5 rounded-lg text-sm font-semibold">Save</button>
</div>
</form>

<div class="bg-white rounded-xl shadow-sm border p-6 mt-6">
    <div class="flex items-start justify-between gap-3 pb-3 border-b">
        <div>
            <h2 class="text-base font-semibold text-gray-900">Trending right now</h2>
            <p class="text-xs text-gray-500 mt-0.5">
                The order shoppers see.
                {{ $stamp ? 'Last updated ' . \Illuminate\Support\Carbon::createFromTimestamp($stamp)->diffForHumans() . '.' : 'Not calculated yet.' }}
            </p>
        </div>
        <a href="{{ route('shop.index') }}" target="_blank" rel="noopener" class="shrink-0 text-xs font-semibold text-orange-600 hover:underline">View shop ↗</a>
    </div>

    @if($signalsError)
        <p class="mt-3 text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">The signal breakdown could not be loaded: {{ \Illuminate\Support\Str::limit($signalsError, 300) }}</p>
    @endif
    @if($top->isEmpty())
        <p class="text-sm text-gray-500 py-6 text-center">No active products yet.</p>
    @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm mt-2">
                <thead>
                    <tr class="text-left text-xs text-gray-500 uppercase tracking-wider">
                        <th class="py-2 pr-2">#</th>
                        <th class="py-2 pr-2">Product</th>
                        @foreach($labels as $l)<th class="py-2 px-2 text-right whitespace-nowrap">{{ $l }}</th>@endforeach
                        <th class="py-2 pl-2 text-right">Score</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    @foreach($top as $i => $p)
                        <tr>
                            <td class="py-2 pr-2 text-gray-400">{{ $i + 1 }}</td>
                            <td class="py-2 pr-2">
                                <a href="{{ route('products.show', $p->slug) }}" target="_blank" rel="noopener" class="font-medium text-gray-800 hover:text-orange-600 line-clamp-1">{{ $p->name }}</a>
                                @if($p->stock <= 0)<span class="text-[10px] text-red-500 font-semibold">out of stock</span>@endif
                            </td>
                            @foreach(array_keys($labels) as $k)
                                <td class="py-2 px-2 text-right text-gray-600 tabular-nums">{{ (int) ($signals[$p->id][$k] ?? 0) ?: '–' }}</td>
                            @endforeach
                            <td class="py-2 pl-2 text-right font-bold text-orange-600 tabular-nums">{{ number_format($p->popularity_score) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
