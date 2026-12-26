{{-- AI Blog section header: tabs + this section's messages (incl. warnings / validation errors). --}}
@php
    $tabs = [
        ['admin.ai-blog.index', 'Dashboard', 'admin.ai-blog.index'],
        ['admin.ai-blog.topics', 'Topic Planner', 'admin.ai-blog.topics*'],
        ['admin.ai-blog.weak', 'Weak Posts', 'admin.ai-blog.weak'],
    ];
    if (auth()->user()?->canRoute('admin.ai-blog.settings')) {
        $tabs[] = ['admin.ai-blog.settings', 'Settings', 'admin.ai-blog.settings'];
    }
@endphp
<div class="mb-6">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-xl font-bold text-gray-900 dark:text-gray-100 flex items-center gap-2">
                <span aria-hidden="true">✨</span> AI Blog
            </h1>
            <p class="text-sm text-gray-500 mt-0.5">Product-based articles in Bangla &amp; English, written on your schedule.</p>
        </div>
        <nav class="flex flex-wrap gap-1 rounded-xl bg-gray-100 dark:bg-gray-800 p-1 text-sm font-medium">
            @foreach($tabs as [$route, $label, $pattern])
                <a href="{{ route($route) }}"
                   class="px-3.5 py-1.5 rounded-lg transition {{ request()->routeIs($pattern) ? 'bg-white dark:bg-gray-900 text-gray-900 dark:text-white shadow-sm' : 'text-gray-500 hover:text-gray-900 dark:hover:text-white' }}">{{ $label }}</a>
            @endforeach
        </nav>
    </div>

    @if($errors->any())
        <div class="mt-4 rounded-xl ring-1 ring-red-200 dark:ring-red-500/30 bg-red-50 px-4 py-3 text-sm text-red-800">
            @foreach($errors->all() as $error)<p>• {{ $error }}</p>@endforeach
        </div>
    @endif
</div>
