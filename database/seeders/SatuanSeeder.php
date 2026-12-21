<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Satuan;
use Illuminate\Database\Seeder;

class SatuanSeeder extends Seeder
{
    public function run(): void
    {
        $satuans = [
            'Balok',
            'Batang',
            'Botol',
            'Box',
            'Buah',
            'Buku',
            'Bungkus',
            'Dus',
            'Ekor',
            'Galon',
            'Gram',
            'Kaleng',
            'Kilogram',
            'Lembar',
            'Liter',
            'Meter',
            'Mililiter',
            'Pack',
            'Pasang',
            'Pieces',
            'Rim',
            'Roll',
            'Set',
            'Tabung',
        ];

        foreach ($satuans as $nama) {
            Satuan::query()->firstOrCreate(
                ['nama' => $nama],
                ['nama_panjang' => $nama, 'is_aktif' => true],
            );
        }
    }
}
