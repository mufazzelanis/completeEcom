@extends('layouts.admin')
@section('title', 'Edit Expense')

@section('content')
<div class="max-w-3xl">
    <a href="{{ route('admin.expenses.index') }}" class="text-indigo-600 hover:text-indigo-700 text-sm inline-flex items-center gap-2 mb-6">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
        <span>Back to Expenses</span>
    </a>
    <div class="bg-white rounded-2xl shadow-sm p-5 sm:p-8">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-5">
            <h2 class="text-base font-semibold text-gray-900">Edit expense</h2>
            <p class="text-xs text-gray-400">Added {{ site_time($expense->created_at)?->format('d M Y, h:i A') }}@if($expense->creator) by {{ $expense->creator->name }}@endif</p>
        </div>
        <form action="{{ route('admin.expenses.update', $expense) }}" method="POST">
            @csrf @method('PUT')
            @include('admin.expenses._form', ['expense' => $expense])
            <div class="flex flex-wrap justify-end gap-3 pt-6">
                <a href="{{ route('admin.expenses.index') }}" class="px-6 py-2.5 border border-gray-200 rounded-xl text-sm font-medium text-gray-600 hover:bg-gray-50 transition">Cancel</a>
                <button type="submit" class="px-6 py-2.5 bg-indigo-600 text-white rounded-xl text-sm font-medium hover:bg-indigo-700 transition">Update Expense</button>
            </div>
        </form>
    </div>
</div>
@endsection
