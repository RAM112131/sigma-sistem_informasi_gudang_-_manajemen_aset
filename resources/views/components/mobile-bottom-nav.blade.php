@php
    $mobileMenus = collect($visibleMenus ?? [])->take(3);
@endphp

@if ($mobileMenus->isNotEmpty())
    <nav class="sigma-bottom-nav" aria-label="Navigasi cepat mobile">
        @foreach ($mobileMenus as $menu)
            @php
                $isActive = request()->routeIs($menu['route']) || request()->routeIs($menu['route'] . '.*');
            @endphp
            <a href="{{ route($menu['route']) }}" class="sigma-bottom-nav-item {{ $isActive ? 'is-active' : '' }}">
                <span class="sigma-bottom-nav-indicator" aria-hidden="true"></span>
                <span class="sigma-bottom-nav-label">{{ $menu['label'] }}</span>
            </a>
        @endforeach

        <button type="button" @click="sidebarOpen = true" class="sigma-bottom-nav-item">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                class="icon-inline" aria-hidden="true">
                <line x1="3" y1="12" x2="21" y2="12" />
                <line x1="3" y1="6" x2="21" y2="6" />
                <line x1="3" y1="18" x2="21" y2="18" />
            </svg>
            <span class="sigma-bottom-nav-label">Menu</span>
        </button>
    </nav>
@endif
