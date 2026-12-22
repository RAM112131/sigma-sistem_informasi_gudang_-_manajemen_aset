@php
    $menuMap = collect($visibleMenus ?? [])->keyBy('key');
    $currentUser = Auth::user();
    $isSuperAdmin = $currentUser?->hasAnyRole(['Super Admin', 'super_admin']) ?? false;

    if ($isSuperAdmin) {
        if (request()->routeIs('store.*')) {
            $preferred = [
                ['key' => 'store.dashboard', 'label' => 'Store', 'icon' => 'home'],
                ['key' => 'store.stok', 'label' => 'Stok', 'icon' => 'layers'],
                ['key' => 'store.penerimaan', 'label' => 'Terima', 'icon' => 'receipt'],
                ['key' => 'store.distribusi', 'label' => 'Keluar', 'icon' => 'truck'],
            ];
        } elseif (request()->routeIs('unit-bisnis.admin-gu.*')) {
            $preferred = [
                ['key' => 'unit.admin.dashboard', 'label' => 'Admin GU', 'icon' => 'home'],
                ['key' => 'unit.admin.stok', 'label' => 'Stok', 'icon' => 'layers'],
                ['key' => 'unit.admin.lembar_kerja', 'label' => 'Kerja', 'icon' => 'clipboard'],
                ['key' => 'unit.opname', 'label' => 'Opname', 'icon' => 'clipboard-check'],
            ];
        } elseif (request()->routeIs('unit-bisnis.recording-gu.*')) {
            $preferred = [
                ['key' => 'unit.recording.dashboard', 'label' => 'Rec GU', 'icon' => 'home'],
                ['key' => 'unit.recording.stok', 'label' => 'Stok', 'icon' => 'layers'],
                ['key' => 'unit.penerimaan', 'label' => 'Terima', 'icon' => 'receipt'],
                ['key' => 'unit.pengeluaran', 'label' => 'Keluar', 'icon' => 'truck'],
            ];
        } else {
            $preferred = [
                ['key' => 'admin.dashboard', 'label' => 'Beranda', 'icon' => 'home'],
                ['key' => 'admin.users', 'label' => 'Pengguna', 'icon' => 'users'],
                ['key' => 'admin.unit-bisnis', 'label' => 'Unit', 'icon' => 'warehouse'],
                ['key' => 'admin.roles', 'label' => 'Role', 'icon' => 'shield'],
            ];
        }
    } elseif ($menuMap->has('store.dashboard')) {
        $preferred = [
            ['key' => 'store.dashboard', 'label' => 'Beranda', 'icon' => 'home'],
            ['key' => 'store.stok', 'label' => 'Stok', 'icon' => 'layers'],
            ['key' => 'store.penerimaan', 'label' => 'Terima', 'icon' => 'receipt'],
        ];
    } elseif ($menuMap->has('unit.admin.dashboard')) {
        $preferred = [
            ['key' => 'unit.admin.dashboard', 'label' => 'Beranda', 'icon' => 'home'],
            ['key' => 'unit.admin.stok', 'label' => 'Stok', 'icon' => 'layers'],
            ['key' => 'unit.admin.lembar_kerja', 'label' => 'Kerja', 'icon' => 'clipboard'],
        ];
    } elseif ($menuMap->has('unit.recording.dashboard')) {
        $preferred = [
            ['key' => 'unit.recording.dashboard', 'label' => 'Beranda', 'icon' => 'home'],
            ['key' => 'unit.recording.stok', 'label' => 'Stok', 'icon' => 'layers'],
            ['key' => 'unit.pengeluaran', 'label' => 'Keluar', 'icon' => 'truck'],
        ];
    } else {
        $preferred = $menuMap
            ->take(3)
            ->map(
                static fn(array $item, string $key): array => [
                    'key' => $key,
                    'label' => \Illuminate\Support\Str::before($item['label'], ' '),
                    'icon' => $item['icon'] ?? 'home',
                ],
            )
            ->values()
            ->all();
    }

    $mobileSlots = collect($preferred)
        ->filter(static fn(array $slot): bool => $menuMap->has($slot['key']))
        ->map(static function (array $slot) use ($menuMap): array {
            $menu = $menuMap->get($slot['key']);

            return [
                'route' => $menu['route'],
                'label' => $slot['label'],
                'icon' => $slot['icon'],
            ];
        })
        ->values();

    $totalColumns = $mobileSlots->count() + 1;
    $anySlotActive = $mobileSlots->contains(
        static fn(array $slot): bool => request()->routeIs($slot['route']) || request()->routeIs($slot['route'] . '.*'),
    );
