@php
    $currentUser = Auth::user();
    $isSuperAdmin = $currentUser?->hasAnyRole(['Super Admin', 'super_admin']) ?? false;
    $menusByGroup = collect($visibleMenus ?? [])->groupBy('group');
    $isOutsideAdmin = !request()->routeIs('admin.*');

    $shortGroupLabels = [
        'admin' => 'Admin',
        'master' => 'Master',
        'store' => 'Store',
        'admin_gu' => 'Admin GU',
        'recording_gu' => 'Recording',
    ];

    $launcherGroups = $menusByGroup
        ->map(static function ($menus, string $groupKey) use ($shortGroupLabels): array {
            $first = $menus->first();

            return [
                'key' => $groupKey,
                'label' => $first['group_label'] ?? $groupKey,
                'short_label' => $shortGroupLabels[$groupKey] ?? ($first['group_label'] ?? $groupKey),
                'items' => $menus
                    ->map(static function (array $menu): array {
                        return [
                            'key' => $menu['key'],
                            'label' => $menu['label'],
                            'route' => $menu['route'],
                            'url' => route($menu['route']),
                            'icon' => $menu['icon'] ?? 'dot',
                            'active' => request()->routeIs($menu['route']) || request()->routeIs($menu['route'] . '.*'),
                        ];
                    })
                    ->values()
                    ->all(),
            ];
        })
        ->values();
@endphp

@if ($isSuperAdmin && $launcherGroups->isNotEmpty())
    <x-ui.bottom-sheet name="mobile-menu-launcher" title="Semua Menu" maxWidth="640px">
        <div class="sigma-launcher" x-data="mobileMenuLauncher({ groups: @js($launcherGroups) })">
            @if ($isOutsideAdmin && Route::has('admin.dashboard'))
                <a href="{{ route('admin.dashboard') }}" class="sigma-launcher-back"
                    @click="$dispatch('close-sheet', 'mobile-menu-launcher')">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <path d="m15 18-6-6 6-6" />
                    </svg>
                    <span>Kembali ke Dashboard Super Admin</span>
                </a>
            @endif

            <div class="sigma-launcher-search">
                <svg class="sigma-launcher-search-icon" viewBox="0 0 24 24" aria-hidden="true">
                    <circle cx="11" cy="11" r="7" />
                    <path d="m20 20-3.5-3.5" />
                </svg>
                <input type="search" x-model="query" placeholder="Cari menu (mis. opname, role, stok)..."
                    aria-label="Cari menu modul" class="sigma-launcher-input">
                <button type="button" x-show="query.length > 0" x-cloak @click="query = ''"
                    class="sigma-launcher-clear" aria-label="Hapus pencarian">&times;</button>
            </div>

            <div class="sigma-launcher-chips" role="tablist" aria-label="Filter grup modul">
                <button type="button" role="tab" class="sigma-launcher-chip"
                    :class="{ 'is-active': activeGroup === 'all' }"
                    :aria-selected="(activeGroup === 'all').toString()"
                    @click="activeGroup = 'all'">
                    Semua
                </button>
                @foreach ($launcherGroups as $group)
                    <button type="button" role="tab" class="sigma-launcher-chip"
                        :class="{ 'is-active': activeGroup === @js($group['key']) }"
                        :aria-selected="(activeGroup === @js($group['key'])).toString()"
                        @click="activeGroup = @js($group['key'])">
                        {{ $group['short_label'] }}
                    </button>
                @endforeach
            </div>

            <div class="sigma-launcher-groups">
                @foreach ($launcherGroups as $group)
                    <section class="sigma-launcher-group"
                        x-show="groupHasMatches(@js($group['key']))"
                        x-cloak>
                        <h3 class="sigma-launcher-group-title">{{ $group['label'] }}</h3>
                        <div class="sigma-launcher-grid">
                            @foreach ($group['items'] as $item)
                                <a href="{{ $item['url'] }}"
                                    class="sigma-launcher-tile {{ $item['active'] ? 'is-active' : '' }}"
                                    @if ($item['active']) aria-current="page" @endif
                                    x-show="itemMatches(@js($group['key']), @js($item['label']), @js($group['label']))"
                                    @click="$dispatch('close-sheet', 'mobile-menu-launcher')">
                                    <span class="sigma-launcher-tile-icon" aria-hidden="true">
                                        <svg viewBox="0 0 24 24">
                                            @switch($item['icon'])
                                                @case('dashboard')
                                                    <path d="M4 13h6V4H4v9Zm10 7h6v-9h-6v9ZM4 20h6v-3H4v3Zm10-12h6V4h-6v4Z" />
                                                @break

                                                @case('users')
                                                    <path d="M16 20v-1.5a3.5 3.5 0 0 0-3.5-3.5h-5A3.5 3.5 0 0 0 4 18.5V20" />
                                                    <circle cx="10" cy="7.5" r="3.5" />
                                                @break

                                                @case('shield')
                                                    <path d="M12 3 20 6v5c0 5-3.4 8.4-8 10-4.6-1.6-8-5-8-10V6l8-3Z" />
                                                    <path d="m9 12 2 2 4-4" />
                                                @break

                                                @case('warehouse')
                                                    <path d="m3 10 9-6 9 6v10H3V10Z" />
                                                    <path d="M9 20v-6h6v6" />
                                                @break

                                                @case('history')
                                                    <path d="M3 12a9 9 0 1 0 3-6.7M3 4v5h5M12 7v5l3 2" />
                                                @break

                                                @case('box')
                                                    <path d="m4 7 8-4 8 4-8 4-8-4Zm0 0v10l8 4 8-4V7M12 11v10" />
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
                                                @break

                                                @default
                                                    <circle cx="12" cy="12" r="3" />
                                            @endswitch
                                        </svg>
                                    </span>
                                    <span class="sigma-launcher-tile-label">{{ $item['label'] }}</span>
                                </a>
                            @endforeach
                        </div>
                    </section>
                @endforeach

                <div class="sigma-launcher-empty" x-show="isEmpty()" x-cloak>
                    <p>Tidak ada menu yang cocok dengan "<span x-text="query"></span>".</p>
                    <button type="button" class="btn btn-outline btn-sm sigma-launcher-reset" @click="resetFilter()">
                        Reset pencarian
                    </button>
                </div>
            </div>
        </div>
    </x-ui.bottom-sheet>
@endif
