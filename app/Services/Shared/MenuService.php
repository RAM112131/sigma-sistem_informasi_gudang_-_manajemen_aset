<?php

declare(strict_types=1);

namespace App\Services\Shared;

use App\Models\User;
use App\Support\Authorization\PermissionAccess;

final class MenuService
{
    /**
     * @return array<int, array{key: string, label: string, route: string, permission: string, permissions: list<string>, group: string, group_label: string, icon: string}>
     */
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
                'permission' => $menu['navigation_permission'],
                'permissions' => $menu['permissions'],
                'group' => $menu['group_key'],
                'group_label' => $menu['group_label'],
                'icon' => $menu['icon'],
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    public function permissionNames(): array
    {
        return collect($this->definitions())
            ->flatMap(static fn (array $menu): array => $menu['permissions'])
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * @return array<string, array{label: string, group_label: string}>
     */
    public function moduleMetadata(): array
    {
        $metadata = [];

        foreach ($this->definitions() as $menu) {
            $metadata[$menu['module_key']] ??= [
                'label' => $menu['label'],
                'group_label' => $menu['group_label'],
            ];
        }

        return $metadata;
    }

    public function firstDashboardFor(User $user): ?string
    {
        $menus = collect($this->visibleFor($user))->keyBy('key');
        $preferredKeys = $user->hasAnyRole(['Super Admin', 'super_admin'])
            ? ['admin.dashboard']
            : ['svp.dashboard', 'store.dashboard', 'unit.admin.dashboard', 'unit.recording.dashboard', 'admin.dashboard'];

        foreach ($preferredKeys as $key) {
            if (isset($menus[$key])) {
                return $menus[$key]['route'];
            }
        }

        return $menus->first()['route'] ?? null;
    }

    /**
     * Single source of truth for application menus and their permissions.
     *
     * @return list<array{
     *     key: string,
     *     label: string,
     *     route_name: string,
     *     module_key: string,
     *     group_key: string,
     *     group_label: string,
     *     icon: string,
     *     navigation_permission: string,
     *     permissions: list<string>
     * }>
     */
    public function definitions(): array
    {
        return [
            ['key' => 'admin.dashboard', 'label' => 'Dashboard Super Admin', 'route_name' => 'admin.dashboard', 'module_key' => 'admin', 'group_key' => 'admin', 'group_label' => 'Administrasi Sistem', 'icon' => 'dashboard', 'navigation_permission' => 'admin.dashboard', 'permissions' => ['admin.dashboard']],
            ['key' => 'admin.unit-bisnis', 'label' => 'Unit Bisnis', 'route_name' => 'admin.unit-bisnis.index', 'module_key' => 'admin.unit-bisnis', 'group_key' => 'admin', 'group_label' => 'Administrasi Sistem', 'icon' => 'warehouse', 'navigation_permission' => 'admin.unit-bisnis.read', 'permissions' => ['admin.unit-bisnis.read', 'admin.unit-bisnis.create', 'admin.unit-bisnis.update', 'admin.unit-bisnis.delete']],
            ['key' => 'admin.users', 'label' => 'Manajemen Pengguna', 'route_name' => 'admin.users.index', 'module_key' => 'admin.users', 'group_key' => 'admin', 'group_label' => 'Administrasi Sistem', 'icon' => 'users', 'navigation_permission' => 'admin.users.read', 'permissions' => ['admin.users.read', 'admin.users.create', 'admin.users.update', 'admin.users.delete']],
            ['key' => 'admin.roles', 'label' => 'Role & Permission', 'route_name' => 'admin.roles.index', 'module_key' => 'admin.roles', 'group_key' => 'admin', 'group_label' => 'Administrasi Sistem', 'icon' => 'shield', 'navigation_permission' => 'admin.roles.read', 'permissions' => ['admin.roles.read', 'admin.roles.create', 'admin.roles.update', 'admin.roles.delete']],
            ['key' => 'admin.activity-log', 'label' => 'Log Aktivitas', 'route_name' => 'admin.activity-log.index', 'module_key' => 'admin.activity-log', 'group_key' => 'admin', 'group_label' => 'Administrasi Sistem', 'icon' => 'history', 'navigation_permission' => 'admin.activity-log.read', 'permissions' => ['admin.activity-log.read']],
            ['key' => 'admin.system-recovery', 'label' => 'Pemulihan Database', 'route_name' => 'admin.system-recovery.index', 'module_key' => 'admin.system-recovery', 'group_key' => 'admin', 'group_label' => 'Administrasi Sistem', 'icon' => 'database', 'navigation_permission' => 'admin.system-recovery.restore', 'permissions' => ['admin.system-recovery.restore']],

            ['key' => 'master.barang', 'label' => 'Master Data', 'route_name' => 'master.barang.index', 'module_key' => 'barang', 'group_key' => 'master', 'group_label' => 'Master Data & Katalog', 'icon' => 'box', 'navigation_permission' => 'barang.read', 'permissions' => ['barang.read', 'barang.create', 'barang.update', 'barang.delete', 'barang.import', 'kategori.read', 'kategori.create', 'kategori.update', 'kategori.delete', 'satuan.read', 'satuan.create', 'satuan.update', 'satuan.delete', 'area.read', 'area.create', 'area.update', 'area.delete', 'supplier.read', 'supplier.create', 'supplier.update', 'supplier.delete']],

            ['key' => 'svp.dashboard', 'label' => 'Dashboard SVP', 'route_name' => 'svp.dashboard', 'module_key' => 'svp', 'group_key' => 'svp', 'group_label' => 'SVP & Approval', 'icon' => 'dashboard', 'navigation_permission' => 'svp.dashboard', 'permissions' => ['svp.dashboard']],
            ['key' => 'svp.po', 'label' => 'Approval PO GU', 'route_name' => 'svp.po.index', 'module_key' => 'svp_po', 'group_key' => 'svp', 'group_label' => 'SVP & Approval', 'icon' => 'checklist', 'navigation_permission' => 'svp.po.read', 'permissions' => ['svp.po.read', 'svp.po.approve']],

            ['key' => 'store.dashboard', 'label' => 'Dashboard Store', 'route_name' => 'store.dashboard', 'module_key' => 'store', 'group_key' => 'store', 'group_label' => 'Operasional Store', 'icon' => 'dashboard', 'navigation_permission' => 'store.dashboard', 'permissions' => ['store.dashboard']],
            ['key' => 'store.stok', 'label' => 'Stok Gudang Store', 'route_name' => 'store.stok.index', 'module_key' => 'store_stok', 'group_key' => 'store', 'group_label' => 'Operasional Store', 'icon' => 'layers', 'navigation_permission' => 'store_stok.read', 'permissions' => ['store_stok.read', 'store_stok.create']],
            ['key' => 'store.penerimaan', 'label' => 'Penerimaan Store', 'route_name' => 'store.penerimaan.index', 'module_key' => 'store_penerimaan', 'group_key' => 'store', 'group_label' => 'Operasional Store', 'icon' => 'receipt', 'navigation_permission' => 'store_penerimaan.read', 'permissions' => ['store_penerimaan.read', 'store_penerimaan.create', 'store_penerimaan.update', 'store_penerimaan.delete']],
            ['key' => 'store.distribusi', 'label' => 'Pengeluaran Store', 'route_name' => 'store.pengeluaran.index', 'module_key' => 'store_pengeluaran', 'group_key' => 'store', 'group_label' => 'Operasional Store', 'icon' => 'truck', 'navigation_permission' => 'store_pengeluaran.read', 'permissions' => ['store_pengeluaran.read', 'store_pengeluaran.create', 'store_pengeluaran.update', 'store_pengeluaran.delete']],
            ['key' => 'store.transfer', 'label' => 'Transfer ke Unit (PO GU)', 'route_name' => 'store.transfer.index', 'module_key' => 'store_transfer', 'group_key' => 'store', 'group_label' => 'Operasional Store', 'icon' => 'arrows', 'navigation_permission' => 'store_transfer.read', 'permissions' => ['store_transfer.read', 'store_transfer.create']],
            ['key' => 'store.laporan', 'label' => 'Laporan Store', 'route_name' => 'store.laporan.index', 'module_key' => 'store_laporan', 'group_key' => 'store', 'group_label' => 'Operasional Store', 'icon' => 'chart', 'navigation_permission' => 'store_laporan.read', 'permissions' => ['store_laporan.read', 'store_laporan.export']],

            ['key' => 'unit.admin.dashboard', 'label' => 'Dashboard Admin GU', 'route_name' => 'unit-bisnis.admin-gu.dashboard', 'module_key' => 'admin_gu', 'group_key' => 'admin_gu', 'group_label' => 'Admin Gudang Umum', 'icon' => 'dashboard', 'navigation_permission' => 'admin_gu.dashboard', 'permissions' => ['admin_gu.dashboard']],
            ['key' => 'unit.admin.lembar_kerja', 'label' => 'Lembar Kerja & Rekonsiliasi', 'route_name' => 'unit-bisnis.admin-gu.lembar-kerja.index', 'module_key' => 'admin_gu.lembar_kerja', 'group_key' => 'admin_gu', 'group_label' => 'Admin Gudang Umum', 'icon' => 'clipboard-check', 'navigation_permission' => 'admin_gu.lembar_kerja.read', 'permissions' => ['admin_gu.lembar_kerja.read', 'admin_gu.lembar_kerja.create']],
            ['key' => 'unit.admin.po', 'label' => 'PO Gudang Umum', 'route_name' => 'unit-bisnis.po.index', 'module_key' => 'admin_gu.po', 'group_key' => 'admin_gu', 'group_label' => 'Admin Gudang Umum', 'icon' => 'receipt', 'navigation_permission' => 'admin_gu.po.read', 'permissions' => ['admin_gu.po.read', 'admin_gu.po.create']],
            ['key' => 'unit.admin.stok', 'label' => 'Stok Unit', 'route_name' => 'unit-bisnis.stok.index', 'module_key' => 'admin_gu.stok', 'group_key' => 'admin_gu', 'group_label' => 'Admin Gudang Umum', 'icon' => 'box', 'navigation_permission' => 'admin_gu.stok.read', 'permissions' => ['admin_gu.stok.read', 'admin_gu.stok.import', 'admin_gu.stok.export', 'admin_gu.stok.update', 'admin_gu.stok.delete']],
            ['key' => 'unit.admin.transfer', 'label' => 'Penerimaan Transfer Store', 'route_name' => 'unit-bisnis.admin-gu.pemindahan.index', 'module_key' => 'admin_gu.pemindahan', 'group_key' => 'admin_gu', 'group_label' => 'Admin Gudang Umum', 'icon' => 'arrows', 'navigation_permission' => 'admin_gu.pemindahan.read', 'permissions' => ['admin_gu.pemindahan.read']],
            ['key' => 'unit.opname', 'label' => 'Stok Opname', 'route_name' => 'unit-bisnis.admin-gu.stok-opname.index', 'module_key' => 'admin_gu.stok_opname', 'group_key' => 'admin_gu', 'group_label' => 'Admin Gudang Umum', 'icon' => 'clipboard-check', 'navigation_permission' => 'admin_gu.stok_opname.read', 'permissions' => ['admin_gu.stok_opname.read', 'admin_gu.stok_opname.create', 'admin_gu.stok_opname.update']],
            ['key' => 'unit.admin.pengembalian', 'label' => 'Pengembalian Sisa', 'route_name' => 'unit-bisnis.admin-gu.pengembalian.index', 'module_key' => 'admin_gu.pengembalian', 'group_key' => 'admin_gu', 'group_label' => 'Admin Gudang Umum', 'icon' => 'history', 'navigation_permission' => 'admin_gu.pengembalian.read', 'permissions' => ['admin_gu.pengembalian.read', 'admin_gu.pengembalian.create']],
            ['key' => 'unit.admin.periode', 'label' => 'Periode & Penutupan', 'route_name' => 'unit-bisnis.admin-gu.periode.index', 'module_key' => 'admin_gu.periode', 'group_key' => 'admin_gu', 'group_label' => 'Admin Gudang Umum', 'icon' => 'checklist', 'navigation_permission' => 'admin_gu.periode.read', 'permissions' => ['admin_gu.periode.read', 'admin_gu.periode.close']],
            ['key' => 'unit.laporan', 'label' => 'Laporan Unit', 'route_name' => 'unit-bisnis.admin-gu.laporan.index', 'module_key' => 'admin_gu.laporan', 'group_key' => 'admin_gu', 'group_label' => 'Admin Gudang Umum', 'icon' => 'chart', 'navigation_permission' => 'admin_gu.laporan.read', 'permissions' => ['admin_gu.laporan.read', 'admin_gu.laporan.export']],

            ['key' => 'unit.recording.dashboard', 'label' => 'Dashboard Recording GU', 'route_name' => 'unit-bisnis.recording-gu.dashboard', 'module_key' => 'recording_gu', 'group_key' => 'recording_gu', 'group_label' => 'Recording Gudang Umum', 'icon' => 'dashboard', 'navigation_permission' => 'recording_gu.dashboard', 'permissions' => ['recording_gu.dashboard']],
            ['key' => 'unit.recording.stok', 'label' => 'Stok Unit (Lihat)', 'route_name' => 'unit-bisnis.stok.index', 'module_key' => 'recording_gu.stok', 'group_key' => 'recording_gu', 'group_label' => 'Recording Gudang Umum', 'icon' => 'box', 'navigation_permission' => 'recording_gu.stok.read', 'permissions' => ['recording_gu.stok.read']],
            ['key' => 'unit.recording.po', 'label' => 'PO Internal Store', 'route_name' => 'unit-bisnis.po.index', 'module_key' => 'recording_gu.po', 'group_key' => 'recording_gu', 'group_label' => 'Recording Gudang Umum', 'icon' => 'receipt', 'navigation_permission' => 'recording_gu.po.read', 'permissions' => ['recording_gu.po.read', 'recording_gu.po.create']],
            ['key' => 'unit.penerimaan', 'label' => 'Monitoring Penerimaan', 'route_name' => 'unit-bisnis.recording-gu.penerimaan.index', 'module_key' => 'recording_gu.penerimaan', 'group_key' => 'recording_gu', 'group_label' => 'Recording Gudang Umum', 'icon' => 'receipt', 'navigation_permission' => 'recording_gu.penerimaan.read', 'permissions' => ['recording_gu.penerimaan.read']],
            ['key' => 'unit.pengeluaran', 'label' => 'Catat Pengeluaran (BPB)', 'route_name' => 'unit-bisnis.recording-gu.pengeluaran.index', 'module_key' => 'recording_gu.pengeluaran', 'group_key' => 'recording_gu', 'group_label' => 'Recording Gudang Umum', 'icon' => 'truck', 'navigation_permission' => 'recording_gu.pengeluaran.read', 'permissions' => ['recording_gu.pengeluaran.read', 'recording_gu.pengeluaran.create']],
            ['key' => 'unit.recording.pengembalian', 'label' => 'Pengembalian Fisik', 'route_name' => 'unit-bisnis.recording-gu.pengembalian.index', 'module_key' => 'recording_gu.pengembalian', 'group_key' => 'recording_gu', 'group_label' => 'Recording Gudang Umum', 'icon' => 'history', 'navigation_permission' => 'recording_gu.pengembalian.read', 'permissions' => ['recording_gu.pengembalian.read', 'recording_gu.pengembalian.create']],
        ];
    }
}
