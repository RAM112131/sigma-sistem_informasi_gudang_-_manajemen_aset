<?php

declare(strict_types=1);

namespace App\Support\Navigation;

use App\Models\User;
use App\Support\Authorization\PermissionAccess;

final class MenuRegistry
{
    /**
     * @return array<int, array{key: string, label: string, route: string, permission: string, group: string, group_label: string, icon: string}>
     */
    public function all(): array
    {
        return [
            ['key' => 'admin.dashboard', 'label' => 'Dashboard Super Admin', 'route' => 'admin.dashboard', 'permission' => 'admin.dashboard', 'group' => 'admin', 'group_label' => 'Administrasi Sistem', 'icon' => 'dashboard'],
            ['key' => 'admin.users', 'label' => 'Manajemen Pengguna', 'route' => 'admin.users.index', 'permission' => 'admin.users.read', 'group' => 'admin', 'group_label' => 'Administrasi Sistem', 'icon' => 'users'],
            ['key' => 'admin.roles', 'label' => 'Role & Permission', 'route' => 'admin.roles.index', 'permission' => 'admin.roles.read', 'group' => 'admin', 'group_label' => 'Administrasi Sistem', 'icon' => 'shield'],
            ['key' => 'admin.permissions', 'label' => 'Katalog Permission', 'route' => 'admin.permissions.index', 'permission' => 'admin.permissions.read', 'group' => 'admin', 'group_label' => 'Administrasi Sistem', 'icon' => 'shield'],
            ['key' => 'admin.gudang', 'label' => 'Master Gudang (integrasi SIGMA2)', 'route' => 'admin.gudang.index', 'permission' => 'admin.gudang.read', 'group' => 'admin', 'group_label' => 'Administrasi Sistem', 'icon' => 'warehouse'],
            ['key' => 'admin.activity-log', 'label' => 'Log Aktivitas', 'route' => 'admin.activity-log.index', 'permission' => 'admin.activity-log.read', 'group' => 'admin', 'group_label' => 'Administrasi Sistem', 'icon' => 'history'],
            ['key' => 'master.barang', 'label' => 'Master Barang', 'route' => 'master.barang.index', 'permission' => 'barang.read', 'group' => 'master', 'group_label' => 'Master Data & Katalog', 'icon' => 'box'],
            ['key' => 'master.kategori', 'label' => 'Kategori Barang', 'route' => 'master.kategori.index', 'permission' => 'kategori.read', 'group' => 'master', 'group_label' => 'Master Data & Katalog', 'icon' => 'tag'],
            ['key' => 'master.satuan', 'label' => 'Satuan Barang', 'route' => 'master.satuan.index', 'permission' => 'satuan.read', 'group' => 'master', 'group_label' => 'Master Data & Katalog', 'icon' => 'ruler'],
            ['key' => 'master.import', 'label' => 'Impor Master Barang', 'route' => 'master.barang.import.index', 'permission' => 'barang.import', 'group' => 'master', 'group_label' => 'Master Data & Katalog', 'icon' => 'upload'],
            ['key' => 'store.dashboard', 'label' => 'Dashboard Store', 'route' => 'store.dashboard', 'permission' => 'store.dashboard', 'group' => 'store', 'group_label' => 'Operasional Store', 'icon' => 'dashboard'],
            ['key' => 'store.stok', 'label' => 'Stok Gudang Store', 'route' => 'store.stok.index', 'permission' => 'store_stok.read', 'group' => 'store', 'group_label' => 'Operasional Store', 'icon' => 'layers'],
            ['key' => 'store.penerimaan', 'label' => 'Penerimaan Store', 'route' => 'store.penerimaan.index', 'permission' => 'store_penerimaan.read', 'group' => 'store', 'group_label' => 'Operasional Store', 'icon' => 'receipt'],
            ['key' => 'store.distribusi', 'label' => 'Distribusi Store', 'route' => 'store.pengeluaran.index', 'permission' => 'store_pengeluaran.read', 'group' => 'store', 'group_label' => 'Operasional Store', 'icon' => 'truck'],
            ['key' => 'store.laporan', 'label' => 'Laporan Store', 'route' => 'store.laporan.index', 'permission' => 'store_laporan.read', 'group' => 'store', 'group_label' => 'Operasional Store', 'icon' => 'chart'],
            ['key' => 'unit.admin.dashboard', 'label' => 'Dashboard Admin GU', 'route' => 'unit-bisnis.admin-gu.dashboard', 'permission' => 'unit.admin.dashboard', 'group' => 'unit', 'group_label' => 'Operasional Unit Bisnis', 'icon' => 'dashboard'],
            ['key' => 'unit.recording.dashboard', 'label' => 'Dashboard Recording GU', 'route' => 'unit-bisnis.recording-gu.dashboard', 'permission' => 'unit.recording.dashboard', 'group' => 'unit', 'group_label' => 'Operasional Unit Bisnis', 'icon' => 'dashboard'],
            ['key' => 'unit.stok', 'label' => 'Stok Unit', 'route' => 'unit-bisnis.stok.index', 'permission' => 'stokunitbisnis.read', 'group' => 'unit', 'group_label' => 'Operasional Unit Bisnis', 'icon' => 'box'],
            ['key' => 'unit.permintaan', 'label' => 'Permintaan Barang', 'route' => 'unit-bisnis.admin-gu.permintaan.index', 'permission' => 'permintaan_barang.read', 'group' => 'unit', 'group_label' => 'Operasional Unit Bisnis', 'icon' => 'clipboard'],
            ['key' => 'unit.penerimaan', 'label' => 'Penerimaan Unit', 'route' => 'unit-bisnis.recording-gu.penerimaan.index', 'permission' => 'penerimaan.read', 'group' => 'unit', 'group_label' => 'Operasional Unit Bisnis', 'icon' => 'receipt'],
            ['key' => 'unit.pengeluaran', 'label' => 'Pengeluaran Unit', 'route' => 'unit-bisnis.recording-gu.pengeluaran.index', 'permission' => 'pengeluaran.read', 'group' => 'unit', 'group_label' => 'Operasional Unit Bisnis', 'icon' => 'truck'],
            ['key' => 'unit.opname', 'label' => 'Stok Opname', 'route' => 'unit-bisnis.admin-gu.stok-opname.index', 'permission' => 'stok_opname.read', 'group' => 'unit', 'group_label' => 'Operasional Unit Bisnis', 'icon' => 'clipboard-check'],
            ['key' => 'unit.laporan', 'label' => 'Laporan Unit', 'route' => 'unit-bisnis.admin-gu.laporan.index', 'permission' => 'laporan.read', 'group' => 'unit', 'group_label' => 'Operasional Unit Bisnis', 'icon' => 'chart'],
            ['key' => 'unit.transfer', 'label' => 'Transfer Barang', 'route' => 'unit-bisnis.pemindahan.index', 'permission' => 'pemindahan.read', 'group' => 'unit', 'group_label' => 'Operasional Unit Bisnis', 'icon' => 'arrows'],
            ['key' => 'unit.reconcile.receipt', 'label' => 'Rekonsiliasi Penerimaan', 'route' => 'unit-bisnis.admin-gu.rekonsiliasi-penerimaan.index', 'permission' => 'penerimaan.update', 'group' => 'unit', 'group_label' => 'Operasional Unit Bisnis', 'icon' => 'checklist'],
            ['key' => 'unit.reconcile.issue', 'label' => 'Rekonsiliasi Pengeluaran', 'route' => 'unit-bisnis.admin-gu.rekonsiliasi-pengeluaran.index', 'permission' => 'pengeluaran.update', 'group' => 'unit', 'group_label' => 'Operasional Unit Bisnis', 'icon' => 'checklist'],
        ];
    }

