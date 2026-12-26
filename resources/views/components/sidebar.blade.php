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
            if (! ($menu['available'] ?? true) || ! is_string($menu['route'] ?? null)) {
                return false;
            }

            if (! request()->routeIs($menu['route']) && ! request()->routeIs($menu['route'] . '.*')) {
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
        $activeGroup =
            $menusByGroup->keys()->first(function ($group) use ($menusByGroup, $menuIsActive): bool {
                return $menusByGroup[$group]->contains(
                    $menuIsActive,
                );
            }) ?? $menusByGroup->keys()->first();
    @endphp

    <nav class="sidebar-nav" x-data="{ openGroup: @js($activeGroup) }">
        @foreach ($menusByGroup as $group => $menus)
            <div class="nav-group" :class="{ 'is-open': openGroup === @js($group) }">
                <button type="button" class="nav-group-title nav-group-toggle"
                    @click="openGroup = openGroup === @js($group) ? '' : @js($group)"
                    :aria-expanded="(openGroup === @js($group)).toString()">
                    <span>{{ $menus->first()['group_label'] }}</span>
                    <svg class="nav-group-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="m6 9 6 6 6-6" />
                    </svg>
                </button>

                <div class="nav-group-items">
                    @foreach ($menus as $menu)
                        @canany($menu['permissions'] ?? [$menu['permission']])
                            @php
                                $icon = $menu['icon'];
                                $isActiveMenu = $menuIsActive($menu);
                                $isAvailable = $menu['available'] ?? true;
                            @endphp
                            @if ($isAvailable)
                                <a href="{{ route($menu['route'], $menu['parameters'] ?? []) }}"
                                    @click="sidebarOpen = false" class="nav-item {{ $isActiveMenu ? 'active' : '' }}"
                                    @if ($isActiveMenu) aria-current="page" @endif>
                            @else
                                <span class="nav-item nav-item-unavailable" aria-disabled="true">
                            @endif
                                <svg style="width: 18px; height: 18px;" width="18" height="18" viewBox="0 0 24 24"
                                    fill="none" stroke="currentColor" stroke-width="2" class="icon-inline"
                                    aria-hidden="true">
                                    @switch ($icon)
                                        @case('dashboard')
                                            <path d="M4 13h6V4H4v9Zm10 7h6v-9h-6v9ZM4 20h6v-3H4v3Zm10-12h6V4h-6v4Z" />
                                        @break

                                        @case('users')
                                            <path
                                                d="M16 20v-1.5a3.5 3.5 0 0 0-3.5-3.5h-5A3.5 3.5 0 0 0 4 18.5V20M10 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7Zm6-6a3 3 0 0 1 0 5.8M17 15h1a3 3 0 0 1 3 3v2" />
                                        @break

                                        @case('shield')
                                            <path d="M12 3 20 6v5c0 5-3.4 8.4-8 10-4.6-1.6-8-5-8-10V6l8-3Z" />
                                            <path d="m9 12 2 2 4-4" />
                                        @break

                                        @case('warehouse')
                                            <path d="m3 10 9-6 9 6v10H3V10Z" />
                                            <path d="M7 20v-6h10v6M7 10h.01M12 10h.01M17 10h.01" />
                                        @break

                                        @case('history')
                                            <path d="M3 12a9 9 0 1 0 3-6.7M3 4v5h5M12 7v5l3 2" />
                                        @break

                                        @case('database')
                                            <ellipse cx="12" cy="5" rx="8" ry="3" />
                                            <path d="M4 5v14c0 1.7 3.6 3 8 3s8-1.3 8-3V5M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3" />
                                        @break

                                        @case('box')
                                            <path d="m4 7 8-4 8 4-8 4-8-4Zm0 0v10l8 4 8-4V7M12 11v10" />
                                        @break

                                        @case('tag')
                                            <path d="M4 5v6l9 9 7-7-9-9H4Z" />
                                            <circle cx="8" cy="8" r="1" />
                                        @break

                                        @case('ruler')
                                            <path d="m5 19 14-14 2 2L7 21H5v-2Z" />
                                            <path d="m9 15 2 2M12 12l2 2M15 9l2 2" />
                                        @break

                                        @case('upload')
                                            <path d="M12 16V4m0 0L7 9m5-5 5 5M5 14v5h14v-5" />
                                        @break

                                        @case('layers')
                                            <path d="m12 3 9 5-9 5-9-5 9-5Zm-9 9 9 5 9-5m-18 4 9 5 9-5" />
                                        @break

                                        @case('receipt')
                                            <path d="M6 3h12v18l-3-2-3 2-3-2-3 2V3Z" />
                                            <path d="M9 8h6M9 12h6M9 16h3" />
                                        @break

                                        @case('truck')
                                            <path d="M3 6h11v11H3V6Zm11 4h4l3 3v4h-7v-7Z" />
                                            <circle cx="7" cy="19" r="2" />
                                            <circle cx="18" cy="19" r="2" />
                                        @break

                                        @case('chart')
                                            <path d="M4 19V5M4 19h17M7 15l3-4 3 2 5-6" />
                                        @break

                                        @case('clipboard')
                                            <path d="M8 4h8v3H8V4ZM6 6H4v15h16V6h-2M8 12h8M8 16h5" />
                                        @break

                                        @case('clipboard-check')
                                            <path d="M8 4h8v3H8V4ZM6 6H4v15h16V6h-2M8 14l2 2 5-5" />
                                        @break

                                        @case('arrows')
                                            <path d="M7 7h12l-3-3m3 3-3 3M17 17H5l3 3m-3-3 3-3" />
                                        @break

                                        @case('checklist')
                                            <path d="M5 5h2M5 12h2M5 19h2M11 5h8M11 12h8M11 19h8" />
                                            <path d="m5 5 .5.5L7 4M5 12l.5.5L7 11M5 19l.5.5L7 18" />
                                        @break

                                        @default
                                            <circle cx="12" cy="12" r="3" />
                                    @endswitch
                                </svg>
                                <span>{{ $menu['label'] }}</span>
                                @if (! $isAvailable)
                                    <span class="nav-item-status">{{ $menu['status_label'] ?? 'Rancangan' }}</span>
                                @endif
                            @if ($isAvailable)
                                </a>
                            @else
                                </span>
                            @endif
                        @endcanany
                    @endforeach
                </div>
            </div>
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
