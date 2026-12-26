@extends('layouts.admin')
@section('title', $role->exists ? 'Edit Role: ' . $role->display_name : 'New Role')

@section('content')
@include('admin.roles._grid-script')
<script>
    function roleEditor() {
        var D = {!! Js::from(['own' => $assigned, 'sets' => (object) $parentSets, 'parent' => (string) old('parent_id', $role->parent_id), 'names' => $parents->pluck('display_name', 'id')]) !!};
        var on = {}; D.own.forEach(function (id) { on[id] = true; });
        return permissionGrid({
            on: on, parent: D.parent, dirty: false,
            get inherited() { var s = {}; (D.sets[this.parent] || []).forEach(function (id) { s[id] = true; }); return s; },
            get parentName() { return D.names[this.parent] || ''; },
            get own() { return Object.keys(this.on).filter((id) => this.on[id]); },
            allowedNow(id) { return !!this.on[id] || !!this.inherited[id]; },
            set(id, v) {
                if (!this.may(id) && v) return;
                this.on[id] = v; this.dirty = true;
            },
            toggle(id) {
                if (this.inherited[id] && !this.on[id]) return; // comes from the parent role
                var v = !this.on[id], self = this, m = PERM_GRID.modules[this.item(id).m];
                this.set(id, v);
                // creating or editing is no use without seeing the page: "View" goes with it, both ways
                if (this.item(id).m.indexOf('settings') === 0) return;
                if (v) m.forEach(function (o) { if (self.item(o).v && !self.allowedNow(o)) self.set(o, true); });
                else if (this.item(id).v) m.forEach(function (o) { if (self.on[o]) self.set(o, false); });
            },
            setMany(ids, v) { var s = this; ids.forEach(function (id) { if (!s.inherited[id] || !v) s.set(id, v); }); },
            preset(kind) {
                var s = this, all = Object.keys(PERM_GRID.items);
                this.setMany(all, false);
                if (kind === 'view') this.setMany(all.filter(function (id) { return s.item(id).v; }), true);
                if (kind === 'safe') this.setMany(all.filter(function (id) { return !s.item(id).d; }), true);
            },
            icon(id) { return this.on[id] ? 'M5 13l4 4L19 7' : (this.inherited[id] ? 'M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z' : 'M12 6v12m6-6H6'); },
            cls(id) {
                if (this.on[id]) return 'bg-indigo-600 border-indigo-600 text-white hover:bg-indigo-700';
                if (this.inherited[id]) return 'bg-indigo-50 border-dashed border-indigo-300 text-indigo-700 cursor-default';
                return 'bg-white border-gray-200 text-gray-500 ' + (this.may(id) ? 'hover:border-indigo-400 hover:text-indigo-600' : 'opacity-50 cursor-not-allowed');
            },
            tip(id) {
                if (this.inherited[id] && !this.on[id]) return 'Inherited from ' + this.parentName;
                if (!this.may(id)) return 'You do not have this permission, so you cannot give it';
                return this.item(id).n;
            },
        });
    }
</script>