    /**
     * @return array<int, array{key: string, label: string, route: string, permission: string, group: string, group_label: string, icon: string}>
     */
    public function visibleFor(User $user): array
    {
        $visibleMenus = array_values(array_filter(
            $this->all(),
            fn (array $menu): bool => $this->userCanMenu($user, $menu),
        ));

        return $visibleMenus;
    }

    /**
     * Read permissions may have legacy aliases while the menu remains one
     * navigable capability. This keeps old roles working during migration.
     *
     * @param  array{permission: string}  $menu
     */
    private function userCanMenu(User $user, array $menu): bool
    {
        if ($menu['group'] === 'admin') {
            return $user->hasAnyRole(['Super Admin', 'super_admin'])
                && PermissionAccess::allows($user, $menu['permission']);
        }

        return PermissionAccess::allows($user, $menu['permission']);
    }

    public function firstDashboardFor(User $user): ?string
    {
        if ($user->hasAnyRole(['Super Admin', 'super_admin'])) {
            return 'admin.dashboard';
        }

        $visibleMenus = $this->visibleFor($user);
        $permissions = array_column($visibleMenus, 'permission');

        return match (true) {
            in_array('store.dashboard', $permissions, true) => 'store.dashboard',
            in_array('unit.recording.dashboard', $permissions, true) => 'unit-bisnis.recording-gu.dashboard',
            in_array('unit.admin.dashboard', $permissions, true) => 'unit-bisnis.admin-gu.dashboard',
            in_array('store_stok.read', $permissions, true)
                || in_array('store_penerimaan.read', $permissions, true)
                || in_array('store_pengeluaran.read', $permissions, true) => 'store.dashboard',
            in_array('penerimaan.read', $permissions, true)
                || in_array('pengeluaran.read', $permissions, true) => 'unit-bisnis.recording-gu.dashboard',
            in_array('permintaan_barang.read', $permissions, true)
                || in_array('stok_opname.read', $permissions, true)
                || in_array('laporan.read', $permissions, true) => 'unit-bisnis.admin-gu.dashboard',
            default => $visibleMenus[0]['route'] ?? null,
        };
    }
}
