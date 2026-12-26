<?php

declare(strict_types=1);

namespace App\Services\Shared;

use App\Models\User;
use App\Support\Authorization\PermissionAccess;

final class MenuService
{
    public function visibleFor(User $user): array
    {
        $user->loadMissing(['permissions', 'roles.permissions']);
        $isSuperAdmin = $user->hasAnyRole(['Super Admin', 'super_admin']);

        return collect($this->definitions())
            ->filter(static function (array $menu) use ($user, $isSuperAdmin): bool {
                if ($isSuperAdmin) {
                    return true;
                }

                return $menu['permissions'] !== []
                    && PermissionAccess::allows($user, $menu['permissions']);
            })
            ->map(static fn (array $menu): array => [
                'key' => $menu['key'],
                'label' => $menu['label'],
                'route' => $menu['route_name'],
                'available' => is_string($menu['route_name']),
                'status_label' => $menu['status_label'] ?? null,
                'permission' => $menu['navigation_permission'],
                'permissions' => $menu['permissions'],
                'group' => $menu['sidebar_group_key'] ?? $menu['group_key'],
                'group_label' => $menu['sidebar_group_label'] ?? $menu['group_label'],
                'icon' => $menu['icon'],
                'parameters' => $menu['route_parameters'] ?? [],
                'active_parameters' => $menu['active_parameters'] ?? [],
                'inactive_parameters' => $menu['inactive_parameters'] ?? [],
            ])
            ->values()
            ->all();
    }

