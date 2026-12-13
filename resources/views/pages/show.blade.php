@extends('layouts.app')
@php
    $pageSeoImage = $page->og_image ?: ($page->image ? Storage::url($page->image) : null);
    // Meta text that only repeats the page title ("Privacy Policy") is ignored — see meaningful_seo().
    $pageSeoTitle = meaningful_seo($page->meta_title, [$page->title]) ?? $page->title . ' | ' . setting('site_name', 'ShopVista');
    // "Privacy Policy | Mitavin" (24 chars) is too thin for a search result — short titles get
    // the shop's line added, unless that would push them past ~60 characters. Only for the automatic
    // title: a Meta Title the admin typed goes out exactly as typed (as the admin's search preview shows).
    if (trim((string) $page->meta_title) === '' && mb_strlen($pageSeoTitle) < 30 && mb_strlen($pageSeoTitle . ' – Online Shopping in Bangladesh') <= 62) {
        $pageSeoTitle .= ' – Online Shopping in Bangladesh';
    }
    $pageSeoDesc  = meaningful_seo($page->meta_description, [$page->title], 50)
        ?? meaningful_seo($page->excerpt, [$page->title], 50)
        ?? Str::limit(trim(preg_replace('/\s+/u', ' ', strip_tags((string) $page->content))), 155, '…');
@endphp
@section('title', $pageSeoTitle)
@section('meta_description', $pageSeoDesc)
@if($page->meta_keywords)@section('meta_keywords', $page->meta_keywords)@endif
@section('canonical', $page->canonical_url ?: route('pages.show', $page))
@if($pageSeoImage)@section('og_image', $pageSeoImage)@endif
@if($page->og_title)@section('og_title', $page->og_title)@endif
@if($page->og_description)@section('og_description', $page->og_description)@endif

@section('content')
<div class="max-w-4xl mx-auto px-4 py-12">
    @if($page->image)
    <img alt="{{ $page->title }}" src="{{ Storage::url($page->image) }}" class="w-full h-64 object-cover rounded-2xl mb-8">
    @endif
    <h1 class="text-3xl font-bold text-gray-900 mb-6">{{ $page->title }}</h1>
    @if($page->excerpt)<p class="text-lg text-gray-600 mb-8 leading-relaxed">{{ $page->excerpt }}</p>@endif
    <div class="prose prose-gray dark:prose-invert max-w-none text-gray-700 leading-relaxed">
        {!! demote_h1(store_facts($page->content)) !!}
    </div>
</div>
@endsection
