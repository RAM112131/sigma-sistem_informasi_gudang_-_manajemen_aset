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
                'nama' => 'Tamanhati Store',
                'alamat' => 'Unit Bisnis Tamanhati Store',
                'keterangan' => 'Unit bisnis sentral yang dikelola AdminStore.',
                'is_aktif' => true,
            ],
            [
                'nama' => 'Sukahati',
                'alamat' => 'Unit Bisnis Sukahati',
                'keterangan' => 'Unit bisnis dengan proses Gudang Umum (RecordingGU & AdminGU).',
                'is_aktif' => true,
            ],
        ];

        foreach ($units as $unit) {
            UnitBisnis::query()->updateOrCreate(
                ['nama' => $unit['nama']],
                $unit,
            );
        }
    }
}
