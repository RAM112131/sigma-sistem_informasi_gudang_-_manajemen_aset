<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stok_opnames', function (Blueprint $table): void {
            $table->id();
            $table->string('nomor_opname', 60)->unique();
            $table->foreignId('unit_bisnis_id')->constrained('unit_bisnis')->cascadeOnDelete();
            $table->foreignId('lokasi_penyimpanan_id')->nullable()->constrained('lokasi_penyimpanan')->nullOnDelete();
            $table->timestamp('tanggal_opname')->useCurrent();
            $table->date('periode')->nullable();
            $table->string('jenis_opname', 20)->default('periodik');
            $table->string('status', 20)->default('draft');
            $table->timestamp('snapshot_at')->nullable();
            $table->timestamp('diajukan_at')->nullable();
            $table->foreignId('dihitung_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('dicatat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('diperiksa_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('keputusan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('keputusan_at')->nullable();
            $table->text('catatan_keputusan')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();

            $table->unique(['unit_bisnis_id', 'periode'], 'stok_opnames_unit_periode_unique');
            $table->index(['unit_bisnis_id', 'status', 'tanggal_opname'], 'stok_opnames_unit_status_tgl_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stok_opnames');
    }
};