@endphp

@if ($mobileSlots->isNotEmpty())
    <nav class="sigma-bottom-nav" style="--bottom-nav-cols: {{ $totalColumns }};" aria-label="Navigasi cepat mobile">
        @foreach ($mobileSlots as $slot)
            @php
                $isActive = request()->routeIs($slot['route']) || request()->routeIs($slot['route'] . '.*');
            @endphp
            <a href="{{ route($slot['route']) }}" class="sigma-bottom-nav-item {{ $isActive ? 'is-active' : '' }}"
                @if ($isActive) aria-current="page" @endif>
                <span class="sigma-bottom-nav-indicator" aria-hidden="true"></span>
                <svg class="sigma-bottom-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                    stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    @switch($slot['icon'])
                        @case('home')
                            <path d="M3 10.5 12 3l9 7.5" />
                            <path d="M5 9.5V20a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V9.5" />
                        @break

                        @case('users')
                            <path d="M16 20v-1.5a3.5 3.5 0 0 0-3.5-3.5h-5A3.5 3.5 0 0 0 4 18.5V20" />
                            <circle cx="10" cy="7.5" r="3.5" />
                            <path d="M17 15h1a3 3 0 0 1 3 3v2" />
                        @break

                        @case('warehouse')
                            <path d="m3 10 9-6 9 6v10H3V10Z" />
                            <path d="M7 20v-6h10v6M7 10h.01M12 10h.01M17 10h.01" />
                        @break

                        @case('shield')
                            <path d="M12 3 20 6v5c0 5-3.4 8.4-8 10-4.6-1.6-8-5-8-10V6l8-3Z" />
                            <path d="m9 12 2 2 4-4" />
                        @break

                        @case('history')
                            <path d="M3 12a9 9 0 1 0 3-6.7M3 4v5h5M12 7v5l3 2" />
                        @break

                        @case('layers')
                            <path d="m12 3 9 5-9 5-9-5 9-5Zm-9 9 9 5 9-5m-18 4 9 5 9-5" />
                        @break

                        @case('receipt')
                            <path d="M6 3h12v18l-3-2-3 2-3-2-3 2V3Z" />
                            <path d="M9 8h6M9 12h6M9 16h3" />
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

                        @case('truck')
                            <path d="M3 6h11v11H3V6Zm11 4h4l3 3v4h-7v-7Z" />
                            <circle cx="7" cy="19" r="2" />
                            <circle cx="18" cy="19" r="2" />
                        @break

                        @default
                            <circle cx="12" cy="12" r="3" />
                    @endswitch
                </svg>
                <span class="sigma-bottom-nav-label">{{ $slot['label'] }}</span>
            </a>
        @endforeach

        @if ($isSuperAdmin)
            <button type="button" x-data @click="$dispatch('open-sheet', 'mobile-menu-launcher')"
                class="sigma-bottom-nav-item {{ !$anySlotActive ? 'is-active' : '' }}"
                aria-label="Buka semua menu modul" aria-haspopup="dialog"
                aria-controls="mobile-menu-launcher-sheet-title">
                <span class="sigma-bottom-nav-indicator" aria-hidden="true"></span>
                <svg class="sigma-bottom-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                    stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect x="4" y="4" width="6.5" height="6.5" rx="1.5" />
                    <rect x="13.5" y="4" width="6.5" height="6.5" rx="1.5" />
                    <rect x="4" y="13.5" width="6.5" height="6.5" rx="1.5" />
                    <rect x="13.5" y="13.5" width="6.5" height="6.5" rx="1.5" />
                </svg>
                <span class="sigma-bottom-nav-label">Menu</span>
            </button>
        @else
            <button type="button" @click="sidebarOpen = true" class="sigma-bottom-nav-item"
                aria-label="Buka semua menu navigasi" aria-controls="app-navigation"
                :aria-expanded="sidebarOpen.toString()">
                <span class="sigma-bottom-nav-indicator" aria-hidden="true"></span>
                <svg class="sigma-bottom-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                    stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <line x1="3" y1="6" x2="21" y2="6" />
                    <line x1="3" y1="12" x2="21" y2="12" />
                    <line x1="3" y1="18" x2="21" y2="18" />
                </svg>
                <span class="sigma-bottom-nav-label">Menu</span>
            </button>
        @endif
    </nav>
@endif
