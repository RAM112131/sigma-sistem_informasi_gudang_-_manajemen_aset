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
                'nama' => 'Master Data & Katalog',
                'deskripsi' => 'Kelola katalog barang, kategori, satuan, area penyimpanan, dan data supplier.',
                'ikon' => 'database',
                'kategori' => 'katalog',
                'route' => 'master.barang.index',
            ],
            [
                'nama' => 'Manajemen Stok',
                'deskripsi' => 'Pantau saldo persediaan, lokasi rak, stok minimum, dan histori kartu stok.',
                'ikon' => 'layers',
                'kategori' => 'katalog',
                'route' => 'unit-bisnis.stok.index',
            ],
            [
                'nama' => 'Penerimaan Barang',
                'deskripsi' => 'Catat barang masuk dari supplier atau transfer beserta dokumen dan riwayatnya.',
                'ikon' => 'truck-incoming',
                'kategori' => 'transaksi',
                'route' => 'store.penerimaan.index',
            ],
            [
                'nama' => 'Pengeluaran & Distribusi',
                'deskripsi' => 'Catat pengeluaran ke divisi/area, karyawan, unit lain, dan distribusi antar gudang.',
                'ikon' => 'truck-outgoing',
                'kategori' => 'transaksi',
                'route' => 'store.pengeluaran.index',
            ],
            [
                'nama' => 'Pengembalian Barang',
                'deskripsi' => 'Catat pengembalian fisik sisa barang agar kembali tercatat di persediaan.',
                'ikon' => 'return',
                'kategori' => 'transaksi',
                'route' => 'unit-bisnis.admin-gu.pengembalian.index',
            ],
            [
                'nama' => 'Lembar Kerja Harian',
                'deskripsi' => 'Pencatatan penerimaan, pengeluaran, kalkulasi stok/HPP harian, dan stok fisik.',
                'ikon' => 'clipboard-check',
                'kategori' => 'kontrol',
                'route' => 'unit-bisnis.admin-gu.lembar-kerja.index',
            ],
            [
                'nama' => 'Stok Opname & Periode',
                'deskripsi' => 'Catat opname fisik, selisih, berita acara, serta penutupan periode stok.',
                'ikon' => 'checklist',
                'kategori' => 'kontrol',
                'route' => 'unit-bisnis.admin-gu.stok-opname.index',
            ],
            [
                'nama' => 'Laporan & Rekapitulasi',
                'deskripsi' => 'Lihat rekap pemasukan, pengeluaran, laporan matriks gudang, dan ekspor data.',
                'ikon' => 'chart-bar',
                'kategori' => 'kontrol',
                'route' => 'unit-bisnis.admin-gu.laporan.index',
            ],
        ];
    }
}
