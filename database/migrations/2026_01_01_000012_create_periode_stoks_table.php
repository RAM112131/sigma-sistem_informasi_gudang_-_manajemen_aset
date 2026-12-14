<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('periode_stoks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_bisnis_id')->constrained('unit_bisnis')->cascadeOnDelete();
            $table->string('kode_periode', 20);
            $table->date('tanggal_mulai');
            $table->date('tanggal_selesai');
            $table->string('status', 20)->default('aktif'); // draft | aktif | ditutup
            $table->foreignId('dibuka_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('ditutup_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('ditutup_at')->nullable();
            $table->text('alasan_buka_kembali')->nullable();
            $table->timestamps();

            $table->unique(['unit_bisnis_id', 'kode_periode'], 'periode_stoks_unit_kode_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('periode_stoks');
    }
};
