@props([
    'title' => null,
    'subtitle' => null,
    'flush' => false,
])

<section {{ $attributes->merge(['class' => 'sigma-card']) }}>
    @if ($title || (isset($headerActions) && $headerActions->isNotEmpty()))
        <div class="sigma-card-header">
            <div>
                @if ($title)
                    <h2 class="sigma-card-title">{{ $title }}</h2>
                @endif
                @if ($subtitle)
                    <p class="sigma-card-subtitle">{{ $subtitle }}</p>
                @endif
            </div>
            @if (isset($headerActions) && $headerActions->isNotEmpty())
                <div class="sigma-card-header-actions">
                    {{ $headerActions }}
                </div>
            @endif
        </div>
    @endif

    <div class="{{ $flush ? '' : 'sigma-card-body' }}">
        {{ $slot }}
    </div>

    @if (isset($footer) && $footer->isNotEmpty())
        <div class="sigma-card-footer">
            {{ $footer }}
        </div>
    @endif
</section>
