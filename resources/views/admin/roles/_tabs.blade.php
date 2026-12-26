{{-- Roles section tabs: only the ones the user may open. --}}
@php
    $tabs = array_filter([
        ['admin.roles.index', 'Roles', 'admin.roles.*'],
        ['admin.access.matrix', 'Compare roles', 'admin.access.matrix'],
        ['admin.access.audit', 'History', 'admin.access.audit'],
    ], fn ($t) => auth()->user()->canRoute($t[0]));
@endphp
<div class="flex flex-wrap items-center justify-between gap-3">
    <div class="min-w-0">
        <h1 class="text-xl sm:text-2xl font-bold text-gray-900">{{ $heading }}</h1>
        <p class="text-sm text-gray-500">{{ $sub }}</p>
    </div>
    <nav class="flex gap-1 rounded-xl bg-gray-100 dark:!bg-gray-800 p-1 text-sm font-medium" aria-label="Roles and permissions">
        @foreach($tabs as [$route, $label, $pattern])
            <a href="{{ route($route) }}" @if(request()->routeIs($pattern)) aria-current="page" @endif
               class="px-3.5 py-1.5 rounded-lg whitespace-nowrap transition {{ request()->routeIs($pattern) ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500 hover:text-gray-900 dark:hover:text-white' }}">{{ $label }}</a>
        @endforeach
    </nav>
</div>
