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
        Schema::create('divisi_pemintas', function (Blueprint $table): void {
            $table->id('id_divisi_peminta');
            $table->foreignId('unit_bisnis_id')->constrained('unit_bisnis')->cascadeOnDelete();
            $table->string('nama', 150);
            $table->text('keterangan')->nullable();
            $table->boolean('is_aktif')->default(true);
            $table->timestamps();

            $table->index(['unit_bisnis_id', 'is_aktif']);
        });

        DB::statement(
            'CREATE UNIQUE INDEX IF NOT EXISTS divisi_pemintas_unit_nama_unique_ci ON divisi_pemintas (unit_bisnis_id, LOWER(TRIM(nama)))'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('divisi_pemintas');
    }
};
