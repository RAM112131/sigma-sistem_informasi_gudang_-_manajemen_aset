<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('stok_awals');

        if (! Schema::hasTable('stoks')) {
            return;
        }

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE stoks DROP CONSTRAINT IF EXISTS stoks_unit_barang_lokasi_unique');
            DB::statement('DROP INDEX IF EXISTS stoks_unit_barang_lokasi_unique');
            DB::statement('ALTER TABLE stoks ALTER COLUMN lokasi_id DROP NOT NULL');
            DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS stoks_unit_barang_unique ON stoks (unit_bisnis_id, barang_id)');
            DB::statement('CREATE INDEX IF NOT EXISTS stoks_unit_aktif_qty_idx ON stoks (unit_bisnis_id, is_aktif, qty)');
            DB::statement('CREATE INDEX IF NOT EXISTS stoks_unit_lokasi_idx ON stoks (unit_bisnis_id, lokasi_id)');

            return;
        }

        Schema::table('stoks', function (Blueprint $table): void {
            $table->unsignedBigInteger('lokasi_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Forward-only schema refinement.
    }
};
