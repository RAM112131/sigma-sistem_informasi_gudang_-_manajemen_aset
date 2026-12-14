<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pembelians', function (Blueprint $table): void {
            $table->id();
            $table->string('nomor_po', 60)->unique();
            $table->foreignId('unit_bisnis_id')->constrained('unit_bisnis')->cascadeOnDelete();
            $table->string('tujuan_type', 32); // internal_store | external_supplier
            $table->foreignId('tujuan_unit_bisnis_id')->nullable()->constrained('unit_bisnis')->nullOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->date('tanggal');
            $table->foreignId('sumber_permintaan_id')->nullable()->constrained('permintaan_barangs')->nullOnDelete();
            $table->text('alasan')->nullable();
            $table->text('catatan')->nullable();
            $table->string('status', 32)->default('draft'); // draft | diajukan | disetujui | ditolak | dipesan | sebagian_diterima | selesai | batal
            $table->foreignId('revisi_dari_id')->nullable()->constrained('pembelians')->nullOnDelete();
            $table->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamps();

            $table->index(['unit_bisnis_id', 'status', 'tanggal'], 'pembelians_unit_status_tanggal_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pembelians');
    }
};
