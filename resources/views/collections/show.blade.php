@extends('layouts.app')
{{-- Keyword page (Admin → Marketing → Keyword Pages). Everything Google reads is here: one H1 with
     the keyword, an intro, the matching products (ItemList), a buying guide, FAQs (FAQPage) and
     links to related keyword pages. --}}
@php
    $site = setting('site_name', 'ShopVista');
    $kw = $collection->focus_keyword ?: $collection->title;
    $min = $products->map(fn ($p) => (float) $p->final_price)->filter()->min();
    $money = fn ($v) => setting('currency_symbol', '৳') . number_format((float) $v);
    $year = now()->year;

    $heading = $collection->seoHeading();
    $seoTitle = $collection->meta_title ?: collect([
        "{$heading} ({$year}) | {$site}",
        "{$heading} | {$site}",
        "{$collection->title} | {$site}",
    ])->first(fn ($t) => mb_strlen($t) <= 65, "{$collection->title} | {$site}");
    $seoDesc = $collection->meta_description ?: (
        $collection->plainIntro() !== ''
            ? \Illuminate\Support\Str::limit($collection->plainIntro(), 155, '…')
            : "Buy original {$kw} in Bangladesh — {$products->count()} products" . ($min ? " from {$money($min)}" : '') . '. Cash on delivery, fast delivery.'
    );
    $faqs = $collection->validFaqs();
    $empty = $products->isEmpty();
@endphp
@section('title', $seoTitle)
@section('meta_description', $seoDesc)
@if($collection->focus_keyword)@section('meta_keywords', $collection->focus_keyword)@endif
@section('canonical', $collection->url)
@if($empty || !$collection->is_active)@section('robots', 'noindex, follow')@endif
@if($products->first()?->image)@section('og_image', \App\Support\Watermark::publicUrl($products->first()->image))@endif

@push('meta')
<script type="application/ld+json">
{!! json_encode(array_values(array_filter([
    [
        '@context' => 'https://schema.org',
        '@type' => 'CollectionPage',
        'name' => $collection->title,
        'description' => $seoDesc,
        'url' => $collection->url,
        'dateModified' => $collection->updated_at?->toAtomString(),
        'breadcrumb' => [
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => route('home')],
                ['@type' => 'ListItem', 'position' => 2, 'name' => 'Collections', 'item' => route('collections.index')],
                ['@type' => 'ListItem', 'position' => 3, 'name' => $collection->title, 'item' => $collection->url],
            ],
        ],
        'mainEntity' => $empty ? null : [
            '@type' => 'ItemList',
            'numberOfItems' => $products->count(),
            'itemListElement' => $products->values()->map(fn ($p, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'url' => route('products.show', $p->slug), 'name' => $p->name])->all(),
        ],
    ],
    $faqs ? [
        '@context' => 'https://schema.org',
        '@type' => 'FAQPage',
        'mainEntity' => collect($faqs)->map(fn ($f) => ['@type' => 'Question', 'name' => strip_tags($f['q']), 'acceptedAnswer' => ['@type' => 'Answer', 'text' => strip_tags($f['a'])]])->all(),
    ] : null,
])), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
</script>
@endpush

@section('content')
<div class="max-w-7xl mx-auto px-4 py-6 md:py-8">
    <nav class="flex items-center flex-wrap gap-x-2 text-sm text-gray-500 dark:text-gray-400 mb-4" aria-label="Breadcrumb">
        <a href="{{ route('home') }}" class="hover:text-orange-700">Home</a><span>/</span>
        <a href="{{ route('collections.index') }}" class="hover:text-orange-700">Collections</a><span>/</span>
        <span class="text-gray-800 dark:text-gray-200 font-medium">{{ $collection->title }}</span>
    </nav>

    <header class="sc-hero">
        <div class="relative z-[1]">
            <p class="sc-eyebrow">
                <span>✓ 100% original</span><span>•</span><span>Cash on delivery</span>
                @if(!$empty)<span>•</span><span>{{ $products->count() }} products</span>@endif
            </p>
            <h1 class="sc-h1">{{ $collection->title }}</h1>
            @if($collection->plainIntro() !== '')
                <div class="sc-intro prose prose-sm md:prose-base max-w-3xl dark:prose-invert">{!! demote_h1($collection->intro) !!}</div>
            @endif
            <p class="sc-meta">
                @if($min)<span>Price from <b>{{ $money($min) }}</b></span>@endif
                <span>Updated {{ $collection->updated_at->format('F Y') }}</span>
            </p>
        </div>
    </header>

    @if($empty)
        <div class="text-center py-16 text-gray-500">
            <p class="text-lg font-semibold text-gray-700 dark:text-gray-200">Products are on the way</p>
            <p class="text-sm mt-1">Meanwhile, <a href="{{ route('shop.index') }}" class="text-orange-600 font-semibold hover:underline">browse the whole shop</a>.</p>
        </div>
    @else
        <h2 class="sr-only">{{ $collection->title }} — products</h2>
        <div class="grid grid-cols-2 sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-4 gap-3 sm:gap-4 mt-6">
            @foreach($products as $product)
                @include('partials.product-card', ['product' => $product, 'imgEager' => $loop->index < 4, 'imgPriority' => $loop->first])
            @endforeach
        </div>
    @endif

    @if(trim(strip_tags((string) $collection->content)) !== '')
        <section class="sc-guide cv-auto">
            <div class="prose prose-sm md:prose-base max-w-none dark:prose-invert">{!! demote_h1($collection->content) !!}</div>
        </section>
    @endif

    @if($faqs)
        <section class="sc-faq cv-auto" aria-labelledby="sc-faq-title">
            <h2 id="sc-faq-title" class="text-lg md:text-xl font-extrabold text-gray-900 dark:text-white mb-3">Frequently asked questions</h2>
            <div class="space-y-2">
                @foreach($faqs as $f)
                    <details class="sc-q group" @if($loop->first) open @endif>
                        <summary>{{ $f['q'] }}<svg class="w-4 h-4 shrink-0 transition group-open:rotate-180" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg></summary>
                        <div class="sc-a">{!! nl2br(e($f['a'])) !!}</div>
                    </details>
                @endforeach
            </div>
        </section>
    @endif

    @if($related->isNotEmpty())
        <section class="mt-8" aria-label="Related searches">
            <h2 class="text-sm font-bold uppercase tracking-wider text-gray-500 mb-3">People also search</h2>
            <div class="flex flex-wrap gap-2">
                @foreach($related as $r)
                    <a href="{{ route('collections.show', $r['slug']) }}" class="sc-chip">{{ $r['title'] }}</a>
                @endforeach
            </div>
        </section>
    @endif
