<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permintaan_barangs', function (Blueprint $table): void {
            $table->id();
            $table->string('nomor_permintaan', 50)->unique();
            $table->foreignId('unit_bisnis_id')->constrained('unit_bisnis')->cascadeOnDelete();
            $table->foreignId('divisi_peminta_id')->nullable()->constrained('divisi_pemintas')->nullOnDelete();
            $table->timestamp('tanggal_permintaan')->useCurrent();
            $table->string('jenis_permintaan', 32)->default('kebutuhan_internal'); // kebutuhan_internal | rekomendasi_opname | lainnya
            $table->text('alasan')->nullable();
            $table->string('status', 32)->default('draft'); // draft | diajukan | diproses | selesai | ditolak | batal
            $table->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['unit_bisnis_id', 'status'], 'idx_permintaan_unit_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('permintaan_barangs');
    }
};
