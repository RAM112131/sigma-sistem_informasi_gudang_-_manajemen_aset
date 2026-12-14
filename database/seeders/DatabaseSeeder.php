<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

require_once __DIR__.'/UnitBisnisSeeder.php';

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database in modular sequence.
     */
    public function run(): void
    {
        // Role permissions must exist before users receive assignments.
        $this->call([
            RolePermissionSeeder::class,
            UnitBisnisMasterSeeder::class,
            UserSeeder::class,
            SatuanSeeder::class,
            KategoriSeeder::class,
            DivisiPemintaSeeder::class,
            BarangSeeder::class,
            StoreTransaksiSeeder::class,
            UnitBisnisSeeder::class,
        ]);
    }
}
