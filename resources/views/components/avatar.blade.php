@props(['user' => null, 'name' => null])
{{-- A person's photo in a circle; their first letter shows while there is none, or it cannot be loaded.
     Size, colours and font come from the class. data-avatar: replaced at once after a new upload. --}}
@php
    $label = trim((string) ($name ?? $user?->name));
    $photo = $user?->photo_url;
@endphp
<span {{ $attributes->merge(['style' => 'position:relative;overflow:hidden;display:inline-flex;align-items:center;justify-content:center;border-radius:9999px;flex-shrink:0']) }} @if($user) data-avatar="{{ $user->getKey() }}" @endif aria-hidden="true">{{ mb_strtoupper(mb_substr($label, 0, 1)) ?: '?' }}@if($photo)<img src="{{ $photo }}" alt="" referrerpolicy="no-referrer" onerror="this.remove()" style="position:absolute;inset:0;width:100%;height:100%;max-width:none;object-fit:cover;background:#fff">@endif</span>
