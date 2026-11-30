@php
    $menusByGroup = collect($visibleMenus)->groupBy('group');
    $groupLabels = [
        'system' => 'Sistem & Pengguna',
        'master' => 'Master Data & Katalog',
        'store' => 'Operasional Store',
        'unit' => 'Operasional Unit Bisnis',
    ];
@endphp

@if (
    $u instanceof \App\Models\User &&
        ($dashboard = app(\App\Support\Navigation\MenuRegistry::class)->firstDashboardFor($u)) !== null)
    <div class="nav-group">
        <div class="nav-group-title">Utama</div>
        <a href="{{ route($dashboard) }}"
            class="nav-item {{ request()->routeIs($dashboard) || request()->routeIs($dashboard . '.*') ? 'active' : '' }}">
            <span>Dashboard</span>
        </a>
    </div>
@endif

@foreach ($menusByGroup as $group => $menus)
    <div class="nav-group">
        <div class="nav-group-title">{{ $groupLabels[$group] ?? 'Menu' }}</div>
        @foreach ($menus as $menu)
            <a href="{{ route($menu['route']) }}"
                class="nav-item {{ request()->routeIs($menu['route']) || request()->routeIs($menu['route'] . '.*') ? 'active' : '' }}">
                <svg style="width: 18px; height: 18px;" width="18" height="18" viewBox="0 0 24 24" fill="none"
                    stroke="currentColor" stroke-width="2" class="icon-inline" aria-hidden="true">
                    <circle cx="12" cy="12" r="9" />
                    <path d="M8 12h8M12 8v8" />
                </svg>
                <span>{{ $menu['label'] }}</span>
            </a>
        @endforeach
    </div>
@endforeach
