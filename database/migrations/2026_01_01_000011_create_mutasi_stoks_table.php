<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mutasi_stoks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_bisnis_id')->constrained('unit_bisnis')->cascadeOnDelete();
            $table->foreignId('barang_id')->constrained('barangs')->cascadeOnDelete();
            $table->foreignId('lokasi_id')->nullable()->constrained('lokasi_penyimpanan')->nullOnDelete();
            $table->date('tanggal');
            $table->string('jenis_mutasi', 50); // saldo_awal | penerimaan | pengeluaran | pengembalian | retur_pembelian | transfer_masuk | transfer_keluar | penyesuaian_opname
            $table->string('arah', 20)->default('masuk'); // masuk | keluar | penyesuaian
            $table->decimal('qty_perubahan', 18, 4);
            $table->decimal('harga_satuan', 20, 6)->nullable();
            $table->decimal('nilai_mutasi', 20, 4)->nullable();
            $table->decimal('saldo_sebelum', 18, 4)->default(0);
            $table->decimal('saldo_sesudah', 18, 4)->default(0);
            $table->decimal('saldo_nilai_setelah', 20, 4)->nullable();
            $table->string('referensi_type', 80)->nullable();
            $table->unsignedBigInteger('referensi_id')->nullable();
            $table->unsignedBigInteger('referensi_detail_id')->nullable();
            $table->text('keterangan')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->string('status', 20)->default('posted'); // draft | posted | reversed
            $table->timestamps();

            $table->index(['unit_bisnis_id', 'barang_id', 'tanggal'], 'mutasi_stoks_unit_barang_tanggal_idx');
            $table->index(['referensi_type', 'referensi_id'], 'mutasi_stoks_referensi_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mutasi_stoks');
    }
};
