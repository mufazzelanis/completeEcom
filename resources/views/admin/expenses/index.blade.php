@extends('layouts.admin')
@section('title', 'Expenses')

@php
    $in = 'border border-gray-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500';
    $filtering = collect(request()->only('from', 'to', 'category', 'q'))->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty();
    $catNames = $categories->pluck('name', 'id');
@endphp

@section('content')
<div class="flex flex-wrap items-center justify-between gap-3 mb-6">
    <p class="text-sm text-gray-500">Business costs (rent, salary, ads…). They feed the Expense and Profit &amp; Loss reports.</p>
    <a href="{{ route('admin.reports.show', ['finance', 'expense-report']) }}" class="inline-flex items-center gap-2 px-4 py-2 border border-gray-200 rounded-xl text-sm font-medium text-indigo-600 hover:bg-indigo-50 transition">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
        <span>View Expense Report</span>
    </a>
</div>

{{-- summary --}}
<div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-4">
    <div class="bg-white rounded-2xl shadow-sm p-4">
        <p class="text-xs text-gray-500">{{ $filtering ? 'Filtered total' : 'All-time total' }}</p>
        <p class="text-xl font-semibold text-gray-900 mt-1">{{ format_currency((float) $totals->total) }}</p>
        <p class="text-xs text-gray-400 mt-0.5">{{ number_format((int) $totals->n) }} {{ Str::plural('expense', (int) $totals->n) }}</p>
    </div>
    <div class="bg-white rounded-2xl shadow-sm p-4">
        <p class="text-xs text-gray-500">This month</p>
        <p class="text-xl font-semibold text-gray-900 mt-1">{{ format_currency($monthTotal) }}</p>
        <p class="text-xs text-gray-400 mt-0.5">{{ site_now()->format('F Y') }}</p>
    </div>
    <div class="bg-white rounded-2xl shadow-sm p-4">
        <p class="text-xs text-gray-500">Biggest type {{ $filtering ? '(filtered)' : '' }}</p>
        @php $topId = $byCategory->keys()->first(); @endphp
        <p class="text-xl font-semibold text-gray-900 mt-1 truncate">{{ $topId ? ($catNames[$topId] ?? '—') : '—' }}</p>
        <p class="text-xs text-gray-400 mt-0.5">{{ $topId ? format_currency((float) $byCategory[$topId]) . ' · ' . ($totals->total > 0 ? round($byCategory[$topId] / $totals->total * 100, 1) : 0) . '%' : 'No expenses yet' }}</p>
    </div>
</div>

<div class="grid grid-cols-1 xl:grid-cols-3 gap-4 mb-4">
    {{-- add expense --}}
    <div class="bg-white rounded-2xl shadow-sm p-4 sm:p-5 xl:col-span-2">
        <h2 class="text-sm font-semibold text-gray-900 mb-3">Add expense</h2>
        <form action="{{ route('admin.expenses.store') }}" method="POST">
            @csrf
            @foreach(request()->only('from', 'to', 'category', 'q') as $k => $v)
                @if($v !== null && $v !== '')<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
            @endforeach
            @include('admin.expenses._form', ['expense' => null])
            <div class="flex justify-end pt-4">
                <button type="submit" class="inline-flex items-center gap-2 bg-indigo-600 text-white px-5 py-2 rounded-xl text-sm font-medium hover:bg-indigo-700 transition">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    <span>Add Expense</span>
                </button>
            </div>
        </form>
    </div>

    {{-- expense types --}}
    <div class="bg-white rounded-2xl shadow-sm p-4 sm:p-5">
        <h2 class="text-sm font-semibold text-gray-900 mb-3">Expense types</h2>
        <form action="{{ route('admin.expense-categories.store') }}" method="POST" class="flex gap-2 mb-1">
            @csrf
            <input type="text" name="name" maxlength="60" required placeholder="New type, e.g. Electricity" value="{{ old('name') }}"
                class="{{ $in }} flex-1 min-w-0 @error('name') border-red-400 @enderror">
            <button type="submit" class="bg-indigo-600 text-white px-4 py-2 rounded-xl text-sm font-medium hover:bg-indigo-700 transition shrink-0">Add</button>
        </form>
        @error('name')<p class="text-red-500 text-xs mb-1">{{ $message }}</p>@enderror
        <ul class="divide-y divide-gray-50 max-h-72 overflow-y-auto mt-2">
            @forelse($categories as $c)
            <li class="flex items-center justify-between gap-2 py-2">
                <a href="{{ route('admin.expenses.index', ['category' => $c->id]) }}" class="text-sm text-gray-700 hover:text-indigo-600 truncate">{{ $c->name }}</a>
                <div class="flex items-center gap-3 shrink-0">
                    <span class="text-xs text-gray-400">{{ $c->expenses_count }}</span>
                    @if($c->expenses_count === 0)
                    <form action="{{ route('admin.expense-categories.destroy', $c) }}" method="POST" onsubmit="return uiConfirm(event, @js('Delete the expense type “' . $c->name . '”?'))">
                        @csrf @method('DELETE')
                        <button class="text-red-500 hover:text-red-700 text-xs font-medium" title="Delete type">Delete</button>
                    </form>
                    @else
                    <span class="text-xs text-gray-500 dark:text-gray-400" title="In use, can't be deleted">In use</span>
                    @endif
                </div>
            </li>
            @empty
            <li class="py-4 text-center text-sm text-gray-400">No expense types yet. Add one above.</li>
            @endforelse
        </ul>
    </div>
