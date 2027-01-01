<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pengembalians', function (Blueprint $table): void {
            $table->id();
            $table->string('nomor_pengembalian', 60)->unique();
            $table->foreignId('unit_bisnis_id')->constrained('unit_bisnis')->cascadeOnDelete();
            $table->unsignedBigInteger('divisi_peminta_id')->nullable();
            $table->foreign('divisi_peminta_id')
                ->references('id_divisi_peminta')
                ->on('divisi_pemintas')
                ->nullOnDelete();
            $table->index(['unit_bisnis_id', 'divisi_peminta_id']);
            $table->foreignId('pengeluaran_asal_id')->nullable()->constrained('pengeluarans')->nullOnDelete();
            $table->timestamp('tanggal_pengembalian')->useCurrent();
            $table->string('dikembalikan_oleh_nama', 150)->nullable();
            $table->foreignId('diperiksa_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('dicatat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->string('status', 20)->default('draft');
            $table->text('catatan')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pengembalians');
    }
};
