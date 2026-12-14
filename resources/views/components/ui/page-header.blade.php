@props(['title', 'subtitle' => null, 'backHref' => null, 'backLabel' => 'Kembali', 'badge' => null])

<header class="sigma-page-header">
    <div class="sigma-page-header-copy">
        @if ($backHref)
            <a href="{{ $backHref }}" class="sigma-page-back">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                    class="icon-inline" aria-hidden="true">
                    <path d="M19 12H5M12 19l-7-7 7-7" />
                </svg>
                <span>{{ $backLabel }}</span>
            </a>
        @endif
        <div class="sigma-page-title-row">
            <h1 class="sigma-page-title">{{ $title }}</h1>
            @if ($badge)
                <span class="sigma-page-badge">{{ $badge }}</span>
            @endif
        </div>
        @if ($subtitle)
            <p class="sigma-page-subtitle">{{ $subtitle }}</p>
        @endif
    </div>

    @if (isset($actions) && $actions->isNotEmpty())
        <div class="sigma-page-actions">
            {{ $actions }}
        </div>
    @endif
</header>
