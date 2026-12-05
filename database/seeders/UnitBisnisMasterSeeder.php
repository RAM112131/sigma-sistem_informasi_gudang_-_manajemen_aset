<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\UnitBisnis;
use Illuminate\Database\Seeder;

class UnitBisnisMasterSeeder extends Seeder
{
    public function run(): void
    {
        $units = [
            [
                'kode' => 'STORE',
                'nama' => 'Tamanhati Store',
                'jenis' => 'store',
                'alamat' => 'Unit Bisnis Tamanhati Store',
                'keterangan' => 'Unit bisnis sentral yang dikelola AdminStore.',
                'is_aktif' => true,
            ],
            [
                'kode' => 'SUKAHATI',
                'nama' => 'Sukahati',
                'jenis' => 'gudang_umum',
                'alamat' => 'Unit Bisnis Sukahati',
                'keterangan' => 'Unit bisnis dengan proses Gudang Umum (RecordingGU & AdminGU).',
                'is_aktif' => true,
            ],
        ];

        foreach ($units as $unit) {
            UnitBisnis::query()->updateOrCreate(
                ['kode' => $unit['kode']],
                $unit,
            );
        }
    }
}
