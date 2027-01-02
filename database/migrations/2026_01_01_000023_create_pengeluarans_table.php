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
            $table->string('jenis_penerima', 32)->nullable()->after('unit_bisnis_id');
            $table->foreignId('unit_tujuan_id')->nullable()->after('jenis_penerima')
                ->constrained('unit_bisnis')->nullOnDelete();
            $table->decimal('hpp_unit_snapshot', 20, 6)->nullable()->after('unit_tujuan_id');
            $table->date('tanggal_pengeluaran');
            $table->string('sumber_pencatatan', 32)->default('dokumen_internal');
            $table->string('nomor_bukti_asal', 80)->nullable();
            $table->date('tanggal_bukti_asal')->nullable();
            $table->string('pemohon', 150)->nullable();
            $table->string('petugas', 150)->nullable();
            $table->string('unit_peminta_teks', 255)->nullable();
            $table->foreignId('pelaksana_fisik_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('file_bukti_path')->nullable();
            $table->text('catatan')->nullable();
            $table->string('status', 20)->default('draft');
            $table->foreignId('dicatat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reversed_at')->nullable();
            $table->text('reversal_reason')->nullable();
            $table->timestamps();

            $table->index(['unit_bisnis_id', 'tanggal_pengeluaran', 'status'], 'pengeluarans_unit_tgl_status_idx');
        });

        Schema::table('penerimaans', function (Blueprint $table): void {
            $table->foreign('pengeluaran_store_id')->references('id')->on('pengeluarans')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('penerimaans', function (Blueprint $table): void {
            $table->dropForeign(['pengeluaran_store_id']);
        });

        Schema::dropIfExists('pengeluarans');
    }
};
