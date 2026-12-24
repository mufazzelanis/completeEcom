{{-- Who a visit really was — $v: App\Support\VisitorIntel::verdict() --}}
@php
    $style = match (true) {
        $v['type'] === 'human'   => 'bg-emerald-50 text-emerald-700',
        $v['kind'] === 'fake'    => 'bg-red-50 text-red-700',
        $v['type'] === 'cloud'   => 'bg-blue-50 text-blue-700',
        $v['type'] === 'unknown' => 'bg-gray-100 text-gray-600',
        default                  => 'bg-orange-50 text-orange-700',
    };
    $kind = $v['kind'] ? (\App\Support\VisitorIntel::KINDS[$v['kind']] ?? null) : null;
@endphp
<span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-semibold whitespace-nowrap {{ $style }}"
      title="{{ collect([$kind, $v['note']])->filter()->implode(' — ') }}">
    <span aria-hidden="true">{{ \App\Support\VisitorIntel::icon($v) }}</span>{{ $v['name'] }}
    @if($v['verified'] === true)<span title="Its IP really belongs to this company">✓</span>@endif
</span>
@if(!empty($showKind) && $kind && $v['type'] !== 'cloud')
    <span class="block text-[10px] text-gray-400 mt-0.5">{{ $kind }}</span>
@endif
@if(!empty($showNote) && $v['note'])
    <span class="block text-[10px] mt-0.5 {{ $v['kind'] === 'fake' ? 'text-red-600' : 'text-amber-600' }}">{{ $v['note'] }}</span>
@endif
