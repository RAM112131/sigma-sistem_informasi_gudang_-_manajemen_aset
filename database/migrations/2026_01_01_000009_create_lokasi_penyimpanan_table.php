<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lokasi_penyimpanan', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_bisnis_id')->constrained('unit_bisnis')->cascadeOnDelete();
            $table->string('kode', 40);
            $table->string('nama', 120);
            $table->text('keterangan')->nullable();
            $table->boolean('is_aktif')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['unit_bisnis_id', 'kode'], 'lokasi_unit_kode_unique');
            $table->index(['unit_bisnis_id', 'is_aktif']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lokasi_penyimpanan');
    }
};
