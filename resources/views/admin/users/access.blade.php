@extends('layouts.admin')
@section('title', 'Access: ' . $user->name)

@section('content')
@include('admin.roles._grid-script')
<script>
    function userAccess() {
        var D = {!! Js::from(['sets' => (object) $sets, 'primary' => $primary?->id, 'names' => $roles->pluck('display_name', 'id'), 'now' => $now,
            'extra' => array_values(old('access_ready') ? old('roles', []) : $extra->all()), 'over' => array_values(old('access_ready') ? old('overrides', []) : $overrides->all())]) !!};
        var over = {}; D.over.forEach(function (o) { over[o.id] = { type: o.type, until: o.until || '', reason: o.reason || '' }; });
        return permissionGrid({
            extra: D.extra.map(function (r) { return { id: Number(r.id), until: r.until || '' }; }).filter(function (r) { return r.id !== D.primary; }),
            over: over, dirty: false, add: '',
            live(until) { return !until || until > D.now; },
            // permission id => the roles that give it, from the main role and every extra role still in force
            get fromRoles() {
                var s = {}, self = this, put = function (rid) { (D.sets[rid] || []).forEach(function (id) { (s[id] = s[id] || []).push(D.names[rid]); }); };
                if (D.primary) put(D.primary);
                this.extra.forEach(function (r) { if (self.live(r.until)) put(r.id); });
                return s;
            },
            get overIds() { return Object.keys(this.over); },
            addRole() { var id = Number(this.add); if (id && !this.extra.some(function (r) { return r.id === id; })) { this.extra.push({ id: id, until: '' }); this.dirty = true; } this.add = ''; },
            dropRole(i) { this.extra.splice(i, 1); this.dirty = true; },
            roleName(id) { return D.names[id]; },
            effect(id) { var o = this.over[id]; return o && this.live(o.until) ? o.type : null; },
            allowedNow(id) { var e = this.effect(id); return e ? e === 'grant' : !!this.fromRoles[id]; },
            changed(id) { return !!this.over[id]; },
            toggle(id) {
                if (this.over[id]) delete this.over[id];
                else if (this.fromRoles[id]) this.over[id] = { type: 'deny', until: '', reason: '' };
                else if (this.may(id)) this.over[id] = { type: 'grant', until: '', reason: '' };
                else return;
                this.dirty = true;
            },
            drop(id) { delete this.over[id]; this.dirty = true; },
            icon(id) { return this.allowedNow(id) ? 'M5 13l4 4L19 7' : (this.over[id] ? 'M6 18L18 6M6 6l12 12' : 'M12 6v12m6-6H6'); },
            cls(id) {
                var o = this.over[id];
                if (o && !this.live(o.until)) return 'bg-white border-dashed border-gray-400 text-gray-500';
                if (o) return o.type === 'grant' ? 'bg-green-600 border-green-600 text-white' : 'bg-red-600 border-red-600 text-white line-through';
                if (this.fromRoles[id]) return 'bg-indigo-50 border-indigo-200 text-indigo-700 hover:border-red-400';
                return 'bg-white border-gray-200 text-gray-500 ' + (this.may(id) ? 'hover:border-green-500 hover:text-green-700' : 'opacity-50 cursor-not-allowed');
            },
            tip(id) {
                var o = this.over[id], r = this.fromRoles[id];
                if (o) return (o.type === 'grant' ? 'Given to this user' : 'Taken away from this user') + '. Click to go back to what the role gives.';
                if (r) return 'From ' + r.join(', ') + '. Click to take it away.';
                return this.may(id) ? 'Click to give it to this user' : 'You do not have this permission, so you cannot give it';
            },
        });
    }
</script>

