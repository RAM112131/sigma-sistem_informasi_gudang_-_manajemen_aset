<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saldo_stok_periode', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('periode_stok_id')->constrained('periode_stoks')->cascadeOnDelete();
            $table->foreignId('unit_bisnis_id')->constrained('unit_bisnis')->cascadeOnDelete();
            $table->foreignId('barang_id')->constrained('barangs')->cascadeOnDelete();
            $table->foreignId('lokasi_id')->nullable()->constrained('lokasi_penyimpanan')->nullOnDelete();
            $table->decimal('qty_awal', 18, 4)->default(0);
            $table->decimal('hpp_awal', 20, 6)->default(0);
            $table->decimal('nilai_awal', 20, 4)->default(0);
            $table->decimal('qty_masuk', 18, 4)->default(0);
            $table->decimal('nilai_masuk', 20, 4)->default(0);
            $table->decimal('qty_keluar', 18, 4)->default(0);
            $table->decimal('nilai_keluar', 20, 4)->default(0);
            $table->decimal('qty_akhir', 18, 4)->default(0);
            $table->decimal('hpp_akhir', 20, 6)->default(0);
            $table->decimal('nilai_akhir', 20, 4)->default(0);
            $table->string('status', 20)->default('draft'); // draft | closed
            $table->timestamps();

            $table->unique(['periode_stok_id', 'barang_id', 'lokasi_id'], 'saldo_periode_barang_lokasi_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saldo_stok_periode');
    }
};
