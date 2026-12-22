@extends('layouts.admin')
@section('title', 'New Email Campaign')

@section('content')
<div class="flex flex-wrap items-center gap-4 mb-5">
    <a href="{{ route('admin.email-campaigns.index') }}" class="text-indigo-600 hover:text-indigo-700 text-sm flex items-center gap-2">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg> Back
    </a>
    <div>
        <h1 class="text-xl font-bold text-gray-800 dark:text-gray-100">New email campaign</h1>
        <p class="text-xs text-gray-500">Design it, preview it on a computer and a phone, send yourself a test — then send to your customers.</p>
    </div>
</div>

<form action="{{ route('admin.email-campaigns.store') }}" method="POST" autocomplete="off">
    @csrf
    @include('admin.email-campaigns._form')
</form>
@endsection
