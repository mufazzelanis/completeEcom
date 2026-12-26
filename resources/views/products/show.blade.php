@extends('layouts.app')
@php
    // Admin-entered meta title/description that's just the product's (or its category's)
    // own name — or an older, shorter copy of it — is a data-entry slip, not real SEO copy
    // (see meaningful_seo()). Those fall through to the formulas below.
    $siteName = setting('site_name', 'ShopVista');
    $ownNames = [$product->name, $product->category?->name, $product->subcategory?->name];
    $customTitle = meaningful_seo($product->meta_title, $ownNames);
    $customDesc = meaningful_seo($product->meta_description, $ownNames, 50);
    $shortDesc = meaningful_seo($product->short_description, $ownNames, 70); // shorter ones say less than the price-and-delivery line below

    // Google shows ~60 characters of a title and ~155 of a description and cuts the rest — with
    // long imported product names the fixed formula ran to 80–117 characters, so the part people
    // actually search with ("… price in Bangladesh") was the part cut off. The first variant that
    // fits is used; the product name always comes first and is never shortened.
    $firstFitting = fn (array $variants, int $max) => collect($variants)->first(fn ($v) => mb_strlen($v) <= $max) ?? end($variants);
    $seoTitle = $customTitle ?? $firstFitting([
        "{$product->name} Price in Bangladesh | {$siteName}",
        "{$product->name} Price in BD | {$siteName}",
        "{$product->name} Price in BD",
        $product->name,
    ], 65);
    $priceText = setting('currency_symbol', '৳') . number_format((float) ($product->sale_price ?? $product->price));
    // Structured data / og price must match the price shown on the page — during a flash sale
    // that's the flash price, valid only until the sale ends (Merchant Center flags mismatches).
    // The meta description keeps the regular price: Google caches it far longer than a sale runs.
    $schemaFlash = ! $product->isVariable() && $product->activeFlashSaleProduct?->isAvailable() ? $product->activeFlashSaleProduct : null;
    $schemaPrice = $schemaFlash ? $schemaFlash->sale_price : ($product->sale_price ?? $product->price);
    $schemaValidUntil = collect([$schemaFlash?->flashSale?->ends_at, $product->price_valid_until])->filter()->min()?->format('Y-m-d');
    $returnDays = (int) setting('return_days', '7');
    // a short blurb alone wastes half the snippet — add price, store name and COD while they fit
    $padDesc = fn (string $d) => mb_strlen($d) >= 110 ? $d : $firstFitting([
        rtrim($d, '. ') . ". Price {$priceText} in Bangladesh at {$siteName}. 100% original, cash on delivery.",
        rtrim($d, '. ') . ". Price {$priceText} at {$siteName}. Cash on delivery.",
        rtrim($d, '. ') . ". Price {$priceText}, cash on delivery.",
        $d,
    ], 160);
    $seoDesc = match (true) {
        // a Meta Description the admin typed goes out exactly as typed (as the admin's search preview shows)
        $customDesc !== null => $customDesc,
        $shortDesc !== null && mb_strlen($shortDesc) < 110 => $padDesc($shortDesc),
        $shortDesc !== null => Str::limit($shortDesc, 155, '…'),
        default => $firstFitting([
            "Buy original {$product->name} at {$priceText} in Bangladesh from {$siteName}. Cash on delivery & fast delivery" . ($returnDays > 0 ? ", {$returnDays}-day return." : '.'),
            "Buy original {$product->name} at {$priceText} in Bangladesh. Cash on delivery" . ($returnDays > 0 ? ", {$returnDays}-day return." : '.'),
            "Buy original {$product->name} at {$priceText} in Bangladesh. Cash on delivery.",
        ], 160),
    };
    $ogImage  = $product->og_image ?: \App\Support\Watermark::publicUrl($product->image);
    $canonicalUrl = $product->canonical_url ?: route('products.show', $product);

    // robots_meta (the base select) and the noindex/nofollow/nosnippet/noimageindex checkboxes
    // both exist in the admin SEO form — the checkboxes act as an override layer on top.
    [$robotsIndex, $robotsFollow] = array_pad(explode(',', $product->robots_meta ?: 'index,follow'), 2, null);
    $robotsParts = [
        $product->noindex ? 'noindex' : (trim($robotsIndex ?? '') ?: 'index'),
        $product->nofollow ? 'nofollow' : (trim($robotsFollow ?? '') ?: 'follow'),
    ];
    if ($product->nosnippet) $robotsParts[] = 'nosnippet';
    if ($product->noimageindex) $robotsParts[] = 'noimageindex';
    $productRobots = implode(', ', $robotsParts);

    $availabilityMap = [
        'InStock' => 'https://schema.org/InStock', 'OutOfStock' => 'https://schema.org/OutOfStock',
        'PreOrder' => 'https://schema.org/PreOrder', 'BackOrder' => 'https://schema.org/BackOrder',
        'Discontinued' => 'https://schema.org/Discontinued', 'SoldOut' => 'https://schema.org/SoldOut',
    ];
    // "InStock" is what every product carries by default (form/import), so it means "follow the
    // real stock" — only a deliberate other choice (PreOrder, BackOrder, Discontinued…) overrides it;
    // claiming InStock on an empty shelf is an availability mismatch Google penalises
    $explicitAvailability = $product->schema_availability !== 'InStock' ? ($availabilityMap[$product->schema_availability] ?? null) : null;
    $schemaAvailability = $product->marked_out_of_stock ? 'https://schema.org/OutOfStock' : $explicitAvailability
        ?? ($product->available_stock > 0 ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock');
    // out of stock but taking pre-orders: that's what Google should show ("Pre-order"), and the
    // listing stays eligible for Shopping instead of reading as unavailable
    if ($schemaAvailability === 'https://schema.org/OutOfStock' && $product->canPreorder()) {
        $schemaAvailability = 'https://schema.org/PreOrder';
    }

    // Merchant listings (Google Shopping) shipping/return info, read from the same
    // Shipping and Orders settings checkout uses so the schema never drifts from them.
    // Rate is the cheapest zone (Inside Dhaka) — Google treats it as the "from" price.
    $schemaShippingRate = \App\Services\ShippingCalculator::calculate(0, \App\Services\ShippingCalculator::ZONE_DHAKA);
    preg_match_all('/\d+/', setting('delivery_days', '3-7'), $deliveryDayNums);
    $deliveryDayNums = array_map('intval', $deliveryDayNums[0]) ?: [3, 7];
    $schemaShipping = [
        '@type' => 'OfferShippingDetails',
        'shippingRate' => ['@type' => 'MonetaryAmount', 'value' => (string) $schemaShippingRate, 'currency' => setting('currency_code', 'BDT')],
        'shippingDestination' => ['@type' => 'DefinedRegion', 'addressCountry' => 'BD'],
        'deliveryTime' => [
            '@type' => 'ShippingDeliveryTime',
            'handlingTime' => ['@type' => 'QuantitativeValue', 'minValue' => 0, 'maxValue' => 1, 'unitCode' => 'DAY'],
            'transitTime' => ['@type' => 'QuantitativeValue', 'minValue' => min($deliveryDayNums), 'maxValue' => max($deliveryDayNums), 'unitCode' => 'DAY'],
        ],
    ];
    $returnDays = (int) setting('return_days', '7');
    $schemaReturnPolicy = $returnDays > 0 ? [
        '@type' => 'MerchantReturnPolicy',
        'applicableCountry' => 'BD',
        'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow',
        'merchantReturnDays' => $returnDays,
        'returnMethod' => 'https://schema.org/ReturnByMail',
        // The return policy page doesn't promise free return shipping, so don't claim it.
        'returnFees' => 'https://schema.org/ReturnFeesCustomerResponsibility',
    ] : [
        '@type' => 'MerchantReturnPolicy',
        'applicableCountry' => 'BD',
        'returnPolicyCategory' => 'https://schema.org/MerchantReturnNotPermitted',
    ];
@endphp
@section('title', $seoTitle)
@if($seoDesc)@section('meta_description', $seoDesc)@endif
@if($product->focus_keyword)@section('meta_keywords', $product->focus_keyword)@endif
@section('canonical', $canonicalUrl)
@section('og_type', 'product')
@if($ogImage)@section('og_image', $ogImage)@endif
@if($product->og_title)@section('og_title', $product->og_title)@endif
@if($product->og_description)@section('og_description', $product->og_description)@endif
@section('robots', $productRobots)
@if($product->twitter_card)@section('twitter_card', $product->twitter_card)@endif
@if($product->twitter_title)@section('twitter_title', $product->twitter_title)@endif
@if($product->twitter_description)@section('twitter_description', $product->twitter_description)@endif
@if($product->twitter_image)@section('twitter_image', $product->twitter_image)@endif

@push('meta')
{{-- Product-specific Open Graph properties the layout's generic tags don't cover --}}
<meta property="product:price:amount" content="{{ $schemaPrice }}">
<meta property="product:price:currency" content="{{ setting('currency_code', 'BDT') }}">
@if($product->brand)<meta property="product:brand" content="{{ $product->brand->name }}">@endif
@if($product->sku)<meta property="product:retailer_item_id" content="{{ $product->sku }}">@endif
<meta property="product:availability" content="{{ $product->available_stock > 0 ? 'in stock' : 'out of stock' }}">

{{-- Product structured data --}}
<script type="application/ld+json">
{!! json_encode(array_filter([
    '@@context' => 'https://schema.org',
    '@type' => $product->schema_type ?: 'Product',
    'name' => $product->name,
    'description' => $seoDesc,
    'image' => $ogImage ? [$ogImage] : [],
    'sku' => $product->sku ?: (string) $product->id, // the store's own id when no SKU was entered
    'gtin' => $product->globalGtin(),
    'mpn' => $product->mpn,
    'brand' => $product->brand ? ['@type' => 'Brand', 'name' => $product->brand->name] : null,
    'countryOfOrigin' => $product->country_of_origin,
    'offers' => array_filter([
        '@type' => 'Offer',
        'url' => $canonicalUrl,
        'priceCurrency' => setting('currency_code', 'BDT'),
        'price' => (string) $schemaPrice,
        'priceValidUntil' => $schemaValidUntil,
        'itemCondition' => 'https://schema.org/' . ($product->schema_condition ?: 'NewCondition'),
        'availability' => $schemaAvailability,
        'shippingDetails' => $schemaShipping,
        'hasMerchantReturnPolicy' => $schemaReturnPolicy,
    ]),
    'aggregateRating' => $product->reviews->count() > 0 ? [
        '@type' => 'AggregateRating',
        'ratingValue' => round($product->average_rating, 1),
        'reviewCount' => $product->reviews->count(),
    ] : null,
    // Search Console's Product snippets report flags "missing field 'review'" even
    // when aggregateRating is present — Google wants the individual reviews too, not
    // just the rollup. Only emitted alongside aggregateRating (i.e. never fabricated),
    // same condition as above.
    'review' => $product->reviews->count() > 0 ? $product->reviews->map(fn ($review) => [
        '@type' => 'Review',
        'reviewRating' => ['@type' => 'Rating', 'ratingValue' => $review->rating],
        'author' => ['@type' => 'Person', 'name' => $review->author_name],
        'reviewBody' => $review->comment,
        'datePublished' => $review->created_at->format('Y-m-d'),
    ])->all() : null,
], fn ($v) => $v !== null && $v !== ''), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
</script>

{{-- Breadcrumb structured data --}}
<script type="application/ld+json">
{!! json_encode([
    '@@context' => 'https://schema.org',
    '@type' => 'BreadcrumbList',
    'itemListElement' => [
        ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => route('home')],
        ['@type' => 'ListItem', 'position' => 2, 'name' => 'Shop', 'item' => route('shop.index')],
        ['@type' => 'ListItem', 'position' => 3, 'name' => $product->category->name, 'item' => route('shop.category', $product->category->slug)],
        ['@type' => 'ListItem', 'position' => 4, 'name' => $product->breadcrumb_title ?: $product->name, 'item' => $canonicalUrl],
    ],
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
</script>
@endpush

@section('content')
<div class="max-w-7xl mx-auto px-3 sm:px-4 pt-3 pb-6 md:py-8">
    <!-- Breadcrumb -->
    <div class="flex items-center gap-2 text-xs sm:text-sm text-gray-600 dark:text-gray-400 mb-3 md:mb-6 whitespace-nowrap overflow-hidden">
        <a href="{{ route('home') }}" class="hover:text-orange-600">Home</a>
        <span>/</span>
        <a href="{{ route('shop.index') }}" class="hover:text-orange-600">Shop</a>
        <span>/</span>
        <a href="{{ route('shop.category', $product->category->slug) }}" class="hover:text-orange-600">{{ $product->category->name }}</a>
        <span>/</span>
        <span class="text-gray-900 font-medium truncate min-w-0">{{ $product->breadcrumb_title ?: $product->name }}</span>
    </div>

    <div class="bg-white rounded-2xl shadow-sm overflow-hidden">
        @php
            $productColorsJs = $product->isVariable() ? $product->colors->map(fn ($c) => [
                'id' => $c->id, 'name' => $c->name, 'hex_code' => $c->hex_code,
                'image' => $c->image ? image_thumb($c->image, 1200) : null,
            ]) : collect();
            $productSizesJs = $product->isVariable() ? $product->sizes->map(fn ($s) => [
                'id' => $s->id, 'name' => $s->name,
            ]) : collect();
            $combinationsJs = $product->isVariable() ? $product->combinations->where('is_active', true)->map(fn ($c) => [
                'id' => $c->id, 'color_id' => $c->product_color_id, 'size_id' => $c->product_size_id,
                'sku' => $c->sku, 'price' => $c->price !== null ? (float) $c->price : null, 'stock' => $product->marked_out_of_stock ? 0 : $c->stock,
            ])->values() : collect();
            $basePrice = (float) ($product->sale_price ?? $product->price);
            $comboPrices = $combinationsJs->map(fn ($c) => $c['price'] ?? $basePrice);
            $priceMin = $comboPrices->isNotEmpty() ? $comboPrices->min() : $basePrice;
            $priceMax = $comboPrices->isNotEmpty() ? $comboPrices->max() : $basePrice;
        @endphp
        <div class="grid grid-cols-1 md:grid-cols-2 gap-5 md:gap-8 p-4 md:p-8"
            x-data="{
                active: '{{ $product->image ? image_thumb($product->image, 1200) : '' }}',
                zoomX: 50, zoomY: 50,
                qty: 1,
                productColors: {{ Js::from($productColorsJs) }},
                productSizes: {{ Js::from($productSizesJs) }},
                combinations: {{ Js::from($combinationsJs) }},
                selectedColorId: null,
                selectedSizeId: null,
                get selectedCombo() {
                    // A product with no colors never asks for one (selectedColorId stays
                    // null, matching combo.color_id === null), same for sizes — so this one
                    // equality check works whether the product uses one dimension, both, or neither.
                    return this.combinations.find(c =>
                        c.color_id === this.selectedColorId && c.size_id === this.selectedSizeId
                    ) || null;
                },
                colorAvailable(id) {
                    return this.combinations.some(c => c.color_id === id && c.stock > 0 &&
                        (this.selectedSizeId === null || c.size_id === this.selectedSizeId));
                },
                sizeAvailable(id) {
                    return this.combinations.some(c => c.size_id === id && c.stock > 0 &&
                        (this.selectedColorId === null || c.color_id === this.selectedColorId));
                },
                selectColor(color) {
                    this.selectedColorId = this.selectedColorId === color.id ? null : color.id;
                    if (color.image) this.active = color.image;
                },
                selectSize(size) {
                    this.selectedSizeId = this.selectedSizeId === size.id ? null : size.id;
                },
            }">
            <!-- Images -->
            <div>
                {{-- object-contain (not object-cover) — a source photo can be any shape or
                     carry its own baked-in margin (most product photos do), and covering a
                     hard square either crops the product itself or, when the photo already
                     has whitespace, wrongly zooms into that whitespace. Contain always shows
                     the whole product at the largest size that fits, whatever the upload's
                     original dimensions — the padding + soft gradient keep it from looking
                     like a bare image floating in an empty box. --}}
                <div class="aspect-square rounded-xl overflow-hidden bg-gradient-to-br from-gray-50 to-gray-100 dark:from-gray-800 dark:to-gray-900 mb-3 md:mb-4 relative group cursor-zoom-in p-3 md:p-10"
                     @mousemove="zoomX = (($event.offsetX / $event.currentTarget.offsetWidth) * 100).toFixed(2); zoomY = (($event.offsetY / $event.currentTarget.offsetHeight) * 100).toFixed(2)"
                     @mouseleave="zoomX = 50; zoomY = 50">
                    {{-- The main photo is the page's LCP element, so it's in the server HTML with a real
                         src and high priority — inside <template x-if> it didn't exist until Alpine
                         booted, which delayed its download by seconds (PageSpeed "LCP load delay").
                         :src still swaps it when a color with its own photo is picked. --}}
                    @if($product->image)
                        {{-- srcset only for the first photo: phones were downloading the 1200 px file for a ~270 px box.
                             Dropped when another photo is picked, or it would override :src. --}}
                        @php
                            $heroSrc = image_thumb($product->image, 1200);
                            $heroSet = image_thumb($product->image, 400) . ' 400w, ' . image_thumb($product->image, 800) . ' 800w, ' . $heroSrc . ' 1200w';
                        @endphp
                        <img src="{{ $heroSrc }}" srcset="{{ $heroSet }}" sizes="(max-width: 767px) 70vw, 480px" :srcset="active === '{{ $heroSrc }}' ? '{{ $heroSet }}' : null" :src="active || '{{ $heroSrc }}'" fetchpriority="high" decoding="async" :style="`transform-origin: ${zoomX}% ${zoomY}%`" alt="{{ $product->image_alt ?: $product->name }}" title="{{ $product->image_title ?: $product->name }}" class="w-full h-full object-contain transition-transform duration-300 ease-out group-hover:scale-[1.8]">
                    @else
                    <template x-if="active">
                        <img :src="active" :style="`transform-origin: ${zoomX}% ${zoomY}%`" alt="{{ $product->image_alt ?: $product->name }}" title="{{ $product->image_title ?: $product->name }}" class="w-full h-full object-contain transition-transform duration-300 ease-out group-hover:scale-[1.8]">
                    </template>
                    {{-- in the server HTML (x-show, not x-if), so the placeholder is there from the first paint --}}
                    <div x-show="!active" class="w-full h-full flex items-center justify-center">
                        <svg class="w-24 h-24 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                        </svg>
                    </div>
                    @endif
                </div>
                @if($product->images->isNotEmpty())
                    <div class="flex gap-3 overflow-x-auto pb-1">
                        @if($product->image)
                            <button type="button" aria-label="Show image 1" @click="active = '{{ image_thumb($product->image, 1200) }}'"
                                class="w-20 h-20 flex-shrink-0 rounded-lg overflow-hidden border-2 bg-gray-50 p-1.5 transition-colors"
                                :class="active === '{{ image_thumb($product->image, 1200) }}' ? 'border-orange-500' : 'border-gray-200 hover:border-orange-300'">
                                <img src="{{ image_thumb($product->image, 200) }}" alt="" class="w-full h-full object-contain">
                            </button>
                        @endif
                        @foreach($product->images as $img)
                            <button type="button" aria-label="Show image {{ $loop->iteration + ($product->image ? 1 : 0) }}" @click="active = '{{ image_thumb($img->image, 1200) }}'"
                                class="w-20 h-20 flex-shrink-0 rounded-lg overflow-hidden border-2 bg-gray-50 p-1.5 transition-colors"
                                :class="active === '{{ image_thumb($img->image, 1200) }}' ? 'border-orange-500' : 'border-gray-200 hover:border-orange-300'">
                                <img src="{{ image_thumb($img->image, 200) }}" alt="" loading="lazy" class="w-full h-full object-contain">
                            </button>
                        @endforeach
                    </div>
                @endif
            </div>

            <!-- Product Info -->
            <div>
                <div class="flex items-center justify-between mb-2">
                    <span class="text-orange-700 dark:text-orange-400 text-sm font-medium">
                        {{ $product->category->name }}
                        @if($product->brand)
                            <span class="text-gray-300 mx-1">•</span>
                            <span class="text-gray-500">{{ $product->brand->name }}</span>
                        @endif
                    </span>
                    @auth
                        <form action="{{ route('wishlist.toggle', $product->id) }}" method="POST">
                            @csrf
                            <button type="submit" class="p-2 rounded-full hover:bg-red-50 transition {{ $wishlisted ? 'text-red-500' : 'text-gray-400' }}">
                                <svg class="w-6 h-6" fill="{{ $wishlisted ? 'currentColor' : 'none' }}" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"/>
                                </svg>
                            </button>
                        </form>
                    @endauth
                </div>

                <h1 class="text-xl sm:text-2xl md:text-3xl font-bold text-gray-900 mb-2 leading-snug">{{ $product->name }}</h1>

                {{-- "Verified Original" seal — tap to see how the shop checks (same three points as
                     the home page's 100% Original section) --}}
                <div class="mb-3 md:mb-4" x-data="{ vo: false }">
                    <button type="button" class="pd-vo" @click="vo = !vo" :aria-expanded="vo">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                        <span>100% Original · Verified</span>
                        <span class="pd-vo-bn">আসল পণ্য</span>
                        <svg class="pd-vo-chev" :class="vo && 'rot'" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M5.3 7.3a1 1 0 0 1 1.4 0L10 10.6l3.3-3.3a1 1 0 1 1 1.4 1.4l-4 4a1 1 0 0 1-1.4 0l-4-4a1 1 0 0 1 0-1.4z"/></svg>
                    </button>
                    <ul class="pd-vo-list" x-show="vo" x-cloak x-transition.opacity>
                        <li>🏢 <b>Trusted sources only</b> — bought from authorised importers / distributors</li>
                        <li>📄 <b>Papers & batch checked</b> — import documents and batch number verified</li>
                        <li>🔒 <b>Sealed & in date</b> — leaves sealed, expiry date checked before shipping</li>
                    </ul>
                </div>
                @push('head-styles')
                <style data-turbo-track="dynamic">
                    .pd-vo { display: inline-flex; align-items: center; gap: .4rem; padding: .3rem .55rem .3rem .4rem; border-radius: 999px; font-size: .78rem; font-weight: 800;
                        color: rgb(var(--brand-ink)); background: rgb(var(--brand-50)); box-shadow: inset 0 0 0 1px rgb(var(--brand-200)); }
                    .pd-vo > svg:first-child { width: 1.1rem; height: 1.1rem; padding: .12rem; border-radius: 999px; color: #fff; background: rgb(var(--brand-btn)); }
                    .pd-vo-bn { font-weight: 600; }
                    .pd-vo-chev { width: .95rem; height: .95rem; opacity: .6; transition: transform .2s; } .pd-vo-chev.rot { transform: rotate(180deg); }
                    .pd-vo-list { margin-top: .5rem; padding: .6rem .8rem; border-radius: .8rem; font-size: .8rem; line-height: 1.5; color: #334155; background: #f8fafc; box-shadow: inset 0 0 0 1px #e2e8f0; display: grid; gap: .25rem; }
                    .dark .pd-vo { color: rgb(var(--brand-200)); background: rgb(var(--brand-950)); box-shadow: inset 0 0 0 1px rgb(var(--brand-800)); }
                    .dark .pd-vo-list { color: #cbd5e1; background: #0b1222; box-shadow: inset 0 0 0 1px #1e293b; }
                </style>
                @endpush

                <!-- Rating -->
                <div class="flex items-center space-x-2 mb-4">
                    <div class="flex">
                        @for($i = 1; $i <= 5; $i++)
                            <svg class="w-5 h-5 {{ $i <= round($product->average_rating) ? 'text-yellow-400' : 'text-gray-300 dark:text-gray-600' }}" fill="currentColor" viewBox="0 0 20 20">
                                <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/>
                            </svg>
                        @endfor
                    </div>
                    <span class="text-sm text-gray-500">({{ $product->reviews->count() }} reviews)</span>
                </div>

                <!-- Price -->
                @php $activeFlashSale = $product->activeFlashSaleProduct && $product->activeFlashSaleProduct->isAvailable() ? $product->activeFlashSaleProduct : null; @endphp
                @if($product->isVariable())
                    <div class="mb-6">
                        <template x-if="selectedCombo">
                            <span class="text-3xl font-bold text-gray-900" x-text="'৳' + Math.round(selectedCombo.price ?? {{ $basePrice }}).toLocaleString()"></span>
                        </template>
                        <template x-if="!selectedCombo">
                            <span class="text-3xl font-bold text-gray-900">
                                @if($priceMin === $priceMax)
                                    ৳{{ number_format($priceMin) }}
                                @else
                                    ৳{{ number_format($priceMin) }} – ৳{{ number_format($priceMax) }}
                                @endif
                            </span>
                        </template>
                    </div>
                @else
                    <div class="mb-6">
                        {{-- Discounted prices stay neutral (red reads as an error); the
                             saving itself is shown in green so it reads as a gain. --}}
                        @php
                            [$nowPrice, $wasPrice] = $activeFlashSale
                                ? [$product->final_price, $product->effective_price]
                                : [$product->sale_price, $product->price];
                            $saved = $wasPrice - $nowPrice;
                            $savedPct = $wasPrice > 0 ? round($saved / $wasPrice * 100) : 0;
                        @endphp
                        @if(($activeFlashSale || $product->sale_price) && $saved > 0)
                            <div class="flex flex-wrap items-end gap-x-3 gap-y-1">
                                <span class="text-4xl font-extrabold tracking-tight text-gray-900 leading-none">৳{{ number_format($nowPrice) }}</span>
                                <span class="text-lg text-gray-500 dark:text-gray-400 line-through leading-none pb-0.5">৳{{ number_format($wasPrice) }}</span>
                            </div>
                            @if($activeFlashSale)
                                @include('partials.flash-sale-styles')
                                @php $fsSale = $activeFlashSale->flashSale; @endphp
                                <div style="{{ $fsSale->style_vars }}" @flash-ended="setTimeout(() => location.reload(), 1200)"
                                     class="fs-grad fs-band mt-3 rounded-xl text-white px-3.5 py-2.5 flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                                    <div class="flex items-center gap-2 min-w-0">
                                        <svg class="w-5 h-5 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path d="M11.3 1.05a1 1 0 00-1.8-.6l-7 10A1 1 0 003.3 12H8v6.95a1 1 0 001.8.6l7-10A1 1 0 0016 8h-4.7V1.05z"/></svg>
                                        <div class="min-w-0 leading-tight">
                                            <p class="text-sm font-extrabold truncate">{{ $fsSale->banner_text ?: 'Flash Sale' }}</p>
                                            <p class="text-[11px] font-medium opacity-90">
                                                @if($activeFlashSale->remaining !== null)
                                                    Only {{ $activeFlashSale->remaining }} left at this price
                                                @else
                                                    Price goes back up when the timer ends
                                                @endif
                                                @if($activeFlashSale->per_order_limit) · max {{ $activeFlashSale->per_order_limit }} per order @endif
                                            </p>
                                        </div>
                                    </div>
                                    @include('partials.flash-countdown', ['target' => $fsSale->ends_at, 'size' => 'sm'])
                                </div>
                            @endif
                            <div class="mt-3 inline-flex items-center gap-2 rounded-lg bg-emerald-50 dark:bg-emerald-500/10 ring-1 ring-emerald-600/15 dark:ring-emerald-400/20 px-3 py-1.5 text-sm">
                                <svg class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9.568 3H5.25A2.25 2.25 0 003 5.25v4.318c0 .597.237 1.17.659 1.591l9.581 9.581c.699.699 1.78.872 2.607.33a18.095 18.095 0 005.223-5.223c.542-.827.369-1.908-.33-2.607L11.16 3.66A2.25 2.25 0 009.568 3z"/><path stroke-linecap="round" stroke-linejoin="round" d="M6 6h.008v.008H6V6z"/></svg>
                                <span class="text-emerald-700 dark:text-emerald-300">
                                    You save <strong class="font-bold">৳{{ number_format($saved) }}</strong>
                                </span>
                                <span class="rounded-md bg-emerald-600 dark:bg-emerald-500 px-1.5 py-0.5 text-xs font-bold text-white">{{ $savedPct }}% OFF</span>
                            </div>
                        @else
                            <span class="text-4xl font-extrabold tracking-tight text-gray-900 leading-none">৳{{ number_format($nowPrice ?: $product->price) }}</span>
                        @endif
                    </div>
                @endif

                @if($product->isBundle() && $product->bundleItems->isNotEmpty())
                    <div class="mb-6 border border-orange-100 bg-orange-50/50 dark:bg-orange-500/10 rounded-xl p-4">
                        <h3 class="font-semibold text-gray-800 mb-3 text-sm">This bundle includes:</h3>
                        <ul class="space-y-2">
                            @foreach($product->bundleItems as $bundleItem)
                                <li class="flex items-center justify-between text-sm">
                                    <span class="text-gray-600">{{ $bundleItem->quantity }}× {{ $bundleItem->itemProduct->name }}</span>
                                    <span class="font-medium text-gray-800">৳{{ number_format($bundleItem->effective_price * $bundleItem->quantity) }}</span>
                                </li>
                            @endforeach
                        </ul>
                        @php $bundleValue = $product->bundleItems->sum(fn($bi) => $bi->effective_price * $bi->quantity); @endphp
                        @if($bundleValue > $product->final_price)
                            <p class="text-xs text-green-600 font-semibold mt-3">
                                Bundle value ৳{{ number_format($bundleValue) }} — you save ৳{{ number_format($bundleValue - $product->final_price) }}
                            </p>
                        @endif
                    </div>
                @endif

                @if($product->short_description)
                    <p class="text-gray-600 mb-6">{{ $product->short_description }}</p>
                @endif

                @if($product->isVariable())
                    {{-- Color / Size selection --}}
                    @if($product->colors->isNotEmpty())
                        <div class="mb-5">
                            <p class="text-sm font-medium text-gray-700 mb-2">
                                Color<template x-if="productColors.find(c => c.id === selectedColorId)"><span x-text="': ' + productColors.find(c => c.id === selectedColorId)?.name"></span></template>
                            </p>
                            <div class="flex flex-wrap gap-2">
                                <template x-for="color in productColors" :key="color.id">
                                    <button type="button" @click="selectColor(color)"
                                        :disabled="!colorAvailable(color.id)"
                                        :class="{
                                            'ring-2 ring-offset-2 ring-orange-600': selectedColorId === color.id,
                                            'opacity-30 cursor-not-allowed': !colorAvailable(color.id),
                                        }"
                                        class="w-9 h-9 rounded-full border border-gray-200 flex-shrink-0 transition"
                                        :style="`background:${color.hex_code || '#ccc'}`"
                                        :title="color.name"></button>
                                </template>
                            </div>
                        </div>
                    @endif
                    @if($product->sizes->isNotEmpty())
                        <div class="mb-5">
                            <p class="text-sm font-medium text-gray-700 mb-2">Size</p>
                            <div class="flex flex-wrap gap-2">
                                <template x-for="size in productSizes" :key="size.id">
                                    <button type="button" @click="selectSize(size)"
                                        :disabled="!sizeAvailable(size.id)"
                                        :class="selectedSizeId === size.id
                                            ? 'border-orange-600 bg-orange-50 text-orange-700'
                                            : (sizeAvailable(size.id) ? 'border-gray-200 text-gray-700 hover:border-gray-300 dark:hover:border-gray-500' : 'border-gray-100 text-gray-300 dark:text-gray-600 cursor-not-allowed')"
                                        class="px-4 py-2 rounded-xl border text-sm font-medium transition"
                                        x-text="size.name"></button>
                                </template>
                            </div>
                        </div>
                    @endif
                    <template x-if="(productColors.length > 0 || productSizes.length > 0) && !selectedCombo">
                        <p class="text-xs text-amber-600 mb-5">Please select an option above.</p>
                    </template>
                @endif

                <!-- Stock -->
                @if($product->isVariable())
                    <div class="mb-6">
                        {{-- Same rule as simple products below: no exact count unless it's low --}}
                        <template x-if="selectedCombo && selectedCombo.stock > 5">
                            <span class="inline-flex items-center bg-green-100 text-green-700 px-3 py-1 rounded-full text-sm font-medium">
                                <span class="w-2 h-2 bg-green-500 rounded-full mr-2"></span>
                                In Stock
                            </span>
                        </template>
                        <template x-if="selectedCombo && selectedCombo.stock > 0 && selectedCombo.stock <= 5">
                            <span class="inline-flex items-center bg-amber-100 text-amber-700 px-3 py-1 rounded-full text-sm font-medium">
                                <span class="w-2 h-2 bg-amber-500 rounded-full mr-2 animate-pulse"></span>
                                <span x-text="'Only ' + selectedCombo.stock + ' left — order soon'"></span>
                            </span>
                        </template>
                        <template x-if="selectedCombo && selectedCombo.stock <= 0">
                            <span class="inline-flex items-center bg-red-100 text-red-700 px-3 py-1 rounded-full text-sm font-medium">
                                <span class="w-2 h-2 bg-red-500 rounded-full mr-2"></span>
                                Out of Stock
                            </span>
                        </template>
                        <template x-if="!selectedCombo">
                            <span class="inline-flex items-center bg-gray-100 text-gray-500 px-3 py-1 rounded-full text-sm font-medium">
                                Select an option to see availability
                            </span>
                        </template>
                        <template x-if="selectedCombo && selectedCombo.sku">
                            <span class="ml-3 text-xs text-gray-500 dark:text-gray-400" x-text="'SKU: ' + selectedCombo.sku"></span>
                        </template>
                        @if($product->sku)
                            <template x-if="!(selectedCombo && selectedCombo.sku)">
                                <span class="ml-3 text-xs text-gray-500 dark:text-gray-400">SKU: {{ $product->sku }}</span>
                            </template>
                        @endif
                    </div>
                @else
                    <div class="mb-6">
                        {{-- The exact count isn't shown unless it's low: "20 available" said nothing
                             useful (and for imported products 20 is just a default, not a real
                             count), while "Only 3 left" is real, helpful urgency — the same rule
                             the product cards use. --}}
                        @if($product->available_stock > 5)
                            <span class="inline-flex items-center bg-green-100 text-green-700 px-3 py-1 rounded-full text-sm font-medium">
                                <span class="w-2 h-2 bg-green-500 rounded-full mr-2"></span>
                                In Stock
                            </span>
                        @elseif($product->available_stock > 0)
                            <span class="inline-flex items-center bg-amber-100 text-amber-700 px-3 py-1 rounded-full text-sm font-medium">
                                <span class="w-2 h-2 bg-amber-500 rounded-full mr-2 animate-pulse"></span>
                                Only {{ $product->available_stock }} left — order soon
                            </span>
                        @else
                            <span class="inline-flex items-center bg-red-100 text-red-700 px-3 py-1 rounded-full text-sm font-medium">
                                <span class="w-2 h-2 bg-red-500 rounded-full mr-2"></span>
                                Out of Stock
                            </span>
                        @endif
                        @if($product->sku)
                            <span class="ml-3 text-xs text-gray-500 dark:text-gray-400">SKU: {{ $product->sku }}</span>
                        @endif
                    </div>
                @endif

                <!-- Add to Cart / Buy Now -->
                @php
                    // Same Settings → General → Quick "Add to Cart" Button Color as the
                    // product card's circular quick-add button — this outline button is a
                    // different shape (border + text, not a filled circle), so the base
                    // color drives the border/text instead, with a light auto-tinted hover
                    // background (hex_shade) standing in for Tailwind's old hover:bg-orange-50.
                    $addToCartColor = brand_button_color('add_to_cart_button_color');
                    $addToCartText = darken_for_white_text($addToCartColor); // the label must stay readable on the white button
                    $addToCartHoverBg = hex_shade($addToCartColor, 0.92);
                @endphp
                @if($product->isVariable())
                    @if($product->available_stock > 0)
                        <form id="pd-buy-form" action="{{ route('cart.add') }}" method="POST" data-show-loader class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3 mb-6">
                            @csrf
                            <input type="hidden" name="product_id" value="{{ $product->id }}">
                            <input type="hidden" name="variant_combination_id" :value="selectedCombo ? selectedCombo.id : ''">
                            {{-- self-start — the parent form is flex-col on mobile with items-stretch,
                                 so without this the stepper stretched to the full card width,
                                 spreading "-"/"1"/"+" apart with a huge empty gap between them. --}}
                            <div class="self-start inline-flex items-center bg-gray-50 border border-gray-200 rounded-xl overflow-hidden shadow-sm">
                                <button type="button" @click="qty = Math.max(1, qty - 1)" class="w-11 h-11 flex items-center justify-center text-gray-500 hover:bg-gray-100 hover:text-gray-700 dark:hover:text-gray-200 active:scale-90 transition-all text-lg font-bold">−</button>
                                <input type="number" name="quantity" x-model.number="qty" min="1" :max="selectedCombo ? selectedCombo.stock : 1"
                                    class="w-12 text-center bg-transparent border-0 focus:outline-none focus:ring-0 text-sm font-bold text-gray-900">
                                <button type="button" @click="qty = Math.min(selectedCombo ? selectedCombo.stock : 1, qty + 1)" class="w-11 h-11 flex items-center justify-center text-gray-500 hover:bg-gray-100 hover:text-gray-700 dark:hover:text-gray-200 active:scale-90 transition-all text-lg font-bold">+</button>
                            </div>
                            <div class="flex-1 flex gap-3">
                                <button type="submit" formaction="{{ route('cart.add') }}" :disabled="!selectedCombo"
                                    data-loader-message="Adding to cart&hellip;"
                                    :class="!selectedCombo ? 'opacity-40 cursor-not-allowed' : ''"
                                    style="border-color: {{ $addToCartColor }}; color: {{ $addToCartText }}; --atc-hover-bg: {{ $addToCartHoverBg }};"
                                    class="flex-1 bg-[#fff] hover:bg-[var(--atc-hover-bg)] border-2 py-3 rounded-xl font-semibold transition flex items-center justify-center space-x-2">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                                    <span>Add to Cart</span>
                                </button>
                                <button type="submit" data-buy-now formaction="{{ route('checkout.buy-now') }}" :disabled="!selectedCombo"
                                    data-loader-message="Preparing your order&hellip;"
                                    :class="!selectedCombo ? 'opacity-40 cursor-not-allowed' : 'hover:bg-orange-700'"
                                    class="flex-1 bg-orange-600 text-white py-3 rounded-xl font-semibold transition flex items-center justify-center space-x-2">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                                    <span>{{ setting('buy_now_button_text', 'Buy Now') }}</span>
                                </button>
                            </div>
                        </form>
                    @endif
                @else
                    @if($product->available_stock > 0)
                        <form id="pd-buy-form" action="{{ route('cart.add') }}" method="POST" data-show-loader class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3 mb-6">
                            @csrf
                            <input type="hidden" name="product_id" value="{{ $product->id }}">
                            {{-- self-start — the parent form is flex-col on mobile with items-stretch,
                                 so without this the stepper stretched to the full card width,
                                 spreading "-"/"1"/"+" apart with a huge empty gap between them. --}}
                            <div class="self-start inline-flex items-center bg-gray-50 border border-gray-200 rounded-xl overflow-hidden shadow-sm">
                                <button type="button" onclick="updateQty(-1)" class="w-11 h-11 flex items-center justify-center text-gray-500 hover:bg-gray-100 hover:text-gray-700 dark:hover:text-gray-200 active:scale-90 transition-all text-lg font-bold">−</button>
                                <input type="number" name="quantity" id="qty" aria-label="Quantity" value="1" min="1" max="{{ $product->available_stock }}"
                                    class="w-12 text-center bg-transparent border-0 focus:outline-none focus:ring-0 text-sm font-bold text-gray-900">
                                <button type="button" onclick="updateQty(1)" class="w-11 h-11 flex items-center justify-center text-gray-500 hover:bg-gray-100 hover:text-gray-700 dark:hover:text-gray-200 active:scale-90 transition-all text-lg font-bold">+</button>
                            </div>
                            <div class="flex-1 flex gap-3">
                                <button type="submit" formaction="{{ route('cart.add') }}"
                                    data-loader-message="Adding to cart&hellip;"
                                    style="border-color: {{ $addToCartColor }}; color: {{ $addToCartText }}; --atc-hover-bg: {{ $addToCartHoverBg }};"
                                    class="flex-1 bg-[#fff] hover:bg-[var(--atc-hover-bg)] border-2 py-3 rounded-xl font-semibold transition flex items-center justify-center space-x-2">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                                    <span>Add to Cart</span>
                                </button>
                                <button type="submit" data-buy-now formaction="{{ route('checkout.buy-now') }}"
                                    data-loader-message="Preparing your order&hellip;"
                                    class="flex-1 bg-orange-600 text-white py-3 rounded-xl font-semibold hover:bg-orange-700 transition flex items-center justify-center space-x-2">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                                    <span>{{ setting('buy_now_button_text', 'Buy Now') }}</span>
                                </button>
                            </div>
                        </form>
                    @endif
                @endif

                @if($product->available_stock > 0)
                    @include('partials.order-trust', [
                        'class' => 'mb-6',
                        'waText' => "Hi, I'd like to order this:\n" . $product->name . ' — ৳' . number_format((float) ($product->isVariable() ? ($priceMin ?? $product->final_price) : $product->final_price)) . "\n" . route('products.show', $product),
                    ])
                    @include('products._sticky-buy')
                @elseif(!$product->isDigital())
                    @if($product->canPreorder())
                        @include('products._preorder')
                    @endif
                    @include('products._notify-stock')
                @endif

                <!-- Meta -->
                <div class="border-t border-gray-100 pt-6 space-y-3 text-sm text-gray-500">
                    @if(setting('free_shipping_enabled', '0') == '1')
                    <div class="flex items-center space-x-2">
                        <svg class="w-4 h-4 text-orange-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4"/></svg>
                        <span>Free shipping on orders over {{ setting('currency_symbol', '৳') }}{{ number_format((float) setting('free_shipping_min', '999')) }}</span>
                    </div>
                    @endif
                    {{-- in stock, the trust strip above already says this --}}
                    @if((int) setting('return_days', '7') > 0 && $product->available_stock <= 0)
                    <div class="flex items-center space-x-2">
                        <svg class="w-4 h-4 text-orange-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                        <span>{{ setting('return_days', '7') }}-day return policy</span>
                    </div>
                    @endif
                </div>
            </div>
        </div>

        <!-- Description + Reviews Tabs -->
        <div class="border-t border-gray-100 p-4 md:p-8" x-data="{ tab: 'description' }">
            <div class="flex space-x-6 border-b border-gray-200 mb-6">
                <button @click="tab = 'description'" :class="tab === 'description' ? 'border-b-2 border-orange-600 text-orange-600 dark:text-orange-400' : 'text-gray-500'" class="pb-3 font-medium text-sm">
                    Description
                </button>
                <button @click="tab = 'reviews'" :class="tab === 'reviews' ? 'border-b-2 border-orange-600 text-orange-600 dark:text-orange-400' : 'text-gray-500'" class="pb-3 font-medium text-sm">
                    Reviews ({{ $product->reviews->count() }})
                </button>
                @if($product->faqs->count() > 0)
                    <button @click="tab = 'faq'" :class="tab === 'faq' ? 'border-b-2 border-orange-600 text-orange-600 dark:text-orange-400' : 'text-gray-500'" class="pb-3 font-medium text-sm">
                        FAQs ({{ $product->faqs->count() }})
                    </button>
                @endif
            </div>

            <div x-show="tab === 'description'">
                <div class="prose prose-sm dark:prose-invert max-w-none text-gray-600">
                    {!! $product->description ? rebase_headings($product->description, 2) : 'No description available.' !!}
                </div>
            </div>

            <div x-show="tab === 'reviews'" x-cloak>
                @foreach($product->reviews as $review)
                    <div class="border-b border-gray-100 pb-6 mb-6 last:border-0">
                        <div class="flex items-center justify-between mb-2">
                            <div class="flex items-center space-x-3">
                                <div class="w-8 h-8 bg-orange-100 rounded-full flex items-center justify-center">
                                    <span class="text-orange-600 font-semibold text-sm">{{ mb_strtoupper(mb_substr($review->author_name, 0, 1)) }}</span>
                                </div>
                                <div>
                                    <p class="font-semibold text-gray-800 text-sm">{{ $review->author_name }}
                                        @if($review->isVerifiedPurchase())<span class="ml-1.5 inline-flex items-center gap-0.5 text-[11px] font-medium text-green-700 dark:text-green-400">✓ Verified purchase</span>@endif
                                    </p>
                                    <div class="flex">
                                        @for($i = 1; $i <= 5; $i++)
                                            <svg class="w-4 h-4 {{ $i <= $review->rating ? 'text-yellow-400' : 'text-gray-300 dark:text-gray-600' }}" fill="currentColor" viewBox="0 0 20 20">
                                                <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/>
                                            </svg>
                                        @endfor
                                    </div>
                                </div>
                            </div>
                        </div>
                        <p class="text-gray-600 text-sm mt-2">{{ $review->comment }}</p>
                    </div>
                @endforeach

                @auth
                    <div class="bg-gray-50 rounded-xl p-6 mt-6">
                        <h4 class="font-semibold text-gray-800 mb-4">Write a Review</h4>
                        <form action="{{ route('products.review', $product->slug) }}" method="POST">
                            @csrf
                            <div class="mb-4">
                                <label class="block text-sm font-medium text-gray-700 mb-2">Rating</label>
                                <div class="flex space-x-2" x-data="{ rating: 0 }">
                                    @for($i = 1; $i <= 5; $i++)
                                        <label class="cursor-pointer">
                                            <input type="radio" name="rating" value="{{ $i }}" class="sr-only" @change="rating = {{ $i }}">
                                            <svg class="w-8 h-8" :class="rating >= {{ $i }} ? 'text-yellow-400' : 'text-gray-300 dark:text-gray-600'" fill="currentColor" viewBox="0 0 20 20" @click="rating = {{ $i }}">
                                                <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/>
                                            </svg>
                                        </label>
                                    @endfor
                                </div>
                            </div>
                            <div class="mb-4">
                                <label class="block text-sm font-medium text-gray-700 mb-2">Comment</label>
                                <textarea name="comment" rows="3" placeholder="Share your experience..."
                                    class="w-full border border-gray-200 rounded-xl px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500"></textarea>
                            </div>
                            <button type="submit" class="bg-orange-600 text-white px-6 py-2 rounded-xl text-sm font-medium hover:bg-orange-700 transition">
                                Submit Review
                            </button>
                        </form>
                    </div>
                @else
                    <div class="text-center py-8 text-gray-500 text-sm">
                        <a href="{{ route('login') }}" class="text-orange-600 hover:underline">Login</a> to write a review.
                    </div>
                @endauth
            </div>

            @if($product->faqs->count() > 0)
                <div x-show="tab === 'faq'" x-cloak>
                    <div class="space-y-3">
                        @foreach($product->faqs as $faq)
                            <div class="border border-gray-200 rounded-xl overflow-hidden" x-data="{ open: false }">
                                <button @click="open = !open" type="button" class="w-full flex items-center justify-between gap-3 px-4 py-3 text-left hover:bg-gray-50 transition">
                                    <span class="font-medium text-sm text-gray-800">{{ $faq->question }}</span>
                                    <svg class="w-4 h-4 text-gray-400 flex-shrink-0 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                                    </svg>
                                </button>
                                <div x-show="open" x-cloak x-transition class="px-4 pb-4 text-sm text-gray-600">
                                    {{ store_facts($faq->answer) }}
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </div>

    <!-- Frequently bought together (bundle box) — the admin's cross-sells + real co-purchases.
         The plain cross-sell grid below only remains for products the box can't bundle
         (needs a variant choice / out of stock). -->
    @if($fbt->isNotEmpty())
        <div class="mt-10">@include('products._bought-together')</div>
    @elseif($product->crossSells->isNotEmpty())
        <div class="mt-12">
            <h2 class="text-xl font-bold text-gray-900 mb-6">Frequently Bought Together</h2>
            <div class="grid grid-cols-2 md:grid-cols-4 gap-6">
                @foreach($product->crossSells as $rec)
                    @include('partials.product-card', ['product' => $rec->recommended])
                @endforeach
            </div>
        </div>
    @endif

    <!-- Upsells -->
    @if($product->upsells->isNotEmpty())
        <div class="mt-12">
            <h2 class="text-xl font-bold text-gray-900 mb-6">You May Also Like</h2>
            <div class="grid grid-cols-2 md:grid-cols-4 gap-6">
                @foreach($product->upsells as $rec)
                    @include('partials.product-card', ['product' => $rec->recommended])
                @endforeach
            </div>
        </div>
    @endif

    @include('partials.seo-collection-links', ['categoryIds' => [$product->category_id, $product->subcategory_id]])

    <!-- Related Products -->
    @if($related->isNotEmpty())
        <div class="mt-12">
            <h2 class="text-xl font-bold text-gray-900 mb-6">Related Products</h2>
            <div class="grid grid-cols-2 md:grid-cols-4 gap-6" data-track-list="Related products">
                @foreach($related as $relProduct)
                    @include('partials.product-card', ['product' => $relProduct])
                @endforeach
            </div>
        </div>
    @endif

    {{-- filled in per visitor when the page comes from App\Support\PageCache --}}
    {!! \App\Support\PageCache::RECENT_OPEN !!}@include('partials.recently-viewed', ['items' => $recentlyViewed, 'class' => 'mt-12']){!! \App\Support\PageCache::RECENT_CLOSE !!}
</div>

<script>
function updateQty(delta) {
    const input = document.getElementById('qty');
    const max = parseInt(input.max);
    const newVal = parseInt(input.value) + delta;
    input.value = Math.max(1, Math.min(newVal, max));
}

// Add to Cart without leaving the page: the photo flies into the cart (resources/js/cart-fx.js),
// the count updates, and the shopper keeps browsing. Buy Now still submits normally. Any problem
// (no fetch, a network error) falls back to the plain form post.
(function () {
    var form = document.getElementById('pd-buy-form');
    if (!form || !window.fetch || form.dataset.ajaxCart) return;
    form.dataset.ajaxCart = '1';
    form.addEventListener('submit', function (e) {
        var btn = e.submitter;
        if (!btn || btn.hasAttribute('data-buy-now') || btn.getAttribute('formaction') !== form.getAttribute('action') || form.dataset.sending) return;
        e.preventDefault();
        e.stopPropagation(); // no full-page "Adding to cart…" loader for this one
        form.dataset.sending = '1';
        btn.classList.add('opacity-70');
        var qty = parseInt((form.querySelector('[name="quantity"]') || {}).value || '1', 10) || 1;
        fetch(form.getAttribute('action'), {
            method: 'POST', body: new FormData(form), credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        }).then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
          .then(function (res) {
              if (!res.ok || res.d.status !== 'added') { showToast((res.d && res.d.message) || 'Could not add to cart.', 'error'); return; }
              if (res.d.track && typeof trackAddToCart === 'function') trackAddToCart(res.d.track);
              var img = document.querySelector('[data-product-hero] img') || form.closest('.grid').querySelector('img[fetchpriority="high"]');
              showToast('Added to cart!');
              window.mvCartFx ? window.mvCartFx.fly(img || btn, { count: res.d.cart_count, qty: qty }) : null;
          })
          .catch(function () { delete form.dataset.sending; form.submit(); })
          .finally(function () { delete form.dataset.sending; btn.classList.remove('opacity-70'); });
    });
})();
</script>

@php $trackedValue = $product->isVariable() ? $priceMin : (float) $product->final_price; @endphp
<script>
(function () {
    var id = {!! Js::from((string) $product->id) !!};
    var name = {!! Js::from($product->name) !!};
    var category = {!! Js::from($product->category->name ?? '') !!};
    var value = {{ $trackedValue }};
    var currency = {!! Js::from(setting('currency_code', 'BDT')) !!};

    if (typeof fbq === 'function') {
        // eventID matches the server-side Conversions API call ProductController@show
        // already fired for this same page view, so Meta merges the pair into one event
        // instead of double-counting.
        fbq('track', 'ViewContent', {
            content_ids: [id], content_type: 'product', content_name: name,
            content_category: category, value: value, currency: currency,
        }, { eventID: {!! Js::from($fbViewContentEventId) !!} });
    }
    // GA4 + GTM through the layout's shared tracker (same item shape/ID as every other event)
    window.mvTrack('view_item', {
        value: value,
        items: [{!! Js::from(tracking_item($product->loadMissing('brand', 'category'), ['price' => round($trackedValue, 2)])) !!}],
    });
})();
</script>
@include('partials.page-view-beacon')
{!! \App\Support\PageCache::BEACON !!}
@endsection
