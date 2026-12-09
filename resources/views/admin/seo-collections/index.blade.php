@extends('layouts.admin')
@section('title', 'Keyword Pages')

@section('content')
<div class="flex flex-wrap items-start justify-between gap-3 mb-6">
    <div class="max-w-2xl">
        <p class="text-sm text-gray-600 dark:text-gray-400">
            One page per search phrase people type into Google — <i>"best sunscreen for oily skin"</i>, <i>"chul porar vitamin"</i>.
            Each page gets its own address, the matching products, your guide text and FAQs, and goes into the sitemap automatically.
        </p>
        <a href="{{ route('collections.index') }}" target="_blank" rel="noopener" class="inline-block mt-1 text-xs font-semibold text-orange-600 hover:underline">All collections on the site ↗</a>
    </div>
    <a href="{{ route('admin.seo-collections.create') }}" class="bg-orange-600 text-white px-4 py-2 rounded-xl text-sm font-semibold hover:bg-orange-700 transition flex items-center gap-2">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
        New keyword page
    </a>
</div>

{{-- Keyword ideas from real demand --}}
@if($ideas['site'] || $ideas['google'])
<div class="grid lg:grid-cols-2 gap-4 mb-6">
    @foreach([
        'site' => ['🔎 Searched on your site', 'What visitors typed into your search box (last 60 days) with no keyword page yet.'],
        'google' => ['📈 Almost on Google page 1', 'Google already shows you for these (last 28 days), but below position 8. A focused page can push them up.'],
    ] as $key => [$label, $hint])
        @if($ideas[$key])
        <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm p-5">
            <h2 class="font-semibold text-gray-900 dark:text-white">{{ $label }}</h2>
            <p class="text-xs text-gray-500 mb-3">{{ $hint }}</p>
            <ul class="divide-y divide-gray-50 dark:divide-gray-800">
                @foreach($ideas[$key] as $idea)
                    <li class="flex items-center gap-3 py-2">
                        <span class="flex-1 min-w-0 text-sm font-medium text-gray-800 dark:text-gray-200 truncate">{{ $idea['q'] }}</span>
                        @if($key === 'site')
                            <span class="text-xs text-gray-500 whitespace-nowrap">{{ $idea['n'] }} searches</span>
                            <span class="text-xs whitespace-nowrap {{ $idea['products'] ? 'text-green-600' : 'text-red-500' }}">{{ $idea['products'] }} products</span>
                        @else
                            <span class="text-xs text-gray-500 whitespace-nowrap">{{ number_format($idea['i']) }} views</span>
                            <span class="text-xs text-amber-600 whitespace-nowrap">#{{ $idea['p'] }}</span>
                        @endif
                        <a href="{{ route('admin.seo-collections.create', ['keyword' => $idea['q']]) }}" class="text-xs font-semibold text-orange-600 hover:underline whitespace-nowrap">Create page →</a>
                    </li>
                @endforeach
            </ul>
        </div>
        @endif
    @endforeach
</div>
@endif

<div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm overflow-x-auto">
    <table class="w-full">
        <thead class="bg-gray-50 dark:bg-gray-800 border-b border-gray-100 dark:border-gray-700">
            <tr class="text-xs text-gray-500 uppercase tracking-wider">
                <th class="px-5 py-3 text-left">Page</th>
                <th class="px-3 py-3 text-center">Products</th>
                <th class="px-3 py-3 text-center">Visits</th>
                <th class="px-3 py-3 text-center" title="Google Search Console, last 28 days">Google (28d)</th>
                <th class="px-3 py-3 text-center">Status</th>
                <th class="px-5 py-3 text-right">Actions</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-50 dark:divide-gray-800">
            @forelse($collections as $c)
                @php $g = $gsc[$c->slug] ?? null; $n = $counts[$c->id] ?? 0; @endphp
                <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/50">
                    <td class="px-5 py-3">
                        <a href="{{ route('admin.seo-collections.edit', $c) }}" class="font-medium text-gray-800 dark:text-gray-100 text-sm hover:text-orange-600">{{ $c->title }}</a>
                        <p class="text-xs text-gray-400">/collections/{{ $c->slug }} @if($c->focus_keyword)· 🎯 {{ $c->focus_keyword }}@endif</p>
                    </td>
                    <td class="px-3 py-3 text-center text-sm {{ $n ? 'text-gray-700 dark:text-gray-300' : 'text-red-500 font-semibold' }}">{{ $n }}</td>
                    <td class="px-3 py-3 text-center text-sm text-gray-600 dark:text-gray-400">{{ number_format($c->views) }}</td>
                    <td class="px-3 py-3 text-center text-xs text-gray-600 dark:text-gray-400 whitespace-nowrap">
                        @if($g)
                            {{ number_format($g->c) }} clicks · {{ number_format($g->i) }} views · <b class="{{ $g->p <= 10 ? 'text-green-600' : 'text-amber-600' }}">#{{ round($g->p, 1) }}</b>
                        @else
                            <span class="text-gray-300">—</span>
                        @endif
                    </td>
                    <td class="px-3 py-3 text-center">
                        <span class="text-xs font-semibold px-2 py-0.5 rounded-full {{ $c->is_active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500' }}">{{ $c->is_active ? 'Live' : 'Draft' }}</span>
                    </td>
                    <td class="px-5 py-3 text-right whitespace-nowrap">
                        <a href="{{ $c->url }}" target="_blank" rel="noopener" class="text-xs font-semibold text-gray-500 hover:text-orange-600 mr-3">View ↗</a>
                        <a href="{{ route('admin.seo-collections.edit', $c) }}" class="text-xs font-semibold text-orange-600 hover:underline mr-3">Edit</a>
                        <form action="{{ route('admin.seo-collections.destroy', $c) }}" method="POST" class="inline" onsubmit="return confirm('Delete this keyword page?')">
                            @csrf @method('DELETE')
                            <button class="text-xs font-semibold text-red-500 hover:underline">Delete</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="px-6 py-12 text-center text-sm text-gray-500">
                    No keyword pages yet. Start with one of the ideas above, or <a href="{{ route('admin.seo-collections.create') }}" class="text-orange-600 font-semibold">create one</a>.
                </td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
