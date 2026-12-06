<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\LokasiPenyimpanan;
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

        $storeUnit = null;

        foreach ($units as $unit) {
            $record = UnitBisnis::query()->updateOrCreate(
                ['nama' => $unit['nama']],
                $unit,
            );

            if ($unit['nama'] === 'Tamanhati Store') {
                $storeUnit = $record;
            }
        }

        if ($storeUnit instanceof UnitBisnis) {
            foreach ([
                ['kode' => 'RAK-A', 'nama' => 'Rak A', 'keterangan' => 'Rak penyimpanan A'],
                ['kode' => 'RAK-B', 'nama' => 'Rak B', 'keterangan' => 'Rak penyimpanan B'],
                ['kode' => 'RAK-C', 'nama' => 'Rak C', 'keterangan' => 'Rak penyimpanan C'],
            ] as $rack) {
                LokasiPenyimpanan::query()->firstOrCreate(
                    [
                        'unit_bisnis_id' => $storeUnit->id,
                        'kode' => $rack['kode'],
                    ],
                    [
                        'nama' => $rack['nama'],
                        'keterangan' => $rack['keterangan'],
                        'is_aktif' => true,
                    ],
                );
            }
        }
    }
}
