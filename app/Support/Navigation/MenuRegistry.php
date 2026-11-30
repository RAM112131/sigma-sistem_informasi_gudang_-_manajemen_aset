<?php

declare(strict_types=1);

namespace App\Support\Navigation;

use App\Models\User;

final class MenuRegistry
{
    /**
     * @return array<int, array{key: string, label: string, route: string, permission: string, group: string}>
     */
    public function all(): array
    {
        return [
            ['key' => 'admin.dashboard', 'label' => 'Dashboard', 'route' => 'admin.dashboard', 'permission' => 'admin.dashboard', 'group' => 'system'],
            ['key' => 'admin.users', 'label' => 'Kelola User', 'route' => 'admin.users.index', 'permission' => 'user.read', 'group' => 'system'],
            ['key' => 'admin.roles', 'label' => 'Role & Permission', 'route' => 'admin.roles.index', 'permission' => 'role.read', 'group' => 'system'],
            ['key' => 'admin.gudang', 'label' => 'Master Gudang', 'route' => 'admin.gudang.index', 'permission' => 'gudang.read', 'group' => 'system'],
            ['key' => 'admin.audit', 'label' => 'Audit Log', 'route' => 'admin.activity-log.index', 'permission' => 'audit.read', 'group' => 'system'],
            ['key' => 'master.barang', 'label' => 'Master Barang', 'route' => 'master.barang.index', 'permission' => 'barang.read', 'group' => 'master'],
            ['key' => 'master.kategori', 'label' => 'Kategori Barang', 'route' => 'master.kategori.index', 'permission' => 'kategori.read', 'group' => 'master'],
            ['key' => 'master.satuan', 'label' => 'Satuan Barang', 'route' => 'master.satuan.index', 'permission' => 'satuan.read', 'group' => 'master'],
            ['key' => 'master.import', 'label' => 'Impor Master Barang', 'route' => 'master.barang.import.index', 'permission' => 'barang.import', 'group' => 'master'],
            ['key' => 'store.dashboard', 'label' => 'Dashboard Store', 'route' => 'store.dashboard', 'permission' => 'store.dashboard', 'group' => 'store'],
            ['key' => 'store.stok', 'label' => 'Stok Gudang Store', 'route' => 'store.stok.index', 'permission' => 'store_stok.read', 'group' => 'store'],
            ['key' => 'store.penerimaan', 'label' => 'Penerimaan Store', 'route' => 'store.penerimaan.index', 'permission' => 'store_penerimaan.read', 'group' => 'store'],
            ['key' => 'store.distribusi', 'label' => 'Distribusi Store', 'route' => 'store.pengeluaran.index', 'permission' => 'store_pengeluaran.read', 'group' => 'store'],
            ['key' => 'store.laporan', 'label' => 'Laporan Store', 'route' => 'store.laporan.index', 'permission' => 'store_laporan.read', 'group' => 'store'],
            ['key' => 'unit.admin.dashboard', 'label' => 'Dashboard Admin GU', 'route' => 'unit-bisnis.admin-gu.dashboard', 'permission' => 'unit.admin.dashboard', 'group' => 'unit'],
            ['key' => 'unit.recording.dashboard', 'label' => 'Dashboard Recording GU', 'route' => 'unit-bisnis.recording-gu.dashboard', 'permission' => 'unit.recording.dashboard', 'group' => 'unit'],
            ['key' => 'unit.stok', 'label' => 'Stok Unit', 'route' => 'unit-bisnis.stok.index', 'permission' => 'stokunitbisnis.read', 'group' => 'unit'],
            ['key' => 'unit.permintaan', 'label' => 'Permintaan Barang', 'route' => 'unit-bisnis.admin-gu.permintaan.index', 'permission' => 'permintaan_barang.read', 'group' => 'unit'],
            ['key' => 'unit.penerimaan', 'label' => 'Penerimaan Unit', 'route' => 'unit-bisnis.recording-gu.penerimaan.index', 'permission' => 'penerimaan.read', 'group' => 'unit'],
            ['key' => 'unit.pengeluaran', 'label' => 'Pengeluaran Unit', 'route' => 'unit-bisnis.recording-gu.pengeluaran.index', 'permission' => 'pengeluaran.read', 'group' => 'unit'],
            ['key' => 'unit.opname', 'label' => 'Stok Opname', 'route' => 'unit-bisnis.admin-gu.stok-opname.index', 'permission' => 'stok_opname.read', 'group' => 'unit'],
            ['key' => 'unit.laporan', 'label' => 'Laporan Unit', 'route' => 'unit-bisnis.admin-gu.laporan.index', 'permission' => 'laporan.read', 'group' => 'unit'],
            ['key' => 'unit.transfer', 'label' => 'Transfer Barang', 'route' => 'unit-bisnis.pemindahan.index', 'permission' => 'pemindahan.read', 'group' => 'unit'],
            ['key' => 'unit.reconcile.receipt', 'label' => 'Rekonsiliasi Penerimaan', 'route' => 'unit-bisnis.admin-gu.rekonsiliasi-penerimaan.index', 'permission' => 'penerimaan.update', 'group' => 'unit'],
            ['key' => 'unit.reconcile.issue', 'label' => 'Rekonsiliasi Pengeluaran', 'route' => 'unit-bisnis.admin-gu.rekonsiliasi-pengeluaran.index', 'permission' => 'pengeluaran.update', 'group' => 'unit'],
        ];
    }

