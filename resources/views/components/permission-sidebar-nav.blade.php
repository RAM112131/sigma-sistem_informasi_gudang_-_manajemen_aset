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
    @foreach ($menus->reject(fn (array $menu): bool => str_ends_with($menu['key'], '.dashboard')) as $menu)
            @php
                $icon = match ($menu['key']) {
                    'admin.dashboard',
                    'store.dashboard',
                    'unit.admin.dashboard',
                    'unit.recording.dashboard'
                        => 'dashboard',
                    'admin.users' => 'users',
                    'admin.roles' => 'shield',
                    'admin.gudang' => 'warehouse',
                    'admin.audit' => 'history',
                    'master.barang', 'unit.stok' => 'box',
                    'master.kategori' => 'tag',
                    'master.satuan' => 'ruler',
                    'master.import' => 'upload',
                    'store.stok' => 'layers',
                    'store.penerimaan', 'unit.penerimaan' => 'receipt',
                    'store.distribusi', 'unit.pengeluaran' => 'truck',
                    'store.laporan', 'unit.laporan' => 'chart',
                    'unit.permintaan' => 'clipboard',
                    'unit.opname' => 'clipboard-check',
                    'unit.transfer' => 'arrows',
                    'unit.reconcile.receipt', 'unit.reconcile.issue' => 'checklist',
                    default => 'dot',
                };
            @endphp
            <a href="{{ route($menu['route']) }}"
                class="nav-item {{ request()->routeIs($menu['route']) || request()->routeIs($menu['route'] . '.*') ? 'active' : '' }}">
                <svg style="width: 18px; height: 18px;" width="18" height="18" viewBox="0 0 24 24" fill="none"
                    stroke="currentColor" stroke-width="2" class="icon-inline" aria-hidden="true">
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
            </a>
        @endforeach
    </div>
@endforeach