</div>

<style>
    .sc-hero { position: relative; overflow: hidden; border-radius: 1.25rem; padding: 1.4rem 1.25rem; background: linear-gradient(135deg, rgb(var(--brand-50)), #fff 60%); border: 1px solid rgb(var(--brand-100)); }
    .sc-hero::after { content: ''; position: absolute; right: -4rem; top: -4rem; width: 14rem; height: 14rem; border-radius: 50%; background: radial-gradient(circle, rgb(var(--brand-500) / .14), transparent 70%); }
    .dark .sc-hero { background: linear-gradient(135deg, rgb(var(--brand-600) / .18), #111827 60%); border-color: rgb(255 255 255 / .06); }
    @media (min-width: 768px) { .sc-hero { padding: 2rem 2.25rem; } }
    .sc-eyebrow { display: flex; flex-wrap: wrap; gap: .4rem; font-size: .72rem; font-weight: 700; color: rgb(var(--brand-700)); text-transform: uppercase; letter-spacing: .04em; }
    .dark .sc-eyebrow { color: rgb(var(--brand-300, 253 186 116)); }
    .sc-h1 { margin-top: .45rem; font-size: 1.5rem; line-height: 1.2; font-weight: 900; color: #0f172a; letter-spacing: -.01em; }
    .dark .sc-h1 { color: #fff; }
    @media (min-width: 768px) { .sc-h1 { font-size: 2.1rem; } }
    .sc-intro { margin-top: .6rem; color: #475569; }
    .dark .sc-intro { color: #cbd5e1; }
    .sc-meta { display: flex; flex-wrap: wrap; gap: 1rem; margin-top: .8rem; font-size: .8rem; color: #64748b; }
    .sc-meta b { color: rgb(var(--brand-700)); }
    .dark .sc-meta b { color: #fff; }
    .sc-guide { margin-top: 2.25rem; padding: 1.4rem; border-radius: 1.25rem; background: #fff; border: 1px solid #eef2f6; }
    .dark .sc-guide { background: #111827; border-color: rgb(255 255 255 / .06); }
    .sc-faq { margin-top: 2rem; }
    .sc-q { border-radius: .9rem; background: #fff; border: 1px solid #eef2f6; }
    .dark .sc-q { background: #111827; border-color: rgb(255 255 255 / .06); }
    .sc-q summary { list-style: none; cursor: pointer; display: flex; align-items: center; justify-content: space-between; gap: .75rem; padding: .85rem 1rem; font-weight: 700; font-size: .92rem; color: #0f172a; }
    .dark .sc-q summary { color: #f1f5f9; }
    .sc-q summary::-webkit-details-marker { display: none; }
    .sc-a { padding: 0 1rem 1rem; font-size: .9rem; line-height: 1.65; color: #475569; }
    .dark .sc-a { color: #cbd5e1; }
    .sc-chip { display: inline-flex; padding: .45rem .9rem; border-radius: 999px; font-size: .82rem; font-weight: 600; background: #fff; border: 1px solid #e5e7eb; color: #334155; transition: border-color .15s, color .15s; }
    .sc-chip:hover { border-color: rgb(var(--brand-500)); color: rgb(var(--brand-700)); }
    .dark .sc-chip { background: #111827; border-color: rgb(255 255 255 / .1); color: #e2e8f0; }
</style>
@endsection