</div>

{{-- filters --}}
<div class="bg-white rounded-2xl shadow-sm p-4 mb-4">
    <form method="GET" action="{{ route('admin.expenses.index') }}" class="flex flex-wrap items-end gap-3">
        <div>
            <label class="block text-xs text-gray-500 mb-1">From</label>
            <input type="date" name="from" value="{{ request('from') }}" class="{{ $in }}">
        </div>
        <div>
            <label class="block text-xs text-gray-500 mb-1">To</label>
            <input type="date" name="to" value="{{ request('to') }}" class="{{ $in }}">
        </div>
        <div>
            <label class="block text-xs text-gray-500 mb-1">Type</label>
            <select name="category" class="{{ $in }}">
                <option value="">All types</option>
                @foreach($categories as $c)
                    <option value="{{ $c->id }}" @selected((string) request('category') === (string) $c->id)>{{ $c->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex-1 min-w-[10rem] max-w-xs">
            <label class="block text-xs text-gray-500 mb-1">Search</label>
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Title, reference, note…" class="{{ $in }} w-full">
        </div>
        <button type="submit" class="bg-indigo-600 text-white px-4 py-2 rounded-xl text-sm hover:bg-indigo-700 transition">Filter</button>
        @if($filtering)<a href="{{ route('admin.expenses.index') }}" class="px-4 py-2 border border-gray-200 rounded-xl text-sm text-gray-600 hover:bg-gray-50 transition">Clear</a>@endif
    </form>
</div>

{{-- list --}}
<div class="bg-white rounded-2xl shadow-sm overflow-x-auto">
    <table class="w-full min-w-[720px]">
        <thead class="bg-gray-50 border-b border-gray-100">
            <tr class="text-xs text-gray-500 uppercase tracking-wider">
                <th class="px-4 sm:px-6 py-3 text-left">Date</th>
                <th class="px-4 sm:px-6 py-3 text-left">Expense</th>
                <th class="px-4 sm:px-6 py-3 text-left">Type</th>
                <th class="px-4 sm:px-6 py-3 text-left">Paid by</th>
                <th class="px-4 sm:px-6 py-3 text-right">Amount</th>
                <th class="px-4 sm:px-6 py-3 text-right">Actions</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-50">
            @forelse($expenses as $x)
            <tr class="hover:bg-gray-50 transition">
                <td class="px-4 sm:px-6 py-3 text-sm text-gray-700 whitespace-nowrap">{{ $x->expense_date?->format('d M Y') }}</td>
                <td class="px-4 sm:px-6 py-3">
                    <p class="text-sm font-medium text-gray-900">{{ $x->title }}</p>
                    <p class="text-xs text-gray-400">
                        @if($x->reference)Ref: {{ $x->reference }} · @endif
                        @if($x->note){{ Str::limit($x->note, 60) }} · @endif
                        {{ $x->creator?->name ?? 'Unknown' }}
                    </p>
                </td>
                <td class="px-4 sm:px-6 py-3">
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-indigo-50 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300">{{ $x->category?->name ?? '—' }}</span>
                </td>
                <td class="px-4 sm:px-6 py-3 text-sm text-gray-600">{{ $x->payment_method ?: '—' }}</td>
                <td class="px-4 sm:px-6 py-3 text-sm font-semibold text-gray-900 text-right whitespace-nowrap">{{ format_currency((float) $x->amount) }}</td>
                <td class="px-4 sm:px-6 py-3 text-right">
                    <div class="flex justify-end gap-3">
                        <a href="{{ route('admin.expenses.edit', $x) }}" class="text-indigo-600 hover:text-indigo-800 text-sm font-medium">Edit</a>
                        <form action="{{ route('admin.expenses.destroy', $x) }}" method="POST" onsubmit="return uiConfirm(event, 'Delete this expense?')">
                            @csrf @method('DELETE')
                            <button class="text-red-500 hover:text-red-700 text-sm font-medium">Delete</button>
                        </form>
                    </div>
                </td>
            </tr>
            @empty
            <tr><td colspan="6" class="px-6 py-12 text-center text-gray-400 text-sm">{{ $filtering ? 'No expenses match these filters.' : 'No expenses yet. Add the first one above.' }}</td></tr>
            @endforelse
        </tbody>
        @if($expenses->total() > 0)
        <tfoot class="bg-gray-50 border-t border-gray-100">
            <tr>
                <td colspan="4" class="px-4 sm:px-6 py-3 text-sm font-medium text-gray-600">Total ({{ number_format((int) $totals->n) }} {{ Str::plural('expense', (int) $totals->n) }}{{ $filtering ? ', filtered' : '' }})</td>
                <td class="px-4 sm:px-6 py-3 text-sm font-bold text-gray-900 text-right whitespace-nowrap">{{ format_currency((float) $totals->total) }}</td>
                <td></td>
            </tr>
        </tfoot>
        @endif
    </table>
    @if($expenses->hasPages())
    <div class="px-6 py-4 border-t border-gray-100">{{ $expenses->links() }}</div>
    @endif
</div>
@endsection
