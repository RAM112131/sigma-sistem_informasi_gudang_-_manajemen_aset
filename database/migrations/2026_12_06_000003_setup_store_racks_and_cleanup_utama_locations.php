<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('lokasi_penyimpanan') || ! Schema::hasTable('unit_bisnis')) {
            return;
        }

        $now = now();

        $utamaLocationIds = DB::table('lokasi_penyimpanan')
            ->where(function ($q): void {
                $q->where('kode', 'UTAMA')
                    ->orWhereRaw('LOWER(nama) = ?', ['gudang utama']);
            })
            ->pluck('id')
            ->all();

        if ($utamaLocationIds !== []) {
            if (Schema::hasTable('stoks')) {
                DB::table('stoks')
                    ->whereIn('lokasi_id', $utamaLocationIds)
                    ->update(['lokasi_id' => null]);
            }

            if (Schema::hasTable('mutasi_stoks')) {
                DB::table('mutasi_stoks')
                    ->whereIn('lokasi_id', $utamaLocationIds)
                    ->update(['lokasi_id' => null]);
            }

            DB::table('lokasi_penyimpanan')
                ->whereIn('id', $utamaLocationIds)
                ->delete();
        }

        $storeUnit = DB::table('unit_bisnis')
            ->where(function ($q): void {
                $q->whereRaw('LOWER(nama) LIKE ?', ['%store%']);
            })
            ->where('is_aktif', true)
            ->orderBy('id')
            ->first(['id']);

        if (! $storeUnit) {
            return;
        }

        foreach ([
            ['kode' => 'RAK-A', 'nama' => 'Rak A', 'keterangan' => 'Rak penyimpanan A'],
            ['kode' => 'RAK-B', 'nama' => 'Rak B', 'keterangan' => 'Rak penyimpanan B'],
            ['kode' => 'RAK-C', 'nama' => 'Rak C', 'keterangan' => 'Rak penyimpanan C'],
        ] as $rack) {
            $exists = DB::table('lokasi_penyimpanan')
                ->where('unit_bisnis_id', $storeUnit->id)
                ->where('kode', $rack['kode'])
                ->exists();

            if (! $exists) {
                DB::table('lokasi_penyimpanan')->insert([
                    'unit_bisnis_id' => $storeUnit->id,
                    'kode' => $rack['kode'],
                    'nama' => $rack['nama'],
                    'keterangan' => $rack['keterangan'],
                    'is_aktif' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        // Forward cleanup and default Store rack initialization.
    }
};