    /**
     * @return array<int, array{key: string, label: string, route: string, permission: string, group: string}>
     */
    public function visibleFor(User $user): array
    {
        if ($user->hasAnyRole(['Super Admin', 'super_admin'])) {
            return $this->all();
        }

        $visibleMenus = array_values(array_filter(
            $this->all(),
            fn (array $menu): bool => $this->userCanMenu($user, $menu),
        ));

        if ($visibleMenus !== [] || ! $user->getAllPermissions()->isEmpty()) {
            return $visibleMenus;
        }

        $legacyKeys = match (true) {
            $user->hasAnyRole(['Admin Gudang Store', 'admin_gudang_store']) => [
                'master.barang', 'store.dashboard', 'store.stok', 'store.penerimaan',
                'store.distribusi', 'store.laporan',
            ],
            $user->hasAnyRole(['Admin Gudang Umum', 'admin_gudang_umum']) => [
                'master.barang', 'unit.admin.dashboard', 'unit.stok', 'unit.permintaan',
                'unit.opname', 'unit.laporan',
            ],
            $user->hasAnyRole(['Recording Gudang Umum', 'recording_gudang_umum']) => [
                'master.barang', 'unit.recording.dashboard', 'unit.stok',
                'unit.penerimaan', 'unit.pengeluaran',
            ],
            default => [],
        };

        return array_values(array_filter(
            $this->all(),
            static fn (array $menu): bool => in_array($menu['key'], $legacyKeys, true),
        ));
    }

    /**
     * Read permissions may have legacy aliases while the menu remains one
     * navigable capability. This keeps old roles working during migration.
     *
     * @param  array{permission: string}  $menu
     */
    private function userCanMenu(User $user, array $menu): bool
    {
        return $user->can($menu['permission']);
    }

    public function firstDashboardFor(User $user): ?string
    {
        if ($user->getAllPermissions()->isEmpty()) {
            $legacyDashboard = $this->legacyDashboardFor($user);

            if ($legacyDashboard !== null) {
                return $legacyDashboard;
            }
        }

        $visibleMenus = $this->visibleFor($user);
        $permissions = array_column($visibleMenus, 'permission');

        return match (true) {
            $user->hasAnyRole(['Super Admin', 'super_admin']) => 'admin.dashboard',
            in_array('store.dashboard', $permissions, true) => 'store.dashboard',
            in_array('unit.recording.dashboard', $permissions, true) => 'unit-bisnis.recording-gu.dashboard',
            in_array('unit.admin.dashboard', $permissions, true) => 'unit-bisnis.admin-gu.dashboard',
            in_array('admin.dashboard', $permissions, true) => 'admin.dashboard',
            in_array('store_stok.read', $permissions, true)
                || in_array('store_penerimaan.read', $permissions, true)
                || in_array('store_pengeluaran.read', $permissions, true) => 'store.dashboard',
            in_array('penerimaan.read', $permissions, true)
                || in_array('pengeluaran.read', $permissions, true) => 'unit-bisnis.recording-gu.dashboard',
            in_array('permintaan_barang.read', $permissions, true)
                || in_array('stok_opname.read', $permissions, true)
                || in_array('laporan.read', $permissions, true) => 'unit-bisnis.admin-gu.dashboard',
            default => $visibleMenus[0]['route'] ?? $this->legacyDashboardFor($user),
        };
    }

    private function legacyDashboardFor(User $user): ?string
    {
        return match (true) {
            $user->hasAnyRole(['Admin Gudang Store', 'admin_gudang_store']) => 'store.dashboard',
            $user->hasAnyRole(['Admin Gudang Umum', 'admin_gudang_umum']) => 'unit-bisnis.admin-gu.dashboard',
            $user->hasAnyRole(['Recording Gudang Umum', 'recording_gudang_umum']) => 'unit-bisnis.recording-gu.dashboard',
            default => null,
        };
    }
}