@php $locked = $role->is_system; @endphp
<form action="{{ $role->exists ? route('admin.roles.update', $role) : route('admin.roles.store') }}" method="POST" x-data="roleEditor()" class="space-y-4" @submit="dirty = false" @beforeunload.window="if (dirty) $event.preventDefault()">
    @csrf
    @if($role->exists) @method('PUT') @endif
    <input type="hidden" name="matrix_ready" :value="1">
    <template x-for="id in own" :key="id"><input type="hidden" name="permissions[]" :value="id"></template>

    <a href="{{ route('admin.roles.index') }}" class="text-indigo-600 hover:text-indigo-700 text-sm inline-flex items-center gap-2">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg> Back to Roles
    </a>

    @if($errors->any())
        <div class="bg-red-50 border border-red-200 rounded-xl p-4 text-sm text-red-700">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>
    @endif
    @if($role->exists && ! $role->is_active)
        <div class="bg-amber-50 border border-amber-200 rounded-xl p-4 text-sm text-amber-800">This role is switched off: it gives no permissions until you switch it on from the Roles page.</div>
    @endif

    <div class="bg-white rounded-2xl shadow-sm p-4 sm:p-5">
        <div class="grid sm:grid-cols-2 xl:grid-cols-4 gap-4">
            <div>
                <label for="display_name" class="block text-sm font-medium text-gray-700 mb-1">Role name @unless($locked)<span class="text-red-500">*</span>@endunless</label>
                <input id="display_name" type="text" name="display_name" value="{{ old('display_name', $role->display_name) }}" maxlength="100" @if($locked) disabled title="A system role keeps its name" @else required @endif placeholder="e.g. Report viewer"
                       class="w-full border border-gray-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 disabled:opacity-60">
            </div>
            <div>
                <label for="parent_id" class="block text-sm font-medium text-gray-700 mb-1">Inherit from</label>
                <select id="parent_id" name="parent_id" x-model="parent" @change="dirty = true" class="w-full border border-gray-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    <option value="">No parent role</option>
                    @foreach($parents as $p)<option value="{{ $p->id }}">{{ $p->display_name }}</option>@endforeach
                </select>
                <p class="text-xs text-gray-400 mt-1">Gets everything the parent has, now and later.</p>
            </div>
            <div>
                <label for="description" class="block text-sm font-medium text-gray-700 mb-1">Description</label>
                <input id="description" type="text" name="description" value="{{ old('description', $role->description) }}" maxlength="255" class="w-full border border-gray-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
            </div>
            <fieldset>
                <legend class="block text-sm font-medium text-gray-700 mb-1">Badge colour</legend>
                <div class="flex flex-wrap gap-2 pt-1.5">
                    @foreach(\App\Models\Role::COLORS as $c => [$badge, $dot])
                        <label class="cursor-pointer" title="{{ ucfirst($c) }}">
                            <input type="radio" name="color" value="{{ $c }}" class="sr-only peer" @checked(old('color', $role->colorKey()) === $c)>
                            <span class="block w-6 h-6 rounded-full {{ $dot }} ring-offset-2 dark:ring-offset-gray-900 peer-checked:ring-2 peer-checked:ring-gray-500 peer-focus-visible:ring-2 peer-focus-visible:ring-indigo-500"></span><span class="sr-only">{{ ucfirst($c) }}</span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
        </div>
        <label class="mt-4 inline-flex items-center gap-2.5 text-sm text-gray-700 {{ $locked ? 'opacity-60' : 'cursor-pointer' }}">
            <input type="checkbox" name="can_access_admin" value="1" @checked(old('display_name') !== null ? old('can_access_admin') : $role->can_access_admin) @disabled($locked) class="w-4 h-4 rounded text-indigo-600 border-gray-300 focus:ring-indigo-500">
            Can sign in to the admin panel <span class="text-gray-400">(needed for any permission below to matter)</span>
        </label>
    </div>

    <div class="flex flex-wrap items-center gap-x-5 gap-y-2 text-xs text-gray-500">
        <span class="font-medium text-gray-700">Start from:</span>
        <button type="button" @click="preset('view')" class="text-indigo-600 hover:underline">View only</button>
        <button type="button" @click="preset('safe')" class="text-indigo-600 hover:underline">Everything except sensitive</button>
        <button type="button" @click="preset('none')" class="text-indigo-600 hover:underline">Nothing</button>
        <span class="flex flex-wrap gap-x-4 gap-y-1 sm:ml-auto">
            <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded bg-indigo-600"></span>Allowed</span>
            <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded bg-indigo-50 border border-dashed border-indigo-400"></span>Inherited</span>
            <span class="inline-flex items-center gap-1.5"><span class="w-1.5 h-1.5 rounded-full bg-red-500"></span>Sensitive</span>
        </span>
    </div>

    @include('admin.roles._grid', ['bulk' => true])

    <div class="sticky bottom-0 z-20 bg-white rounded-2xl shadow-lg ring-1 ring-black/5 dark:ring-white/10 px-4 py-3 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-gray-600"><b class="text-gray-900 tabular-nums" x-text="totalOn"></b> of <span x-text="total"></span> permissions allowed <span x-show="dirty" x-cloak class="text-amber-600 font-medium">· not saved yet</span></p>
        <div class="flex gap-2">
            <a href="{{ route('admin.roles.index') }}" class="px-4 py-2 border border-gray-200 rounded-xl text-sm font-medium text-gray-600 hover:bg-gray-50 transition">Cancel</a>
            <button type="submit" class="px-5 py-2 bg-indigo-600 text-white rounded-xl text-sm font-medium hover:bg-indigo-700 transition">{{ $role->exists ? 'Save role' : 'Create role' }}</button>
        </div>
    </div>
</form>
@endsection