    public function permissionNames(): array
    {
        return collect($this->definitions())
            ->flatMap(static fn (array $menu): array => $menu['permissions'])
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    public function moduleMetadata(): array
    {
        $metadata = [];

        foreach ($this->definitions() as $menu) {
            $metadata[$menu['module_key']] ??= [
                'label' => $menu['module_label'] ?? $menu['label'],
                'group_label' => $menu['group_label'],
            ];
        }

        return $metadata;
    }

    public function firstDashboardFor(User $user): ?string
    {
        $menus = collect($this->visibleFor($user))
            ->filter(static fn (array $menu): bool => $menu['available'] && is_string($menu['route']))
            ->keyBy('key');
        $preferredKeys = $user->hasAnyRole(['Super Admin', 'super_admin'])
            ? ['admin.dashboard']
            : ['store.dashboard', 'unit.admin.dashboard', 'unit.recording.dashboard', 'admin.dashboard'];

        foreach ($preferredKeys as $key) {
            if (isset($menus[$key])) {
                return $menus[$key]['route'];
            }
        }

        return $menus->first()['route'] ?? null;
    }

    public function definitions(): array
    {
        return [
            ['key' => 'admin.dashboard', 'label' => 'Dashboard Super Admin', 'route_name' => 'admin.dashboard', 'module_key' => 'admin', 'group_key' => 'admin', 'group_label' => 'Administrasi', 'icon' => 'dashboard', 'navigation_permission' => 'admin.dashboard', 'permissions' => ['admin.dashboard']],
            ['key' => 'admin.unit-bisnis', 'label' => 'Unit Bisnis', 'route_name' => 'admin.unit-bisnis.index', 'module_key' => 'admin.unit-bisnis', 'group_key' => 'admin', 'group_label' => 'Administrasi', 'icon' => 'warehouse', 'navigation_permission' => 'admin.unit-bisnis.read', 'permissions' => ['admin.unit-bisnis.read', 'admin.unit-bisnis.create', 'admin.unit-bisnis.update', 'admin.unit-bisnis.delete']],
            ['key' => 'admin.users', 'label' => 'Pengguna', 'route_name' => 'admin.users.index', 'module_key' => 'admin.users', 'group_key' => 'admin', 'group_label' => 'Administrasi', 'icon' => 'users', 'navigation_permission' => 'admin.users.read', 'permissions' => ['admin.users.read', 'admin.users.create', 'admin.users.update', 'admin.users.delete']],
            ['key' => 'admin.roles', 'label' => 'Hak Akses', 'route_name' => 'admin.roles.index', 'module_key' => 'admin.roles', 'group_key' => 'admin', 'group_label' => 'Administrasi', 'icon' => 'shield', 'navigation_permission' => 'admin.roles.read', 'permissions' => ['admin.roles.read', 'admin.roles.create', 'admin.roles.update', 'admin.roles.delete']],
            ['key' => 'admin.activity-log', 'label' => 'Log Aktivitas', 'route_name' => 'admin.activity-log.index', 'module_key' => 'admin.activity-log', 'group_key' => 'admin', 'group_label' => 'Administrasi', 'icon' => 'history', 'navigation_permission' => 'admin.activity-log.read', 'permissions' => ['admin.activity-log.read']],
            ['key' => 'master.barang', 'label' => 'Master Data', 'route_name' => 'master.barang.index', 'module_key' => 'barang', 'group_key' => 'master', 'group_label' => 'Master Data & Katalog', 'icon' => 'box', 'navigation_permission' => 'barang.read', 'permissions' => ['barang.read', 'barang.create', 'barang.update', 'barang.delete', 'barang.import', 'kategori.read', 'kategori.create', 'kategori.update', 'kategori.delete', 'satuan.read', 'satuan.create', 'satuan.update', 'satuan.delete', 'area.create', 'area.update', 'area.delete', 'supplier.create', 'supplier.update', 'supplier.delete']],

            ['key' => 'store.dashboard', 'label' => 'Dashboard Store', 'route_name' => 'store.dashboard', 'module_key' => 'store', 'group_key' => 'store', 'group_label' => 'Operasional Store', 'icon' => 'dashboard', 'navigation_permission' => 'store.dashboard', 'permissions' => ['store.dashboard']],
            ['key' => 'store.stok', 'label' => 'Stok Gudang Store', 'route_name' => 'store.stok.index', 'module_key' => 'store_stok', 'group_key' => 'store', 'group_label' => 'Operasional Store', 'icon' => 'layers', 'navigation_permission' => 'store_stok.read', 'permissions' => ['store_stok.read', 'store_stok.create']],
            ['key' => 'store.penerimaan', 'label' => 'Penerimaan Store', 'route_name' => 'store.penerimaan.index', 'module_key' => 'store_penerimaan', 'group_key' => 'store', 'group_label' => 'Operasional Store', 'icon' => 'receipt', 'navigation_permission' => 'store_penerimaan.read', 'permissions' => ['store_penerimaan.read', 'store_penerimaan.create', 'store_penerimaan.update', 'store_penerimaan.delete']],
            ['key' => 'store.pengeluaran', 'label' => 'Pengeluaran Store', 'route_name' => 'store.pengeluaran.index', 'module_key' => 'store_pengeluaran', 'group_key' => 'store', 'group_label' => 'Operasional Store', 'icon' => 'truck', 'navigation_permission' => 'store_pengeluaran.read', 'permissions' => ['store_pengeluaran.read', 'store_pengeluaran.create', 'store_pengeluaran.update', 'store_pengeluaran.delete']],
            ['key' => 'store.laporan', 'label' => 'Laporan Store', 'route_name' => 'store.laporan.index', 'module_key' => 'store_laporan', 'group_key' => 'store', 'group_label' => 'Operasional Store', 'icon' => 'chart', 'navigation_permission' => 'store_laporan.read', 'permissions' => ['store_laporan.read', 'store_laporan.export']],

            ['key' => 'unit.admin.dashboard', 'label' => 'Dashboard Gudang Umum', 'route_name' => 'unit-bisnis.admin-gu.dashboard', 'module_key' => 'admin_gu', 'group_key' => 'admin_gu', 'group_label' => 'Gudang Umum', 'icon' => 'dashboard', 'navigation_permission' => 'admin_gu.dashboard', 'permissions' => ['admin_gu.dashboard']],
            ['key' => 'unit.admin.stok', 'label' => 'Stok Saat Ini', 'route_name' => 'unit-bisnis.stok.index', 'route_parameters' => ['tab' => 'stok_saat_ini'], 'inactive_parameters' => ['tab' => ['kartu_stok', 'saldo_awal', 'import_data_awal'], 'status' => 'critical'], 'module_key' => 'admin_gu.stok', 'module_label' => 'Persediaan GU', 'group_key' => 'admin_gu_persediaan', 'group_label' => 'Persediaan', 'sidebar_group_key' => 'admin_gu', 'sidebar_group_label' => 'Gudang Umum', 'icon' => 'box', 'navigation_permission' => 'admin_gu.stok.read', 'permissions' => ['admin_gu.stok.read', 'admin_gu.stok.export', 'admin_gu.stok.update', 'admin_gu.stok.delete', 'recording_gu.stok.read']],
            ['key' => 'unit.admin.kartu-stok', 'label' => 'Kartu Stok', 'route_name' => 'unit-bisnis.stok.index', 'route_parameters' => ['tab' => 'kartu_stok'], 'active_parameters' => ['tab' => 'kartu_stok'], 'module_key' => 'admin_gu.stok', 'module_label' => 'Persediaan GU', 'group_key' => 'admin_gu_persediaan', 'group_label' => 'Persediaan', 'sidebar_group_key' => 'admin_gu', 'sidebar_group_label' => 'Gudang Umum', 'icon' => 'history', 'navigation_permission' => 'admin_gu.stok.read', 'permissions' => ['admin_gu.stok.read', 'admin_gu.stok.update', 'admin_gu.stok.delete', 'recording_gu.stok.read']],
            ['key' => 'unit.admin.hpp-harian', 'label' => 'HPP Harian', 'route_name' => 'unit-bisnis.stok.hpp-harian', 'module_key' => 'admin_gu.stok', 'module_label' => 'Persediaan GU', 'group_key' => 'admin_gu_persediaan', 'group_label' => 'Persediaan', 'sidebar_group_key' => 'admin_gu', 'sidebar_group_label' => 'Gudang Umum', 'icon' => 'chart', 'navigation_permission' => 'admin_gu.stok.read', 'permissions' => ['admin_gu.stok.read', 'admin_gu.stok.update']],
            ['key' => 'unit.admin.saldo-awal', 'label' => 'Saldo Awal', 'route_name' => 'unit-bisnis.stok.index', 'route_parameters' => ['tab' => 'saldo_awal'], 'active_parameters' => ['tab' => 'saldo_awal'], 'module_key' => 'admin_gu.stok', 'module_label' => 'Persediaan GU', 'group_key' => 'admin_gu_persediaan', 'group_label' => 'Persediaan', 'sidebar_group_key' => 'admin_gu', 'sidebar_group_label' => 'Gudang Umum', 'icon' => 'layers', 'navigation_permission' => 'admin_gu.stok.import', 'permissions' => ['admin_gu.stok.import']],
            ['key' => 'unit.admin.transaksi.penerimaan', 'label' => 'Penerimaan Barang', 'route_name' => 'unit-bisnis.admin-gu.transaksi.penerimaan.index', 'module_key' => 'admin_gu.lembar_kerja', 'module_label' => 'Transaksi Persediaan GU', 'group_key' => 'admin_gu_transaksi', 'group_label' => 'Transaksi Persediaan', 'icon' => 'receipt', 'navigation_permission' => 'admin_gu.lembar_kerja.read', 'permissions' => ['admin_gu.lembar_kerja.read', 'admin_gu.lembar_kerja.create']],
            ['key' => 'unit.admin.transaksi.pengeluaran', 'label' => 'Pengeluaran Barang', 'route_name' => 'unit-bisnis.admin-gu.transaksi.pengeluaran.index', 'module_key' => 'admin_gu.lembar_kerja', 'module_label' => 'Transaksi Persediaan GU', 'group_key' => 'admin_gu_transaksi', 'group_label' => 'Transaksi Persediaan', 'icon' => 'truck', 'navigation_permission' => 'admin_gu.lembar_kerja.read', 'permissions' => ['admin_gu.lembar_kerja.read', 'admin_gu.lembar_kerja.create']],
            ['key' => 'unit.admin.pengembalian', 'label' => 'Pengembalian dari Area', 'route_name' => 'unit-bisnis.admin-gu.transaksi.pengembalian.index', 'module_key' => 'admin_gu.pengembalian', 'group_key' => 'admin_gu_transaksi', 'group_label' => 'Transaksi Persediaan', 'icon' => 'history', 'navigation_permission' => 'admin_gu.pengembalian.read', 'permissions' => ['admin_gu.pengembalian.read', 'admin_gu.pengembalian.create']],
            ['key' => 'unit.admin.koreksi', 'label' => 'Koreksi & Reversal', 'route_name' => 'unit-bisnis.admin-gu.transaksi.koreksi.index', 'module_key' => 'admin_gu.koreksi', 'group_key' => 'admin_gu_transaksi', 'group_label' => 'Transaksi Persediaan', 'icon' => 'history', 'navigation_permission' => 'admin_gu.koreksi.read', 'permissions' => ['admin_gu.koreksi.read', 'admin_gu.koreksi.reverse']],
            ['key' => 'unit.opname', 'label' => 'Stok Opname', 'route_name' => 'unit-bisnis.admin-gu.stok-opname.index', 'module_key' => 'admin_gu.stok_opname', 'group_key' => 'admin_gu_kontrol', 'group_label' => 'Persediaan & Kontrol', 'icon' => 'clipboard-check', 'navigation_permission' => 'admin_gu.stok_opname.read', 'permissions' => ['admin_gu.stok_opname.read', 'admin_gu.stok_opname.create', 'admin_gu.stok_opname.update']],
            ['key' => 'unit.admin.periode', 'label' => 'Periode & Tutup Buku', 'route_name' => 'unit-bisnis.admin-gu.periode.index', 'module_key' => 'admin_gu.periode', 'group_key' => 'admin', 'group_label' => 'Administrasi', 'icon' => 'checklist', 'navigation_permission' => 'admin_gu.periode.read', 'permissions' => ['admin_gu.periode.read', 'admin_gu.periode.close']],
            ['key' => 'unit.admin.persetujuan', 'label' => 'Persetujuan', 'route_name' => 'unit-bisnis.admin-gu.menu', 'route_parameters' => ['menu' => 'unit.admin.persetujuan'], 'active_parameters' => ['menu' => 'unit.admin.persetujuan'], 'module_key' => 'admin_gu.persetujuan', 'group_key' => 'admin', 'group_label' => 'Administrasi', 'icon' => 'clipboard-check', 'navigation_permission' => 'admin_gu.stok_opname.read', 'permissions' => ['admin_gu.stok_opname.read', 'admin_gu.koreksi.read', 'admin_gu.pengembalian.read']],
            ['key' => 'admin.print-export-settings', 'label' => 'Pengaturan Format Cetak/Export', 'route_name' => 'unit-bisnis.admin-gu.menu', 'route_parameters' => ['menu' => 'admin.print-export-settings'], 'active_parameters' => ['menu' => 'admin.print-export-settings'], 'module_key' => 'admin.print-export-settings', 'group_key' => 'admin', 'group_label' => 'Administrasi', 'icon' => 'upload', 'navigation_permission' => 'admin_gu.laporan.export', 'permissions' => ['admin_gu.laporan.export']],
            ['key' => 'unit.admin.rekap.pengeluaran', 'label' => 'Rekap Pengeluaran', 'route_name' => 'unit-bisnis.admin-gu.menu', 'route_parameters' => ['menu' => 'unit.admin.rekap.pengeluaran'], 'active_parameters' => ['menu' => 'unit.admin.rekap.pengeluaran'], 'module_key' => 'admin_gu.laporan', 'module_label' => 'Rekap & Laporan GU', 'group_key' => 'admin_gu_rekap', 'group_label' => 'Rekap & Laporan', 'icon' => 'chart', 'navigation_permission' => 'admin_gu.laporan.read', 'permissions' => ['admin_gu.laporan.read']],
            ['key' => 'unit.admin.rekap.pembelian', 'label' => 'Rekap Pembelian', 'route_name' => 'unit-bisnis.admin-gu.laporan.index', 'route_parameters' => ['tab' => 'pemasukan'], 'active_parameters' => ['tab' => 'pemasukan'], 'module_key' => 'admin_gu.laporan', 'module_label' => 'Rekap & Laporan GU', 'group_key' => 'admin_gu_rekap', 'group_label' => 'Rekap & Laporan', 'icon' => 'receipt', 'navigation_permission' => 'admin_gu.laporan.read', 'permissions' => ['admin_gu.laporan.read']],
            ['key' => 'unit.admin.rekap.supplier', 'label' => 'Rekap Supplier / Mitra', 'route_name' => 'unit-bisnis.admin-gu.menu', 'route_parameters' => ['menu' => 'unit.admin.rekap.supplier'], 'active_parameters' => ['menu' => 'unit.admin.rekap.supplier'], 'module_key' => 'admin_gu.laporan', 'module_label' => 'Rekap & Laporan GU', 'group_key' => 'admin_gu_rekap', 'group_label' => 'Rekap & Laporan', 'icon' => 'users', 'navigation_permission' => 'admin_gu.laporan.read', 'permissions' => ['admin_gu.laporan.read']],
            ['key' => 'unit.admin.rekap.kontrol-total', 'label' => 'Kontrol Total Persediaan', 'route_name' => 'unit-bisnis.admin-gu.menu', 'route_parameters' => ['menu' => 'unit.admin.rekap.kontrol-total'], 'active_parameters' => ['menu' => 'unit.admin.rekap.kontrol-total'], 'module_key' => 'admin_gu.laporan', 'module_label' => 'Rekap & Laporan GU', 'group_key' => 'admin_gu_rekap', 'group_label' => 'Rekap & Laporan', 'icon' => 'checklist', 'navigation_permission' => 'admin_gu.laporan.read', 'permissions' => ['admin_gu.laporan.read']],
            ['key' => 'unit.admin.rekap.kontrol-fisik', 'label' => 'Kontrol Fisik / Opname', 'route_name' => 'unit-bisnis.admin-gu.menu', 'route_parameters' => ['menu' => 'unit.admin.rekap.kontrol-fisik'], 'active_parameters' => ['menu' => 'unit.admin.rekap.kontrol-fisik'], 'module_key' => 'admin_gu.laporan', 'module_label' => 'Rekap & Laporan GU', 'group_key' => 'admin_gu_rekap', 'group_label' => 'Rekap & Laporan', 'icon' => 'clipboard-check', 'navigation_permission' => 'admin_gu.laporan.read', 'permissions' => ['admin_gu.laporan.read']],
            ['key' => 'unit.admin.rekap.persediaan', 'label' => 'Rekap Persediaan & HPP Harian', 'route_name' => 'unit-bisnis.admin-gu.menu', 'route_parameters' => ['menu' => 'unit.admin.rekap.persediaan'], 'active_parameters' => ['menu' => 'unit.admin.rekap.persediaan'], 'module_key' => 'admin_gu.laporan', 'module_label' => 'Rekap & Laporan GU', 'group_key' => 'admin_gu_rekap', 'group_label' => 'Rekap & Laporan', 'icon' => 'layers', 'navigation_permission' => 'admin_gu.laporan.read', 'permissions' => ['admin_gu.laporan.read']],
            ['key' => 'unit.admin.rekap.area', 'label' => 'Rekap per Area / Pemakai', 'route_name' => 'unit-bisnis.admin-gu.laporan.index', 'route_parameters' => ['tab' => 'matriks'], 'active_parameters' => ['tab' => 'matriks'], 'module_key' => 'admin_gu.laporan', 'module_label' => 'Rekap & Laporan GU', 'group_key' => 'admin_gu_rekap', 'group_label' => 'Rekap & Laporan', 'icon' => 'users', 'navigation_permission' => 'admin_gu.laporan.read', 'permissions' => ['admin_gu.laporan.read']],
            ['key' => 'unit.admin.rekap.minimum', 'label' => 'Rekap Stok Minimum', 'route_name' => 'unit-bisnis.stok.index', 'route_parameters' => ['status' => 'critical'], 'active_parameters' => ['status' => 'critical'], 'module_key' => 'admin_gu.stok', 'module_label' => 'Persediaan GU', 'group_key' => 'admin_gu_rekap', 'group_label' => 'Rekap & Laporan', 'icon' => 'checklist', 'navigation_permission' => 'admin_gu.stok.read', 'permissions' => ['admin_gu.stok.read', 'admin_gu.stok.update']],
            ['key' => 'unit.admin.rekap.kwh', 'label' => 'Rekap KWH', 'route_name' => 'unit-bisnis.admin-gu.menu', 'route_parameters' => ['menu' => 'unit.admin.rekap.kwh'], 'active_parameters' => ['menu' => 'unit.admin.rekap.kwh'], 'module_key' => 'admin_gu.laporan', 'module_label' => 'Rekap & Laporan GU', 'group_key' => 'admin_gu_rekap', 'group_label' => 'Rekap & Laporan', 'icon' => 'chart', 'navigation_permission' => 'admin_gu.laporan.read', 'permissions' => ['admin_gu.laporan.read']],
            ['key' => 'unit.admin.rekap.opname', 'label' => 'Rekap Hasil Opname', 'route_name' => 'unit-bisnis.admin-gu.laporan.index', 'route_parameters' => ['tab' => 'selisih'], 'active_parameters' => ['tab' => 'selisih'], 'module_key' => 'admin_gu.laporan', 'module_label' => 'Rekap & Laporan GU', 'group_key' => 'admin_gu_rekap', 'group_label' => 'Rekap & Laporan', 'icon' => 'clipboard-check', 'navigation_permission' => 'admin_gu.laporan.read', 'permissions' => ['admin_gu.laporan.read']],
            ['key' => 'unit.admin.rekap.export', 'label' => 'Pusat Ekspor', 'route_name' => 'unit-bisnis.admin-gu.menu', 'route_parameters' => ['menu' => 'unit.admin.rekap.export'], 'active_parameters' => ['menu' => 'unit.admin.rekap.export'], 'module_key' => 'admin_gu.laporan', 'module_label' => 'Rekap & Laporan GU', 'group_key' => 'admin_gu_rekap', 'group_label' => 'Rekap & Laporan', 'icon' => 'upload', 'navigation_permission' => 'admin_gu.laporan.export', 'permissions' => ['admin_gu.laporan.export']],

            ['key' => 'unit.recording.dashboard', 'label' => 'Dashboard Operasional GU', 'route_name' => 'unit-bisnis.recording-gu.dashboard', 'module_key' => 'recording_gu', 'group_key' => 'recording_gu', 'group_label' => 'Recording Gudang Umum', 'icon' => 'dashboard', 'navigation_permission' => 'recording_gu.dashboard', 'permissions' => ['recording_gu.dashboard']],
            ['key' => 'unit.recording.stok', 'label' => 'Monitoring Stok & Kartu Stok', 'route_name' => 'unit-bisnis.stok.index', 'inactive_parameters' => ['status' => 'critical'], 'module_key' => 'recording_gu.stok', 'group_key' => 'recording_monitoring', 'group_label' => 'Monitoring Gudang Umum', 'icon' => 'box', 'navigation_permission' => 'recording_gu.stok.read', 'permissions' => ['recording_gu.stok.read']],
            ['key' => 'unit.recording.minimum', 'label' => 'Monitoring Stok Minimum', 'route_name' => 'unit-bisnis.stok.index', 'route_parameters' => ['status' => 'critical'], 'active_parameters' => ['status' => 'critical'], 'module_key' => 'recording_gu.minimum', 'group_key' => 'recording_monitoring', 'group_label' => 'Monitoring Gudang Umum', 'icon' => 'checklist', 'navigation_permission' => 'recording_gu.stok.read', 'permissions' => ['recording_gu.stok.read']],
            ['key' => 'unit.recording.transaksi', 'label' => 'Monitoring Penerimaan & Pengeluaran', 'route_name' => 'unit-bisnis.recording-gu.monitoring.index', 'route_parameters' => ['tab' => 'penerimaan'], 'inactive_parameters' => ['kategori_penggunaan' => 'produksi'], 'module_key' => 'recording_gu.monitoring', 'group_key' => 'recording_monitoring', 'group_label' => 'Monitoring Gudang Umum', 'icon' => 'receipt', 'navigation_permission' => 'recording_gu.penerimaan.read', 'permissions' => ['recording_gu.penerimaan.read', 'recording_gu.pengeluaran.read']],
            ['key' => 'unit.recording.bukti', 'label' => 'Bukti Operasional', 'route_name' => 'unit-bisnis.operasional-gu.index', 'route_parameters' => ['jenis' => 'penerimaan'], 'inactive_parameters' => ['jenis' => ['pengembalian', 'opname']], 'module_key' => 'recording_gu.operasional', 'group_key' => 'recording_fisik', 'group_label' => 'Aktivitas Fisik', 'icon' => 'clipboard-check', 'navigation_permission' => 'recording_gu.operasional.read', 'permissions' => ['recording_gu.operasional.read', 'recording_gu.operasional.report']],
            ['key' => 'unit.recording.opname', 'label' => 'Hasil Opname Operasional', 'route_name' => 'unit-bisnis.operasional-gu.index', 'route_parameters' => ['jenis' => 'opname'], 'active_parameters' => ['jenis' => 'opname'], 'module_key' => 'recording_gu.opname', 'group_key' => 'recording_fisik', 'group_label' => 'Aktivitas Fisik', 'icon' => 'clipboard', 'navigation_permission' => 'recording_gu.operasional.report', 'permissions' => ['recording_gu.operasional.report']],
            ['key' => 'unit.recording.pengembalian', 'label' => 'Pengembalian Fisik', 'route_name' => 'unit-bisnis.operasional-gu.index', 'route_parameters' => ['jenis' => 'pengembalian'], 'active_parameters' => ['jenis' => 'pengembalian'], 'module_key' => 'recording_gu.pengembalian', 'group_key' => 'recording_fisik', 'group_label' => 'Aktivitas Fisik', 'icon' => 'history', 'navigation_permission' => 'recording_gu.operasional.report', 'permissions' => ['recording_gu.operasional.report']],
            ['key' => 'unit.recording.produksi', 'label' => 'Laporan Pengeluaran Produksi', 'route_name' => 'unit-bisnis.recording-gu.monitoring.index', 'route_parameters' => ['tab' => 'pengeluaran', 'kategori_penggunaan' => 'produksi'], 'active_parameters' => ['tab' => 'pengeluaran', 'kategori_penggunaan' => 'produksi'], 'module_key' => 'recording_gu.produksi', 'group_key' => 'recording_laporan', 'group_label' => 'Laporan Operasional', 'icon' => 'chart', 'navigation_permission' => 'recording_gu.pengeluaran.read', 'permissions' => ['recording_gu.pengeluaran.read']],
            ['key' => 'unit.recording.area', 'label' => 'Master Area Peminta (Lihat)', 'route_name' => 'master.barang.index', 'route_parameters' => ['tab' => 'area'], 'active_parameters' => ['tab' => 'area'], 'module_key' => 'recording_gu.area', 'group_key' => 'recording_referensi', 'group_label' => 'Referensi Read-Only', 'icon' => 'users', 'navigation_permission' => 'area.read', 'permissions' => ['area.read']],
            ['key' => 'unit.recording.supplier', 'label' => 'Master Supplier (Lihat)', 'route_name' => 'master.barang.index', 'route_parameters' => ['tab' => 'supplier'], 'active_parameters' => ['tab' => 'supplier'], 'module_key' => 'recording_gu.supplier', 'group_key' => 'recording_referensi', 'group_label' => 'Referensi Read-Only', 'icon' => 'receipt', 'navigation_permission' => 'supplier.read', 'permissions' => ['supplier.read']],
        ];
    }
}
