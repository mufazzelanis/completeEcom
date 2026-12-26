@extends('layouts.app')
@php $site = setting('site_name', 'ShopVista'); @endphp
@section('title', "Popular Collections & Buying Guides | {$site}")
@section('meta_description', "Hand-picked product collections and buying guides from {$site} — find the right original product in Bangladesh, with cash on delivery.")
@section('canonical', route('collections.index'))
@if($collections->isEmpty())@section('robots', 'noindex, follow')@endif

@section('content')
<div class="max-w-7xl mx-auto px-4 py-6 md:py-8">
    <nav class="flex items-center gap-2 text-sm text-gray-500 dark:text-gray-400 mb-4" aria-label="Breadcrumb">
        <a href="{{ route('home') }}" class="hover:text-orange-700">Home</a><span>/</span>
        <span class="text-gray-800 dark:text-gray-200 font-medium">Collections</span>
    </nav>
    <h1 class="text-2xl md:text-3xl font-black text-gray-900 dark:text-white">Popular collections & buying guides</h1>
    <p class="text-sm text-gray-500 mt-1 mb-6">What shoppers look for most — picked and explained.</p>

    @if($collections->isEmpty())
        <p class="text-gray-500 py-10 text-center">Nothing here yet. <a href="{{ route('shop.index') }}" class="text-orange-600 font-semibold">Browse the shop</a></p>
    @else
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3">
            @foreach($collections as $c)
                <a href="{{ route('collections.show', $c->slug) }}" class="group block p-4 rounded-2xl bg-white dark:bg-gray-900 border border-gray-100 dark:border-white/5 hover:border-orange-400 hover:shadow-md transition">
                    <span class="block font-bold text-gray-900 dark:text-white group-hover:text-orange-700">{{ $c->title }}</span>
                    @if($c->plainIntro() !== '')
                        <span class="block text-xs text-gray-500 mt-1 line-clamp-2">{{ $c->plainIntro() }}</span>
                    @endif
                    <span class="inline-block text-xs font-semibold text-orange-600 mt-2">View products →</span>
                </a>
            @endforeach
        </div>
    @endif
</div>
@endsection
