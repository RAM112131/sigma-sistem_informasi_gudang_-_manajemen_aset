<?php

declare(strict_types=1);

namespace App\Services\Portal;

use Illuminate\Support\Facades\Route;

final class LandingModuleCatalog
{
    public function activeModules(): array
    {
        return array_values(array_filter(
            $this->modules(),
            static fn (array $module): bool => Route::has($module['route']),
        ));
    }

    private function modules(): array
    {
        return [
            [
                'nama' => 'Master Data Global',
                'deskripsi' => 'Kelola barang global, kategori, satuan, supplier, divisi/penerima, dan lokasi penyimpanan.',
                'ikon' => 'database',
                'kategori' => 'katalog',
                'route' => 'master.barang.index',
            ],
            [
                'nama' => 'Stok & Kartu Stok',
                'deskripsi' => 'Pantau akses unit aktif, saldo persediaan, minimum stok, mutasi, dan impor stok awal.',
                'ikon' => 'layers',
                'kategori' => 'katalog',
                'route' => 'unit-bisnis.stok.index',
            ],
            [
                'nama' => 'Penerimaan Aktual',
                'deskripsi' => 'Catat barang datang dari supplier atau pengiriman Store dengan referensi PR/PO eksternal.',
                'ikon' => 'truck-incoming',
                'kategori' => 'transaksi',
                'route' => 'store.penerimaan.index',
            ],
            [
                'nama' => 'Pengeluaran Barang',
                'deskripsi' => 'Catat pengeluaran ke divisi/area, karyawan, maupun unit lain dalam satu entri sistem.',
                'ikon' => 'truck-outgoing',
                'kategori' => 'transaksi',
                'route' => 'store.pengeluaran.index',
            ],
            [
                'nama' => 'Pengembalian Sisa',
                'deskripsi' => 'Catat barang sisa layak, rusak, atau karantina beserta referensi pengeluaran asal.',
                'ikon' => 'return',
                'kategori' => 'transaksi',
                'route' => 'unit-bisnis.admin-gu.pengembalian.index',
            ],
            [
                'nama' => 'Lembar Kerja Harian',
                'deskripsi' => 'Kelola pencatatan harian, kalkulasi persediaan dan HPP, serta pemantauan stok fisik.',
                'ikon' => 'clipboard-check',
                'kategori' => 'kontrol',
                'route' => 'unit-bisnis.admin-gu.lembar-kerja.index',
            ],
            [
                'nama' => 'Stok Opname & Periode',
                'deskripsi' => 'Input hitung fisik, tinjauan selisih, penyesuaian berizin, dan penutupan periode.',
                'ikon' => 'checklist',
                'kategori' => 'kontrol',
                'route' => 'unit-bisnis.admin-gu.stok-opname.index',
            ],
            [
                'nama' => 'Laporan & Rekapitulasi',
                'deskripsi' => 'Rekap penerimaan, pengeluaran, persediaan/HPP, kebutuhan pengadaan, dan ekspor data.',
                'ikon' => 'chart-bar',
                'kategori' => 'kontrol',
                'route' => 'unit-bisnis.admin-gu.laporan.index',
            ],
        ];
    }
}
