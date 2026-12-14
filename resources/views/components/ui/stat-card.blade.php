@props(['label', 'value', 'hint' => null, 'tone' => 'primary', 'href' => null])

@php
    $toneClass = match ($tone) {
        'warning' => 'tone-warning',
        'success' => 'tone-success',
        'danger' => 'tone-danger',
        'accent' => 'tone-accent',
        default => 'tone-primary',
    };
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => "sigma-stat-card {$toneClass}"]) }}>
        <p class="sigma-stat-label">{{ $label }}</p>
        <p class="sigma-stat-value tabular-nums">{{ $value }}</p>
        @if ($hint)
            <p class="sigma-stat-hint">{{ $hint }}</p>
        @endif
    </a>
@else
    <div {{ $attributes->merge(['class' => "sigma-stat-card {$toneClass}"]) }}>
        <p class="sigma-stat-label">{{ $label }}</p>
        <p class="sigma-stat-value tabular-nums">{{ $value }}</p>
        @if ($hint)
            <p class="sigma-stat-hint">{{ $hint }}</p>
        @endif
    </div>
@endif
