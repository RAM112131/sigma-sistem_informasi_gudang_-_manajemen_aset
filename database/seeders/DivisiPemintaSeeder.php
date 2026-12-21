<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\DivisiPeminta;
use App\Models\UnitBisnis;
use Illuminate\Database\Seeder;

class DivisiPemintaSeeder extends Seeder
{
    public function run(): void
    {
        $unit = UnitBisnis::query()->where('kode', 'SKH')->first()
            ?? UnitBisnis::query()->where('nama', 'Sukahati')->first()
            ?? UnitBisnis::query()->first();

        if (! $unit instanceof UnitBisnis) {
            return;
        }

        $divisiList = [
            'Area Jeroan',
            'Boneless',
            'Pengarungan',
            'Parman A',
            'Parman B',
            'Parman C',
            'Parman D',
            'Parman E',
            'Parman F',
            'Gudang Fresh',
            'Gudang Frozen',
            'TMS',
            'Whole',
            'Keuangan',
            'Fakturis',
            'Klasifikasi',
            'Area Kotor',
            'Produksi',
            'Sanitasi/Kebersihan',
            'Pengairan',
            'Kordinator GA',
            'Teknisi',
            'Satpam',
            'Loading',
            'Usus',
            'Karkas',
            'RPA',
        ];

        foreach ($divisiList as $nama) {
            DivisiPeminta::query()->updateOrCreate(
                ['unit_bisnis_id' => $unit->id, 'nama' => $nama],
                ['is_aktif' => true]
            );
        }
    }
}
