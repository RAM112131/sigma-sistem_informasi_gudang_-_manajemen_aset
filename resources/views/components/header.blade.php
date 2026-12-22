@php
    $currentUser = Auth::user();
    $roleName = $currentUser?->roles?->first()?->name ?? 'Tanpa peran';
    $isSuperAdmin = $currentUser?->hasAnyRole(['Super Admin', 'super_admin']) ?? false;
    $shortcuts = collect($visibleMenus ?? [])->take(3);
    $hasBottomNav = !View::hasSection('hide_bottom_nav') && !empty($visibleMenus);
    $hasBackUrl = View::hasSection('back_url');
@endphp

<header class="app-header">
    <div class="header-left">
        @if ($hasBackUrl)
            <a href="@yield('back_url')" class="header-back-btn" aria-label="Kembali">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                    stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="m15 18-6-6 6-6" />
                </svg>
            </a>
        @else
            <button type="button" class="mobile-toggle {{ $hasBottomNav ? 'is-hidden-with-bottom-nav' : '' }}"
                @click="sidebarOpen = !sidebarOpen" aria-label="Toggle navigasi sidebar" aria-controls="app-navigation"
                :aria-expanded="sidebarOpen.toString()">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                    stroke-width="2" class="icon-inline">
                    <line x1="3" y1="12" x2="21" y2="12" />
                    <line x1="3" y1="6" x2="21" y2="6" />
                    <line x1="3" y1="18" x2="21" y2="18" />
                </svg>
            </button>
        @endif

        @if (!empty($activeUnitLabel))
            <div class="sigma-unit-pill">
                <span class="sigma-unit-dot" aria-hidden="true"></span>
                <span>Unit: {{ $activeUnitLabel }}</span>
            </div>
        @endif

        <span class="header-mobile-title">@yield('mobile_title', config('app.name', 'SIGMA'))</span>
    </div>

    <div class="header-right">
        @if ($isSuperAdmin && !$hasBackUrl && !empty($visibleMenus))
            <button type="button" class="header-menu-btn" x-data
                @click="$dispatch('open-sheet', 'mobile-menu-launcher')" aria-label="Buka semua menu modul"
                aria-haspopup="dialog" aria-controls="mobile-menu-launcher-sheet-title">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                    stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect x="4" y="4" width="6.5" height="6.5" rx="1.5" />
                    <rect x="13.5" y="4" width="6.5" height="6.5" rx="1.5" />
                    <rect x="4" y="13.5" width="6.5" height="6.5" rx="1.5" />
                    <rect x="13.5" y="13.5" width="6.5" height="6.5" rx="1.5" />
                </svg>
            </button>
        @endif

        <div class="sigma-header-popover-wrap header-desktop-only" x-data="{ notifOpen: false }">
            <button type="button" class="header-action-btn" @click="notifOpen = !notifOpen"
                @click.away="notifOpen = false" aria-label="Akses cepat modul" :aria-expanded="notifOpen.toString()">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                    stroke-width="2" class="icon-inline">
                    <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9" />
                    <path d="M13.73 21a2 2 0 0 1-3.46 0" />
                </svg>
                <span class="notification-dot"></span>
            </button>

            <div x-show="notifOpen" x-cloak x-transition class="sigma-header-popover">
                <div class="sigma-header-popover-head">
                    <p class="sigma-header-popover-eyebrow">Akses Cepat {{ $roleName }}</p>
                    @if (!empty($activeUnitLabel))
                        <p class="sigma-header-popover-unit">{{ $activeUnitLabel }}</p>
                    @endif
                </div>
                <div class="sigma-header-popover-list">
                    @forelse ($shortcuts as $item)
                        <a href="{{ route($item['route']) }}" @click="notifOpen = false"
                            class="sigma-header-popover-link">
                            <span>{{ $item['label'] }}</span>
                            <span aria-hidden="true">&rarr;</span>
                        </a>
                    @empty
                        <p class="sigma-meta-line px-3 py-2">Belum ada modul aktif.</p>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="user-menu-wrapper" x-data="{ userOpen: false }">
            <button type="button" class="user-menu-btn" @click="userOpen = !userOpen" @click.away="userOpen = false">
                <div class="user-avatar">
                    {{ strtoupper(substr($currentUser?->name ?? 'User', 0, 2)) }}
                </div>
                <div class="user-info">
                    <span class="user-name">{{ $currentUser?->name ?? 'Pengguna' }}</span>
                    <span class="user-role">{{ $roleName }}</span>
                </div>
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                    stroke-width="2" class="icon-inline">
                    <polyline points="6 9 12 15 18 9" />
                </svg>
            </button>

            <div class="user-dropdown" x-show="userOpen" x-cloak x-transition>
                <div class="user-dropdown-header">
                    <div class="user-dropdown-name">{{ $currentUser?->name ?? 'Pengguna' }}</div>
                    @if (!empty($activeUnitLabel))
                        <div class="sigma-dropdown-unit">{{ $activeUnitLabel }}</div>
                    @endif
                </div>

                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="user-dropdown-item danger">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="2" class="icon-inline">
                            <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4" />
                            <polyline points="16 17 21 12 16 7" />
                            <line x1="21" y1="12" x2="9" y2="12" />
                        </svg>
                        Keluar Sistem
                    </button>
                </form>
            </div>
        </div>
    </div>
</header>
