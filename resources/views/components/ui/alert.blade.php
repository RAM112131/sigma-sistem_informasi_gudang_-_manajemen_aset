@props([
    'type' => 'info',
    'title' => null,
])

@php
    $toneClass = match ($type) {
        'success' => 'tone-success',
        'warning' => 'tone-warning',
        'danger' => 'tone-danger',
        default => 'tone-info',
    };
@endphp

<div {{ $attributes->merge(['class' => "sigma-alert {$toneClass}"]) }} role="alert">
    @if ($title)
        <p class="sigma-alert-title">{{ $title }}</p>
    @endif
    <div class="{{ $title ? 'sigma-alert-body' : '' }}">
        {{ $slot }}
    </div>
</div>
