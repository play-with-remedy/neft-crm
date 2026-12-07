@props(['user' => null, 'fallback' => 'Не назначен'])

@php
    $color = $user?->getNameColor();
@endphp

<span
    @class(['crm-user-name', 'crm-user-name-colored' => $color !== null])
    @if ($color)
        style="--user-name-color: {{ $color }}"
    @endif
>{{ $user?->name ?? $fallback }}</span>
