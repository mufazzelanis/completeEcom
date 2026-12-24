@php
$navGroups = [
    'Dashboard' => [
        ['reports.index', 'Overview', 'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z'],
    ],
    'Sales & Orders' => [
        ['reports.sales',   'Sales',    'M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z'],
        ['reports.orders',  'Orders',   'M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z'],
        ['reports.revenue', 'Revenue',  'M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z'],
    ],
    'Products' => [
        ['reports.products',  'Products',  'M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4'],
        ['reports.inventory', 'Inventory', 'M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4'],
    ],
    'Customers' => [
        ['reports.customers', 'Customers', 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z'],
    ],
    'Finance' => [
        ['reports.payments',  'Payments',  'M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z'],
        ['reports.marketing', 'Marketing', 'M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z'],
    ],
    'Operations' => [
        ['reports.shipping', 'Shipping', 'M9 17a2 2 0 11-4 0 2 2 0 014 0zM19 17a2 2 0 11-4 0 2 2 0 014 0z M13 16V6a1 1 0 00-1-1H4a1 1 0 00-1 1v10a1 1 0 001 1h1m8-1a1 1 0 01-1 1H9m4-1V8a1 1 0 011-1h2.586a1 1 0 01.707.293l3.414 3.414a1 1 0 01.293.707V16a1 1 0 01-1 1h-1m-6-1a1 1 0 001 1h1M5 17a2 2 0 104 0m-4 0a2 2 0 114 0m6 0a2 2 0 104 0m-4 0a2 2 0 114 0'],
        ['reports.returns',  'Returns',  'M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6'],
    ],
];
@endphp

{{-- Mobile: every report flattened into one horizontally-scrolling pill row — compact (no
     giant stack of section cards eating the whole screen before you even reach the page),
     and every report is still one tap away regardless of which group it's normally filed
     under. Hidden from lg: up, where the full grouped sidebar below takes over. --}}
<nav class="lg:hidden -mx-4 px-4 flex gap-2 overflow-x-auto scrollbar-hide pb-1">
    @foreach($navGroups as $items)
        @foreach($items as [$route, $label, $icon])
        <a href="{{ route('admin.'.$route) }}"
           class="shrink-0 flex items-center gap-1.5 px-3 py-2 rounded-full text-xs font-medium whitespace-nowrap transition
                  {{ request()->routeIs('admin.'.$route) ? 'bg-indigo-600 text-white' : 'bg-white border border-gray-200 text-gray-600' }}">
            <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $icon }}"/>
            </svg>
            {{ $label }}
        </a>
        @endforeach
    @endforeach
</nav>

<aside class="hidden lg:block w-52 flex-shrink-0 space-y-1">
    @foreach($navGroups as $section => $items)
    <div class="bg-white rounded-xl shadow-sm border dark:border-gray-800 overflow-hidden mb-2">
        <div class="px-3 py-2 bg-gray-50 border-b dark:border-gray-800">
            <p class="text-xs font-semibold text-gray-500 uppercase tracking-wider">{{ $section }}</p>
        </div>
        @foreach($items as [$route, $label, $icon])
        <a href="{{ route('admin.'.$route) }}"
           class="flex items-center gap-2.5 px-3 py-2 text-sm transition
                  {{ request()->routeIs('admin.'.$route) ? 'bg-indigo-600 text-white' : 'text-gray-600 hover:bg-gray-50 hover:text-indigo-600' }}">
            <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $icon }}"/>
            </svg>
            <span class="font-medium">{{ $label }}</span>
        </a>
        @endforeach
    </div>
    @endforeach
</aside>
