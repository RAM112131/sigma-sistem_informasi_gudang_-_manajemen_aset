<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('print_export_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_bisnis_id')->unique()->constrained('unit_bisnis')->cascadeOnDelete();
            $table->string('nama_perusahaan', 180)->default('CV Sukahati Pratama');
            $table->string('judul_header', 180)->default('Rekapitulasi Laporan Gudang Umum');
            $table->text('alamat')->nullable();
            $table->string('orientasi', 20)->default('landscape');
            $table->string('penandatangan_kiri_label', 100)->default('Dibuat Oleh: Admin GU');
            $table->string('penandatangan_kiri_nama', 120)->nullable();
            $table->string('penandatangan_kanan_label', 100)->default('Diperiksa / Disetujui Oleh: Pimpinan / Finance');
            $table->string('penandatangan_kanan_nama', 120)->nullable();
            $table->text('footer_text')->nullable();
            $table->boolean('is_aktif')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('print_export_profiles');
    }
};
