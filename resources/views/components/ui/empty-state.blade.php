@props([
    'title' => 'Belum ada data',
    'description' => null,
])

<div {{ $attributes->merge(['class' => 'sigma-empty']) }}>
    <div class="sigma-empty-icon">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
            class="icon-inline" aria-hidden="true">
            <path d="M4 7h16M4 12h16M4 17h10" />
        </svg>
    </div>
    <p class="sigma-empty-title">{{ $title }}</p>
    @if ($description)
        <p class="sigma-empty-desc">{{ $description }}</p>
    @endif
    @if ($slot->isNotEmpty())
        <div class="mt-3">
            {{ $slot }}
        </div>
    @endif
</div>