<form action="{{ route('admin.users.access.update', $user) }}" method="POST" x-data="userAccess()" class="space-y-4" @submit="dirty = false" @beforeunload.window="if (dirty) $event.preventDefault()">
    @csrf @method('PUT')
    <input type="hidden" name="access_ready" :value="1">

    <a href="{{ route('admin.users.index') }}" class="text-indigo-600 hover:text-indigo-700 text-sm inline-flex items-center gap-2">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg> Back to Users
    </a>
    @if($errors->any())
        <div class="bg-red-50 border border-red-200 rounded-xl p-4 text-sm text-red-700">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>
    @endif

    <div class="flex flex-wrap items-center gap-3">
        <div class="w-11 h-11 bg-indigo-100 rounded-full flex items-center justify-center shrink-0"><span class="text-indigo-700 font-semibold">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span></div>
        <div class="min-w-0"><h1 class="text-xl font-bold text-gray-900 truncate">{{ $user->name }}</h1><p class="text-sm text-gray-500 truncate">{{ $user->email }}</p></div>
    </div>
    @unless($user->canAccessAdmin())
        <div class="bg-amber-50 border border-amber-200 rounded-xl p-4 text-sm text-amber-800">{{ $user->name }} cannot sign in to the admin panel, because the main role “{{ $primary?->display_name ?? $user->role }}” has no panel access. Nothing here takes effect until you <a href="{{ route('admin.users.edit', $user) }}" class="underline font-medium">change the main role</a>.</div>
    @endunless

    <div class="grid lg:grid-cols-2 gap-4 items-start">
        <div class="bg-white rounded-2xl shadow-sm p-4 sm:p-5">
            <h2 class="font-semibold text-gray-800">Roles</h2>
            <p class="text-xs text-gray-500 mb-3">The user gets the permissions of every role listed here.</p>
            <div class="space-y-2">
                <div class="flex items-center justify-between gap-3 bg-gray-50 rounded-xl px-3 py-2.5 text-sm">
                    <span><span class="px-2.5 py-1 rounded-full text-xs font-semibold {{ \App\Models\User::roleBadgeClass($user->role) }}">{{ $primary?->display_name ?? $user->role }}</span> <span class="text-gray-500 ml-1">main role</span></span>
                    <a href="{{ route('admin.users.edit', $user) }}" class="text-xs font-medium text-indigo-600 hover:underline">Change</a>
                </div>
                <template x-for="(r, i) in extra" :key="r.id">
                    <div class="flex flex-wrap items-center gap-2 bg-gray-50 rounded-xl px-3 py-2 text-sm">
                        <input type="hidden" :name="'roles[' + i + '][id]'" :value="r.id">
                        <span class="font-medium text-gray-700 flex-1 min-w-[7rem]" x-text="roleName(r.id)"></span>
                        <span x-show="!live(r.until)" class="text-xs text-red-600 font-medium">Expired</span>
                        <label class="text-xs text-gray-500 flex items-center gap-1.5">Until <input type="datetime-local" :name="'roles[' + i + '][until]'" x-model="r.until" @change="dirty = true" class="border border-gray-200 rounded-lg px-2 py-1 text-xs"></label>
                        <button type="button" @click="dropRole(i)" class="text-xs font-medium text-red-600 hover:underline">Remove</button>
                    </div>
                </template>
            </div>
            <label class="block mt-3 text-xs text-gray-500">Add an extra role
                <select x-model="add" @change="addRole()" class="mt-1 block w-full border border-gray-200 rounded-xl px-3 py-2 text-sm text-gray-700 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    <option value="">Choose a role…</option>
                    @foreach($roles->where('can_access_admin', true)->where('is_active', true)->where('id', '!=', $primary?->id) as $r)<option value="{{ $r->id }}" :disabled="extra.some(e => e.id === {{ $r->id }})">{{ $r->display_name }}</option>@endforeach
                </select></label>
        </div>

        <div class="bg-white rounded-2xl shadow-sm p-4 sm:p-5">
            <h2 class="font-semibold text-gray-800">Changes for this user only</h2>
            <p class="text-xs text-gray-500 mb-3">Click a permission below to give it or take it away. Taking away always wins over any role. Leave “until” empty for no end date ({{ site_tz() }} time).</p>
            <div class="space-y-2 max-h-72 overflow-y-auto">
                <template x-for="(id, i) in overIds" :key="id">
                    <div class="bg-gray-50 rounded-xl px-3 py-2 text-sm">
                        <input type="hidden" :name="'overrides[' + i + '][id]'" :value="id"><input type="hidden" :name="'overrides[' + i + '][type]'" :value="over[id].type">
                        <div class="flex items-center gap-2">
                            <span class="px-2 py-0.5 rounded-full text-xs font-medium" :class="over[id].type === 'grant' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'" x-text="over[id].type === 'grant' ? 'Given' : 'Taken away'"></span>
                            <span class="flex-1 min-w-0 text-gray-700" x-text="item(id).n"></span>
                            <span x-show="!live(over[id].until)" class="text-xs text-red-600 font-medium">Expired</span>
                            <button type="button" @click="drop(id)" class="text-xs font-medium text-gray-500 hover:text-red-600">Undo</button>
                        </div>
                        <div class="flex flex-wrap gap-2 mt-2">
                            <input type="datetime-local" aria-label="Until" :name="'overrides[' + i + '][until]'" x-model="over[id].until" @change="dirty = true" class="border border-gray-200 rounded-lg px-2 py-1 text-xs">
                            <input type="text" placeholder="Reason (optional)" aria-label="Reason" maxlength="255" :name="'overrides[' + i + '][reason]'" x-model="over[id].reason" @input="dirty = true" class="flex-1 min-w-[8rem] border border-gray-200 rounded-lg px-2 py-1 text-xs">
                        </div>
                    </div>
                </template>
                <p x-show="!overIds.length" class="text-sm text-gray-500 bg-gray-50 rounded-xl px-3 py-4 text-center">None. This user has exactly what the roles give.</p>
            </div>
        </div>
    </div>

    <div class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-gray-500">
        <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded bg-indigo-50 border border-indigo-300"></span>From a role</span>
        <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded bg-green-600"></span>Given to this user</span>
        <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded bg-red-600"></span>Taken away</span>
        <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded bg-white border border-gray-300"></span>Not allowed</span>
    </div>

    @include('admin.roles._grid', ['bulk' => false])

    @if($logs->isNotEmpty())
        <div class="bg-white rounded-2xl shadow-sm p-4 sm:p-5">
            <h2 class="font-semibold text-gray-800 mb-3">Latest changes to this user</h2>
            <div class="divide-y divide-gray-100">
                @foreach($logs as $l)
                    <div class="py-2.5 sm:flex gap-4"><p class="text-xs text-gray-500 sm:w-44 shrink-0">{{ site_time($l->created_at)->format('d M Y, h:i A') }}<br>by {{ $l->actor_name ?? 'System' }}</p>@include('admin.roles._changes', ['c' => json_decode($l->changes ?? '', true) ?: []])</div>
                @endforeach
            </div>
        </div>
    @endif

    <div class="sticky bottom-0 z-20 bg-white rounded-2xl shadow-lg ring-1 ring-black/5 dark:ring-white/10 px-4 py-3 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-gray-600">Can do <b class="text-gray-900 tabular-nums" x-text="totalOn"></b> of <span x-text="total"></span> things <span x-show="dirty" x-cloak class="text-amber-600 font-medium">· not saved yet</span></p>
        <button type="submit" class="px-5 py-2 bg-indigo-600 text-white rounded-xl text-sm font-medium hover:bg-indigo-700 transition">Save access</button>
    </div>
</form>
@endsection
