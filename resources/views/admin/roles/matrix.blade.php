@extends('layouts.admin')
@section('title', 'Compare roles')

@section('content')
<div class="space-y-5" x-data="{ open: {}, q: '' }">
    @include('admin.roles._tabs', ['heading' => 'Compare roles', 'sub' => 'What each role can do, inherited permissions included. Click a row to see every action.'])

    <input type="search" x-model="q" placeholder="Find a module or permission…" aria-label="Find a module or permission" class="w-full sm:w-80 border border-gray-200 bg-white rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">

    <div class="bg-white rounded-2xl shadow-sm overflow-x-auto">
        <table class="w-full text-sm">
            <thead>
                <tr class="border-b border-gray-200">
                    <th class="sticky left-0 z-10 bg-white text-left px-4 py-3 font-semibold text-gray-700 min-w-[14rem]">Module</th>
                    @foreach($roles as $r)<th class="px-3 py-3 text-center whitespace-nowrap"><span class="px-2.5 py-1 rounded-full text-xs font-semibold {{ $r->badgeClass() }}">{{ $r->display_name }}</span>@unless($r->is_active)<span class="block text-[11px] font-normal text-gray-400 mt-1">switched off</span>@endunless</th>@endforeach
                </tr>
            </thead>
            @foreach($matrix as $section => $modules)
                <tbody x-show="!q">
                    <tr class="bg-gray-50"><td class="sticky left-0 bg-gray-50 px-4 py-2 text-xs font-semibold text-gray-500">{{ $section }}</td><td colspan="{{ $roles->count() }}"></td></tr>
                </tbody>
                @foreach($modules as $key => $m)
                    @php $ids = array_column($m['items'], 'id'); $text = mb_strtolower($m['label'] . ' ' . implode(' ', array_column($m['items'], 'label'))); @endphp
                    <tbody x-show="!q || @js($text).includes(q.trim().toLowerCase())" class="border-b border-gray-100">
                        <tr @click="open['{{ $key }}'] = !open['{{ $key }}']" class="cursor-pointer hover:bg-gray-50">
                            <td class="sticky left-0 bg-white px-4 py-2.5">
                                <button type="button" @click.stop="open['{{ $key }}'] = !open['{{ $key }}']" :aria-expanded="!!open['{{ $key }}']" class="flex items-center gap-2 text-left font-medium text-gray-700">
                                    <svg class="w-3.5 h-3.5 text-gray-400 transition-transform shrink-0" :class="open['{{ $key }}'] || '-rotate-90'" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                                    {{ $m['label'] }}
                                </button>
                            </td>
                            @foreach($roles as $r)
                                @php $n = $r->name === 'admin' ? count($ids) : count(array_filter($ids, fn ($i) => isset($sets[$r->id][$i]))); @endphp
                                <td class="px-3 py-2.5 text-center"><span class="inline-block min-w-[3rem] px-2 py-0.5 rounded-lg text-xs font-medium tabular-nums {{ $n === 0 ? 'text-gray-400' : ($n === count($ids) ? 'bg-green-100 text-green-700' : 'bg-amber-100 text-amber-700') }}">{{ $n === 0 ? 'None' : ($n === count($ids) ? 'All' : $n . '/' . count($ids)) }}</span></td>
                            @endforeach
                        </tr>
                        @foreach($m['items'] as $i)
                            <tr x-show="open['{{ $key }}']" x-cloak>
                                <td class="sticky left-0 bg-white pl-10 pr-4 py-1.5 text-gray-600">{{ $i['label'] }}@if($i['danger'])<span class="inline-block w-1.5 h-1.5 rounded-full bg-red-500 ml-1.5 align-middle" title="Sensitive"></span>@endif</td>
                                @foreach($roles as $r)
                                    @php $s = $r->name === 'admin' ? 'own' : ($sets[$r->id][$i['id']] ?? null); @endphp
                                    <td class="px-3 py-1.5 text-center text-xs">@if($s === 'own')<span class="text-green-700 font-semibold">Yes</span>@elseif($s)<span class="text-indigo-700">Inherited</span>@else<span class="text-gray-400">No</span>@endif</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                @endforeach
            @endforeach
        </table>
    </div>
</div>
@endsection
