@extends('layouts.admin')
@section('title', 'Edit: ' . $campaign->name)

@section('content')
<div class="flex flex-wrap items-center gap-4 mb-5">
    <a href="{{ route('admin.email-campaigns.show', $campaign) }}" class="text-indigo-600 hover:text-indigo-700 text-sm flex items-center gap-2">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg> Back
    </a>
    <div>
        <h1 class="text-xl font-bold text-gray-800 dark:text-gray-100">Edit campaign</h1>
        <p class="text-xs text-gray-500">{{ $campaign->name }} · {{ ucfirst($campaign->status) }}</p>
    </div>
</div>

<form action="{{ route('admin.email-campaigns.update', $campaign) }}" method="POST" autocomplete="off">
    @csrf
    @method('PUT')
    @include('admin.email-campaigns._form')
</form>
@endsection
