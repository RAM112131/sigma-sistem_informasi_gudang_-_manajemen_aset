<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('penerimaans', function (Blueprint $table): void {
            $table->id();
            $table->string('nomor_penerimaan', 60);
            $table->foreignId('unit_bisnis_id')->constrained('unit_bisnis')->cascadeOnDelete();
            $table->foreignId('pembelian_id')->nullable()->constrained('pembelians')->nullOnDelete();
            $table->foreignId('transfer_id')->nullable()->constrained('transfer_stoks')->nullOnDelete();
            $table->foreignId('pengeluaran_store_id')->nullable()->after('transfer_id');
            $table->string('nomor_pr_eksternal', 80)->nullable()->after('pengeluaran_store_id');
            $table->string('nomor_po_eksternal', 80)->nullable()->after('nomor_pr_eksternal');
            $table->string('sumber_penerimaan', 32)->default('supplier');
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers', 'id_supplier')->nullOnDelete();
            $table->string('pemesan', 255)->nullable();
            $table->string('pengambil_barang', 255)->nullable();
            $table->string('metode_pembayaran', 32)->nullable();
            $table->boolean('tanpa_surat_jalan')->default(false);
            $table->text('alasan_tanpa_sj')->nullable();
            $table->date('tanggal_penerimaan');
            $table->string('status', 20)->default('draft');
            $table->text('catatan')->nullable();
            $table->foreignId('pelaksana_fisik_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('dicatat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('zero_cost_confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('zero_cost_confirmed_at')->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reversed_at')->nullable();
            $table->text('reversal_reason')->nullable();
            $table->string('file_bukti_path')->nullable();
            $table->timestamps();

            $table->unique(['unit_bisnis_id', 'nomor_penerimaan'], 'penerimaans_unit_nomor_unique');
            $table->index(['unit_bisnis_id', 'tanggal_penerimaan', 'status'], 'penerimaans_unit_tgl_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('penerimaans');
    }
};
