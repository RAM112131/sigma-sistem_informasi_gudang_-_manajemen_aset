<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Menu;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class MenuSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            foreach ($this->definitions() as $definition) {
                $permissions = $definition['permissions'];
                $navigationPermission = $definition['navigation_permission'];
                unset($definition['permissions'], $definition['navigation_permission']);

                $menu = Menu::query()->updateOrCreate(
                    ['key' => $definition['key']],
                    $definition,
                );

                foreach ($permissions as $permissionName) {
                    $menu->permissionDefinitions()->updateOrCreate(
                        [
                            'permission_name' => $permissionName,
                            'guard_name' => 'web',
                        ],
                        [
                            'is_navigation' => $permissionName === $navigationPermission,
                        ],
                    );
                }
            }
        });
    }

    /**
     * @return list<array{
     *     key: string,
     *     label: string,
     *     route_name: string,
     *     module_key: string,
     *     group_key: string,
     *     group_label: string,
     *     icon: string,
     *     sort_order: int,
     *     required_roles: ?array,
     *     is_active: bool,
     *     navigation_permission: string,
     *     permissions: list<string>
     * }>
     */
    private function definitions(): array
    {
        return [
            ['key' => 'admin.dashboard', 'label' => 'Dashboard Super Admin', 'route_name' => 'admin.dashboard', 'module_key' => 'admin', 'group_key' => 'admin', 'group_label' => 'Administrasi Sistem', 'icon' => 'dashboard', 'sort_order' => 10, 'required_roles' => null, 'is_active' => true, 'navigation_permission' => 'admin.dashboard', 'permissions' => ['admin.dashboard']],
            ['key' => 'admin.users', 'label' => 'Manajemen Pengguna', 'route_name' => 'admin.users.index', 'module_key' => 'admin.users', 'group_key' => 'admin', 'group_label' => 'Administrasi Sistem', 'icon' => 'users', 'sort_order' => 20, 'required_roles' => null, 'is_active' => true, 'navigation_permission' => 'admin.users.read', 'permissions' => ['admin.users.read', 'admin.users.create', 'admin.users.update', 'admin.users.delete']],
            ['key' => 'admin.roles', 'label' => 'Role & Permission', 'route_name' => 'admin.roles.index', 'module_key' => 'admin.roles', 'group_key' => 'admin', 'group_label' => 'Administrasi Sistem', 'icon' => 'shield', 'sort_order' => 30, 'required_roles' => null, 'is_active' => true, 'navigation_permission' => 'admin.roles.read', 'permissions' => ['admin.roles.read', 'admin.roles.create', 'admin.roles.update', 'admin.roles.delete']],
            ['key' => 'admin.permissions', 'label' => 'Katalog Permission', 'route_name' => 'admin.permissions.index', 'module_key' => 'admin.permissions', 'group_key' => 'admin', 'group_label' => 'Administrasi Sistem', 'icon' => 'shield', 'sort_order' => 40, 'required_roles' => null, 'is_active' => true, 'navigation_permission' => 'admin.permissions.read', 'permissions' => ['admin.permissions.read', 'admin.permissions.sync', 'admin.permissions.delete']],
            ['key' => 'admin.gudang', 'label' => 'Master Gudang (integrasi SIGMA2)', 'route_name' => 'admin.gudang.index', 'module_key' => 'admin.gudang', 'group_key' => 'admin', 'group_label' => 'Administrasi Sistem', 'icon' => 'warehouse', 'sort_order' => 50, 'required_roles' => null, 'is_active' => true, 'navigation_permission' => 'admin.gudang.read', 'permissions' => ['admin.gudang.read', 'admin.gudang.create', 'admin.gudang.update', 'admin.gudang.delete']],
            ['key' => 'admin.activity-log', 'label' => 'Log Aktivitas', 'route_name' => 'admin.activity-log.index', 'module_key' => 'admin.activity-log', 'group_key' => 'admin', 'group_label' => 'Administrasi Sistem', 'icon' => 'history', 'sort_order' => 60, 'required_roles' => null, 'is_active' => true, 'navigation_permission' => 'admin.activity-log.read', 'permissions' => ['admin.activity-log.read']],
            ['key' => 'admin.system-recovery', 'label' => 'Pemulihan Database', 'route_name' => 'admin.system-recovery.index', 'module_key' => 'admin.system-recovery', 'group_key' => 'admin', 'group_label' => 'Administrasi Sistem', 'icon' => 'database', 'sort_order' => 70, 'required_roles' => null, 'is_active' => true, 'navigation_permission' => 'admin.system-recovery.restore', 'permissions' => ['admin.system-recovery.restore']],
            ['key' => 'master.barang', 'label' => 'Master Barang', 'route_name' => 'master.barang.index', 'module_key' => 'barang', 'group_key' => 'master', 'group_label' => 'Master Data & Katalog', 'icon' => 'box', 'sort_order' => 110, 'required_roles' => null, 'is_active' => true, 'navigation_permission' => 'barang.read', 'permissions' => ['barang.read', 'barang.create', 'barang.update', 'barang.delete', 'barang.import', 'area.read', 'area.create', 'area.update', 'area.delete']],
            ['key' => 'master.kategori', 'label' => 'Kategori Barang', 'route_name' => 'master.kategori.index', 'module_key' => 'kategori', 'group_key' => 'master', 'group_label' => 'Master Data & Katalog', 'icon' => 'tag', 'sort_order' => 120, 'required_roles' => null, 'is_active' => true, 'navigation_permission' => 'kategori.read', 'permissions' => ['kategori.read', 'kategori.create', 'kategori.update', 'kategori.delete']],
            ['key' => 'master.satuan', 'label' => 'Satuan Barang', 'route_name' => 'master.satuan.index', 'module_key' => 'satuan', 'group_key' => 'master', 'group_label' => 'Master Data & Katalog', 'icon' => 'ruler', 'sort_order' => 130, 'required_roles' => null, 'is_active' => true, 'navigation_permission' => 'satuan.read', 'permissions' => ['satuan.read', 'satuan.create', 'satuan.update', 'satuan.delete']],
            ['key' => 'master.import', 'label' => 'Impor Master Barang', 'route_name' => 'master.barang.import.index', 'module_key' => 'barang', 'group_key' => 'master', 'group_label' => 'Master Data & Katalog', 'icon' => 'upload', 'sort_order' => 140, 'required_roles' => null, 'is_active' => true, 'navigation_permission' => 'barang.import', 'permissions' => ['barang.read', 'barang.create', 'barang.update', 'barang.delete', 'barang.import']],
            ['key' => 'store.dashboard', 'label' => 'Dashboard Store', 'route_name' => 'store.dashboard', 'module_key' => 'store', 'group_key' => 'store', 'group_label' => 'Operasional Store', 'icon' => 'dashboard', 'sort_order' => 210, 'required_roles' => null, 'is_active' => true, 'navigation_permission' => 'store.dashboard', 'permissions' => ['store.dashboard', 'store.read', 'store.create', 'store.distribusi', 'store.penerimaan']],
            ['key' => 'store.stok', 'label' => 'Stok Gudang Store', 'route_name' => 'store.stok.index', 'module_key' => 'store_stok', 'group_key' => 'store', 'group_label' => 'Operasional Store', 'icon' => 'layers', 'sort_order' => 220, 'required_roles' => null, 'is_active' => true, 'navigation_permission' => 'store_stok.read', 'permissions' => ['store_stok.read', 'store_stok.create', 'store.read', 'stok_awal.import']],
            ['key' => 'store.penerimaan', 'label' => 'Penerimaan Store', 'route_name' => 'store.penerimaan.index', 'module_key' => 'store_penerimaan', 'group_key' => 'store', 'group_label' => 'Operasional Store', 'icon' => 'receipt', 'sort_order' => 230, 'required_roles' => null, 'is_active' => true, 'navigation_permission' => 'store_penerimaan.read', 'permissions' => ['store_penerimaan.read', 'store_penerimaan.create', 'store_penerimaan.update', 'store_penerimaan.delete', 'store.read', 'store.penerimaan', 'store.create']],
            ['key' => 'store.distribusi', 'label' => 'Distribusi Store', 'route_name' => 'store.pengeluaran.index', 'module_key' => 'store_pengeluaran', 'group_key' => 'store', 'group_label' => 'Operasional Store', 'icon' => 'truck', 'sort_order' => 240, 'required_roles' => null, 'is_active' => true, 'navigation_permission' => 'store_pengeluaran.read', 'permissions' => ['store_pengeluaran.read', 'store_pengeluaran.create', 'store_pengeluaran.update', 'store_pengeluaran.delete', 'store.distribusi']],
            ['key' => 'store.laporan', 'label' => 'Laporan Store', 'route_name' => 'store.laporan.index', 'module_key' => 'store_laporan', 'group_key' => 'store', 'group_label' => 'Operasional Store', 'icon' => 'chart', 'sort_order' => 250, 'required_roles' => null, 'is_active' => true, 'navigation_permission' => 'store_laporan.read', 'permissions' => ['store_laporan.read', 'store_laporan.export']],
            ['key' => 'unit.admin.dashboard', 'label' => 'Dashboard Admin GU', 'route_name' => 'unit-bisnis.admin-gu.dashboard', 'module_key' => 'admin_gu', 'group_key' => 'admin_gu', 'group_label' => 'Admin Gudang Umum', 'icon' => 'dashboard', 'sort_order' => 310, 'required_roles' => null, 'is_active' => true, 'navigation_permission' => 'admin_gu.dashboard', 'permissions' => ['admin_gu.dashboard']],
            ['key' => 'unit.admin.stok', 'label' => 'Stok Unit', 'route_name' => 'unit-bisnis.stok.index', 'module_key' => 'admin_gu.stok', 'group_key' => 'admin_gu', 'group_label' => 'Admin Gudang Umum', 'icon' => 'box', 'sort_order' => 320, 'required_roles' => null, 'is_active' => true, 'navigation_permission' => 'admin_gu.stok.read', 'permissions' => ['admin_gu.stok.read', 'admin_gu.stok.import', 'admin_gu.stok.export', 'admin_gu.stok.update', 'admin_gu.stok.delete']],
            ['key' => 'unit.permintaan', 'label' => 'Permintaan Barang', 'route_name' => 'unit-bisnis.admin-gu.permintaan.index', 'module_key' => 'admin_gu.permintaan_barang', 'group_key' => 'admin_gu', 'group_label' => 'Admin Gudang Umum', 'icon' => 'clipboard', 'sort_order' => 330, 'required_roles' => null, 'is_active' => true, 'navigation_permission' => 'admin_gu.permintaan_barang.read', 'permissions' => ['admin_gu.permintaan_barang.read', 'admin_gu.permintaan_barang.create']],
            ['key' => 'unit.admin.transfer', 'label' => 'Pemantauan Transfer', 'route_name' => 'unit-bisnis.admin-gu.pemindahan.index', 'module_key' => 'admin_gu.pemindahan', 'group_key' => 'admin_gu', 'group_label' => 'Admin Gudang Umum', 'icon' => 'arrows', 'sort_order' => 340, 'required_roles' => null, 'is_active' => true, 'navigation_permission' => 'admin_gu.pemindahan.read', 'permissions' => ['admin_gu.pemindahan.read']],
            ['key' => 'unit.opname', 'label' => 'Stok Opname', 'route_name' => 'unit-bisnis.admin-gu.stok-opname.index', 'module_key' => 'admin_gu.stok_opname', 'group_key' => 'admin_gu', 'group_label' => 'Admin Gudang Umum', 'icon' => 'clipboard-check', 'sort_order' => 350, 'required_roles' => null, 'is_active' => true, 'navigation_permission' => 'admin_gu.stok_opname.read', 'permissions' => ['admin_gu.stok_opname.read', 'admin_gu.stok_opname.create', 'admin_gu.stok_opname.update']],
            ['key' => 'unit.laporan', 'label' => 'Laporan Unit', 'route_name' => 'unit-bisnis.admin-gu.laporan.index', 'module_key' => 'admin_gu.laporan', 'group_key' => 'admin_gu', 'group_label' => 'Admin Gudang Umum', 'icon' => 'chart', 'sort_order' => 360, 'required_roles' => null, 'is_active' => true, 'navigation_permission' => 'admin_gu.laporan.read', 'permissions' => ['admin_gu.laporan.read', 'admin_gu.laporan.export']],
            ['key' => 'unit.reconcile.receipt', 'label' => 'Rekonsiliasi Penerimaan', 'route_name' => 'unit-bisnis.admin-gu.rekonsiliasi-penerimaan.index', 'module_key' => 'admin_gu.rekonsiliasi_penerimaan', 'group_key' => 'admin_gu', 'group_label' => 'Admin Gudang Umum', 'icon' => 'checklist', 'sort_order' => 370, 'required_roles' => null, 'is_active' => true, 'navigation_permission' => 'admin_gu.rekonsiliasi_penerimaan.read', 'permissions' => ['admin_gu.rekonsiliasi_penerimaan.read', 'admin_gu.rekonsiliasi_penerimaan.update']],
            ['key' => 'unit.reconcile.issue', 'label' => 'Rekonsiliasi Pengeluaran', 'route_name' => 'unit-bisnis.admin-gu.rekonsiliasi-pengeluaran.index', 'module_key' => 'admin_gu.rekonsiliasi_pengeluaran', 'group_key' => 'admin_gu', 'group_label' => 'Admin Gudang Umum', 'icon' => 'checklist', 'sort_order' => 380, 'required_roles' => null, 'is_active' => true, 'navigation_permission' => 'admin_gu.rekonsiliasi_pengeluaran.read', 'permissions' => ['admin_gu.rekonsiliasi_pengeluaran.read', 'admin_gu.rekonsiliasi_pengeluaran.update']],
            ['key' => 'unit.recording.dashboard', 'label' => 'Dashboard Recording GU', 'route_name' => 'unit-bisnis.recording-gu.dashboard', 'module_key' => 'recording_gu', 'group_key' => 'recording_gu', 'group_label' => 'Recording Gudang Umum', 'icon' => 'dashboard', 'sort_order' => 410, 'required_roles' => null, 'is_active' => true, 'navigation_permission' => 'recording_gu.dashboard', 'permissions' => ['recording_gu.dashboard']],
            ['key' => 'unit.recording.stok', 'label' => 'Stok Unit (Lihat)', 'route_name' => 'unit-bisnis.stok.index', 'module_key' => 'recording_gu.stok', 'group_key' => 'recording_gu', 'group_label' => 'Recording Gudang Umum', 'icon' => 'box', 'sort_order' => 420, 'required_roles' => null, 'is_active' => true, 'navigation_permission' => 'recording_gu.stok.read', 'permissions' => ['recording_gu.stok.read']],
            ['key' => 'unit.penerimaan', 'label' => 'Pencatatan Penerimaan', 'route_name' => 'unit-bisnis.recording-gu.penerimaan.index', 'module_key' => 'recording_gu.penerimaan', 'group_key' => 'recording_gu', 'group_label' => 'Recording Gudang Umum', 'icon' => 'receipt', 'sort_order' => 430, 'required_roles' => null, 'is_active' => true, 'navigation_permission' => 'recording_gu.penerimaan.read', 'permissions' => ['recording_gu.penerimaan.read', 'recording_gu.penerimaan.create']],
            ['key' => 'unit.pengeluaran', 'label' => 'Pencatatan Pengeluaran', 'route_name' => 'unit-bisnis.recording-gu.pengeluaran.index', 'module_key' => 'recording_gu.pengeluaran', 'group_key' => 'recording_gu', 'group_label' => 'Recording Gudang Umum', 'icon' => 'truck', 'sort_order' => 440, 'required_roles' => null, 'is_active' => true, 'navigation_permission' => 'recording_gu.pengeluaran.read', 'permissions' => ['recording_gu.pengeluaran.read', 'recording_gu.pengeluaran.create']],
            ['key' => 'unit.recording.transfer', 'label' => 'Konfirmasi Transfer', 'route_name' => 'unit-bisnis.pemindahan.index', 'module_key' => 'recording_gu.pemindahan', 'group_key' => 'recording_gu', 'group_label' => 'Recording Gudang Umum', 'icon' => 'arrows', 'sort_order' => 450, 'required_roles' => null, 'is_active' => true, 'navigation_permission' => 'recording_gu.pemindahan.receive', 'permissions' => ['recording_gu.pemindahan.receive']],
            ['key' => 'unit.recording.retur', 'label' => 'Pengembalian Sisa', 'route_name' => 'unit-bisnis.recording-gu.pengeluaran.index', 'module_key' => 'recording_gu.retur', 'group_key' => 'recording_gu', 'group_label' => 'Recording Gudang Umum', 'icon' => 'receipt', 'sort_order' => 460, 'required_roles' => null, 'is_active' => true, 'navigation_permission' => 'recording_gu.retur.read', 'permissions' => ['recording_gu.retur.read', 'recording_gu.retur.create']],
        ];
    }
}
