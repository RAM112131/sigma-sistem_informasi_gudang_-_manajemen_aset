<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rekomendasi_pengadaans', function (Blueprint $table): void {
            $table->id();
            $table->string('nomor_rekomendasi', 60)->unique();
            $table->foreignId('unit_bisnis_id')->constrained('unit_bisnis')->cascadeOnDelete();
            $table->date('tanggal_laporan');
            $table->date('periode_awal')->nullable();
            $table->date('periode_akhir')->nullable();
            $table->string('status', 20)->default('draft');
            $table->string('tujuan', 120)->default('Supplier Luar');
            $table->text('catatan')->nullable();
            $table->string('nomor_pr_eksternal', 80)->nullable();
            $table->string('nomor_po_eksternal', 80)->nullable();
            $table->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('finalized_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('finalized_at')->nullable();
            $table->timestamps();

            $table->index(['unit_bisnis_id', 'status', 'tanggal_laporan'], 'rekomendasi_unit_status_tgl_idx');
            $table->index(['unit_bisnis_id', 'tujuan', 'status'], 'rekomendasi_unit_tujuan_status_idx');
        });

        Schema::create('detail_rekomendasi_pengadaans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('rekomendasi_id')->constrained('rekomendasi_pengadaans')->cascadeOnDelete();
            $table->foreignId('barang_id')->constrained('barangs')->restrictOnDelete();
            $table->decimal('qty_stok_saat_laporan', 18, 4)->default(0);
            $table->decimal('minimum_stok', 18, 4)->nullable();
            $table->decimal('qty_pemakaian_periode', 18, 4)->nullable();
            $table->decimal('qty_rekomendasi', 18, 4)->default(0);
            $table->decimal('estimasi_hpp', 20, 6)->nullable();
            $table->text('alasan')->nullable();
            $table->text('catatan')->nullable();
            $table->timestamps();

            $table->unique(['rekomendasi_id', 'barang_id'], 'detail_rekomendasi_barang_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('detail_rekomendasi_pengadaans');
        Schema::dropIfExists('rekomendasi_pengadaans');
    }
};
