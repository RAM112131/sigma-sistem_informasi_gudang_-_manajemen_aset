<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('divisi_pemintas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_bisnis_id')->constrained('unit_bisnis')->cascadeOnDelete();
            $table->string('kode', 40)->nullable();
            $table->string('nama', 150);
            $table->string('jenis_entitas', 32)->default('bagian'); // divisi | bagian | area | jabatan | karyawan | lainnya
            $table->boolean('dapat_mengajukan')->default(true);
            $table->boolean('dapat_menerima')->default(true);
            $table->string('nama_penanggung_jawab', 150)->nullable();
            $table->text('keterangan')->nullable();
            $table->boolean('is_aktif')->default(true);
            $table->timestamps();

            $table->unique(['unit_bisnis_id', 'nama'], 'divisi_pemintas_unit_nama_unique');
            $table->index(['unit_bisnis_id', 'is_aktif']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('divisi_pemintas');
    }
};
