@extends('layouts.admin')
@section('title', 'Permission history')

@php $label = fn ($e) => ['role.created' => 'Role created', 'role.updated' => 'Role changed', 'role.cloned' => 'Role copied', 'role.deleted' => 'Role deleted', 'role.enabled' => 'Role switched on', 'role.disabled' => 'Role switched off', 'user.access' => 'User access changed', 'user.role' => 'Main role changed'][$e] ?? $e; @endphp
@section('content')
<div class="space-y-5">
    @include('admin.roles._tabs', ['heading' => 'Permission history', 'sub' => 'Who changed whose access, and when.'])

    <form method="GET" class="bg-white rounded-2xl shadow-sm p-4 flex flex-wrap items-end gap-3">
        @php $in = 'border border-gray-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500'; @endphp
        <label class="flex-1 min-w-[12rem] text-xs text-gray-500">Role, user or permission<input type="search" name="q" value="{{ is_string(request('q')) ? request('q') : '' }}" class="{{ $in }} block w-full mt-1"></label>
        <label class="text-xs text-gray-500">What happened
            <select name="event" class="{{ $in }} block mt-1 pr-8"><option value="">Everything</option>@foreach($events as $e)<option value="{{ $e }}" @selected(request('event') === $e)>{{ $label($e) }}</option>@endforeach</select></label>
        <label class="text-xs text-gray-500">From<input type="date" name="from" value="{{ is_string(request('from')) ? request('from') : '' }}" class="{{ $in }} block mt-1"></label>
        <label class="text-xs text-gray-500">To<input type="date" name="to" value="{{ is_string(request('to')) ? request('to') : '' }}" class="{{ $in }} block mt-1"></label>
        <button class="bg-indigo-600 text-white px-4 py-2 rounded-xl text-sm font-medium hover:bg-indigo-700">Filter</button>
        @if(request()->hasAny(['q', 'event', 'from', 'to']))<a href="{{ route('admin.access.audit') }}" class="py-2 text-sm text-gray-500 hover:text-gray-700">Clear</a>@endif
    </form>

    <div class="bg-white rounded-2xl shadow-sm overflow-x-auto">
        <table class="w-full text-sm">
            <thead><tr class="border-b border-gray-200 text-left text-xs text-gray-500"><th class="px-4 py-3 font-medium">When</th><th class="px-4 py-3 font-medium">Who</th><th class="px-4 py-3 font-medium">What</th><th class="px-4 py-3 font-medium min-w-[18rem]">Change</th></tr></thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($logs as $l)
                    <tr class="align-top">
                        <td class="px-4 py-3 whitespace-nowrap text-gray-600">{{ site_time($l->created_at)->format('d M Y') }}<span class="block text-xs text-gray-400">{{ site_time($l->created_at)->format('h:i A') }}</span></td>
                        <td class="px-4 py-3 text-gray-700">{{ $l->actor_name ?? 'System' }}<span class="block text-xs text-gray-400">{{ $l->ip }}</span></td>
                        <td class="px-4 py-3 text-gray-700">{{ $label($l->event) }}<span class="block font-medium text-gray-900">{{ $l->subject_label }}</span></td>
                        <td class="px-4 py-3">@include('admin.roles._changes', ['c' => json_decode($l->changes ?? '', true) ?: []])</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-4 py-10 text-center text-gray-500">No changes recorded{{ request()->query() ? ' for these filters' : ' yet' }}.</td></tr>
                @endforelse
            </tbody>
        </table>
        @if($logs->hasPages())<div class="px-4 py-3 border-t border-gray-100">{{ $logs->links() }}</div>@endif
    </div>
</div>
@endsection
