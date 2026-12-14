<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transfer_stoks', function (Blueprint $table): void {
            $table->id();
            $table->string('nomor_sj', 60)->unique();
            $table->foreignId('pembelian_id')->nullable()->unique()->constrained('pembelians')->nullOnDelete();
            $table->foreignId('unit_asal_id')->constrained('unit_bisnis')->cascadeOnDelete();
            $table->foreignId('unit_tujuan_id')->constrained('unit_bisnis')->cascadeOnDelete();
            $table->date('tanggal');
            $table->string('status', 32)->default('draft'); // draft | disiapkan | dikirim | diterima_sebagian | diterima | batal
            $table->string('supir_pengantar', 120)->nullable();
            $table->text('catatan')->nullable();
            $table->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('dikirim_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('diterima_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('dikirim_at')->nullable();
            $table->timestamp('diterima_at')->nullable();
            $table->timestamps();

            $table->index(['unit_asal_id', 'unit_tujuan_id', 'status'], 'transfer_stoks_units_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transfer_stoks');
    }
};
