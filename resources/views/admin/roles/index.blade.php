@extends('layouts.admin')
@section('title', 'Roles & Permissions')

@php $me = auth()->user(); $may = fn ($p) => $me->hasPermission($p); @endphp
@section('content')
<div class="space-y-5">
    @include('admin.roles._tabs', ['heading' => 'Roles & Permissions', 'sub' => 'A role gives its permissions to everyone who has it. Changes apply at once.'])

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3">
        @foreach([
            ['Roles', $roles->count(), $roles->where('is_active', false)->count() . ' switched off'],
            ['Permissions', $total, 'one per action, report and settings page'],
            ['Team members', $roles->where('can_access_admin', true)->sum(fn ($r) => $userCounts[$r->name] ?? 0), 'can sign in to the admin panel'],
            ['Special access', $special->count(), 'people with extra roles or single permissions'],
        ] as [$l, $v, $n])
            <div class="bg-white rounded-2xl shadow-sm p-4">
                <p class="text-xs text-gray-500">{{ $l }}</p>
                <p class="text-2xl font-bold text-gray-900 tabular-nums">{{ number_format($v) }}</p>
                <p class="text-xs text-gray-400">{{ $n }}</p>
            </div>
        @endforeach
    </div>

    <div class="flex items-center justify-between gap-3">
        <h2 class="font-semibold text-gray-800">All roles</h2>
        @if($may('roles.create'))
            <a href="{{ route('admin.roles.create') }}" class="inline-flex items-center gap-2 bg-indigo-600 text-white px-4 py-2 rounded-xl text-sm font-medium hover:bg-indigo-700 transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg> New role
            </a>
        @endif
    </div>

    <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-4">
        @foreach($roles as $role)
            @php $n = $counts[$role->id]; $users = $userCounts[$role->name] ?? 0; $extra = $extraCounts[$role->id] ?? 0; $fixed = $role->name === 'admin'; @endphp
            <div class="bg-white rounded-2xl shadow-sm p-5 flex flex-col min-w-0">
                <div class="flex flex-wrap items-center gap-2 {{ $role->is_active ? '' : 'opacity-60' }}">
                    <span class="px-3 py-1 rounded-full text-sm font-semibold {{ $role->badgeClass() }}">{{ $role->display_name }}</span>
                    @if($role->is_system)<span class="text-xs text-gray-500 bg-gray-100 px-2 py-0.5 rounded-full">System</span>@endif
                    @if($role->can_access_admin)<span class="text-xs text-green-700 bg-green-50 px-2 py-0.5 rounded-full">Admin panel</span>@endif
                    @unless($role->is_active)<span class="text-xs text-amber-800 bg-amber-50 px-2 py-0.5 rounded-full">Off</span>@endunless
                </div>
                <p class="text-sm text-gray-500 mt-2.5 flex-1">{{ $role->description ?: 'No description.' }}</p>
                @if($role->parent)<p class="text-xs text-gray-500 mt-1">Inherits from <b class="font-medium text-gray-700">{{ $role->parent->display_name }}</b></p>@endif

                @if($role->can_access_admin)
                    <div class="mt-3">
                        <div class="flex justify-between text-xs text-gray-500 mb-1"><span>{{ $fixed ? 'Every permission, always' : 'Permissions' }}</span><span class="tabular-nums">{{ $n }}/{{ $total }}</span></div>
                        <div class="h-1.5 rounded-full bg-gray-200 overflow-hidden"><div class="h-full rounded-full {{ \App\Models\Role::COLORS[$role->colorKey()][1] }}" style="width: {{ $total ? round($n / $total * 100) : 0 }}%"></div></div>
                    </div>
                @endif

                <div class="mt-4 pt-3 border-t border-gray-100 flex flex-wrap items-center justify-between gap-2 text-sm">
                    @if($may('users.view'))<a href="{{ route('admin.users.index', ['role' => $role->name]) }}" class="text-xs text-gray-500 hover:text-indigo-600">{{ number_format($users) }} {{ Str::plural('user', $users) }}@if($extra) + {{ $extra }} extra @endif</a>
                    @else<span class="text-xs text-gray-500">{{ number_format($users) }} {{ Str::plural('user', $users) }}@if($extra) + {{ $extra }} extra @endif</span>@endif
                    @unless($fixed)
                        <div class="flex items-center gap-3 font-medium">
                            @if($may('roles.edit'))<a href="{{ route('admin.roles.edit', $role) }}" class="text-indigo-600 hover:text-indigo-800">Edit</a>@endif
                            @if($may('roles.create') && $role->can_access_admin)
                                <form action="{{ route('admin.roles.clone', $role) }}" method="POST">@csrf<button class="text-gray-600 hover:text-gray-900">Copy</button></form>
                            @endif
                            @if($may('roles.edit') && $role->can_access_admin)
                                <form action="{{ route('admin.roles.toggle', $role) }}" method="POST" @if($role->is_active) onsubmit="return uiConfirm(event, @js("Switch off {$role->display_name}? Its users lose these permissions until you switch it on."))" @endif>@csrf<button class="text-gray-600 hover:text-gray-900">{{ $role->is_active ? 'Switch off' : 'Switch on' }}</button></form>
                            @endif
                            @if(!$role->is_system && $may('roles.delete'))
                                <form action="{{ route('admin.roles.destroy', $role) }}" method="POST" onsubmit="return uiConfirm(event, @js("Delete role {$role->display_name}? Its users will be moved to Customer."))">@csrf @method('DELETE')<button class="text-red-600 hover:text-red-700">Delete</button></form>
                            @endif
                        </div>
                    @endunless
                </div>
            </div>
        @endforeach
    </div>

    <div class="bg-white rounded-2xl shadow-sm">
        <div class="px-5 py-4 border-b border-gray-100">
            <h2 class="font-semibold text-gray-800">People with special access</h2>
            <p class="text-xs text-gray-500">Extra roles, or single permissions given or taken away. Set these from a user’s Access page.</p>
        </div>
        @forelse($special as $u)
            @php $o = $overrides[$u->id] ?? null; @endphp
            <div class="px-5 py-3 flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-gray-100 last:border-0">
                <div class="min-w-0 w-full sm:w-56"><p class="text-sm font-medium text-gray-800 truncate">{{ $u->name }}</p><p class="text-xs text-gray-500 truncate">{{ $u->email }}</p></div>
                <div class="flex flex-wrap gap-1.5 text-xs flex-1">
                    <span class="px-2 py-0.5 rounded-full {{ \App\Models\User::roleBadgeClass($u->role) }}">{{ \App\Models\User::roleLabel($u->role) }}</span>
                    @foreach($extraRoles[$u->id] ?? [] as $r)<span class="px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700">+ {{ $r->display_name }}@if($r->expires_at) until {{ site_time($r->expires_at)->format('d M Y') }}@endif</span>@endforeach
                    @if($o?->grants > 0)<span class="px-2 py-0.5 rounded-full bg-green-50 text-green-700">{{ $o->grants }} given</span>@endif
                    @if($o?->denies > 0)<span class="px-2 py-0.5 rounded-full bg-red-50 text-red-700">{{ $o->denies }} taken away</span>@endif
                </div>
                @if($may('users.access') && $u->role !== 'admin' && $u->id !== $me->id)<a href="{{ route('admin.users.access', $u) }}" class="text-sm font-medium text-indigo-600 hover:text-indigo-800">Open access</a>@endif
            </div>
        @empty
            <p class="px-5 py-8 text-sm text-gray-500 text-center">Nobody. Everyone has exactly what their role gives.</p>
        @endforelse
    </div>
</div>
@endsection
