@canany($menu['permissions'] ?? [$menu['permission']])
    @php
        $iconOverrides = [
            'store.dashboard' => 'shop',
            'unit.admin.dashboard' => 'gauge',
            'unit.recording.dashboard' => 'activity',
            'master.barang' => 'database',
            'store.laporan' => 'file-chart',
            'unit.admin.rekap.minimum' => 'lightbulb',
            'unit.admin.transaksi.penerimaan' => 'package-check',
            'unit.admin.transaksi.pengeluaran' => 'send',
            'unit.admin.pengembalian' => 'return',
            'unit.admin.koreksi' => 'rotate',
            'unit.admin.bukti' => 'file-check',
            'unit.admin.rekap.persediaan' => 'stack-chart',
            'unit.admin.rekap.pengeluaran' => 'chart-bars',
            'unit.admin.rekap.area' => 'target',
            'unit.admin.rekap.pembelian' => 'building',
            'unit.admin.rekap.opname' => 'clipboard-list',
            'unit.admin.rekap.kwh' => 'bolt',
            'unit.admin.persetujuan' => 'check-circle',
            'unit.admin.periode' => 'calendar',
            'admin.print-export-settings' => 'sliders',
            'unit.recording.transaksi' => 'timeline',
            'unit.recording.stok' => 'package-search',
            'unit.recording.bukti' => 'camera',
            'unit.recording.opname' => 'scan',
            'unit.recording.pengembalian' => 'reply',
            'unit.recording.produksi' => 'factory',
            'unit.recording.area' => 'map-pin',
            'unit.recording.supplier' => 'tag',
        ];
        $icon = $iconOverrides[$menu['key']] ?? $menu['icon'];
        $isActiveMenu = $menuIsActive($menu);
        $isAvailable = $menu['available'] ?? true;
    @endphp
    @if ($isAvailable)
        <a href="{{ route($menu['route'], $menu['parameters'] ?? []) }}" @click="sidebarOpen = false"
            class="nav-item {{ $isActiveMenu ? 'active' : '' }}"
            @if ($isActiveMenu) aria-current="page" @endif>
        @else
            <span class="nav-item nav-item-unavailable" aria-disabled="true">
    @endif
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

            @case('package-check')
                <path d="m4 7 8-4 8 4-8 4-8-4Zm0 0v10l8 4 8-4V7M12 11v10" />
                <path d="m8.5 15 2 2 5-5" />
            @break

            @case('return')
                <path d="m9 14-5-5 5-5" />
                <path d="M4 9h9a7 7 0 1 1-6.2 10.2" />
            @break

            @case('rotate')
                <path d="M20 7v5h-5M4 17v-5h5" />
                <path d="M5.6 9A7 7 0 0 1 18.8 7L20 12M4 12l1.2 5a7 7 0 0 0 13.2-2" />
            @break

            @case('file-check')
                <path d="M6 3h8l4 4v14H6V3Zm8 0v5h5M9 14l2 2 4-4" />
            @break

            @case('chart-bars')
                <path d="M4 20h16M7 17V9m5 8V4m5 13v-5" />
                <path d="M5 7h4M10 2h4M15 10h4" />
            @break

            @case('building')
                <path d="M4 21V8l8-4 8 4v13M8 21v-4h8v4" />
                <path d="M8 10h.01M12 10h.01M16 10h.01M8 13h.01M12 13h.01M16 13h.01" />
            @break

            @case('clipboard-list')
                <path d="M8 4h8v3H8V4ZM6 6H4v15h16V6h-2M9 12h6M9 16h6" />
            @break

            @case('bolt')
                <path d="m13 2-3 8h6l-5 12 1-9H7l6-11Z" />
            @break

            @case('check-circle')
                <circle cx="12" cy="12" r="9" />
                <path d="m8 12 2.5 2.5L16 9" />
            @break

            @case('calendar')
                <rect x="3" y="5" width="18" height="16" rx="2" />
                <path d="M16 3v4M8 3v4M3 10h18M8 14h.01M12 14h.01M16 14h.01M8 17h.01M12 17h.01" />
            @break

            @case('sliders')
                <path d="M4 21v-7m0-4V3M12 21v-9m0-4V3M20 21v-5m0-4V3" />
                <path d="M2 14h4M10 8h4M18 16h4" />
            @break

            @case('scan')
                <path d="M8 4H5a1 1 0 0 0-1 1v3M16 4h3a1 1 0 0 1 1 1v3M20 16v3a1 1 0 0 1-1 1h-3M8 20H5a1 1 0 0 1-1-1v-3" />
                <circle cx="12" cy="12" r="4" />
            @break

            @case('factory')
                <path d="M3 21V10l6 4v-4l6 4V7h4l2 14H3Z" />
                <path d="M15 7V3h4v4M7 18h.01M11 18h.01M15 18h.01" />
            @break

            @case('map-pin')
                <path d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0Z" />
                <circle cx="12" cy="10" r="2.5" />
            @break

            @case('shop')
                <path d="M4 9h16l1 12H3L4 9Z" />
                <path d="M8 9a4 4 0 0 1 8 0M9 13v2M15 13v2" />
            @break

            @case('gauge')
                <path d="M4.9 19a9 9 0 1 1 14.2 0" />
                <path d="m12 13 4-4" />
                <circle cx="12" cy="13" r="1" />
            @break

            @case('activity')
                <path d="M3 12h4l3-8 4 16 3-8h4" />
            @break

            @case('file-chart')
                <path d="M6 3h8l4 4v14H6V3Zm8 0v5h5M9 16v-3m3 3V9m3 7v-5" />
            @break

            @case('lightbulb')
                <path d="M9 18h6M10 21h4M8.5 14.5a6 6 0 1 1 7 0c-.8.6-1.5 1.6-1.5 2.5h-4c0-.9-.7-1.9-1.5-2.5Z" />
            @break

            @case('send')
                <path d="m21 3-7.5 18-3.2-7.3L3 10.5 21 3Z" />
                <path d="m10.3 13.7 5-5" />
            @break

            @case('stack-chart')
                <path d="m12 3 9 5-9 5-9-5 9-5Zm-9 9 9 5 9-5m-18 4 9 5 9-5" />
                <path d="M10 10v1m4-3v3m4-5v5" />
            @break

            @case('target')
                <circle cx="12" cy="12" r="9" />
                <circle cx="12" cy="12" r="5" />
                <circle cx="12" cy="12" r="1" />
            @break

            @case('package-search')
                <path d="m4 7 8-4 8 4-8 4-8-4Zm0 0v10l8 4 3-1.5M12 11v10" />
                <circle cx="17.5" cy="16.5" r="2.5" />
                <path d="m19.5 18.5 2 2" />
            @break

            @case('timeline')
                <path d="M5 5v14M5 7h5m-5 5h9m-9 5h12" />
                <circle cx="5" cy="5" r="1.5" />
                <circle cx="10" cy="7" r="1.5" />
                <circle cx="14" cy="12" r="1.5" />
                <circle cx="17" cy="17" r="1.5" />
            @break

            @case('camera')
                <path d="M4 8h4l2-3h4l2 3h4v12H4V8Z" />
                <circle cx="12" cy="14" r="3.5" />
            @break

            @case('reply')
                <path d="m9 14-5-5 5-5" />
                <path d="M4 9h9a7 7 0 1 1-6.2 10.2" />
                <path d="m15 17 3 3 3-3" />
            @break

            @default
                <circle cx="12" cy="12" r="3" />
        @endswitch
    </svg>
    <span>{{ $menu['label'] }}</span>
    @if (!$isAvailable)
        <span class="nav-item-status">{{ $menu['status_label'] ?? 'Rancangan' }}</span>
    @endif
    @if ($isAvailable)
        </a>
    @else
        </span>
    @endif
@endcanany
