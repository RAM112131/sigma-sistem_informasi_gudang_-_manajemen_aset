<aside id="app-navigation" class="app-sidebar" :class="{ 'show': sidebarOpen }" aria-label="Menu navigasi utama" x-cloak>

    <div class="sidebar-header">
        <a href="{{ route('welcome') }}" class="sidebar-brand">
            <svg style="width: 26px; height: 26px;" width="26" height="26" viewBox="0 0 32 32" aria-hidden="true"
                class="icon-inline">
                <polygon points="16,2 29,9 29,23 16,30 3,23 3,9" fill="#145C54" />
                <polygon points="16,2 29,9 16,16 3,9" fill="#C97A2B" />
            </svg>
            <div class="sidebar-brand-text">
                <span class="brand-title">SIGMA</span>
                <span class="brand-subtitle">Sistem Informasi Gudang &amp; Manajemen Aset</span>
            </div>
        </a>
        <button type="button" class="sidebar-close-btn" @click="sidebarOpen = false"
            aria-label="Tutup navigasi">&times;</button>
    </div>

    @php
        $menusByGroup = collect($visibleMenus)->groupBy('group');
        $menuIsActive = static function (array $menu): bool {
            if (!($menu['available'] ?? true) || !is_string($menu['route'] ?? null)) {
                return false;
            }

            if (!request()->routeIs($menu['route']) && !request()->routeIs($menu['route'] . '.*')) {
                return false;
            }

            foreach ($menu['active_parameters'] ?? [] as $key => $value) {
                if ((string) request()->query($key, '') !== (string) $value) {
                    return false;
                }
            }
            foreach ($menu['inactive_parameters'] ?? [] as $key => $value) {
                $inactiveValues = is_array($value) ? $value : [$value];
                if (in_array((string) request()->query($key, ''), array_map('strval', $inactiveValues), true)) {
                    return false;
                }
            }

            return true;
        };
    @endphp

    <nav class="sidebar-nav">
        @foreach ($menusByGroup as $group => $menus)
            @php
                $groupLabel = $menus->first()['group_label'];
                $groupHeadingId = 'sidebar-group-' . $loop->index;
            @endphp
            <section class="nav-group" aria-labelledby="{{ $groupHeadingId }}">
                <h2 id="{{ $groupHeadingId }}" class="nav-group-title">{{ $groupLabel }}</h2>

                <div class="nav-group-items">
                    @foreach ($menus as $menu)
                        @include('components.sidebar-menu-item', [
                            'menu' => $menu,
                            'menuIsActive' => $menuIsActive,
                        ])
                    @endforeach
                </div>
            </section>
        @endforeach
    </nav>


    <div class="sidebar-footer">
        <div class="user-profile-widget">
            <div class="user-avatar">
                {{ strtoupper(substr(Auth::user()->name ?? 'U', 0, 2)) }}
            </div>
            <div class="user-info">
                <span class="user-name">{{ Auth::user()->name ?? 'User' }}</span>
                <span class="user-role">
                    {{ Auth::user()->roles->first()->name ?? 'Pegawai' }}
                    @if (Auth::user()?->allowedRecordingKategoriPenggunaan() !== [])
                        · {{ implode(', ', array_map('ucfirst', Auth::user()->allowedRecordingKategoriPenggunaan())) }}
                    @endif
                </span>
            </div>
        </div>
    </div>
</aside>
