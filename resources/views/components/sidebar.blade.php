<aside id="app-navigation" class="app-sidebar" :class="{ 'show': sidebarOpen }" x-cloak>
    {{-- Sidebar Header --}}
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
        $u = Auth::user();
        $isSuperAdmin =
            $u && method_exists($u, 'hasRole') && ($u->hasRole('Super Admin') || $u->hasRole('super_admin'));
        $userGudangs =
            $u && !$isSuperAdmin
                ? ($u->relationLoaded('gudang')
                    ? $u->gudang->sortBy('nama')
                    : $u->gudang()->orderBy('nama')->get())
                : collect();

        if ($u && !$u->relationLoaded('gudang') && $userGudangs->isNotEmpty()) {
            $u->setRelation('gudang', $userGudangs);
        }

        $selectedGudangId = request()->query('gudang_id', session('active_gudang_id'));

        if ($selectedGudangId && $userGudangs->contains('id', (int) $selectedGudangId)) {
            session(['active_gudang_id' => (int) $selectedGudangId]);
        }

        $activeGudang =
            $userGudangs->firstWhere('id', (int) ($selectedGudangId ?? $userGudangs->first()?->id)) ??
            $userGudangs->first();
        $isStoreGudang = $activeGudang && in_array($activeGudang->jenis, ['holding', 'global_master', 'gudang_store']);

        $isAdminStore =
            $u &&
            method_exists($u, 'hasRole') &&
            ($u->hasRole('Admin Gudang Store') || $u->hasRole('admin_gudang_store'));
        $isAdminGU =
            $u &&
            method_exists($u, 'hasRole') &&
            ($u->hasRole('Admin Gudang Umum') || $u->hasRole('admin_gudang_umum'));
        $isRecordingGU =
            $u &&
            method_exists($u, 'hasRole') &&
            ($u->hasRole('Recording Gudang Umum') || $u->hasRole('recording_gudang_umum'));

        $dashboardUrl = route('pending-access');
        $dashboardLabel = 'Akses Belum Dikonfigurasi';
        if ($isSuperAdmin) {
            $dashboardUrl = route('admin.dashboard');
            $dashboardLabel = 'Dashboard';
        } elseif ($isAdminStore) {
            $dashboardUrl = route('store.dashboard');
            $dashboardLabel = 'Dashboard Store';
        } elseif ($isRecordingGU) {
            $dashboardUrl = route('unit-bisnis.recording-gu.dashboard');
            $dashboardLabel = 'Dashboard Tugas Harian';
        } elseif ($isAdminGU) {
            $dashboardUrl = route('unit-bisnis.admin-gu.dashboard');
            $dashboardLabel = 'Dashboard Admin GU';
        }

        // -----------------------------------------------------------------------
        // Permission helpers: mendukung KEDUA skema naming
        //   DB baru: resource.action (penerimaan.create, barang.read …)
        //   Lama   : resource.verb  (penerimaan.input,  barang.view …)
        // -----------------------------------------------------------------------
        $canUserRead = $isSuperAdmin || $u?->can('user.read') || $u?->can('user.manage');
        $canRoleRead = $isSuperAdmin || $u?->can('role.read') || $u?->can('role.manage');
        $canGudangRead = $isSuperAdmin || $u?->can('gudang.read') || $u?->can('gudang.manage');
        $canAuditRead = $isSuperAdmin || $u?->can('audit.read') || $u?->can('audit.view');
        $canBarangRead =
            $isSuperAdmin || $u?->can('barang.read') || $u?->can('barang.view') || $u?->can('barang.manage');
        $canKategoriRead = $isSuperAdmin || $u?->can('kategori.read') || $u?->can('kategori.manage');
        $canSatuanRead = $isSuperAdmin || $u?->can('satuan.read') || $u?->can('satuan.manage');
        $canAreaRead = $isSuperAdmin || $u?->can('area.read') || $u?->can('area.manage');
        $canStoreStok =
            $isSuperAdmin || $u?->can('store_stok.read') || $u?->can('store.read') || $u?->can('store.view');
        $canStorePenerima =
            $isSuperAdmin ||
            $u?->can('store_penerimaan.read') ||
            $u?->can('store_penerimaan.create') ||
            $u?->can('store.create') ||
            $u?->can('store.penerimaan');
        $canStoreDistrib =
            $isSuperAdmin ||
            $u?->can('store_pengeluaran.read') ||
            $u?->can('store_pengeluaran.create') ||
            $u?->can('store.distribusi');
        $canStoreLaporan =
            $isSuperAdmin ||
            $u?->can('store_laporan.read') ||
            (($isStoreGudang || $isAdminStore) && ($u?->can('laporan.read') || $u?->can('laporan.view')));
        $canLaporanRead = $isSuperAdmin || $u?->can('laporan.read') || $u?->can('laporan.view');
        $canPemindahan =
            $isSuperAdmin ||
            $u?->can('pemindahan.read') ||
            $u?->can('pemindahan.create') ||
            $u?->can('pemindahan.update') ||
            $u?->can('pemindahan.terima');
        $canPermintaan = $isSuperAdmin || $u?->can('permintaan_barang.read') || $u?->can('permintaan_barang.create');
        $canOpnameInput =
            $isSuperAdmin ||
            $u?->can('stok_opname.read') ||
            $u?->can('stok_opname.create') ||
            $u?->can('stok_opname.input');
        $canOpnameFinal = $isSuperAdmin || $u?->can('stok_opname.finalisasi') || $u?->can('stok_opname.update');
        $canPenerimaan =
            $isSuperAdmin ||
            $u?->can('penerimaan.read') ||
            $u?->can('penerimaan.create') ||
            $u?->can('penerimaan.input');
        $canPengeluaran =
            $isSuperAdmin ||
            $u?->can('pengeluaran.read') ||
            $u?->can('pengeluaran.create') ||
            $u?->can('pengeluaran.input');
        $canRetur = $isSuperAdmin || $u?->can('retur.read') || $u?->can('retur.create') || $u?->can('retur.input');
        $canLabel = $isSuperAdmin || $u?->can('label.read') || $u?->can('label.create') || $u?->can('label.cetak');
        $canStokUnit =
            $isSuperAdmin ||
            $u?->can('stokunitbisnis.read') ||
            $u?->can('stokunitbisnis.view') ||
            $u?->can('barang.read') ||
            $u?->can('barang.view');
        $canPurchaseOrder = $isSuperAdmin || $u?->can('purchase_order.read') || $u?->can('purchase_order.create');
        $canMonitoring = $isSuperAdmin || $u?->can('monitoring.read');
        $canSupplier = $isSuperAdmin || $u?->can('supplier.read') || $u?->can('supplier.create') || $u?->can('supplier.manage');
        $canKwh = $isSuperAdmin || $u?->can('kwh.read') || $u?->can('kwh.create');
    @endphp

    {{-- Sidebar Nav Scroll Area --}}
    <nav class="sidebar-nav" @click="sidebarOpen = false">

        {{-- Group 1: Dashboard Utama --}}
        <div class="nav-group">
            <div class="nav-group-title">Utama</div>
            <a href="{{ $dashboardUrl }}"
                class="nav-item {{ (request()->routeIs('unit-bisnis.admin-gu.dashboard') || request()->routeIs('unit-bisnis.recording-gu.dashboard') || request()->routeIs('store.dashboard') || request()->routeIs('admin.dashboard')) && !request()->query('panel') ? 'active' : '' }}">
                <svg style="width: 18px; height: 18px;" width="18" height="18" viewBox="0 0 24 24" fill="none"
                    stroke="currentColor" stroke-width="2" class="icon-inline">
                    <rect x="3" y="3" width="7" height="7" />
                    <rect x="14" y="3" width="7" height="7" />
                    <rect x="14" y="14" width="7" height="7" />
                    <rect x="3" y="14" width="7" height="7" />
                </svg>
                <span>{{ $dashboardLabel }}</span>
            </a>
        </div>

        @if ($isSuperAdmin || $canUserRead || $canRoleRead || $canGudangRead || $canAuditRead)
            {{-- Group 2: Super Admin / Master Pengguna & Sistem --}}
            <div class="nav-group">
                <div class="nav-group-title">Sistem &amp; Pengguna</div>

                @if ($canUserRead)
                    <a href="{{ route('admin.users.index') }}"
                        class="nav-item {{ request()->routeIs('admin.users.*') ? 'active' : '' }}">
                        <svg style="width: 18px; height: 18px;" width="18" height="18" viewBox="0 0 24 24"
                            fill="none" stroke="currentColor" stroke-width="2" class="icon-inline">
                            <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2" />
                            <circle cx="9" cy="7" r="4" />
                            <path d="M23 21v-2a4 4 0 0 0-3-3.87" />
                            <path d="M16 3.13a4 4 0 0 1 0 7.75" />
                        </svg>
                        <span>Kelola User</span>
                    </a>
                @endif

                @if ($canRoleRead)
                    <a href="{{ route('admin.roles.index') }}"
                        class="nav-item {{ request()->routeIs('admin.roles.*') ? 'active' : '' }}">
                        <svg style="width: 18px; height: 18px;" width="18" height="18" viewBox="0 0 24 24"
                            fill="none" stroke="currentColor" stroke-width="2" class="icon-inline">
                            <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z" />
                        </svg>
                        <span>Role &amp; Permission Matrix</span>
                    </a>
                @endif

                @if ($canGudangRead)
                    <a href="{{ route('admin.gudang.index') }}"
                        class="nav-item {{ request()->routeIs('admin.gudang.*') ? 'active' : '' }}">
                        <svg style="width: 18px; height: 18px;" width="18" height="18" viewBox="0 0 24 24"
                            fill="none" stroke="currentColor" stroke-width="2" class="icon-inline">
                            <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z" />
                            <polyline points="9 22 9 12 15 12 15 22" />
                        </svg>
                        <span>Master Lokasi Gudang</span>
                    </a>
                @endif

                @if ($canAuditRead)
                    <a href="{{ route('admin.activity-log.index') }}"
                        class="nav-item {{ request()->routeIs('admin.activity-log.*') ? 'active' : '' }}">
                        <svg style="width: 18px; height: 18px;" width="18" height="18" viewBox="0 0 24 24"
                            fill="none" stroke="currentColor" stroke-width="2" class="icon-inline">
                            <polyline points="12 8 12 12 14 14" />
                            <circle cx="12" cy="12" r="10" />
                        </svg>
                        <span>Log Audit Aktivitas</span>
                    </a>
                @endif
            </div>
        @endif

        {{-- Group 3: Master Data & Katalog --}}
        @if ($canBarangRead || $canKategoriRead || $canSatuanRead || $canAreaRead)
            <div class="nav-group">
                <div class="nav-group-title">Master Data &amp; Katalog</div>

                <a href="{{ route('master.barang.index') }}"
                    class="nav-item {{ request()->routeIs('master.barang.*') ? 'active' : '' }}">
                    <svg style="width: 18px; height: 18px;" width="18" height="18" viewBox="0 0 24 24"
                        fill="none" stroke="currentColor" stroke-width="2" class="icon-inline">
                        <ellipse cx="12" cy="5" rx="9" ry="3" />
                        <path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3" />
                        <path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5" />
                    </svg>
                    <span>Master Barang</span>
                </a>

            </div>
        @endif

        {{-- Group 4: Operasional Gudang Store --}}
        @if ($canStoreStok || $canStorePenerima || $canStoreDistrib || $canStoreLaporan)
            <div class="nav-group">
                <div class="nav-group-title">Operasional Store</div>

                @if ($canStoreStok)
                    <a href="{{ route('store.stok.index') }}"
                        class="nav-item {{ request()->routeIs('store.stok.*') ? 'active' : '' }}">
                        <svg style="width: 18px; height: 18px;" width="18" height="18" viewBox="0 0 24 24"
                            fill="none" stroke="currentColor" stroke-width="2" class="icon-inline">
                            <ellipse cx="12" cy="5" rx="9" ry="3" />
                            <path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3" />
                            <path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5" />
                        </svg>
                        <span>Stok Gudang</span>
                    </a>
                @endif

                @if ($canStorePenerima)
                    <a href="{{ route('store.penerimaan.index') }}"
                        class="nav-item {{ request()->routeIs('store.penerimaan.*') ? 'active' : '' }}">
                        <svg style="width: 18px; height: 18px;" width="18" height="18" viewBox="0 0 24 24"
                            fill="none" stroke="currentColor" stroke-width="2" class="icon-inline">
                            <line x1="12" y1="5" x2="12" y2="19" />
                            <line x1="5" y1="12" x2="19" y2="12" />
                        </svg>
                        <span>Penerimaan Barang</span>
                    </a>
                @endif

                @if ($canStoreDistrib)
                    <a href="{{ route('store.pengeluaran.index', ['tab' => 'permintaan']) }}"
                        class="nav-item {{ request()->routeIs('store.pengeluaran.*') || request()->routeIs('store.permintaan.*') ? 'active' : '' }}">
                        <svg style="width: 18px; height: 18px;" width="18" height="18" viewBox="0 0 24 24"
                            fill="none" stroke="currentColor" stroke-width="2" class="icon-inline">
                            <path d="M4 7h12a3 3 0 0 1 3 3v1" />
                            <path d="m16 8 3 3 3-3" />
                            <path d="M20 17H8a3 3 0 0 1-3-3v-1" />
                            <path d="m8 16-3-3-3 3" />
                        </svg>
                        <span>Distribusi Barang</span>
                    </a>
                @endif

                @if ($canStoreLaporan)
                    <a href="{{ route('store.laporan.index') }}"
                        class="nav-item {{ request()->routeIs('store.laporan.*') ? 'active' : '' }}">
                        <svg style="width: 18px; height: 18px;" width="18" height="18" viewBox="0 0 24 24"
                            fill="none" stroke="currentColor" stroke-width="2" class="icon-inline">
                            <polyline points="12 8 12 12 14 14" />
                            <circle cx="12" cy="12" r="10" />
                        </svg>
                        <span>Laporan</span>
                    </a>
                @endif
            </div>
        @endif

        @if ($isAdminGU || $isSuperAdmin)
            <div class="nav-group">
                <div class="nav-group-title">Purchase Order</div>
                @if ($canPurchaseOrder)
                    <a href="{{ route('unit-bisnis.admin-gu.po.supplier.create') }}" class="nav-item {{ request()->routeIs('unit-bisnis.admin-gu.po.supplier.*') ? 'active' : '' }}"><span>Buat PO Supplier</span></a>
                    <a href="{{ route('unit-bisnis.admin-gu.po.store.create') }}" class="nav-item {{ request()->routeIs('unit-bisnis.admin-gu.po.store.*') ? 'active' : '' }}"><span>Buat PO ke Store</span></a>
                    <a href="{{ route('unit-bisnis.admin-gu.po.index') }}" class="nav-item {{ request()->routeIs('unit-bisnis.admin-gu.po.index') || request()->routeIs('unit-bisnis.admin-gu.po.show') ? 'active' : '' }}"><span>Daftar PO</span></a>
                    <a href="{{ route('unit-bisnis.admin-gu.po.index', ['status' => 'menunggu_approval']) }}" class="nav-item"><span>PO Menunggu Approval</span></a>
                    <a href="{{ route('unit-bisnis.admin-gu.po.index', ['status' => 'disetujui']) }}" class="nav-item"><span>PO Disetujui</span></a>
                    <a href="{{ route('unit-bisnis.admin-gu.po.index', ['status' => 'ditolak']) }}" class="nav-item"><span>PO Ditolak</span></a>
                    <a href="{{ route('unit-bisnis.admin-gu.po.index', ['status' => 'semua']) }}" class="nav-item"><span>Riwayat PO</span></a>
                @endif
            </div>

            <div class="nav-group">
                <div class="nav-group-title">Monitoring Gudang</div>
                @if ($canMonitoring)
                    <a href="{{ route('unit-bisnis.admin-gu.monitoring.penerimaan') }}" class="nav-item {{ request()->routeIs('unit-bisnis.admin-gu.monitoring.penerimaan') ? 'active' : '' }}"><span>Monitoring Penerimaan Recording</span></a>
                    <a href="{{ route('unit-bisnis.admin-gu.monitoring.pengeluaran') }}" class="nav-item {{ request()->routeIs('unit-bisnis.admin-gu.monitoring.pengeluaran') ? 'active' : '' }}"><span>Monitoring Pengeluaran Recording</span></a>
                    <a href="{{ route('unit-bisnis.admin-gu.monitoring.pengiriman') }}" class="nav-item {{ request()->routeIs('unit-bisnis.admin-gu.monitoring.pengiriman') ? 'active' : '' }}"><span>Monitoring Pengiriman Store</span></a>
                    <a href="{{ route('unit-bisnis.stok.index') }}" class="nav-item {{ request()->routeIs('unit-bisnis.stok.*') ? 'active' : '' }}"><span>Monitoring Stok GU</span></a>
                    <a href="{{ route('unit-bisnis.admin-gu.monitoring.stok-minimum') }}" class="nav-item {{ request()->routeIs('unit-bisnis.admin-gu.monitoring.stok-minimum') ? 'active' : '' }}"><span>Monitoring Stok Minimum</span></a>
                @endif
            </div>

            <div class="nav-group">
                <div class="nav-group-title">Master Data</div>
                @if ($canBarangRead)<a href="{{ route('master.barang.index') }}" class="nav-item {{ request()->routeIs('master.barang.*') ? 'active' : '' }}"><span>Master Barang</span></a>@endif
                @if ($canKategoriRead)<a href="{{ route('master.barang.index', ['tab' => 'kategori']) }}" class="nav-item"><span>Kategori Barang</span></a>@endif
                @if ($canSatuanRead)<a href="{{ route('master.barang.index', ['tab' => 'satuan']) }}" class="nav-item"><span>Satuan Barang</span></a>@endif
                @if ($canSupplier)<a href="{{ route('master.supplier.index') }}" class="nav-item {{ request()->routeIs('master.supplier.*') ? 'active' : '' }}"><span>Master Supplier</span></a>@endif
                @if ($canAreaRead)<a href="{{ route('master.barang.index', ['tab' => 'area']) }}" class="nav-item"><span>Master Pemakai / Penerima</span></a>@endif
            </div>

            <div class="nav-group">
                <div class="nav-group-title">Rekapitulasi</div>
                @if ($canLaporanRead)<a href="{{ route('unit-bisnis.admin-gu.laporan.index', ['tab' => 'mutasi']) }}" class="nav-item {{ request()->routeIs('unit-bisnis.admin-gu.laporan.*') ? 'active' : '' }}"><span>Rekap Pengeluaran &amp; Pembelian</span></a><a href="{{ route('unit-bisnis.admin-gu.laporan.index', ['tab' => 'matriks']) }}" class="nav-item"><span>Rekap Pengeluaran per Divisi</span></a><a href="{{ route('unit-bisnis.admin-gu.laporan.index', ['tab' => 'selisih']) }}" class="nav-item"><span>Rekap Selisih Stok</span></a>@endif
            </div>

            <div class="nav-group">
                <div class="nav-group-title">Inventory</div>
                <a href="{{ route('unit-bisnis.stok.index') }}" class="nav-item"><span>Stok Gudang Umum</span></a>
                <a href="{{ route('unit-bisnis.stok.index', ['tab' => 'kartu_stok']) }}" class="nav-item"><span>Kartu Stok</span></a>
                <a href="{{ route('unit-bisnis.admin-gu.monitoring.penerimaan') }}" class="nav-item"><span>Riwayat Barang Masuk</span></a>
                <a href="{{ route('unit-bisnis.admin-gu.monitoring.pengeluaran') }}" class="nav-item"><span>Riwayat Barang Keluar</span></a>
                <a href="{{ route('unit-bisnis.admin-gu.stok-opname.index') }}" class="nav-item {{ request()->routeIs('unit-bisnis.admin-gu.stok-opname.*') ? 'active' : '' }}"><span>Stock Opname</span></a>
                <a href="{{ route('unit-bisnis.admin-gu.stok-opname.index') }}" class="nav-item"><span>Penyesuaian Stok</span></a>
            </div>

            <div class="nav-group">
                <div class="nav-group-title">Utilitas</div>
                @if ($canKwh)<a href="{{ route('unit-bisnis.admin-gu.kwh.index') }}" class="nav-item {{ request()->routeIs('unit-bisnis.admin-gu.kwh.index') ? 'active' : '' }}"><span>Pencatatan KWH</span></a><a href="{{ route('unit-bisnis.admin-gu.kwh.laporan') }}" class="nav-item {{ request()->routeIs('unit-bisnis.admin-gu.kwh.laporan') ? 'active' : '' }}"><span>Laporan KWH</span></a>@endif
            </div>

            <div class="nav-group">
                <div class="nav-group-title">Laporan</div>
                @if ($canLaporanRead)<a href="{{ route('unit-bisnis.admin-gu.laporan.index') }}" class="nav-item {{ request()->routeIs('unit-bisnis.admin-gu.laporan.*') ? 'active' : '' }}"><span>Laporan Harian</span></a><a href="{{ route('unit-bisnis.admin-gu.laporan.index', ['period' => now()->format('Y-m')]) }}" class="nav-item"><span>Laporan Mingguan</span></a><a href="{{ route('unit-bisnis.admin-gu.laporan.index') }}" class="nav-item"><span>Laporan Bulanan</span></a><a href="{{ route('unit-bisnis.admin-gu.laporan.export-excel') }}" class="nav-item"><span>Export Excel</span></a><a href="{{ route('unit-bisnis.admin-gu.laporan.export-pdf') }}" class="nav-item"><span>Cetak Laporan</span></a>@endif
            </div>

            <div class="nav-group">
                <div class="nav-group-title">Verifikasi</div>
                <a href="{{ route('unit-bisnis.admin-gu.rekonsiliasi-penerimaan.index') }}" class="nav-item"><span>Rekonsiliasi Penerimaan</span></a>
                <a href="{{ route('unit-bisnis.admin-gu.rekonsiliasi-pengeluaran.index') }}" class="nav-item"><span>Rekonsiliasi Pengeluaran</span></a>
            </div>
        @endif

    </nav>

    {{-- Sidebar Footer --}}
    <div class="sidebar-footer">
        <div class="user-profile-widget">
            <div class="user-avatar">
                {{ strtoupper(substr(Auth::user()->name ?? 'U', 0, 2)) }}
            </div>
            <div class="user-info">
                <span class="user-name">{{ Auth::user()->name ?? 'User' }}</span>
                <span class="user-role">
                    {{ Auth::user()->roles->first()->name ?? 'Pegawai' }}
                </span>
            </div>
        </div>
    </div>
</aside>
