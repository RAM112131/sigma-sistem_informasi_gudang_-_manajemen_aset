<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pengeluarans', function (Blueprint $table): void {
            $table->id();
            $table->string('nomor_pengeluaran', 60)->unique();
            $table->foreignId('unit_bisnis_id')->constrained('unit_bisnis')->cascadeOnDelete();
            $table->date('tanggal_pengeluaran');
            $table->string('sumber_pencatatan', 32)->default('dokumen_internal'); // bukti_kertas | dokumen_internal | impor_excel
            $table->string('nomor_bukti_asal', 80)->nullable();
            $table->date('tanggal_bukti_asal')->nullable();
            $table->foreignId('pelaksana_fisik_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('file_bukti_path')->nullable();
            $table->text('catatan')->nullable();
            $table->string('status', 20)->default('draft'); // draft | posted | reversed
            $table->foreignId('dicatat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();

            $table->index(['unit_bisnis_id', 'tanggal_pengeluaran', 'status'], 'pengeluarans_unit_tgl_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pengeluarans');
    }
};
