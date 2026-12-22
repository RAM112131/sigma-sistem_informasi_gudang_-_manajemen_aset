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
                'nama' => 'Master Barang',
                'deskripsi' => 'Kelola katalog barang beserta kategori, satuan, dan pendaftaran gudang.',
                'ikon' => 'database',
                'kategori' => 'master',
                'route' => 'master.barang.index',
            ],
            [
                'nama' => 'Stok Gudang Store',
                'deskripsi' => 'Lihat saldo, alokasi, kartu stok, dan status barang pada Gudang Store.',
                'ikon' => 'store',
                'kategori' => 'store',
                'route' => 'store.stok.index',
            ],
            [
                'nama' => 'Penerimaan Barang',
                'deskripsi' => 'Catat penerimaan barang pada Gudang Store beserta riwayat dan dokumennya.',
                'ikon' => 'truck-incoming',
                'kategori' => 'store',
                'route' => 'store.penerimaan.index',
            ],
            [
                'nama' => 'Distribusi Barang',
                'deskripsi' => 'Kelola permintaan unit, pengeluaran stok, dan histori pengiriman dari Gudang Store.',
                'ikon' => 'truck-outgoing',
                'kategori' => 'store',
                'route' => 'store.pengeluaran.index',
            ],
            [
                'nama' => 'Stok Barang',
                'deskripsi' => 'Pantau persediaan, kartu stok, import data awal, dan status stok unit bisnis.',
                'ikon' => 'layers',
                'kategori' => 'unit_bisnis',
                'route' => 'unit-bisnis.stok.index',
            ],
            [
                'nama' => 'Stok Opname Bulanan',
                'deskripsi' => 'Catat stok opname, selisih, draf, reset, penerapan, dan berita acara.',
                'ikon' => 'clipboard-check',
                'kategori' => 'unit_bisnis',
                'route' => 'unit-bisnis.admin-gu.stok-opname.index',
            ],
            [
                'nama' => 'Rekapitulasi Laporan Matriks',
                'deskripsi' => 'Lihat rekap laporan pemasukan, pengeluaran, stok, dan hasil matriks gudang.',
                'ikon' => 'chart-bar',
                'kategori' => 'unit_bisnis',
                'route' => 'unit-bisnis.admin-gu.laporan.index',
            ],
        ];
    }
}
