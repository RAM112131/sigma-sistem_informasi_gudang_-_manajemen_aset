<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\KategoriBarang;
use Illuminate\Database\Seeder;

class KategoriSeeder extends Seeder
{
    /**
     * Run the database seeds for KategoriBarang (Item Categories).
     */
    public function run(): void
    {
        foreach ([
            'Bumbu & Bahan Olahan',
            'Bahan Pelengkap & Kemasan',
            'Karkas Ayam & Parting Sukahati',
            'Produk Olahan Frozen Ritel',
            'Ayam Pejantan & Ceker Tamansari',
        ] as $nama) {
            KategoriBarang::firstOrCreate(
                ['nama' => $nama],
                ['is_aktif' => true]
            );
        }
    }
}
